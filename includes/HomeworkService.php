<?php
/**
 * HomeworkService - Academic LMS & Homework Management Service Layer
 * 
 * ScholarAIMS Enterprise Architecture
 */

require_once __DIR__ . '/StudentNotificationService.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/app_context.php';

require_once __DIR__ . '/GradingEngine.php';

class HomeworkService {
    private $conn;
    private $institution_id;
    private $session_id;
    private $user_id;

    public function __construct(mysqli $conn, int $institution_id, int $session_id = -1, int $user_id = 0) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->session_id = $session_id;
        $this->user_id = $user_id;
    }

    public function setUserId(int $userId): void {
        $this->user_id = $userId;
    }

    private function audit(): AuditEventService {
        return new AuditEventService($this->conn);
    }

    // Linked assessments are authoritative, including those created before total_marks.
    private const TOTAL_MARKS = "COALESCE((SELECT ae.max_marks FROM assessment_events ae
        WHERE ae.id = h.assessment_event_id AND ae.institution_id = h.institution_id
          AND ae.academic_session_id = h.session_id AND ae.max_marks > 0), NULLIF(h.total_marks, 0), 100)";

    private static function validMarks($value, float $limit): bool {
        return is_numeric($value) && preg_match('/^[0-9]+(?:[.][0-9]{1,2})?$/D', (string)$value)
            && (float)$value <= $limit;
    }

    /** Link an assignment to the active scheme's assignment bucket when one exists. */
    private function syncAutomaticAssessmentEvent(int $homeworkId, string $title, int $subjectId, int $sessionId, string $dueDate, float $totalMarks, string $className, int $technology): ?int {
        if ($sessionId <= 0) return null;

        $scheme = GradingEngine::resolveAudienceScheme($this->conn, $this->institution_id, $sessionId, $className, $technology);
        $category = $this->conn->prepare("SELECT gc.id
            FROM grading_categories gc
            JOIN grading_schemes gs ON gs.id = gc.scheme_id
            WHERE gs.institution_id = ? AND gs.id = ? AND gs.status = 'Active'
              AND LOWER(REPLACE(REPLACE(gc.name, ' ', ''), '-', '')) IN ('assignment', 'assignments', 'homework')
            ORDER BY gs.id DESC, gc.id ASC LIMIT 1");
        if (!$category) throw new RuntimeException('Assignment grading category lookup failed.');
        $category->bind_param('ii', $this->institution_id, $scheme);
        $category->execute();
        $categoryId = (int)($category->get_result()->fetch_assoc()['id'] ?? 0);
        $category->close();
        if ($categoryId <= 0) {
            // A previously linked scheme may have been archived since creation.
            $linked = $this->conn->prepare("UPDATE assessment_events ae
                JOIN homework h ON h.assessment_event_id = ae.id AND h.institution_id = ae.institution_id
                SET ae.max_marks = ? WHERE h.id = ? AND h.institution_id = ?
                AND ae.academic_session_id = h.session_id AND ae.source_type = 'homework' AND ae.source_id = h.id");
            $linked->bind_param('dii', $totalMarks, $homeworkId, $this->institution_id);
            if (!$linked->execute()) throw new RuntimeException('Assignment total could not be updated.');
            $linked->close();
            return null;
        }

        $eventTitle = 'Assignment: ' . $title;
        $event = $this->conn->prepare("INSERT INTO assessment_events
            (institution_id, category_id, title, academic_session_id, subject_id, max_marks, date_conducted, status, created_by, source_type, source_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?, 'homework', ?)
            ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), title = VALUES(title),
                academic_session_id = VALUES(academic_session_id), subject_id = VALUES(subject_id), max_marks = VALUES(max_marks),
                date_conducted = VALUES(date_conducted), status = 'Active', created_by = VALUES(created_by)");
        if (!$event) throw new RuntimeException('Assignment grading record could not be prepared.');
        $event->bind_param('iisiidsii', $this->institution_id, $categoryId, $eventTitle, $sessionId, $subjectId, $totalMarks, $dueDate, $this->user_id, $homeworkId);
        if (!$event->execute()) throw new RuntimeException('Assignment grading record could not be saved.');
        $eventId = (int)$this->conn->insert_id;
        $event->close();

        $link = $this->conn->prepare('UPDATE homework SET assessment_event_id = ? WHERE id = ? AND institution_id = ?');
        $link->bind_param('iii', $eventId, $homeworkId, $this->institution_id);
        if (!$link->execute() || $link->affected_rows > 1) throw new RuntimeException('Assignment grading record could not be linked.');
        $link->close();
        return $eventId;
    }

    private function validateAssignmentTarget(string $className, int $subjectId, ?string $dueDate, ?int $technologyId = null, string $section = ''): ?string {
        $date = DateTime::createFromFormat('Y-m-d', (string)$dueDate);
        if (!$date || $date->format('Y-m-d') !== $dueDate) {
            return 'Please select a valid due date.';
        }

        $stmt = $this->conn->prepare("SELECT id FROM subjects
                                     WHERE id = ? AND institution_id = ? AND class_name = ?
                                       AND COALESCE(is_archived, 0) = 0
                                       AND (? IS NULL OR technology_id IS NULL OR technology_id = 0 OR technology_id = ?)
                                       AND (? = '' OR section IS NULL OR section = '' OR section = ?)");
        $stmt->bind_param('iisiiss', $subjectId, $this->institution_id, $className, $technologyId, $technologyId, $section, $section);
        $stmt->execute();
        $valid = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $valid ? null : 'Selected subject does not belong to this class.';
    }

    /**
     * Get distinct classes
     */
    public function getClasses(): array {
        $configured = (new AcademicClassService($this->conn, $this->institution_id))->getActiveClasses();
        if ($configured) return array_column($configured, 'class_name');

        $classes = [];
        $sql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active'";
        $params = [$this->institution_id];
        $types = "i";

        if ($this->session_id != -1) {
            $sql .= " AND session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        $sql .= " ORDER BY class_name";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $classes[] = $row['class_name'];
            }
            $stmt->close();
        }
        return $classes;
    }

    /**
     * Get class-section pairs
     */
    public function getClassSections(): array {
        $class_sections = [];
        $sql = "
            SELECT DISTINCT class_name, section, department_id, technology_id FROM students
            WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
            UNION
            SELECT DISTINCT t.class_name, t.section, d.id AS department_id, t.technology_id
            FROM timetables t
            JOIN technologies tech ON tech.id = t.technology_id
            JOIN departments d ON d.id = tech.dept_id AND d.institution_id = t.institution_id
            WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1)
              AND t.section IS NOT NULL AND t.section != ''
        ";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iiiiii", $this->institution_id, $this->session_id, $this->session_id, $this->institution_id, $this->session_id, $this->session_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $class_sections[] = $r;
            }
            $stmt->close();
        }
        return $class_sections;
    }

    /**
     * Get departments with child programs/technologies
     */
    public function getDepartmentsWithPrograms(): array {
        $departments = [];
        $dept_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE archived_at IS NULL AND institution_id = ? ORDER BY name ASC");
        if ($dept_stmt) {
            $dept_stmt->bind_param("i", $this->institution_id);
            $dept_stmt->execute();
            $dept_res = $dept_stmt->get_result();
            while ($r = $dept_res->fetch_assoc()) {
                $r['programs'] = [];
                $departments[$r['id']] = $r;
            }
            $dept_stmt->close();
        }

        $prog_stmt = $this->conn->prepare("SELECT id, dept_id, name FROM technologies WHERE archived_at IS NULL AND dept_id IN (SELECT id FROM departments WHERE archived_at IS NULL AND institution_id = ?) ORDER BY name ASC");
        if ($prog_stmt) {
            $prog_stmt->bind_param("i", $this->institution_id);
            $prog_stmt->execute();
            $prog_res = $prog_stmt->get_result();
            while ($r = $prog_res->fetch_assoc()) {
                if (isset($departments[$r['dept_id']])) {
                    $departments[$r['dept_id']]['programs'][] = $r;
                }
            }
            $prog_stmt->close();
        }
        return $departments;
    }

    /**
     * Get all subjects for client-side dropdown cascade
     */
    public function getAllSubjects(): array {
        $subjects = [];
        $stmt = $this->conn->prepare("SELECT id, subject_name, class_name, section, technology_id FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        return $subjects;
    }

    /**
     * Get assigned students for a specific homework targeting
     */
    public function getAssignedStudents(string $class_name, string $section = '', ?int $tech_id = null, ?int $dept_id = null): array {
        $query = "SELECT s.roll_no, s.name, s.section, s.department_id, s.technology_id, t.name as tech_name 
                  FROM students s 
                  LEFT JOIN technologies t ON s.technology_id = t.id 
                    AND EXISTS (
                        SELECT 1 FROM departments td
                        WHERE td.id = t.dept_id
                          AND td.institution_id = s.institution_id
                    )
                  WHERE s.institution_id = ? AND s.class_name = ? AND s.status = 'active'";
        $params = [$this->institution_id, $class_name];
        $types = "is";

        if ($tech_id) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        } elseif ($dept_id) {
            $query .= " AND s.department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }

        if ($this->session_id > 0) {
            $query .= " AND s.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if (!empty($section)) {
            $query .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        } else {
            $query .= " ORDER BY s.section, s.name";
        }

        $stmt = $this->conn->prepare($query);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 3000) {
            $stmt->close();
            return ['error' => 'Too many students. Please refine filter.'];
        }
        $students = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $students;
    }

    public function getAudiencePreview(array $data, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $className = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $departmentId = !empty($data['dept_id']) ? (int)$data['dept_id'] : null;
        $technologyId = !empty($data['tech_id']) ? (int)$data['tech_id'] : null;
        if ($className === '') return ['success' => false, 'message' => 'Select a class first.'];
        $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($className);
        if (!$classResolution['valid']) return ['success' => false, 'message' => $classResolution['message']];
        $className = $classResolution['class_name'];

        if ($technologyId) {
            $stmt = $this->conn->prepare('SELECT 1 FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? AND (? IS NULL OR d.id = ?) LIMIT 1');
            $stmt->bind_param('iiii', $technologyId, $this->institution_id, $departmentId, $departmentId);
            $stmt->execute();
            $valid = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$valid) return ['success' => false, 'message' => 'Select a valid department or program.'];
        } elseif ($departmentId) {
            $stmt = $this->conn->prepare('SELECT 1 FROM departments WHERE archived_at IS NULL AND id = ? AND institution_id = ? LIMIT 1');
            $stmt->bind_param('ii', $departmentId, $this->institution_id);
            $stmt->execute();
            $valid = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$valid) return ['success' => false, 'message' => 'Select a valid department.'];
        }

        $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
        if ($isRestricted && (!$technologyId || !in_array($technologyId, $allowedTechnologyIds, true))) {
            return ['success' => false, 'message' => 'You can only create assignments for your assigned program.'];
        }

        $students = $this->getAssignedStudents($className, $section, $technologyId, $departmentId);
        if (isset($students['error'])) return ['success' => false, 'message' => $students['error']];
        $count = count($students);
        return $count > 0
            ? ['success' => true, 'count' => $count, 'message' => 'Audience is valid.']
            : ['success' => false, 'count' => 0, 'message' => 'No active students match this audience.'];
    }

    /**
     * Fetch paginated list of homework assignments
     */
    public function getHomeworkList(int $page = 1, int $limit = 20, string $class_filter = '', ?int $f_tech = null, ?int $f_dept = null, array $user_tech_ids = [], bool $is_restricted = false, string $section_filter = '', string $search = ''): array {
        $where = " WHERE h.institution_id = ?";
        $params = [$this->institution_id];
        $types = 'i';

        if ($class_filter) {
            $where .= " AND h.class_name = ?";
            $params[] = $class_filter;
            $types .= 's';
        }

        if ($section_filter !== '') {
            $where .= " AND h.section = ?";
            $params[] = $section_filter;
            $types .= 's';
        }

        if ($f_tech) {
            $where .= " AND h.technology_id = ?";
            $params[] = $f_tech;
            $types .= "i";
        }
        if ($is_restricted && !$user_tech_ids) {
            $where .= " AND 1 = 0";
        } elseif ($is_restricted) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $where .= " AND h.technology_id IN ($tech_ph)";
            foreach ($user_tech_ids as $tid) {
                $params[] = $tid;
                $types .= "i";
            }
        }
        if ($f_dept && !$f_tech) {
            $where .= " AND h.department_id = ?";
            $params[] = $f_dept;
            $types .= "i";
        }

        if ($this->session_id > 0) {
            $where .= " AND h.session_id = ?";
            $params[] = $this->session_id;
            $types .= 'i';
        }

        if ($search !== '') {
            $where .= " AND (LOCATE(?, h.title) > 0 OR EXISTS (
                SELECT 1 FROM subjects subj WHERE subj.id = h.subject_id
                AND subj.institution_id = h.institution_id AND LOCATE(?, subj.subject_name) > 0))";
            $params[] = $search;
            $params[] = $search;
            $types .= 'ss';
        }
        $count_query = "SELECT COUNT(*) as total FROM homework h" . $where;
        $c_stmt = $this->conn->prepare($count_query);
        $c_stmt->bind_param($types, ...$params);
        $c_stmt->execute();
        $total_records = $c_stmt->get_result()->fetch_assoc()['total'] ?? 0;
        $total_pages = ceil($total_records / $limit);
        $c_stmt->close();

        // Data Query
        $page = max(1, min($page, (int)$total_pages));
        $offset = ($page - 1) * $limit;
        $query = "SELECT h.*, " . self::TOTAL_MARKS . " AS total_marks, h.token, s.subject_name, u.name as teacher_name, t.name as tech_name, d.name as dept_name
                  FROM homework h
                  LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                  LEFT JOIN users u ON h.created_by = u.id AND u.institution_id = h.institution_id
                  LEFT JOIN technologies t ON h.technology_id = t.id
                    AND EXISTS (
                        SELECT 1 FROM departments td
                        WHERE td.id = t.dept_id
                          AND td.institution_id = h.institution_id
                    )
                  LEFT JOIN departments d ON h.department_id = d.id AND d.institution_id = h.institution_id
                  " . $where . " ORDER BY h.id DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if ($items) {
            $counts = $this->assignmentCounts(array_column($items, 'id'));
            foreach ($items as &$item) {
                $item += $counts[$item['id']] ?? ['submitted_count' => 0, 'total_students' => 0];
            }
            unset($item);
        }

        return [
            'items' => $items,
            'total_records' => $total_records,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'limit' => $limit,
            'offset' => $offset
        ];
    }

    // Bulk grading can create a feedback-only row without a student submission.
    private const HAS_WORK = "(NULLIF(TRIM(hs.file_path), '') IS NOT NULL
        OR NULLIF(TRIM(hs.submission_text), '') IS NOT NULL
        OR NULLIF(TRIM(hs.submission_link), '') IS NOT NULL)";

    private function assignmentCounts(array $ids): array {
        $slots = implode(',', array_fill(0, count($ids), '?'));
        $work = self::HAS_WORK;
        $stmt = $this->conn->prepare("SELECT h.id, COUNT(DISTINCT s.id) AS total_students,
                COUNT(DISTINCT CASE WHEN $work THEN s.id END) AS submitted_count
            FROM homework h
            JOIN students s ON s.institution_id = h.institution_id AND s.status = 'active'
                AND (h.class_name IN ('', 'all') OR s.class_name = h.class_name)
                AND (h.section IS NULL OR h.section IN ('','0') OR s.section = h.section)
                AND (COALESCE(h.session_id,0) = 0 OR s.session_id = h.session_id)
                AND (COALESCE(h.technology_id,0) = 0 OR s.technology_id = h.technology_id)
                AND (COALESCE(h.department_id,0) = 0 OR s.department_id = h.department_id)
            LEFT JOIN homework_submissions hs ON hs.homework_id = h.id AND hs.student_id = s.id
            WHERE h.institution_id = ? AND h.id IN ($slots)
            GROUP BY h.id");
        $stmt->bind_param('i' . str_repeat('i', count($ids)), $this->institution_id, ...$ids);
        $stmt->execute();
        $counts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_column($counts, null, 'id');
    }

    /**
     * Add a new homework assignment
     */
    public function addHomework(array $data, ?string $file_path = null, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $class_name = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $subject_id = intval($data['subject_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $due_date = $data['due_date'] ?? null;
        $dept_id = !empty($data['dept_id']) ? intval($data['dept_id']) : null;
        $tech_id = !empty($data['tech_id']) ? intval($data['tech_id']) : null;

        if (!$subject_id || !$title || !$class_name || !$due_date) {
            return ['success' => false, 'message' => 'Please fill all required fields.'];
        }
        $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($class_name);
        if (!$classResolution['valid']) return ['success' => false, 'message' => $classResolution['message']];
        $class_name = $classResolution['class_name'];
        $data['class_name'] = $class_name;
        if ($targetError = $this->validateAssignmentTarget($class_name, $subject_id, $due_date, $tech_id, $section)) {
            return ['success' => false, 'message' => $targetError];
        }
        if ($due_date < date('Y-m-d')) {
            return ['success' => false, 'message' => 'Due date cannot be in the past.'];
        }
        $audience = $this->getAudiencePreview($data, $allowedTechnologyIds, $isRestricted);
        if (!$audience['success']) return $audience;

        $token = bin2hex(random_bytes(16));
        $sess_id = $this->session_id > 0 ? $this->session_id : 0;
        $totalMarks = $data['total_marks'] ?? 100;
        if (!self::validMarks($totalMarks, 9999.99) || $totalMarks <= 0) {
            return ['success' => false, 'message' => 'Total marks must be between 0.01 and 9999.99 with up to two decimal places.'];
        }


        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("INSERT INTO homework (institution_id, class_name, department_id, technology_id, section, subject_id, title, description, due_date, file_path, created_by, session_id, token, total_marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database error: ' . $this->conn->error];
        }

        $stmt->bind_param("isiisissssiisd", $this->institution_id, $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $due_date, $file_path, $this->user_id, $sess_id, $token, $totalMarks);
        
        if ($stmt->execute()) {
            $hw_id = $stmt->insert_id;
            $stmt->close();
            try {
                $this->syncAutomaticAssessmentEvent($hw_id, $title, $subject_id, $sess_id, $due_date, $totalMarks, $class_name, (int)$tech_id);
                (new StudentNotificationService($this->conn, $this->institution_id))->notifyAudience(
                    'homework', $hw_id, $title, 'Due ' . date('M j, Y', strtotime($due_date)), 'homework',
                    ['class_name' => $class_name, 'section' => $section, 'department_id' => $dept_id, 'technology_id' => $tech_id],
                    $sess_id
                );
                $auditOk = $this->audit()->record([
                    'institution_id' => $this->institution_id,
                    'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                    'action_code' => 'HOMEWORK_CREATED',
                    'module' => 'homework',
                    'target_type' => 'homework',
                    'target_id' => (string)$hw_id,
                    'target_label' => $title,
                    'outcome' => 'success',
                    'severity' => 'info',
                    'retention_class' => 'operational',
                    'summary' => "Assigned '{$title}' to Class {$class_name}",
                    'details' => "Assignment created. Subject ID: {$subject_id}, Class: {$class_name}, Section: " . ($section ?: 'All') . ", Due date: {$due_date}",
                    'metadata' => [
                        'homework_id' => $hw_id,
                        'subject_id' => $subject_id,
                        'class_name' => $class_name,
                        'section' => $section,
                        'due_date' => $due_date,
                        'has_attachment' => $file_path !== null,
                    ],
                ]);
                if (!$auditOk) {
                    throw new RuntimeException('Unable to record assignment audit event.');
                }
                $this->conn->commit();
            } catch (Throwable $e) {
                $this->conn->rollback();
                return ['success' => false, 'message' => $e->getMessage()];
            }
            return ['success' => true, 'id' => $hw_id, 'title' => $title, 'class_name' => $class_name, 'message' => 'Assignment created successfully!'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database error: ' . $err];
        }
    }

    /**
     * Update existing homework
     */
    public function updateHomework(int $hw_id, array $data, ?string $file_path = null, bool $update_file = false, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $class_name = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $subject_id = intval($data['subject_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $due_date = $data['due_date'] ?? null;
        $dept_id = !empty($data['dept_id']) ? intval($data['dept_id']) : null;
        $tech_id = !empty($data['tech_id']) ? intval($data['tech_id']) : null;

        if (!$hw_id || !$subject_id || !$title || !$class_name || !$due_date) {
            return ['success' => false, 'message' => 'Please fill all required fields.'];
        }
        $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($class_name);
        if (!$classResolution['valid']) return ['success' => false, 'message' => $classResolution['message']];
        $class_name = $classResolution['class_name'];
        $data['class_name'] = $class_name;
        if ($targetError = $this->validateAssignmentTarget($class_name, $subject_id, $due_date, $tech_id, $section)) {
            return ['success' => false, 'message' => $targetError];
        }
        $audience = $this->getAudiencePreview($data, $allowedTechnologyIds, $isRestricted);
        if (!$audience['success']) return $audience;

        $ownedHomework = $this->getHomeworkDetails($hw_id);
        if (!$ownedHomework) {
            return ['success' => false, 'message' => 'Assignment not found.'];
        }

        $totalMarks = $data['total_marks'] ?? $ownedHomework['total_marks'];
        if (!self::validMarks($totalMarks, 9999.99) || $totalMarks <= 0) {
            return ['success' => false, 'message' => 'Total marks must be between 0.01 and 9999.99 with up to two decimal places.'];
        }
        $this->conn->begin_transaction();
        if ($update_file) {
            $stmt = $this->conn->prepare("UPDATE homework SET total_marks=?, class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, title=?, description=?, due_date=?, file_path=? WHERE id=? AND institution_id=?");
            $stmt->bind_param("dsiisissssii", $totalMarks, $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $due_date, $file_path, $hw_id, $this->institution_id);
        } else {
            $stmt = $this->conn->prepare("UPDATE homework SET total_marks=?, class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, title=?, description=?, due_date=? WHERE id=? AND institution_id=?");
            $stmt->bind_param("dsiisisssii", $totalMarks, $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $due_date, $hw_id, $this->institution_id);
        }

        if ($stmt->execute()) {
            $stmt->close();
            try {
                if ($totalMarks < $ownedHomework['total_marks']) {
                    $highest = $this->conn->prepare("SELECT MAX(CAST(hs.grade AS DECIMAL(10,2))) FROM homework_submissions hs
                        JOIN homework h ON h.id = hs.homework_id WHERE h.id = ? AND h.institution_id = ? AND hs.grade <> ''");
                    $highest->bind_param('ii', $hw_id, $this->institution_id);
                    $highest->execute();
                    $saved = $highest->get_result()->fetch_row()[0];
                    $highest->close();
                    if ($saved > $totalMarks) throw new RuntimeException("A saved grade of $saved exceeds the new total marks.");
                }
                $this->syncAutomaticAssessmentEvent($hw_id, $title, $subject_id, (int)$ownedHomework['session_id'], $due_date, $totalMarks, $class_name, (int)$tech_id);
                (new StudentNotificationService($this->conn, $this->institution_id))->replaceAudience(
                    'homework', $hw_id, $title, 'Due ' . date('M j, Y', strtotime($due_date)), 'homework',
                    ['class_name' => $class_name, 'section' => $section, 'department_id' => $dept_id, 'technology_id' => $tech_id],
                    $this->session_id > 0 ? $this->session_id : 0
                );
                $auditOk = $this->audit()->record([
                    'institution_id' => $this->institution_id,
                    'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                    'action_code' => 'HOMEWORK_UPDATED',
                    'module' => 'homework',
                    'target_type' => 'homework',
                    'target_id' => (string)$hw_id,
                    'target_label' => $title,
                    'outcome' => 'success',
                    'severity' => 'info',
                    'retention_class' => 'operational',
                    'summary' => "Updated assignment '{$title}' (Class: {$class_name})",
                    'details' => "Assignment #{$hw_id} updated. Class: {$class_name}, Section: " . ($section ?: 'All') . ", Due: {$due_date}",
                    'metadata' => [
                        'homework_id' => $hw_id,
                        'subject_id' => $subject_id,
                        'class_name' => $class_name,
                        'section' => $section,
                        'due_date' => $due_date,
                        'attachment_updated' => $update_file,
                    ],
                ]);
                if (!$auditOk) {
                    throw new RuntimeException('Unable to record assignment update audit event.');
                }
                $this->conn->commit();
            } catch (Throwable $e) {
                $this->conn->rollback();
                return ['success' => false, 'message' => $e->getMessage()];
            }
            return ['success' => true, 'id' => $hw_id, 'title' => $title, 'class_name' => $class_name, 'message' => 'Assignment updated successfully!'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database error: ' . $err];
        }
    }

    /**
     * Delete a homework assignment and cleanup file
     */
    public function deleteHomework(int $hw_id): array {
        if (!$hw_id) return ['success' => false, 'message' => 'Invalid assignment ID.'];

        $qs = $this->conn->prepare("SELECT file_path, title, class_name, assessment_event_id FROM homework WHERE id=? AND institution_id=?");
        $qs->bind_param("ii", $hw_id, $this->institution_id);
        $qs->execute();
        $r = $qs->get_result()->fetch_assoc();
        $qs->close();

        if ($r && !empty($r['file_path'])) {
            $hw_dir = realpath('../uploads/homework');
            $targetFile = realpath($hw_dir . '/' . basename($r['file_path']));
            if ($hw_dir && $targetFile && strpos($targetFile, $hw_dir) === 0 && file_exists($targetFile)) {
                @unlink($targetFile);
            }
        }

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("DELETE FROM homework WHERE id=? AND institution_id=?");
        $stmt->bind_param("ii", $hw_id, $this->institution_id);
        if ($stmt->execute()) {
            $deleted = $stmt->affected_rows;
            $stmt->close();
            if ($deleted === 0) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'Assignment not found.'];
            }
            (new StudentNotificationService($this->conn, $this->institution_id))->deleteBySource('homework', $hw_id);
            $automaticEventId = (int)($r['assessment_event_id'] ?? 0);
            if ($automaticEventId > 0) {
                $eventStmt = $this->conn->prepare("DELETE FROM assessment_events WHERE id = ? AND institution_id = ? AND source_type = 'homework' AND source_id = ?");
                $eventStmt->bind_param('iii', $automaticEventId, $this->institution_id, $hw_id);
                if (!$eventStmt->execute()) {
                    $eventStmt->close();
                    $this->conn->rollback();
                    return ['success' => false, 'message' => 'Assignment grading data could not be cleaned up, so deletion was safely cancelled.'];
                }
                $eventStmt->close();
            }
            $auditOk = $this->audit()->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                'action_code' => 'HOMEWORK_DELETED',
                'module' => 'homework',
                'target_type' => 'homework',
                'target_id' => (string)$hw_id,
                'target_label' => $r['title'] ?? ('Assignment #' . $hw_id),
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Deleted assignment '{$r['title']}' (Class: {$r['class_name']})",
                'details' => "Assignment #{$hw_id} deleted along with associated notifications and attachments.",
                'metadata' => [
                    'homework_id' => $hw_id,
                    'title' => $r['title'] ?? '',
                    'class_name' => $r['class_name'] ?? '',
                ],
            ]);
            if (!$auditOk) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'Unable to record assignment deletion audit event.'];
            }
            $this->conn->commit();
            return ['success' => true, 'title' => $r['title'] ?? '', 'class_name' => $r['class_name'] ?? '', 'message' => 'Assignment deleted successfully.'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Error deleting assignment: ' . $err];
        }
    }

    /**
     * Fetch complete details of a specific homework assignment
     */
    public function getHomeworkDetails(int $hw_id): ?array {
        $stmt = $this->conn->prepare("SELECT h.*, " . self::TOTAL_MARKS . " AS total_marks, s.subject_name
                                FROM homework h 
                                LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                                WHERE h.id = ? AND h.institution_id = ?");
        if (!$stmt) return null;

        $stmt->bind_param("ii", $hw_id, $this->institution_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }

    /**
     * Fetch submissions for a homework assignment with student metadata and statistics
     */
    public function getHomeworkSubmissions(int $hw_id, string $class_name, string $section = '', ?string $due_date = null, ?int $technology_id = null, ?int $department_id = null, ?int $session_id = null): array {
        $query = "SELECT 
                    s.id as student_id, s.name, s.roll_no, s.class_name, s.section as student_section,
                    " . self::HAS_WORK . " AS has_work, hs.id as submission_id, hs.status, hs.submitted_at, hs.file_path, hs.submission_text, hs.submission_link, hs.grade, hs.feedback
                FROM students s
                LEFT JOIN homework_submissions hs ON s.id = hs.student_id AND hs.homework_id = ?
                WHERE s.institution_id = ? AND s.status = 'active'";

        $params = [$hw_id, $this->institution_id];
        $types = "ii";

        if (!empty($class_name) && strtolower($class_name) !== 'all') {
            $query .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }

        if (!empty($section)) {
            $query .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        if ($technology_id !== null && $technology_id > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $technology_id;
            $types .= "i";
        }
        if ($department_id !== null && $department_id > 0) {
            $query .= " AND s.department_id = ?";
            $params[] = $department_id;
            $types .= "i";
        }

        if ($session_id !== null && $session_id > 0) {
            $query .= " AND s.session_id = ?";
            $params[] = $session_id;
            $types .= "i";
        } elseif ($this->session_id > 0) {
            $query .= " AND s.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        $query .= " ORDER BY s.section, s.roll_no, s.name";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) return ['submissions' => [], 'stats' => []];

        $stmt->bind_param($types, ...$params);

        $stmt->execute();
        $res = $stmt->get_result();
        $submissions = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $submittedCount = 0;
        $lateCount = 0;
        $totalGrades = 0;
        $gradedCount = 0;

        foreach ($submissions as &$s) {
            $s['is_late'] = false;
            if ($s['has_work']) {
                $submittedCount++;
                if (!empty($s['submitted_at']) && !empty($due_date)) {
                    if (strtotime($s['submitted_at']) > (strtotime($due_date) + 86399)) {
                        $s['is_late'] = true;
                        $lateCount++;
                    }
                }
                if ($s['grade'] !== null && $s['grade'] !== '') {
                    $totalGrades += floatval($s['grade']);
                    $gradedCount++;
                }
            }
        }
        unset($s);

        $classAvg = $gradedCount > 0 ? round($totalGrades / $gradedCount * 100 / $this->getHomeworkDetails($hw_id)['total_marks'], 1) : 0;

        return [
            'submissions' => $submissions,
            'stats' => [
                'total_students' => count($submissions),
                'submitted_count' => $submittedCount,
                'late_count' => $lateCount,
                'pending_count' => max(0, count($submissions) - $submittedCount),
                'graded_count' => $gradedCount,
                'class_avg' => $classAvg
            ]
        ];
    }

    /**
     * Update individual submission grade, status, and feedback
     */
    public function updateSubmissionGrade(int $sub_id, int $hw_id, string $status, ?string $grade, string $feedback): array {
        // Validate authorization
        $verify = $this->conn->prepare("SELECT hs.id, " . self::TOTAL_MARKS . " AS total_marks FROM homework_submissions hs
                                      JOIN homework h ON hs.homework_id = h.id 
                                      WHERE hs.id = ? AND h.id = ? AND h.institution_id = ?");
        $verify->bind_param("iii", $sub_id, $hw_id, $this->institution_id);
        $verify->execute();
        if (!($assignment = $verify->get_result()->fetch_assoc())) {
            $verify->close();
            return ['success' => false, 'error' => 'Unauthorized submission'];
        }
        $verify->close();
        $limit = (float)$assignment['total_marks'];
        if ($grade !== null && !self::validMarks($grade, $limit)) {
            return ['success' => false, 'error' => "Enter a grade from 0 to $limit with up to two decimal places."];
        }

        $upd = $this->conn->prepare("UPDATE homework_submissions hs JOIN homework h ON hs.homework_id = h.id SET hs.status = ?, hs.grade = ?, hs.feedback = ?, hs.updated_at = NOW() WHERE hs.id = ? AND h.id = ? AND h.institution_id = ?");
        $upd->bind_param("sssiii", $status, $grade, $feedback, $sub_id, $hw_id, $this->institution_id);
        if ($upd->execute()) {
            $upd->close();
            $this->audit()->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                'action_code' => 'HOMEWORK_SUBMISSION_GRADED',
                'module' => 'homework',
                'target_type' => 'homework_submission',
                'target_id' => (string)$sub_id,
                'target_label' => 'Submission #' . $sub_id,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Graded assignment submission #{$sub_id} (Status: {$status}, Grade: " . ($grade ?? 'N/A') . ")",
                'details' => "Submission #{$sub_id} for assignment #{$hw_id} updated. Status: {$status}, Grade: {$grade}",
                'metadata' => [
                    'submission_id' => $sub_id,
                    'homework_id' => $hw_id,
                    'status' => $status,
                    'grade' => $grade,
                ],
            ]);
            return ['success' => true, 'message' => 'Grade and feedback updated successfully!'];
        } else {
            $err = $upd->error ?: $this->conn->error;
            $upd->close();
            return ['success' => false, 'error' => $err];
        }
    }

    /**
     * Bulk update grades and status for selected students
     */
    public function bulkUpdateSubmissions(int $hw_id, array $student_ids, string $status, ?string $grade, string $feedback): array {
        if (empty($student_ids)) {
            return ['success' => false, 'error' => 'No students selected'];
        }

        $verify = $this->conn->prepare("SELECT " . self::TOTAL_MARKS . " AS total_marks FROM homework h WHERE h.id = ? AND h.institution_id = ?");
        $verify->bind_param("ii", $hw_id, $this->institution_id);
        $verify->execute();
        if (!($assignment = $verify->get_result()->fetch_assoc())) {
            $verify->close();
            return ['success' => false, 'error' => 'Unauthorized or invalid assignment.'];
        }
        $verify->close();
        $limit = (float)$assignment['total_marks'];
        if ($grade !== null && !self::validMarks($grade, $limit)) {
            return ['success' => false, 'error' => "Enter a grade from 0 to $limit with up to two decimal places."];
        }

        $sql = "INSERT INTO homework_submissions (homework_id, student_id, status, grade, feedback, submitted_at, updated_at) 
                SELECT ?, s.id, ?, ?, ?, NOW(), NOW()
                FROM students s
                JOIN homework h ON h.id = ? AND h.institution_id = ?
                WHERE s.id = ? AND s.institution_id = h.institution_id AND s.status = 'active'
                  AND (LOWER(h.class_name) = 'all' OR s.class_name = h.class_name)
                  AND (h.section IS NULL OR h.section = '' OR s.section = h.section)
                  AND (h.technology_id IS NULL OR h.technology_id = 0 OR s.technology_id = h.technology_id)
                  AND (h.department_id IS NULL OR h.department_id = 0 OR s.department_id = h.department_id)
                  AND (h.session_id IS NULL OR h.session_id <= 0 OR s.session_id = h.session_id)
                ON DUPLICATE KEY UPDATE 
                status = VALUES(status), 
                grade = VALUES(grade), 
                feedback = VALUES(feedback), 
                updated_at = NOW()";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'error' => 'Database prepare failed: ' . $this->conn->error];
        }

        $this->conn->begin_transaction();
        $affected = 0;
        try {
            foreach ($student_ids as $sid) {
                $sid = intval($sid);
                $stmt->bind_param("isssiii", $hw_id, $status, $grade, $feedback, $hw_id, $this->institution_id, $sid);
                if ($stmt->execute() && $this->conn->affected_rows > 0) {
                    $affected++;
                }
            }
            $this->audit()->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                'action_code' => 'HOMEWORK_SUBMISSION_GRADED',
                'module' => 'homework',
                'target_type' => 'homework',
                'target_id' => (string)$hw_id,
                'target_label' => 'Assignment #' . $hw_id,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => "Bulk graded {$affected} submissions for assignment #{$hw_id} (Status: {$status})",
                'details' => "Bulk grade update on assignment #{$hw_id}. Count: {$affected}, Status: {$status}, Grade: " . ($grade ?? 'N/A'),
                'metadata' => [
                    'homework_id' => $hw_id,
                    'affected_students' => $affected,
                    'status' => $status,
                    'grade' => $grade,
                ],
            ]);
            $this->conn->commit();
        } catch (Exception $e) {
            $this->conn->rollback();
            $stmt->close();
            return ['success' => false, 'error' => 'Bulk update transaction failed: ' . $e->getMessage()];
        }
        $stmt->close();

        return ['success' => true, 'affected' => $affected, 'message' => "$affected students updated successfully!"];
    }

    /**
     * Fetch all assignments and submission statuses for a student
     */
    public function getStudentAssignments(int $student_id, int $institution_id, string $class_name, string $section, int $session_id, int $dept_id = 0, int $tech_id = 0): array {
        $sql = "SELECT h.*, " . self::TOTAL_MARKS . " AS total_marks, h.token, s.subject_name, sub.status as sub_status, sub.id as sub_id, sub.grade, sub.feedback
                FROM homework h 
                LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                LEFT JOIN homework_submissions sub ON h.id = sub.homework_id AND sub.student_id = ?
                WHERE h.institution_id = ? 
                AND h.class_name = ? 
                AND (h.section = ? OR h.section = '0' OR h.section = '' OR h.section IS NULL) 
                AND h.session_id = ?
                AND (h.department_id = ? OR h.department_id IS NULL OR h.department_id = 0)
                AND (h.technology_id = ? OR h.technology_id IS NULL OR h.technology_id = 0)
                ORDER BY h.due_date DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        
        $stmt->bind_param("iissiii", $student_id, $institution_id, $class_name, $section, $session_id, $dept_id, $tech_id);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $assignments;
    }

    /**
     * Submit an assignment on behalf of a student with file validation and storage checks
     */
    public function submitStudentAssignment(int $student_id, int $institution_id, int $hw_id, ?string $link, ?string $text, ?array $file): array {
        require_once(__DIR__ . '/storage_helper.php');
        require_once(__DIR__ . '/security.php');

        $verify = $this->conn->prepare("SELECT h.id
                                        FROM homework h
                                        JOIN students s ON s.id = ? AND s.institution_id = ? AND s.status = 'active'
                                        WHERE h.id = ? AND h.institution_id = ?
                                          AND h.class_name = s.class_name
                                          AND (h.section = s.section OR h.section = '0' OR h.section = '' OR h.section IS NULL)
                                          AND (h.session_id = s.session_id OR h.session_id = 0 OR h.session_id IS NULL)
                                          AND (h.department_id = s.department_id OR h.department_id = 0 OR h.department_id IS NULL)
                                          AND (h.technology_id = s.technology_id OR h.technology_id = 0 OR h.technology_id IS NULL)");
        $verify->bind_param("iiii", $student_id, $institution_id, $hw_id, $institution_id);
        $verify->execute();
        if (!$verify->get_result()->num_rows) {
            $verify->close();
            return ['success' => false, 'message' => 'Unauthorized submission request.'];
        }
        $verify->close();

        $existingStmt = $this->conn->prepare("SELECT hs.id
                                              FROM homework_submissions hs
                                              JOIN homework h ON h.id = hs.homework_id AND h.institution_id = ?
                                              WHERE hs.homework_id = ? AND hs.student_id = ?");
        if (!$existingStmt) {
            error_log('Homework submission lookup prepare failed: ' . $this->conn->error);
            return ['success' => false, 'message' => 'The assignment could not be submitted. Please try again.'];
        }
        $existingStmt->bind_param("iii", $institution_id, $hw_id, $student_id);
        if (!$existingStmt->execute()) {
            error_log('Homework submission lookup failed: ' . $existingStmt->error);
            $existingStmt->close();
            return ['success' => false, 'message' => 'The assignment could not be submitted. Please try again.'];
        }
        $alreadySubmitted = $existingStmt->get_result()->num_rows > 0;
        $existingStmt->close();
        if ($alreadySubmitted) {
            return ['success' => false, 'message' => 'This assignment has already been submitted and cannot be resubmitted.'];
        }

        if (trim($link ?? '') === '' && trim($text ?? '') === ''
            && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['success' => false, 'message' => 'Attach a file, enter a link or write an answer before submitting.'];
        }

        $file_path = null;
        $storedFile = null;
        
        // 1. File Upload Processing
        if ($file && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            $validation = validateUploadedFile($file, ['document', 'image', 'archive'], 10 * 1024 * 1024);
            
            if (!$validation['valid']) {
                return ['success' => false, 'message' => $validation['error']];
            }
            
            $ext = $validation['ext'];
            $quotaCheck = checkStorageQuota($this->conn, $institution_id, $file['size']);
            
            if (!$quotaCheck['allowed']) {
                return ['success' => false, 'message' => $quotaCheck['message']];
            }
            
            $upload_dir = __DIR__ . '/../uploads/submissions/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $new_name = 'sub_' . $student_id . '_' . $hw_id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $target_path = $upload_dir . $new_name;
            
            if (move_uploaded_file($file['tmp_name'], $target_path)) {
                $file_path = 'uploads/submissions/' . $new_name;
                $storedFile = $target_path;
            } else {
                return ['success' => false, 'message' => 'Failed to store uploaded file.'];
            }
        }

        // 2. Insert once; the unique student/homework key closes concurrent resubmission races.
        $sql = "INSERT INTO homework_submissions (homework_id, student_id, submission_link, submission_text, file_path, status, submitted_at) 
                VALUES (?, ?, ?, ?, ?, 'submitted', NOW())";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            if ($storedFile && is_file($storedFile) && !@unlink($storedFile)) error_log('Failed to remove orphaned homework upload: ' . $storedFile);
            error_log('Homework submission prepare failed: ' . $this->conn->error);
            return ['success' => false, 'message' => 'The assignment could not be submitted. Please try again.'];
        }

        $link_clean = trim($link ?? '');
        $text_clean = trim($text ?? '');
        $stmt->bind_param("iisss", $hw_id, $student_id, $link_clean, $text_clean, $file_path);
        
        if ($stmt->execute()) {
            $stmt->close();
            $this->audit()->record([
                'institution_id' => $institution_id,
                'actor_category' => 'student',
                'actor_student_id' => $student_id,
                'action_code' => 'HOMEWORK_SUBMITTED',
                'module' => 'homework',
                'target_type' => 'homework',
                'target_id' => (string)$hw_id,
                'target_label' => 'Assignment #' . $hw_id,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'student_activity',
                'summary' => "Student submitted assignment #{$hw_id}",
                'details' => "Assignment #{$hw_id} submitted by student #{$student_id}.",
                'metadata' => [
                    'homework_id' => $hw_id,
                    'student_id' => $student_id,
                    'has_file' => !empty($file_path),
                    'has_link' => !empty($link_clean),
                    'has_text' => !empty($text_clean),
                ],
            ]);
            return ['success' => true, 'message' => 'Assignment submitted successfully!'];
        } else {
            $errno = $stmt->errno;
            $err = $stmt->error ?: $this->conn->error;
            $stmt->close();
            if ($storedFile && is_file($storedFile) && !@unlink($storedFile)) error_log('Failed to remove duplicate homework upload: ' . $storedFile);
            if ($errno === 1062) {
                return ['success' => false, 'message' => 'This assignment has already been submitted and cannot be resubmitted.'];
            }
            error_log('Homework submission insert failed: ' . $err);
            return ['success' => false, 'message' => 'The assignment could not be submitted. Please try again.'];
        }
    }

    /**
     * Export homework submissions as downloadable CSV with formula injection protection
     */
    public function exportSubmissionsCsv(array $submissions, array $hw): void {
        $cleanTitle = preg_replace('/[^a-zA-Z0-9]/', '_', $hw['title'] ?? 'Assignment');
        $filename = "Homework_Submissions_" . $cleanTitle . "_" . date('Y-m-d') . ".csv";

        $hwId = (int)($hw['id'] ?? 0);
        $this->audit()->record([
            'institution_id' => $this->institution_id,
            'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
            'action_code' => 'HOMEWORK_SUBMISSIONS_EXPORTED',
            'module' => 'homework',
            'target_type' => 'homework',
            'target_id' => (string)$hwId,
            'target_label' => (string)($hw['title'] ?? ('Assignment #' . $hwId)),
            'outcome' => 'success',
            'severity' => 'info',
            'retention_class' => 'operational',
            'summary' => "Exported CSV of submissions for assignment #{$hwId} (" . count($submissions) . " records)",
            'details' => "Exported assignment submission records to CSV format.",
            'metadata' => [
                'homework_id' => $hwId,
                'record_count' => count($submissions),
            ],
        ]);
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Student Name', 'Roll No', 'Section', 'Status', 'Submitted At', 'Grade', 'Feedback']);
        
        foreach ($submissions as $s) {
            $status = !empty($s['submission_id']) ? ucfirst($s['status'] ?? 'submitted') : 'Waiting';
            $fields = [
                'name' => $s['name'],
                'roll' => $s['roll_no'],
                'section' => $s['student_section'] ?? '',
                'status' => $status,
                'grade' => ($s['grade'] !== null && $s['grade'] !== '') ? $s['grade'] . '/' . (float)$hw['total_marks'] : '-',
                'feedback' => $s['feedback'] ?: '-'
            ];
            foreach ($fields as $k => $v) {
                if (preg_match('/^[=\+\-@]/', (string)$v)) {
                    $fields[$k] = "'" . $v;
                }
            }
            
            fputcsv($output, [
                $fields['name'],
                $fields['roll'],
                $fields['section'],
                $fields['status'],
                !empty($s['submitted_at']) ? date('Y-m-d h:i A', strtotime($s['submitted_at'])) : '-',
                $fields['grade'],
                $fields['feedback']
            ]);
        }
        fclose($output);
        exit;
    }

    /**
     * Format submission records into payload structure for client jsPDF table generation
     */
    public function formatSubmissionsPdfData(array $submissions, array $hw): array {
        $pdfData = [];
        foreach ($submissions as $s) {
            $pdfData[] = [
                'name' => $s['name'] . ' (Roll: ' . $s['roll_no'] . ')',
                'status' => !empty($s['submission_id']) ? ucfirst($s['status'] ?? 'submitted') : 'Waiting',
                'at' => !empty($s['submitted_at']) ? date('d M, h:i A', strtotime($s['submitted_at'])) : '-',
                'grade' => ($s['grade'] !== null && $s['grade'] !== '') ? $s['grade'] . ' / ' . (float)$hw['total_marks'] : '-'
            ];
        }
        return $pdfData;
    }

    /**
     * Handle single or bulk grading AJAX actions with rate limiting and input validation
     */
    public function handleGradingAction(string $action, array $post, int $hw_id, string $ip): array {

        require_once(__DIR__ . '/database_rate_limiter.php');
        $rateLimiter = new DatabaseRateLimiter($this->conn);
        $ip_hash = md5($ip);
        $rateKey = ($action === 'update_homework_submission') ? 'grade_homework' : 'bulk_grade_homework';
        $rateMax = ($action === 'update_homework_submission') ? 30 : 15;
        $limit_check = $rateLimiter->check($ip_hash, $rateKey, $rateMax, 60);
        if (!$limit_check['allowed']) {
            return ['error' => 'Too many requests. Wait ' . $limit_check['reset_in'] . 's'];
        }

        $status = $post['status'] ?? 'submitted';
        $grade = isset($post['grade']) && $post['grade'] !== '' ? $post['grade'] : null;
        $feedback = trim($post['feedback'] ?? '');

        if ($grade !== null && !is_numeric($grade)) {
            return ['error' => 'Invalid grade value'];
        }
        if (strlen($feedback) > 2000) {
            return ['error' => ($action === 'update_homework_submission') ? 'Feedback too long (max 2000 chars)' : 'Feedback too long'];
        }

        if ($action === 'update_homework_submission') {
            $sub_id = intval($post['submission_id'] ?? 0);
            return $this->updateSubmissionGrade($sub_id, $hw_id, $status, $grade, $feedback);
        } else {
            $student_ids = $post['student_ids'] ?? [];
            return $this->bulkUpdateSubmissions($hw_id, $student_ids, $status, $grade, $feedback);
        }
    }

    /**
     * Retrieve student demographic context, assignments, and summary statistics
     */
    public function getStudentPortalAssignmentsData(int $student_id, int $institution_id): array {
        $stmt = $this->conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ? AND institution_id = ?");
        $student = [];
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();
        }

        $class_name = $student['class_name'] ?? '';
        $section    = $student['section'] ?? '';
        $sess_id    = (int)($student['session_id'] ?? 0);
        $dept_id    = (int)($student['department_id'] ?? 0);
        $tech_id    = (int)($student['technology_id'] ?? 0);

        $assignments = $this->getStudentAssignments($student_id, $institution_id, $class_name, $section, $sess_id, $dept_id, $tech_id);

        $stats = [
            'total'     => count($assignments),
            'submitted' => 0,
            'approved'  => 0,
            'rejected'  => 0
        ];

        foreach ($assignments as $hw) {
            $st = $hw['sub_status'] ?? '';
            if ($st === 'submitted') $stats['submitted']++;
            elseif ($st === 'approved') $stats['approved']++;
            elseif ($st === 'rejected') $stats['rejected']++;
        }

        return [
            'class_name'  => $class_name,
            'section'     => $section,
            'assignments' => $assignments,
            'stats'       => $stats
        ];
    }

    /**
     * Authenticate, authorize, and securely stream homework assignment or submission file
     */
    public static function serveHomeworkFile(mysqli $conn, int $institutionId, string $kind, int $id, string $role, int $userId, int $studentId, bool $download = false): void {
        if (!in_array($kind, ['assignment', 'submission'], true) || $id <= 0) {
            http_response_code(400);
            exit('Invalid file request');
        }

        $filePath = '';

        if ($kind === 'assignment') {
            if ($role === 'student') {
                $stmt = $conn->prepare("
                    SELECT h.file_path, h.created_by, h.technology_id
                    FROM homework h
                    JOIN students s ON s.id = ? AND s.institution_id = h.institution_id
                    WHERE h.id = ?
                      AND h.institution_id = ?
                      AND h.class_name = s.class_name
                      AND (h.section = s.section OR h.section = '0' OR h.section = '' OR h.section IS NULL)
                      AND h.session_id = s.session_id
                      AND (h.department_id = s.department_id OR h.department_id IS NULL OR h.department_id = 0)
                      AND (h.technology_id = s.technology_id OR h.technology_id IS NULL OR h.technology_id = 0)
                ");
                if (!$stmt) {
                    http_response_code(500);
                    exit('Database error');
                }
                $stmt->bind_param('iii', $studentId, $id, $institutionId);
            } else {
                if (!checkPermission('homework')) {
                    http_response_code(403);
                    exit('Access denied');
                }
                $stmt = $conn->prepare("SELECT file_path, created_by, technology_id FROM homework WHERE id = ? AND institution_id = ?");
                if (!$stmt) {
                    http_response_code(500);
                    exit('Database error');
                }
                $stmt->bind_param('ii', $id, $institutionId);
            }
        } else {
            if ($role === 'student') {
                $stmt = $conn->prepare("
                    SELECT hs.file_path, h.created_by, h.technology_id
                    FROM homework_submissions hs
                    JOIN homework h ON h.id = hs.homework_id
                    WHERE hs.id = ? AND hs.student_id = ? AND h.institution_id = ?
                ");
                if (!$stmt) {
                    http_response_code(500);
                    exit('Database error');
                }
                $stmt->bind_param('iii', $id, $studentId, $institutionId);
            } else {
                if (!checkPermission('homework')) {
                    http_response_code(403);
                    exit('Access denied');
                }
                $stmt = $conn->prepare("
                    SELECT hs.file_path, h.created_by, h.technology_id
                    FROM homework_submissions hs
                    JOIN homework h ON h.id = hs.homework_id
                    WHERE hs.id = ? AND h.institution_id = ?
                ");
                if (!$stmt) {
                    http_response_code(500);
                    exit('Database error');
                }
                $stmt->bind_param('ii', $id, $institutionId);
            }
        }

        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $filePath = $row['file_path'] ?? '';
        if (!$filePath) {
            http_response_code(404);
            exit('File not found');
        }

        if ($role !== 'student') {
            $isRestrictedRole = !hasInstitutionWideAcademicScopeForRole($role);
            $createdBy = (int)($row['created_by'] ?? 0);
            $fileTechId = (int)($row['technology_id'] ?? 0);
            if ($isRestrictedRole) {
                require_once __DIR__ . '/DepartmentService.php';
                if ($userId <= 0 || $createdBy !== $userId || $fileTechId <= 0
                    || !in_array($fileTechId, DepartmentService::getUserTechnologyIds($conn, $userId), true)) {
                    http_response_code(403);
                    exit('Access denied');
                }
            }
        }

        $baseDir = realpath(__DIR__ . '/../uploads/' . ($kind === 'assignment' ? 'homework' : 'submissions'));
        $target = realpath(__DIR__ . '/../' . ltrim($filePath, '/\\'));
        if (!$baseDir || !$target || strpos($target, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($target)) {
            http_response_code(404);
            exit('File not found');
        }

        $mime = 'application/octet-stream';
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $target);
            finfo_close($finfo);
            if ($detected) $mime = $detected;
        }

        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        // Office documents are ZIP containers and can be reported as archives by libmagic.
        $office = [
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ];
        if (isset($office[$ext]) && in_array($mime, ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'], true)) {
            $mime = $office[$ext];
        }
        $inlineTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
        $disposition = !$download && in_array($mime, $inlineTypes, true) ? 'inline' : 'attachment';
        $safeName = $kind . '-' . $id . '.' . (preg_match('/^[a-z0-9]{1,10}$/D', $ext) ? $ext : 'bin');

        session_write_close();
        // HTML nonce injection and buffered notices must not alter the file bytes.
        while (ob_get_level() > 0 && ob_end_clean()) {}
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($target));
        header('Cache-Control: private, no-store, no-transform');
        readfile($target);
        exit;
    }
}



