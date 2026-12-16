<?php
/**
 * OnlineClassService - Academic LMS & Live Session Scheduling Service Layer
 * 
 * ScholarAIMS Enterprise Architecture
 */

require_once __DIR__ . '/StudentNotificationService.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/AuditEventService.php';

class OnlineClassService {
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

    /**
     * Get distinct classes
     */
    public function getClasses(): array {
        $configured = (new AcademicClassService($this->conn, $this->institution_id))->getActiveClasses();
        if ($configured) {
            return array_column($configured, 'class_name');
        }

        $classes = [];
        $sql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active'";
        $params = [$this->institution_id];
        $types = "i";

        if ($this->session_id != -1 && $this->session_id > 0) {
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
     * Get all class-section combinations
     */
    public function getClassSections(): array {
        $class_sections = [];
        $active_sid = $this->session_id > 0 ? $this->session_id : -1;
        $cs_sql = "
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
        $cs_stmt = $this->conn->prepare($cs_sql);
        if ($cs_stmt) {
            $cs_stmt->bind_param("iiiiii", $this->institution_id, $active_sid, $active_sid, $this->institution_id, $active_sid, $active_sid);
            $cs_stmt->execute();
            $cs_res = $cs_stmt->get_result();
            while ($r = $cs_res->fetch_assoc()) {
                $class_sections[] = $r;
            }
            $cs_stmt->close();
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
        return array_values($departments);
    }

    /**
     * Get subjects for client-side dropdown cascade
     */
    public function getSubjects(): array {
        $subjects = [];
        $stmt = $this->conn->prepare("SELECT id, subject_name, class_name, section, technology_id FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 ORDER BY subject_name");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        return $subjects;
    }

    /**
     * Fetch paginated list of scheduled online classes
     */
    public function getOnlineClassesList(int $page = 1, int $limit = 20, string $class_filter = '', string $status_filter = '', ?int $f_tech = null, ?int $f_dept = null, array $user_tech_ids = [], bool $is_restricted = false, string $section_filter = ''): array {
        $offset = ($page - 1) * $limit;
        $use_multi_tech = ($is_restricted && !empty($user_tech_ids) && (empty($f_tech) || !in_array($f_tech, $user_tech_ids)));

        // Count Query
        $count_query = "SELECT COUNT(*) as total FROM online_classes oc WHERE oc.institution_id = ?";
        $count_params = [$this->institution_id];
        $count_types = 'i';

        if ($this->session_id > 0) {
            $count_query .= " AND oc.session_id = ?";
            $count_params[] = $this->session_id;
            $count_types .= 'i';
        }

        if (!empty($class_filter) && $class_filter !== 'All') {
            $count_query .= " AND oc.class_name = ?";
            $count_params[] = $class_filter;
            $count_types .= 's';
        }

        if ($section_filter !== '') {
            $count_query .= " AND oc.section = ?";
            $count_params[] = $section_filter;
            $count_types .= 's';
        }

        if (!empty($status_filter)) {
            $count_query .= " AND oc.status = ?";
            $count_params[] = $status_filter;
            $count_types .= 's';
        }

        if ($f_tech) {
            $count_query .= " AND oc.technology_id = ?";
            $count_params[] = $f_tech;
            $count_types .= 'i';
        } elseif ($use_multi_tech) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $count_query .= " AND oc.technology_id IN ($tech_ph)";
            foreach ($user_tech_ids as $tid) {
                $count_params[] = $tid;
                $count_types .= 'i';
            }
        } elseif ($f_dept) {
            $count_query .= " AND oc.department_id = ?";
            $count_params[] = $f_dept;
            $count_types .= 'i';
        }

        $c_stmt = $this->conn->prepare($count_query);
        $c_stmt->bind_param($count_types, ...$count_params);
        $c_stmt->execute();
        $total_records = (int)($c_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $total_pages = ceil($total_records / $limit);
        $c_stmt->close();

        // Data Query
        $query = "SELECT oc.*, s.subject_name, d.name as dept_name, t.name as tech_name, u.name as creator_name
                  FROM online_classes oc
                  LEFT JOIN subjects s ON oc.subject_id = s.id AND s.institution_id = oc.institution_id
                  LEFT JOIN departments d ON oc.department_id = d.id AND d.institution_id = oc.institution_id
                  LEFT JOIN technologies t ON oc.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = oc.institution_id)
                  LEFT JOIN users u ON oc.created_by = u.id AND u.institution_id = oc.institution_id
                  WHERE oc.institution_id = ?";
        $params = [$this->institution_id];
        $types = 'i';

        if ($this->session_id > 0) {
            $query .= " AND oc.session_id = ?";
            $params[] = $this->session_id;
            $types .= 'i';
        }

        if (!empty($class_filter) && $class_filter !== 'All') {
            $query .= " AND oc.class_name = ?";
            $params[] = $class_filter;
            $types .= 's';
        }

        if ($section_filter !== '') {
            $query .= " AND oc.section = ?";
            $params[] = $section_filter;
            $types .= 's';
        }

        if (!empty($status_filter)) {
            $query .= " AND oc.status = ?";
            $params[] = $status_filter;
            $types .= 's';
        }

        if ($f_tech) {
            $query .= " AND oc.technology_id = ?";
            $params[] = $f_tech;
            $types .= 'i';
        } elseif ($use_multi_tech) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $query .= " AND oc.technology_id IN ($tech_ph)";
            foreach ($user_tech_ids as $tid) {
                $params[] = $tid;
                $types .= 'i';
            }
        } elseif ($f_dept) {
            $query .= " AND oc.department_id = ?";
            $params[] = $f_dept;
            $types .= 'i';
        }

        $query .= " ORDER BY oc.class_date DESC, oc.start_time DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'ii';

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'items' => $items,
            'total_records' => $total_records,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'limit' => $limit,
            'offset' => $offset
        ];
    }

    /**
     * Schedule a new live online class
     */
    public function getAudiencePreview(array $data, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $audience = $this->resolveAudience($data, $allowedTechnologyIds, $isRestricted);
        if (!$audience['success']) {
            return $audience;
        }

        return [
            'success' => true,
            'count' => $this->countAudience($audience),
            'message' => 'Audience is valid.'
        ];
    }

    public function scheduleOnlineClass(array $data, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $title = trim($data['title'] ?? '');
        $subject_id = intval($data['subject_id'] ?? 0);
        $platform = trim($data['platform'] ?? 'other');
        $meeting_url = trim($data['meeting_url'] ?? '');
        $meeting_id = trim($data['meeting_id'] ?? '');
        $meeting_password = trim($data['meeting_password'] ?? '');
        $class_date = trim($data['class_date'] ?? '');
        $start_time = trim($data['start_time'] ?? '');
        $duration = intval($data['duration_minutes'] ?? 60);
        $description = trim($data['description'] ?? '');

        if (empty($title) || empty($meeting_url) || empty($class_date) || empty($start_time)) {
            return ['success' => false, 'message' => 'Please fill in all required fields.'];
        }
        if (mb_strlen($title) > 255) {
            return ['success' => false, 'message' => 'Class title must be 255 characters or fewer.'];
        }
        if (!in_array($platform, ['zoom', 'gmeet', 'teams', 'other'], true)) {
            return ['success' => false, 'message' => 'Please select a valid meeting platform.'];
        }
        $urlParts = parse_url($meeting_url);
        if (!filter_var($meeting_url, FILTER_VALIDATE_URL) || !in_array(strtolower($urlParts['scheme'] ?? ''), ['http', 'https'], true)) {
            return ['success' => false, 'message' => 'Please enter a valid HTTP or HTTPS meeting URL.'];
        }
        if ($duration < 5 || $duration > 480) {
            return ['success' => false, 'message' => 'Duration must be between 5 and 480 minutes.'];
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $class_date . ' ' . $start_time);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (!$start || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {
            return ['success' => false, 'message' => 'Please enter a valid class date and time.'];
        }
        if ($start <= new DateTimeImmutable('now')) {
            return ['success' => false, 'message' => 'Online classes must be scheduled for a future time.'];
        }

        $audience = $this->resolveAudience($data, $allowedTechnologyIds, $isRestricted);
        if (!$audience['success']) {
            return $audience;
        }
        $class_name = $audience['class_name'];
        $section = $audience['section'];
        $dept_id = $audience['department_id'];
        $tech_id = $audience['technology_id'];

        if ($this->countAudience($audience) === 0) {
            return ['success' => false, 'message' => 'No active students match the selected audience.'];
        }

        if ($subject_id > 0) {
            $stmt = $this->conn->prepare("SELECT class_name, section, technology_id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0 LIMIT 1");
            $stmt->bind_param('ii', $subject_id, $this->institution_id);
            $stmt->execute();
            $subject = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$subject
                || ($class_name !== 'All' && strcasecmp($subject['class_name'], $class_name) !== 0)
                || ($tech_id && (int)$subject['technology_id'] !== 0 && (int)$subject['technology_id'] !== $tech_id)
                || ($section && !empty($subject['section']) && strcasecmp($subject['section'], $section) !== 0)) {
                return ['success' => false, 'message' => 'The selected subject does not belong to this audience.'];
            }
        }

        $end = $start->modify('+' . $duration . ' minutes');
        $conflict = $this->findScheduleConflict($start, $end, $audience);
        if ($conflict !== null) {
            return ['success' => false, 'message' => $conflict];
        }

        $sess_id = $this->session_id > 0 ? $this->session_id : null;
        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("INSERT INTO online_classes (institution_id, created_by, class_name, section, department_id, technology_id, subject_id, title, description, platform, meeting_url, meeting_id, meeting_password, class_date, start_time, duration_minutes, session_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database prepare error: ' . $this->conn->error];
        }

        $stmt->bind_param("iissiiissssssssii", $this->institution_id, $this->user_id, $class_name, $section, $dept_id, $tech_id, $subject_id, $title, $description, $platform, $meeting_url, $meeting_id, $meeting_password, $class_date, $start_time, $duration, $sess_id);
        
        if ($stmt->execute()) {
            $class_id = $stmt->insert_id;
            $stmt->close();
            try {
                (new StudentNotificationService($this->conn, $this->institution_id))->notifyAudience(
                    'online_class', $class_id, $title, date('M j, Y g:i A', $start->getTimestamp()), 'online_classes',
                    $audience, (int)$sess_id
                );
                $auditRecorded = (new AuditEventService($this->conn))->record([
                    'institution_id' => $this->institution_id,
                    'actor_user_id' => $this->user_id,
                    'action_code' => 'ONLINE_CLASS_CREATED',
                    'module' => 'learning',
                    'target_type' => 'online_class',
                    'target_id' => (string)$class_id,
                    'target_label' => $title,
                    'severity' => 'notice',
                    'summary' => 'Online class scheduled.',
                    'metadata' => [
                        'session_id' => $sess_id,
                        'class_name' => $class_name,
                        'section' => $section,
                        'technology_id' => $tech_id,
                        'subject_id' => $subject_id,
                        'class_date' => $class_date,
                        'start_time' => $start_time,
                        'duration_minutes' => $duration,
                    ],
                ]);
                if (!$auditRecorded) throw new RuntimeException('Online class could not be scheduled because audit evidence was unavailable.');
                $this->conn->commit();
            } catch (Throwable $e) {
                $this->conn->rollback();
                return ['success' => false, 'message' => $e->getMessage()];
            }
            return ['success' => true, 'id' => $class_id, 'message' => 'Online class scheduled successfully!'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database error: ' . $err];
        }
    }

    private function resolveAudience(array $data, array $allowedTechnologyIds, bool $isRestricted): array {
        $className = trim($data['class_name'] ?? 'All') ?: 'All';
        $section = trim($data['section'] ?? '') ?: null;
        $parts = explode('_', trim($data['dept_tech'] ?? ''), 2);
        $departmentId = !empty($parts[0]) ? (int)$parts[0] : null;
        $technologyId = !empty($parts[1]) ? (int)$parts[1] : null;

        if ($className !== 'All') {
            $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($className);
            if (!$classResolution['valid']) {
                return ['success' => false, 'message' => $classResolution['message']];
            }
            $className = $classResolution['class_name'];

            $sql = "SELECT 1 FROM students WHERE institution_id = ? AND status = 'active' AND class_name = ?";
            $params = [$this->institution_id, $className];
            $types = 'is';
            if ($this->session_id > 0) {
                $sql .= ' AND session_id = ?';
                $params[] = $this->session_id;
                $types .= 'i';
            }
            $sql .= ' LIMIT 1';
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $validClass = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$validClass) {
                return ['success' => false, 'message' => 'Please select a valid target class.'];
            }
        }

        if ($departmentId) {
            $stmt = $this->conn->prepare('SELECT 1 FROM departments WHERE archived_at IS NULL AND id = ? AND institution_id = ? LIMIT 1');
            $stmt->bind_param('ii', $departmentId, $this->institution_id);
            $stmt->execute();
            $validDepartment = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$validDepartment) {
                return ['success' => false, 'message' => 'Please select a valid department.'];
            }
        }

        if ($technologyId) {
            $stmt = $this->conn->prepare('SELECT 1 FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? AND (? IS NULL OR d.id = ?) LIMIT 1');
            $stmt->bind_param('iiii', $technologyId, $this->institution_id, $departmentId, $departmentId);
            $stmt->execute();
            $validTechnology = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$validTechnology) {
                return ['success' => false, 'message' => 'Please select a valid program.'];
            }
        }

        $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
        if ($isRestricted && (!$technologyId || !in_array($technologyId, $allowedTechnologyIds, true))) {
            return ['success' => false, 'message' => 'You can only schedule classes for an assigned program.'];
        }

        if ($section) {
            $check = [
                'class_name' => $className,
                'section' => $section,
                'department_id' => $departmentId,
                'technology_id' => $technologyId
            ];
            if ($this->countAudience($check) === 0) {
                return ['success' => false, 'message' => 'The selected section has no active students in this audience.'];
            }
        }

        return [
            'success' => true,
            'class_name' => $className,
            'section' => $section,
            'department_id' => $departmentId,
            'technology_id' => $technologyId
        ];
    }

    private function countAudience(array $audience): int {
        $sql = "SELECT COUNT(*) AS total FROM students WHERE institution_id = ? AND status = 'active'";
        $params = [$this->institution_id];
        $types = 'i';
        if ($this->session_id > 0) {
            $sql .= ' AND session_id = ?';
            $params[] = $this->session_id;
            $types .= 'i';
        }
        if (($audience['class_name'] ?? 'All') !== 'All') {
            $sql .= ' AND class_name = ?';
            $params[] = $audience['class_name'];
            $types .= 's';
        }
        foreach (['section' => 's', 'department_id' => 'i', 'technology_id' => 'i'] as $field => $type) {
            if (!empty($audience[$field])) {
                $sql .= " AND {$field} = ?";
                $params[] = $audience[$field];
                $types .= $type;
            }
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function findScheduleConflict(DateTimeImmutable $start, DateTimeImmutable $end, array $audience): ?string {
        $sql = "SELECT created_by, class_name, section, department_id, technology_id
                FROM online_classes
                WHERE institution_id = ? AND status IN ('scheduled', 'ongoing')
                  AND TIMESTAMP(class_date, start_time) < ?
                  AND DATE_ADD(TIMESTAMP(class_date, start_time), INTERVAL duration_minutes MINUTE) > ?";
        $params = [$this->institution_id, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')];
        $types = 'iss';
        if ($this->session_id > 0) {
            $sql .= ' AND (session_id = ? OR session_id IS NULL OR session_id = 0)';
            $params[] = $this->session_id;
            $types .= 'i';
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as $row) {
            if ((int)$row['created_by'] === $this->user_id) {
                return 'You already have another online class during this time.';
            }
            $sameAudience = ($row['class_name'] === 'All' || $audience['class_name'] === 'All' || strcasecmp($row['class_name'], $audience['class_name']) === 0)
                && (empty($row['section']) || empty($audience['section']) || strcasecmp($row['section'], $audience['section']) === 0)
                && (empty($row['department_id']) || empty($audience['department_id']) || (int)$row['department_id'] === (int)$audience['department_id'])
                && (empty($row['technology_id']) || empty($audience['technology_id']) || (int)$row['technology_id'] === (int)$audience['technology_id']);
            if ($sameAudience) {
                return 'The selected students already have another online class during this time.';
            }
        }
        return null;
    }

    /**
     * Delete an online class
     */
    public function deleteOnlineClass(int $id): array {
        if (!$id) return ['success' => false, 'message' => 'Invalid class ID.'];

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("DELETE FROM online_classes WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database prepare error: ' . $this->conn->error];
        }

        $stmt->bind_param("ii", $id, $this->institution_id);
        if ($stmt->execute()) {
            $deleted = $stmt->affected_rows;
            $stmt->close();
            if ($deleted > 0) {
                (new StudentNotificationService($this->conn, $this->institution_id))->deleteBySource('online_class', $id);
                $auditRecorded = (new AuditEventService($this->conn))->record([
                    'institution_id' => $this->institution_id,
                    'actor_user_id' => $this->user_id,
                    'action_code' => 'ONLINE_CLASS_DELETED',
                    'module' => 'learning',
                    'target_type' => 'online_class',
                    'target_id' => (string)$id,
                    'severity' => 'warning',
                    'summary' => 'Online class deleted.',
                ]);
                if (!$auditRecorded) {
                    $this->conn->rollback();
                    return ['success' => false, 'message' => 'Class could not be deleted because audit evidence was unavailable.'];
                }
                $this->conn->commit();
            } else {
                $this->conn->rollback();
            }
            return $deleted > 0
                ? ['success' => true, 'message' => 'Class deleted successfully.']
                : ['success' => false, 'message' => 'Class not found.'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database error: ' . $err];
        }
    }

    /**
     * Fetch all online classes and computed real-time statuses for a student
     */
    public function getStudentOnlineClasses(int $student_id, string $class_name, string $section = '', int $session_id = 0, int $dept_id = 0, int $tech_id = 0): array {
        $inst_id = $this->institution_id;
        $sql = "SELECT oc.*, s.subject_name, u.name as teacher_name
                FROM online_classes oc
                LEFT JOIN subjects s ON oc.subject_id = s.id AND s.institution_id = oc.institution_id
                LEFT JOIN users u ON oc.created_by = u.id AND u.institution_id = oc.institution_id
                WHERE oc.institution_id = ?
                AND (oc.class_name = ? OR oc.class_name = 'All')
                AND (oc.section = ? OR oc.section IS NULL OR oc.section = '')
                AND (oc.department_id = ? OR oc.department_id IS NULL OR oc.department_id = 0)
                AND (oc.technology_id = ? OR oc.technology_id IS NULL OR oc.technology_id = 0)
                AND (oc.session_id = ? OR oc.session_id IS NULL OR oc.session_id = 0)
                ORDER BY oc.class_date ASC, oc.start_time ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return ['classes' => [], 'stats' => ['total' => 0, 'live' => 0, 'upcoming' => 0, 'completed' => 0]];

        $stmt->bind_param("issiii", $inst_id, $class_name, $section, $dept_id, $tech_id, $session_id);
        $stmt->execute();
        $classes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stats = [
            'total'     => count($classes),
            'live'      => 0,
            'upcoming'  => 0,
            'completed' => 0
        ];

        $now = time();
        foreach ($classes as &$oc) {
            $start_ts = strtotime($oc['class_date'] . ' ' . $oc['start_time']);
            $end_ts = $start_ts + (((int)$oc['duration_minutes']) * 60);
            
            $is_live = ($now >= ($start_ts - 600) && $now <= $end_ts);
            $is_past = ($now > $end_ts);
            $is_upcoming = ($now < ($start_ts - 600));

            $oc['start_ts'] = $start_ts;
            $oc['end_ts'] = $end_ts;
            $oc['is_live'] = $is_live;
            $oc['is_past'] = $is_past;
            $oc['is_upcoming'] = $is_upcoming;

            if ($is_live) {
                $stats['live']++;
                $oc['status_class'] = 'status-live';
                $oc['status_label'] = 'Live Now';
            } elseif ($is_upcoming) {
                $stats['upcoming']++;
                $oc['status_class'] = 'status-upcoming';
                $oc['status_label'] = 'Upcoming';
            } else {
                $stats['completed']++;
                $oc['status_class'] = 'status-ended';
                $oc['status_label'] = 'Ended';
            }
        }
        unset($oc);

        return [
            'classes' => $classes,
            'stats'   => $stats
        ];
    }

    /**
     * Retrieve assigned technology IDs for a given user
     */
    public function getUserAssignedTechnologyIds(int $userId): array {
        if ($userId <= 0) return [];
        $tech_ids = [];
        $stmt = $this->conn->prepare("SELECT ut.technology_id
                                      FROM user_technologies ut
                                      JOIN technologies t ON t.id = ut.technology_id
                                      JOIN departments d ON d.id = t.dept_id
                                      WHERE ut.user_id = ? AND d.institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $userId, $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $tech_ids[] = (int)$row['technology_id'];
            }
            $stmt->close();
        }
        return $tech_ids;
    }

    /**
     * Retrieve online classes for a student portal session
     */
    public function getStudentPortalClasses(int $student_id): array {
        if ($student_id <= 0) {
            return ['class_name' => '', 'classes' => [], 'stats' => ['live' => 0, 'upcoming' => 0, 'completed' => 0]];
        }

        $stmt = $this->conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return ['class_name' => '', 'classes' => [], 'stats' => ['live' => 0, 'upcoming' => 0, 'completed' => 0]];
        }
        $stmt->bind_param("ii", $student_id, $this->institution_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $class_name = $student['class_name'] ?? '';
        $section    = $student['section'] ?? '';
        $sess_id    = (int)($student['session_id'] ?? 0);
        $dept_id    = (int)($student['department_id'] ?? 0);
        $tech_id    = (int)($student['technology_id'] ?? 0);

        $classData = $this->getStudentOnlineClasses($student_id, $class_name, $section, $sess_id, $dept_id, $tech_id);

        return [
            'class_name' => $class_name,
            'classes'    => $classData['classes'] ?? [],
            'stats'      => $classData['stats'] ?? ['live' => 0, 'upcoming' => 0, 'completed' => 0]
        ];
    }
}
