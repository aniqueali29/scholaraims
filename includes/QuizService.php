<?php
/**
 * QuizService.php
 * ScholarAIMS Service-Layer Architecture
 * 
 * Centralizes all Academic Quiz, MCQ Question Banking, Exam Room Attempt Tracking,
 * Anti-Cheat Disqualification, Auto-Grading, and Results Analytics.
 */

require_once __DIR__ . '/SecurityHelper.php';
require_once __DIR__ . '/app_context.php';
require_once __DIR__ . '/StudentNotificationService.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/GradingEngine.php';
require_once __DIR__ . '/AuditEventService.php';

class QuizService {
    private const MAX_TOTAL_MARKS = 999;
    private const MAX_QUESTION_TEXT_LENGTH = 65535;
    private mysqli $conn;
    private int $institution_id;
    private int $active_session_id;
    private int $user_id;
    private ?AuditEventWriterInterface $audit_writer;
    private string $last_error = '';

    public function __construct(mysqli $conn, int $institution_id, int $active_session_id = -1, int $user_id = 0, ?AuditEventWriterInterface $audit_writer = null) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->active_session_id = $active_session_id;
        $this->user_id = $user_id;
        $this->audit_writer = $audit_writer;
    }

    public function setUserId(int $userId): void {
        $this->user_id = $userId;
    }

    public function getLastError(): string {
        return $this->last_error;
    }

    private function audit(): AuditEventWriterInterface {
        return $this->audit_writer ?? new AuditEventService($this->conn);
    }

    /** Active grade events available to quiz creation in the current session. */
    public function getGradeAssessmentEvents(): array {
        if ($this->active_session_id <= 0) return [];
        $stmt = $this->conn->prepare("SELECT ae.id, ae.title, ae.subject_id, ae.max_marks,
                                            gc.name AS category_name, gs.name AS scheme_name
                                     FROM assessment_events ae
                                     JOIN grading_categories gc ON gc.id = ae.category_id
                                     JOIN grading_schemes gs ON gs.id = gc.scheme_id AND gs.institution_id = ae.institution_id
                                     WHERE ae.institution_id = ? AND ae.academic_session_id = ?
                                       AND ae.status = 'Active' AND gs.status = 'Active'
                                     ORDER BY gs.name, gc.name, ae.title");
        if (!$stmt) return [];
        $stmt->bind_param('ii', $this->institution_id, $this->active_session_id);
        $stmt->execute();
        $events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $events;
    }

    /** The active scheme's quiz bucket; individual quiz events are generated automatically. */
    public function getAutomaticQuizGradeCategory(string $className='',int $technology=0,?int $session=null): ?array {
        $scheme=GradingEngine::resolveAudienceScheme($this->conn,$this->institution_id,$session ?? $this->active_session_id,$className,$technology);
        if (!$scheme) return null;
        $stmt = $this->conn->prepare("SELECT gc.id, gc.name AS category_name, gs.name AS scheme_name
                                     FROM grading_categories gc
                                     JOIN grading_schemes gs ON gs.id = gc.scheme_id
                                     WHERE gs.institution_id = ? AND gs.status = 'Active'
                                       AND gs.id = ?
                                       AND LOWER(REPLACE(REPLACE(gc.name, ' ', ''), '-', '')) LIKE '%quiz%'
                                     ORDER BY gc.id
                                     LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param('ii', $this->institution_id, $scheme);
        $stmt->execute();
        $category = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $category;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. TEACHER / ADMIN QUIZ MANAGEMENT
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Get paginated quiz list with filters and role restrictions
     */
    public function getQuizzesList(array $filters = [], int $page = 1, int $limit = 10, array $user_tech_ids = [], bool $is_restricted = false): array {
        $offset = ($page - 1) * $limit;
        $where = ["q.institution_id = ?"];
        $params = [$this->institution_id];
        $types = "i";

        if ($this->active_session_id > 0) {
            $where[] = "(q.session_id = ? OR q.session_id IS NULL)";
            $params[] = $this->active_session_id;
            $types .= "i";
        }

        if ($is_restricted) {
            if (empty($user_tech_ids)) {
                $where[] = '1 = 0';
            } else {
                $placeholders = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $where[] = "(q.technology_id IN ($placeholders)
                    OR ((q.technology_id IS NULL OR q.technology_id = 0) AND (q.department_id IS NULL OR q.department_id = 0))
                    OR ((q.technology_id IS NULL OR q.technology_id = 0) AND EXISTS (
                        SELECT 1 FROM technologies scope_t
                        JOIN departments scope_d ON scope_d.id = scope_t.dept_id AND scope_d.institution_id = q.institution_id
                        WHERE scope_t.id IN ($placeholders) AND scope_t.dept_id = q.department_id
                    )))";
                $scopeTechnologyIds = array_map('intval', $user_tech_ids);
                $params = array_merge($params, $scopeTechnologyIds, $scopeTechnologyIds);
                $types .= str_repeat('i', count($user_tech_ids) * 2);
            }
        }

        if (!empty($filters['class_name'])) {
            $where[] = "q.class_name = ?";
            $params[] = $filters['class_name'];
            $types .= "s";
        }

        if (!empty($filters['section'])) {
            $where[] = "q.section = ?";
            $params[] = $filters['section'];
            $types .= "s";
        }

        if (!empty($filters['subject_id'])) {
            $where[] = "q.subject_id = ?";
            $params[] = intval($filters['subject_id']);
            $types .= "i";
        }

        if (!empty($filters['department_id'])) {
            $where[] = 'q.department_id = ?';
            $params[] = (int)$filters['department_id'];
            $types .= 'i';
        }

        if (!empty($filters['technology_id'])) {
            $where[] = 'q.technology_id = ?';
            $params[] = (int)$filters['technology_id'];
            $types .= 'i';
        }

        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $where[] = "(q.title LIKE ? OR q.description LIKE ? OR s.subject_name LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $types .= "sss";
        }

        $whereClause = implode(" AND ", $where);

        // Count Query
        $countSql = "SELECT COUNT(*) as total FROM quizzes q LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id WHERE $whereClause";
        $stmt = $this->conn->prepare($countSql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $total = intval($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();
        } else {
            $total = 0;
        }

        // Data Query
        $sql = "SELECT q.*, s.subject_name, d.name as department_name, t.name as technology_name,
                       (NOW() < q.start_time) AS quiz_upcoming,
                       (NOW() >= q.end_time) AS quiz_expired,
                       (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as question_count,
                       (SELECT COALESCE(SUM(marks), 0) FROM quiz_questions WHERE quiz_id = q.id) as question_marks,
                       (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = q.id) as attempt_count,
                       (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = q.id AND status = 'completed') as completed_count
                FROM quizzes q
                LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                LEFT JOIN departments d ON q.department_id = d.id AND d.institution_id = q.institution_id
                LEFT JOIN technologies t ON q.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = q.institution_id)
                WHERE $whereClause
                ORDER BY q.created_at DESC
                LIMIT ? OFFSET ?";
        
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";

        $quizzes = [];
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $r['structure_valid'] = (int)($r['question_count'] ?? 0) > 0
                    && (int)($r['question_marks'] ?? 0) === (int)($r['total_marks'] ?? 0);
                $technologyId = (int)($r['technology_id'] ?? 0);
                $r['can_manage'] = !$is_restricted
                    || ($technologyId > 0 && in_array($technologyId, array_map('intval', $user_tech_ids), true));
                if ((int)($r['quiz_upcoming'] ?? 0) === 1) {
                    $r['status_label'] = 'Upcoming';
                    $r['status_badge'] = 'info';
                } elseif ((int)($r['quiz_expired'] ?? 0) === 1) {
                    $r['status_label'] = 'Expired';
                    $r['status_badge'] = 'secondary';
                } else {
                    $r['status_label'] = 'Active';
                    $r['status_badge'] = 'success';
                }
                $quizzes[] = $r;
            }
            $stmt->close();
        }

        return [
            'quizzes' => $quizzes,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / max(1, $limit))
        ];
    }

    /**
     * Fetch complete quiz record by ID
     */
    public function getQuizById(int $quiz_id, array $userTechnologyIds = [], bool $isRestricted = false): ?array {
        if ($isRestricted && empty($userTechnologyIds)) return null;
        $scopeSql = '';
        $types = 'ii';
        $params = [$quiz_id, $this->institution_id];
        if ($isRestricted) {
            $placeholders = implode(',', array_fill(0, count($userTechnologyIds), '?'));
            $scopeSql = " AND (q.technology_id IN ($placeholders)
                OR ((q.technology_id IS NULL OR q.technology_id = 0) AND (q.department_id IS NULL OR q.department_id = 0))
                OR ((q.technology_id IS NULL OR q.technology_id = 0) AND EXISTS (
                    SELECT 1 FROM technologies scope_t
                    JOIN departments scope_d ON scope_d.id = scope_t.dept_id AND scope_d.institution_id = q.institution_id
                    WHERE scope_t.id IN ($placeholders) AND scope_t.dept_id = q.department_id
                )))";
            $types .= str_repeat('i', count($userTechnologyIds) * 2);
            $technologyScope = array_map('intval', $userTechnologyIds);
            $params = array_merge($params, $technologyScope, $technologyScope);
        }
        $stmt = $this->conn->prepare("SELECT q.*, s.subject_name, d.name as department_name, t.name as technology_name,
                                             (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
                                             (SELECT COALESCE(SUM(qq.marks), 0) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_marks,
                                             (NOW() < q.start_time) AS not_started,
                                             (NOW() >= q.end_time) AS quiz_expired
                                      FROM quizzes q
                                      LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                                      LEFT JOIN departments d ON q.department_id = d.id AND d.institution_id = q.institution_id
                                      LEFT JOIN technologies t ON q.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = q.institution_id)
                                      WHERE q.id = ? AND q.institution_id = ?{$scopeSql}");
        if (!$stmt) return null;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $quiz = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($quiz) {
            $quiz['structure_valid'] = (int)($quiz['question_count'] ?? 0) > 0
                && (int)($quiz['question_marks'] ?? 0) === (int)($quiz['total_marks'] ?? 0);
        }
        return $quiz ?: null;
    }

    /**
     * Fetch questions for a quiz (Admin/Teacher view with answer key)
     */
    public function getQuizQuestions(int $quiz_id): array {
        $stmt = $this->conn->prepare("SELECT qq.* FROM quiz_questions qq JOIN quizzes q ON q.id = qq.quiz_id WHERE qq.quiz_id = ? AND q.institution_id = ? ORDER BY qq.id ASC");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $quiz_id, $this->institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $questions = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $questions;
    }

    /**
     * Fetch questions for an active student exam attempt (strictly omits correct_option and explanation for defense-in-depth)
     */
    public function getStudentExamQuestions(int $quiz_id): array {
        $stmt = $this->conn->prepare("
            SELECT qq.id, qq.quiz_id, qq.question_text, qq.option_a, qq.option_b, qq.option_c, qq.option_d, qq.marks
            FROM quiz_questions qq
            JOIN quizzes q ON q.id = qq.quiz_id
            WHERE qq.quiz_id = ? AND q.institution_id = ?
            ORDER BY qq.id ASC
        ");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $quiz_id, $this->institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $questions = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $questions;
    }

    /**
     * Create or Update a Quiz with full ACID transaction for Questions synchronization
     */
    public function saveQuiz(array $quizData, array $questions, ?int $edit_id = null, array $allowedTechnologyIds = [], bool $isRestricted = false): int {
        $this->conn->begin_transaction();
        try {
            $class_name = trim($quizData['class_name'] ?? '');
            $section = trim($quizData['section'] ?? '');
            $dept_id = !empty($quizData['department_id']) ? intval($quizData['department_id']) : null;
            $tech_id = !empty($quizData['technology_id']) ? intval($quizData['technology_id']) : null;
            $subject_id = intval($quizData['subject_id'] ?? 0);
            $title = trim($quizData['title'] ?? '');
            $description = trim($quizData['description'] ?? '');
            $start_time = $quizData['start_time'];
            $end_time = $quizData['end_time'];
            $duration = intval($quizData['duration_minutes'] ?? 30);
            $passing_percentage = intval($quizData['passing_percentage'] ?? 50);
            $violation_limit = intval($quizData['violation_limit'] ?? 2);
            $assessment_event_id = 0;
            $requestedSessionId = isset($quizData['session_id']) ? (int)$quizData['session_id'] : null;
            $session_id = $this->active_session_id > 0
                ? $this->active_session_id
                : (($requestedSessionId ?? 0) > 0 ? $requestedSessionId : null);

            if ($violation_limit < 1 || $violation_limit > 10) {
                throw new InvalidArgumentException('Violation limit must be between 1 and 10.');
            }
            if ($class_name === '' || $title === '' || $subject_id <= 0 || $duration < 1 || $duration > 480 || $passing_percentage < 1 || $passing_percentage > 100 || strtotime($end_time) <= strtotime($start_time)) {
                throw new InvalidArgumentException('Complete the quiz details and ensure the end time is after the start time.');
            }
            if (mb_strlen($title) > 255) throw new InvalidArgumentException('Quiz title cannot exceed 255 characters.');
            if (mb_strlen($section) > 50) throw new InvalidArgumentException('Section cannot exceed 50 characters.');
            if (strlen($description) > 65535) throw new InvalidArgumentException('Quiz description is too long.');
            $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($class_name);
            if (!$classResolution['valid']) throw new InvalidArgumentException($classResolution['message']);
            $class_name = $classResolution['class_name'];
            $quizData['class_name'] = $class_name;
            if (!$edit_id) {
                $clockStmt = $this->conn->prepare('SELECT (? <= NOW()) AS start_not_future');
                if (!$clockStmt) throw new RuntimeException('Quiz schedule could not be validated.');
                $clockStmt->bind_param('s', $start_time);
                $clockStmt->execute();
                $startNotFuture = (int)($clockStmt->get_result()->fetch_assoc()['start_not_future'] ?? 1) === 1;
                $clockStmt->close();
                if ($startNotFuture) {
                    throw new InvalidArgumentException('Quiz start time must be in the future.');
                }
            }
            $audience = $this->getAudiencePreview($quizData, $allowedTechnologyIds, $isRestricted);
            if (!$audience['success']) throw new InvalidArgumentException($audience['message']);

            // A scoped subject must contain the entire quiz audience. A global
            // subject may be used for a narrower quiz, never the reverse.
            $subjectStmt = $this->conn->prepare("SELECT id FROM subjects WHERE id = ? AND institution_id = ? AND class_name = ? AND COALESCE(is_archived, 0) = 0
                                                 AND (technology_id IS NULL OR technology_id = 0 OR technology_id = ?)
                                                 AND (section IS NULL OR section = '' OR section = ?)");
            $subjectStmt->bind_param('iisis', $subject_id, $this->institution_id, $class_name, $tech_id, $section);
            $subjectStmt->execute();
            $subjectExists = (bool)$subjectStmt->get_result()->fetch_assoc();
            $subjectStmt->close();
            if (!$subjectExists) {
                throw new InvalidArgumentException('Selected subject does not belong to this class.');
            }

            if ($dept_id !== null) {
                $departmentStmt = $this->conn->prepare('SELECT id FROM departments WHERE archived_at IS NULL AND id = ? AND institution_id = ?');
                $departmentStmt->bind_param('ii', $dept_id, $this->institution_id);
                $departmentStmt->execute();
                $departmentExists = (bool)$departmentStmt->get_result()->fetch_assoc();
                $departmentStmt->close();
                if (!$departmentExists) throw new InvalidArgumentException('Invalid department selected.');
            }

            if ($tech_id !== null) {
                $technologyStmt = $this->conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?');
                $technologyStmt->bind_param('ii', $tech_id, $this->institution_id);
                $technologyStmt->execute();
                $technologyExists = (bool)$technologyStmt->get_result()->fetch_assoc();
                $technologyStmt->close();
                if (!$technologyExists) throw new InvalidArgumentException('Invalid technology selected.');
            }

            $ownedQuiz = null;
            if ($edit_id && $edit_id > 0) {
                $ownershipStmt = $this->conn->prepare('SELECT id, technology_id, assessment_event_id, (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = quizzes.id) AS attempt_count FROM quizzes WHERE id = ? AND institution_id = ? FOR UPDATE');
                $ownershipStmt->bind_param('ii', $edit_id, $this->institution_id);
                $ownershipStmt->execute();
                $ownedQuiz = $ownershipStmt->get_result()->fetch_assoc();
                $ownershipStmt->close();
                if (!$ownedQuiz) throw new InvalidArgumentException('Quiz not found.');
                if ($isRestricted && !in_array((int)$ownedQuiz['technology_id'], array_map('intval', $allowedTechnologyIds), true)) {
                    throw new InvalidArgumentException('You do not have access to edit this quiz.');
                }
                if ((int)$ownedQuiz['attempt_count'] > 0) {
                    throw new InvalidArgumentException('This quiz can no longer be edited because student attempts already exist.');
                }
                $assessment_event_id = (int)($ownedQuiz['assessment_event_id'] ?? 0);
            }

            // Compute total marks from questions
            $total_marks = 0;
            $validQuestionCount = 0;
            foreach ($questions as $q) {
                $questionText = trim($q['question_text'] ?? $q['text'] ?? '');
                if ($questionText === '') continue;
                if (strlen($questionText) > self::MAX_QUESTION_TEXT_LENGTH) {
                    throw new InvalidArgumentException('Each question must fit within 65,535 bytes.');
                }
                $options = $q['options'] ?? [];
                $optionValues = [
                    trim($q['option_a'] ?? $options['A'] ?? ''),
                    trim($q['option_b'] ?? $options['B'] ?? ''),
                    trim($q['option_c'] ?? $options['C'] ?? ''),
                    trim($q['option_d'] ?? $options['D'] ?? '')
                ];
                $correct = strtoupper(trim($q['correct_option'] ?? $q['correct'] ?? ''));
                $marks = intval($q['marks'] ?? 1);
                if (in_array('', $optionValues, true) || !in_array($correct, ['A', 'B', 'C', 'D'], true) || $marks < 1 || $marks > 50) {
                    throw new InvalidArgumentException('Complete every question, option, answer, and mark value.');
                }
                foreach ($optionValues as $optionValue) {
                    if (mb_strlen($optionValue) > 255) {
                        throw new InvalidArgumentException('Each answer option must be 255 characters or fewer.');
                    }
                }
                $total_marks += $marks;
                if ($total_marks > self::MAX_TOTAL_MARKS) {
                    throw new InvalidArgumentException('Quiz total marks cannot exceed ' . self::MAX_TOTAL_MARKS . '.');
                }
                $validQuestionCount++;
            }
            if ($validQuestionCount === 0) throw new InvalidArgumentException('Add at least one question before publishing.');

            $automaticGradeCategory = $session_id > 0 ? $this->getAutomaticQuizGradeCategory($class_name,(int)$tech_id,$session_id) : null;
            if ($session_id > 0 && $assessment_event_id <= 0 && !$automaticGradeCategory) {
                throw new InvalidArgumentException("Add a Quiz category to the active grading scheme before publishing quizzes.");
            }
            if ($assessment_event_id > 0) {
                $eventStmt = $this->conn->prepare("SELECT ae.id, ae.max_marks, ae.source_type
                    FROM assessment_events ae
                    JOIN grading_categories gc ON gc.id = ae.category_id
                    JOIN grading_schemes gs ON gs.id = gc.scheme_id AND gs.institution_id = ae.institution_id
                    WHERE ae.id = ? AND ae.institution_id = ? AND ae.academic_session_id = ?
                      AND ae.status = 'Active' AND gs.status = 'Active'
                      AND (ae.subject_id IS NULL OR ae.subject_id = ?)");
                if (!$eventStmt) throw new RuntimeException('Grade event validation could not be prepared.');
                $eventStmt->bind_param('iiii', $assessment_event_id, $this->institution_id, $session_id, $subject_id);
                $eventStmt->execute();
                $gradeEvent = $eventStmt->get_result()->fetch_assoc();
                $eventStmt->close();
                if (!$gradeEvent) {
                    throw new InvalidArgumentException('Selected grade event does not match this quiz session, subject, or audience.');
                }
                if (($gradeEvent['source_type'] ?? 'manual') !== 'quiz' && (float)$gradeEvent['max_marks'] !== (float)$total_marks) {
                    throw new InvalidArgumentException('Quiz marks must equal the selected grade event maximum of ' . rtrim(rtrim(number_format((float)$gradeEvent['max_marks'], 2, '.', ''), '0'), '.') . '.');
                }
            }
            if ($assessment_event_id <= 0) {
                $assessment_event_id = null;
            }

            if ($edit_id && $edit_id > 0) {
                // Update Quiz
                $stmt = $this->conn->prepare("UPDATE quizzes SET class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, assessment_event_id=?, title=?, description=?, start_time=?, end_time=?, duration_minutes=?, total_marks=?, passing_percentage=?, violation_limit=? WHERE id=? AND institution_id=?");
                if (!$stmt) throw new Exception("Prepare failed: " . $this->conn->error);
                $stmt->bind_param("siisiissssiiiiii", $class_name, $dept_id, $tech_id, $section, $subject_id, $assessment_event_id, $title, $description, $start_time, $end_time, $duration, $total_marks, $passing_percentage, $violation_limit, $edit_id, $this->institution_id);
                if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
                $stmt->close();
                $quiz_id = $edit_id;
            } else {
                // Create New Quiz with unique token
                $token = bin2hex(random_bytes(16));
                $stmt = $this->conn->prepare("INSERT INTO quizzes (token, institution_id, session_id, department_id, technology_id, section, class_name, subject_id, assessment_event_id, title, description, start_time, end_time, duration_minutes, total_marks, passing_percentage, violation_limit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmt) throw new Exception("Prepare failed: " . $this->conn->error);
                $stmt->bind_param("siiiissiissssiiii", $token, $this->institution_id, $session_id, $dept_id, $tech_id, $section, $class_name, $subject_id, $assessment_event_id, $title, $description, $start_time, $end_time, $duration, $total_marks, $passing_percentage, $violation_limit);
                if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
                $quiz_id = $this->conn->insert_id;
                $stmt->close();
            }

            if ($session_id > 0 && $automaticGradeCategory) {
                $categoryId = (int)$automaticGradeCategory['id'];
                $eventTitle = 'Quiz: ' . $title;
                $eventDate = date('Y-m-d', strtotime($start_time));
                if ($assessment_event_id > 0 && ($gradeEvent['source_type'] ?? 'manual') === 'quiz') {
                    $eventStmt = $this->conn->prepare("UPDATE assessment_events
                        SET category_id = ?, title = ?, academic_session_id = ?, subject_id = ?, max_marks = ?, date_conducted = ?, status = 'Active'
                        WHERE id = ? AND institution_id = ? AND source_type = 'quiz' AND source_id = ?");
                    $eventStmt->bind_param('isiiisiii', $categoryId, $eventTitle, $session_id, $subject_id, $total_marks, $eventDate, $assessment_event_id, $this->institution_id, $quiz_id);
                    if (!$eventStmt->execute()) throw new RuntimeException('Automatic quiz grading record could not be updated.');
                    $eventStmt->close();
                } elseif ($assessment_event_id <= 0) {
                    $eventStmt = $this->conn->prepare("INSERT INTO assessment_events
                        (institution_id, category_id, title, academic_session_id, subject_id, max_marks, date_conducted, status, created_by, source_type, source_id)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?, 'quiz', ?)");
                    $eventStmt->bind_param('iisiiisii', $this->institution_id, $categoryId, $eventTitle, $session_id, $subject_id, $total_marks, $eventDate, $this->user_id, $quiz_id);
                    if (!$eventStmt->execute()) throw new RuntimeException('Automatic quiz grading record could not be created.');
                    $assessment_event_id = (int)$eventStmt->insert_id;
                    $eventStmt->close();
                    $linkStmt = $this->conn->prepare('UPDATE quizzes SET assessment_event_id = ? WHERE id = ? AND institution_id = ?');
                    $linkStmt->bind_param('iii', $assessment_event_id, $quiz_id, $this->institution_id);
                    if (!$linkStmt->execute() || $linkStmt->affected_rows !== 1) throw new RuntimeException('Quiz grading record could not be linked.');
                    $linkStmt->close();
                }
            }

            // Sync Questions (Detect deletions, update existing, insert new)
            $existing_ids = [];
            if ($edit_id) {
                $e_stmt = $this->conn->prepare("SELECT id FROM quiz_questions WHERE quiz_id = ?");
                if (!$e_stmt) throw new RuntimeException('Existing quiz questions could not be prepared.');
                $e_stmt->bind_param("i", $quiz_id);
                if (!$e_stmt->execute()) throw new RuntimeException('Existing quiz questions could not be read.');
                $e_res = $e_stmt->get_result();
                while ($row = $e_res->fetch_assoc()) $existing_ids[] = intval($row['id']);
                $e_stmt->close();
            }

            $kept_ids = [];
            foreach ($questions as $q) {
                $q_text = trim($q['question_text'] ?? $q['text'] ?? '');
                if (empty($q_text)) continue;

                $opt_a = trim($q['option_a'] ?? $q['options']['A'] ?? '');
                $opt_b = trim($q['option_b'] ?? $q['options']['B'] ?? '');
                $opt_c = trim($q['option_c'] ?? $q['options']['C'] ?? '');
                $opt_d = trim($q['option_d'] ?? $q['options']['D'] ?? '');
                $correct = strtoupper(trim($q['correct_option'] ?? $q['correct'] ?? 'A'));
                $marks = intval($q['marks'] ?? 1);
                $q_id = intval($q['id'] ?? 0);

                if ($q_id > 0 && in_array($q_id, $existing_ids, true)) {
                    // Update
                    $kept_ids[] = $q_id;
                    $u_stmt = $this->conn->prepare("UPDATE quiz_questions SET question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=?, marks=? WHERE id=? AND quiz_id=?");
                    if (!$u_stmt) throw new RuntimeException('Quiz question update could not be prepared.');
                    $u_stmt->bind_param("ssssssiii", $q_text, $opt_a, $opt_b, $opt_c, $opt_d, $correct, $marks, $q_id, $quiz_id);
                    if (!$u_stmt->execute()) throw new RuntimeException('Quiz question update failed.');
                    $u_stmt->close();
                } else {
                    // Insert
                    $i_stmt = $this->conn->prepare("INSERT INTO quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    if (!$i_stmt) throw new RuntimeException('Quiz question insert could not be prepared.');
                    $i_stmt->bind_param("issssssi", $quiz_id, $q_text, $opt_a, $opt_b, $opt_c, $opt_d, $correct, $marks);
                    if (!$i_stmt->execute()) throw new RuntimeException('Quiz question insert failed.');
                    $kept_ids[] = $this->conn->insert_id;
                    $i_stmt->close();
                }
            }

            // Remove deleted questions
            if (!empty($existing_ids)) {
                $to_delete = array_diff($existing_ids, $kept_ids);
                if (!empty($to_delete)) {
                    $del_placeholders = implode(',', array_fill(0, count($to_delete), '?'));
                    $del_stmt = $this->conn->prepare("DELETE FROM quiz_questions WHERE id IN ($del_placeholders) AND quiz_id = ?");
                    if (!$del_stmt) throw new RuntimeException('Deleted quiz questions could not be prepared.');
                    $del_types = str_repeat('i', count($to_delete)) . 'i';
                    $del_params = array_merge(array_values($to_delete), [$quiz_id]);
                    $del_stmt->bind_param($del_types, ...$del_params);
                    if (!$del_stmt->execute()) throw new RuntimeException('Deleted quiz questions could not be removed.');
                    $del_stmt->close();
                }
            }

            $notificationService = new StudentNotificationService($this->conn, $this->institution_id);
            $notificationMethod = $edit_id ? 'replaceAcademicAudience' : 'notifyAcademicAudience';
            $notifiedStudents = $notificationService->{$notificationMethod}(
                'quiz', $quiz_id, $title, 'Opens ' . date('M j, Y g:i A', strtotime($start_time)), 'quizzes',
                ['class_name' => $class_name, 'section' => $section, 'department_id' => $dept_id, 'technology_id' => $tech_id],
                (int)$session_id
            );
            if ($notifiedStudents <= 0) {
                throw new RuntimeException('The quiz audience changed before publication completed.');
            }

            $actionCode = $edit_id ? 'QUIZ_UPDATED' : 'QUIZ_CREATED';
            $auditOk = $this->audit()->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                'action_code' => $actionCode,
                'module' => 'quiz',
                'target_type' => 'quiz',
                'target_id' => (string)$quiz_id,
                'target_label' => $title,
                'outcome' => 'success',
                'severity' => 'info',
                'retention_class' => 'operational',
                'summary' => ($edit_id ? "Updated" : "Created") . " quiz '{$title}' for Class {$class_name}",
                'details' => ($edit_id ? "Updated" : "Created") . " quiz ID: {$quiz_id}. Subject ID: {$subject_id}, Total marks: {$total_marks}, Questions: {$validQuestionCount}",
                'metadata' => [
                    'quiz_id' => $quiz_id,
                    'subject_id' => $subject_id,
                    'assessment_event_id' => $assessment_event_id,
                    'class_name' => $class_name,
                    'section' => $section,
                    'total_marks' => $total_marks,
                    'question_count' => $validQuestionCount,
                    'is_update' => !empty($edit_id),
                ],
            ]);
            if (!$auditOk) {
                throw new Exception('Unable to record quiz audit event.');
            }
            $this->conn->commit();
            return $quiz_id;
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Delete Quiz and its questions/attempts
     */
    public function deleteQuiz(int $quiz_id, array $user_tech_ids = [], bool $is_restricted = false): bool {
        $this->last_error = '';
        $this->conn->begin_transaction();
        $attemptStmt = $this->conn->prepare('SELECT q.technology_id, q.assessment_event_id, EXISTS(SELECT 1 FROM quiz_attempts qa WHERE qa.quiz_id = q.id) AS has_attempts FROM quizzes q WHERE q.id = ? AND q.institution_id = ? FOR UPDATE');
        if (!$attemptStmt) {
            $this->last_error = 'Quiz deletion could not be prepared. Please try again.';
            $this->conn->rollback();
            return false;
        }
        $attemptStmt->bind_param('ii', $quiz_id, $this->institution_id);
        $attemptStmt->execute();
        $lockedQuiz = $attemptStmt->get_result()->fetch_assoc();
        $attemptStmt->close();
        $user_tech_ids = array_values(array_unique(array_filter(array_map('intval', $user_tech_ids))));
        if (!$lockedQuiz || ($is_restricted && !in_array((int)$lockedQuiz['technology_id'], $user_tech_ids, true))) {
            $this->last_error = 'Quiz not found or access denied.';
            $this->conn->rollback();
            return false;
        }
        if ((int)$lockedQuiz['has_attempts'] === 1) {
            $this->last_error = 'Student attempts exist. Open Results, select all attempts, and use Reset Selected before deleting this quiz.';
            $this->conn->rollback();
            return false;
        }

        $stmt = $this->conn->prepare("DELETE FROM quizzes WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            $this->last_error = 'Quiz deletion could not be prepared. Please try again.';
            $this->conn->rollback();
            return false;
        }
        $stmt->bind_param("ii", $quiz_id, $this->institution_id);
        $res = $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();
        if (!$res || $deleted === 0) {
            $this->last_error = 'Quiz could not be deleted. Please refresh and try again.';
            $this->conn->rollback();
            return false;
        }
        if (!(new StudentNotificationService($this->conn, $this->institution_id))->deleteBySource('quiz', $quiz_id)) {
            $this->last_error = 'Quiz notifications could not be cleaned up, so deletion was safely cancelled.';
            $this->conn->rollback();
            return false;
        }
        $automaticEventId = (int)($lockedQuiz['assessment_event_id'] ?? 0);
        if ($automaticEventId > 0) {
            $eventStmt = $this->conn->prepare("DELETE FROM assessment_events WHERE id = ? AND institution_id = ? AND source_type = 'quiz' AND source_id = ?");
            $eventStmt->bind_param('iii', $automaticEventId, $this->institution_id, $quiz_id);
            if (!$eventStmt->execute()) {
                $eventStmt->close();
                $this->last_error = 'Quiz grading data could not be cleaned up, so deletion was safely cancelled.';
                $this->conn->rollback();
                return false;
            }
            $eventStmt->close();
        }
        $auditOk = $this->audit()->record([
            'institution_id' => $this->institution_id,
            'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
            'action_code' => 'QUIZ_DELETED',
            'module' => 'quiz',
            'target_type' => 'quiz',
            'target_id' => (string)$quiz_id,
            'target_label' => 'Quiz #' . $quiz_id,
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'operational',
            'summary' => "Deleted quiz ID: {$quiz_id}",
            'details' => "Quiz ID {$quiz_id} deleted with associated questions and notification cleanup.",
            'metadata' => [
                'quiz_id' => $quiz_id,
            ],
        ]);
        if (!$auditOk) {
            $this->last_error = 'Quiz deletion could not be audited, so it was safely cancelled.';
            $this->conn->rollback();
            return false;
        }
        $this->conn->commit();
        return true;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. STUDENT EXAM ENGINE & REAL-TIME ATTEMPTS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Fetch quizzes available for a student
     */
    public function getStudentQuizzes(int $student_id, string $class_name, int $session_id, string $section = '', int $dept_id = 0, int $tech_id = 0): array {
        $sql = "SELECT q.*, (q.end_time <= NOW()) AS answers_released,
                       (NOW() < q.start_time) AS quiz_upcoming,
                       (NOW() >= q.end_time) AS quiz_expired,
                       s.subject_name,
                       qa.id as attempt_id, qa.status as attempt_status, qa.completion_reason,
                       qa.score, qa.violations_count, qa.end_time AS attempt_end_time,
                       (qa.id IS NOT NULL AND NOW() >= LEAST(COALESCE(qa.end_time, q.end_time), q.end_time)) AS attempt_expired,
                       (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as question_count,
                       (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id AND is_correct = 1) as correct_count
                FROM quizzes q
                LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id AND qa.student_id = ?
                WHERE q.institution_id = ?
                  AND (
                    (
                      q.class_name = ? AND (q.session_id = ? OR q.session_id IS NULL)
                      AND (q.section = ? OR q.section = '' OR q.section = '0' OR q.section IS NULL)
                      AND (q.department_id = ? OR q.department_id IS NULL OR q.department_id = 0)
                      AND (q.technology_id = ? OR q.technology_id IS NULL OR q.technology_id = 0)
                    )
                    OR qa.id IS NOT NULL
                  )
                  AND (
                    qa.id IS NOT NULL
                    OR (
                      (SELECT COUNT(*) FROM quiz_questions integrity_q WHERE integrity_q.quiz_id = q.id) > 0
                      AND (SELECT COALESCE(SUM(integrity_q.marks), 0) FROM quiz_questions integrity_q WHERE integrity_q.quiz_id = q.id) = q.total_marks
                    )
                  )
                ORDER BY q.start_time DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("iisisii", $student_id, $this->institution_id, $class_name, $session_id, $section, $dept_id, $tech_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $quizzes = [];
        while ($row = $res->fetch_assoc()) {
            $row['total_questions'] = (int)($row['question_count'] ?? 0);
            $row['pass_percentage'] = (int)($row['passing_percentage'] ?? 50);
            $row['pass_marks'] = (int)ceil(((int)$row['total_marks'] * $row['pass_percentage']) / 100);
            $row['percentage'] = ((int)$row['total_marks'] > 0)
                ? (((float)($row['score'] ?? 0) / (int)$row['total_marks']) * 100)
                : 0.0;

            if ($row['attempt_status'] === 'completed') {
                $percentage = $row['percentage'];
                $passing = $row['passing_percentage'] ?? 50;
                if (($row['completion_reason'] ?? '') === 'disqualified') {
                    $row['display_status'] = 'Disqualified';
                    $row['display_class'] = 'danger';
                } else {
                    $row['display_status'] = ($percentage >= $passing) ? 'Passed' : 'Failed';
                    $row['display_class'] = ($percentage >= $passing) ? 'success' : 'danger';
                }
            } elseif ($row['attempt_status'] === 'ongoing') {
                if ((int)($row['attempt_expired'] ?? 0) === 1) {
                    $row['display_status'] = 'Expired';
                    $row['display_class'] = 'danger';
                } else {
                    $row['display_status'] = 'Resume';
                    $row['display_class'] = 'warning';
                }
            } elseif ((int)($row['quiz_upcoming'] ?? 0) === 1) {
                $row['display_status'] = 'Upcoming';
                $row['display_class'] = 'info';
            } elseif ((int)($row['quiz_expired'] ?? 0) === 1) {
                $row['display_status'] = 'Missed';
                $row['display_class'] = 'secondary';
            } else {
                $row['display_status'] = 'Available';
                $row['display_class'] = 'primary';
            }
            $quizzes[] = $row;
        }
        $stmt->close();
        return $quizzes;
    }

    /**
     * Start or Resume a Quiz Attempt for a student
     */
    public function hasOwnedAttempt(int $quiz_id, int $student_id): bool {
        if ($quiz_id <= 0 || $student_id <= 0) return false;
        $stmt = $this->conn->prepare("SELECT 1 FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.quiz_id = ? AND qa.student_id = ? AND q.institution_id = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('iii', $quiz_id, $student_id, $this->institution_id);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    }

    public function startOrResumeAttempt(int $quiz_id, int $student_id): array {
        $quiz = $this->getQuizById($quiz_id);
        if (!$quiz) {
            return ['status' => 'error', 'message' => 'Quiz not found'];
        }

        // An owned attempt remains resumable/finalizable after a later placement
        // change; current audience is relevant only when creating a new attempt.
        $stmt = $this->conn->prepare("SELECT qa.*, (NOW() >= LEAST(qa.end_time, q.end_time)) AS server_expired,
                                             UNIX_TIMESTAMP(LEAST(qa.end_time, q.end_time)) AS deadline_epoch
                                      FROM quiz_attempts qa
                                      JOIN quizzes q ON q.id = qa.quiz_id
                                      WHERE qa.quiz_id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $stmt->bind_param("iii", $quiz_id, $student_id, $this->institution_id);
        $stmt->execute();
        $attempt = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($attempt) {
            if ($attempt['status'] === 'completed') {
                return ['status' => 'completed', 'attempt' => $attempt, 'quiz' => $quiz];
            }
            if ((int)($attempt['server_expired'] ?? 0) === 1) {
                $submission = $this->finalizeQuizAttempt((int)$attempt['id'], $student_id, 'expired');
                if (($submission['status'] ?? 'error') !== 'success') {
                    return $submission;
                }
                $attempt['status'] = 'completed';
                return ['status' => 'completed', 'attempt' => $attempt, 'quiz' => $quiz];
            }
            return ['status' => 'ongoing', 'attempt' => $attempt, 'quiz' => $quiz];
        }

        if (empty($quiz['structure_valid'])) {
            return ['status' => 'error', 'message' => 'This quiz is on an integrity hold because its question set does not match its declared marks.'];
        }

        $audienceStmt = $this->conn->prepare("SELECT q.id
                                              FROM quizzes q
                                              JOIN students s ON s.id = ? AND s.institution_id = q.institution_id AND s.status = 'active'
                                              LEFT JOIN student_admissions sa ON sa.id = (
                                                  SELECT sa2.id
                                                  FROM student_admissions sa2
                                                  WHERE sa2.institution_id = s.institution_id
                                                    AND sa2.student_id = s.id
                                                    AND sa2.status = 'active'
                                                  ORDER BY sa2.id DESC
                                                  LIMIT 1
                                              )
                                              WHERE q.id = ? AND q.institution_id = ?
                                                AND (
                                                  (sa.id IS NOT NULL
                                                    AND q.class_name = sa.class_name
                                                    AND (q.section = sa.section OR q.section = '' OR q.section = '0' OR q.section IS NULL)
                                                    AND (q.session_id = sa.academic_session_id OR q.session_id IS NULL)
                                                    AND (q.department_id = sa.department_id OR q.department_id = 0 OR q.department_id IS NULL)
                                                    AND (q.technology_id = sa.technology_id OR q.technology_id = 0 OR q.technology_id IS NULL))
                                                  OR
                                                  (sa.id IS NULL
                                                    AND NOT EXISTS (SELECT 1 FROM student_admissions sah WHERE sah.institution_id = s.institution_id AND sah.student_id = s.id)
                                                    AND q.class_name = s.class_name
                                                    AND (q.section = s.section OR q.section = '' OR q.section = '0' OR q.section IS NULL)
                                                    AND (q.session_id = s.session_id OR q.session_id IS NULL)
                                                    AND (q.department_id = s.department_id OR q.department_id = 0 OR q.department_id IS NULL)
                                                    AND (q.technology_id = s.technology_id OR q.technology_id = 0 OR q.technology_id IS NULL))
                                                )");
        $audienceStmt->bind_param('iii', $student_id, $quiz_id, $this->institution_id);
        $audienceStmt->execute();
        $authorized = (bool)$audienceStmt->get_result()->fetch_row();
        $audienceStmt->close();
        if (!$authorized) {
            return ['status' => 'error', 'message' => 'Quiz is not assigned to this student.'];
        }

        if ((int)($quiz['not_started'] ?? 0) === 1) {
            return ['status' => 'error', 'message' => 'This quiz has not started yet.'];
        }
        if ((int)($quiz['quiz_expired'] ?? 0) === 1) {
            return ['status' => 'error', 'message' => 'This quiz has already expired.'];
        }

        // Create new attempt
        $duration = intval($quiz['duration_minutes'] ?? 30);

        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("INSERT INTO quiz_attempts (
                    quiz_id, student_id, student_name_snapshot, roll_no_snapshot,
                    class_name_snapshot, section_snapshot, session_id_snapshot,
                    department_id_snapshot, technology_id_snapshot,
                    status, start_time, end_time, violations_count
                )
                SELECT q.id, s.id, s.name,
                       CASE WHEN sa.id IS NOT NULL THEN sa.roll_number ELSE s.roll_no END,
                       CASE WHEN sa.id IS NOT NULL THEN sa.class_name ELSE s.class_name END,
                       CASE WHEN sa.id IS NOT NULL THEN sa.section ELSE s.section END,
                       CASE WHEN sa.id IS NOT NULL THEN sa.academic_session_id ELSE s.session_id END,
                       CASE WHEN sa.id IS NOT NULL THEN sa.department_id ELSE s.department_id END,
                       CASE WHEN sa.id IS NOT NULL THEN sa.technology_id ELSE s.technology_id END,
                       'ongoing', NOW(), LEAST(DATE_ADD(NOW(), INTERVAL q.duration_minutes MINUTE), q.end_time), 0
                FROM students s
                JOIN quizzes q ON q.id = ? AND q.institution_id = s.institution_id
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id
                    FROM student_admissions sa2
                    WHERE sa2.institution_id = s.institution_id
                      AND sa2.student_id = s.id
                      AND sa2.status = 'active'
                    ORDER BY sa2.id DESC
                    LIMIT 1
                )
                WHERE s.id = ? AND s.institution_id = ? AND s.status = 'active'
                  AND NOW() >= q.start_time AND NOW() < q.end_time
                  AND (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) > 0
                  AND (SELECT COALESCE(SUM(qq.marks), 0) FROM quiz_questions qq WHERE qq.quiz_id = q.id) = q.total_marks
                  AND (
                    (sa.id IS NOT NULL
                      AND q.class_name = sa.class_name
                      AND (q.section = sa.section OR q.section = '' OR q.section = '0' OR q.section IS NULL)
                      AND (q.session_id = sa.academic_session_id OR q.session_id IS NULL)
                      AND (q.department_id = sa.department_id OR q.department_id = 0 OR q.department_id IS NULL)
                      AND (q.technology_id = sa.technology_id OR q.technology_id = 0 OR q.technology_id IS NULL))
                    OR
                    (sa.id IS NULL
                      AND NOT EXISTS (SELECT 1 FROM student_admissions sah WHERE sah.institution_id = s.institution_id AND sah.student_id = s.id)
                      AND q.class_name = s.class_name
                      AND (q.section = s.section OR q.section = '' OR q.section = '0' OR q.section IS NULL)
                      AND (q.session_id = s.session_id OR q.session_id IS NULL)
                      AND (q.department_id = s.department_id OR q.department_id = 0 OR q.department_id IS NULL)
                      AND (q.technology_id = s.technology_id OR q.technology_id = 0 OR q.technology_id IS NULL))
                  )");
            if (!$stmt) {
                throw new RuntimeException('Quiz attempt insert could not be prepared: ' . $this->conn->error);
            }
            $stmt->bind_param("iii", $quiz_id, $student_id, $this->institution_id);
            $inserted = $stmt->execute();
            $insertErrno = (int)$stmt->errno;
            $insertError = $stmt->error;
            if (!$inserted || $stmt->affected_rows !== 1) {
                $stmt->close();
                $stmt = null;
                $this->conn->rollback();
                if ($insertErrno === 1062) {
                    $existingStmt = $this->conn->prepare("SELECT qa.*, UNIX_TIMESTAMP(LEAST(qa.end_time, q.end_time)) AS deadline_epoch FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.quiz_id = ? AND qa.student_id = ? AND q.institution_id = ?");
                    $existingStmt->bind_param('iii', $quiz_id, $student_id, $this->institution_id);
                    $existingStmt->execute();
                    $existingAttempt = $existingStmt->get_result()->fetch_assoc();
                    $existingStmt->close();
                    if ($existingAttempt) {
                        return ['status' => $existingAttempt['status'], 'attempt' => $existingAttempt, 'quiz' => $quiz];
                    }
                }
                throw new RuntimeException('Student snapshot could not be captured for the quiz attempt: ' . $insertError);
            }
        } catch (Throwable $e) {
            if (isset($stmt)) $stmt->close();
            $this->conn->rollback();
            error_log('Quiz attempt snapshot creation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The quiz attempt could not be securely recorded. Please try again.'];
        }
        $attempt_id = $this->conn->insert_id;
        $stmt->close();
        $createdAttemptStmt = $this->conn->prepare('SELECT qa.start_time, qa.end_time, q.duration_minutes, UNIX_TIMESTAMP(LEAST(qa.end_time, q.end_time)) AS deadline_epoch FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.id = ? AND qa.quiz_id = ? AND q.institution_id = ?');
        $createdAttemptStmt->bind_param('iii', $attempt_id, $quiz_id, $this->institution_id);
        $createdAttemptStmt->execute();
        $createdTimes = $createdAttemptStmt->get_result()->fetch_assoc();
        $createdAttemptStmt->close();
        if (!$createdTimes) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'The quiz attempt timing could not be securely recorded. Please try again.'];
        }
        $start_time = (string)$createdTimes['start_time'];
        $end_time = (string)$createdTimes['end_time'];
        $duration = (int)$createdTimes['duration_minutes'];
        $quiz['duration_minutes'] = $duration;

        try {
            $auditRecorded = $this->audit()->record([
            'institution_id' => $this->institution_id,
            'actor_category' => 'student',
            'actor_student_id' => $student_id,
            'action_code' => 'QUIZ_ATTEMPT_STARTED',
            'module' => 'quiz',
            'target_type' => 'quiz_attempt',
            'target_id' => (string)$attempt_id,
            'target_label' => 'Quiz #' . $quiz_id . ' Attempt #' . $attempt_id,
            'outcome' => 'success',
            'severity' => 'info',
            'retention_class' => 'student_activity',
            'summary' => "Student started quiz attempt #{$attempt_id} for '{$quiz['title']}'",
            'details' => "Started attempt #{$attempt_id} for quiz '{$quiz['title']}' (ID: {$quiz_id}). Clamped end time: {$end_time}",
            'metadata' => [
                'quiz_id' => $quiz_id,
                'attempt_id' => $attempt_id,
                'student_id' => $student_id,
                'duration_minutes' => $duration,
            ],
            ]);
            if (!$auditRecorded) {
                throw new RuntimeException('Quiz attempt start audit event could not be recorded.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Quiz attempt start failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The quiz attempt could not be securely recorded. Please try again.'];
        }

        $attempt = [
            'id' => $attempt_id,
            'quiz_id' => $quiz_id,
            'student_id' => $student_id,
            'status' => 'ongoing',
            'start_time' => $start_time,
            'end_time' => $end_time,
            'deadline_epoch' => (int)$createdTimes['deadline_epoch'],
            'violations_count' => 0
        ];

        return ['status' => 'ongoing', 'attempt' => $attempt, 'quiz' => $quiz];
    }

    /**
     * Save question answer in real-time
     */
    public function saveQuestionAnswer(int $attempt_id, int $student_id, int $question_id, string $option): array {
        $option = strtoupper(trim($option));
        if (!in_array($option, ['A', 'B', 'C', 'D'], true)) {
            return ['status' => 'error', 'message' => 'Invalid option format'];
        }

        try {
            $this->conn->begin_transaction();

            // Submission locks the same row, so an answer is either committed before
            // scoring or rejected after the attempt becomes terminal.
            $chk = $this->conn->prepare("SELECT qa.id, qa.status, (NOW() >= LEAST(qa.end_time, q.end_time)) AS server_expired FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ? FOR UPDATE");
            $chk->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
            $chk->execute();
            $att = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$att || $att['status'] !== 'ongoing') {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invalid or completed attempt'];
            }
            if ((int)($att['server_expired'] ?? 0) === 1) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'This quiz attempt has expired.'];
            }

            $q_stmt = $this->conn->prepare("SELECT qq.correct_option, qq.quiz_id
                                           FROM quiz_questions qq
                                           JOIN quiz_attempts qa ON qa.quiz_id = qq.quiz_id
                                           JOIN quizzes q ON q.id = qa.quiz_id
                                           WHERE qq.id = ? AND qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
            $q_stmt->bind_param("iiii", $question_id, $attempt_id, $student_id, $this->institution_id);
            $q_stmt->execute();
            $q_res = $q_stmt->get_result()->fetch_assoc();
            $q_stmt->close();

            if (!$q_res) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Question not found'];
            }

            $is_correct = ($q_res['correct_option'] === $option) ? 1 : 0;
            $answerQuizId = (int)$q_res['quiz_id'];
            $stmt = $this->conn->prepare("INSERT INTO quiz_answers (attempt_id, quiz_id, question_id, selected_option, is_correct) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE selected_option = VALUES(selected_option), is_correct = VALUES(is_correct)");
            if (!$stmt) throw new RuntimeException('Quiz answer save could not be prepared.');
            $stmt->bind_param("iiisi", $attempt_id, $answerQuizId, $question_id, $option, $is_correct);
            if (!$stmt->execute()) throw new RuntimeException('Quiz answer save failed.');
            $stmt->close();
            $this->conn->commit();
            return ['status' => 'success'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Quiz answer save failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Answer could not be saved securely. Please try again.'];
        }
    }

    /**
     * Record Anti-Cheat tab-switch / window blur violation
     */
    public function recordViolation(int $attempt_id, int $student_id): array {
        try {
            $this->conn->begin_transaction();
            $stmt = $this->conn->prepare("UPDATE quiz_attempts qa
                JOIN quizzes q ON qa.quiz_id = q.id
                SET qa.score = IF(
                        q.violation_limit > 0 AND qa.violations_count + 1 >= q.violation_limit,
                        (SELECT COALESCE(SUM(qq.marks), 0)
                         FROM quiz_answers ans
                         JOIN quiz_questions qq ON qq.id = ans.question_id AND qq.quiz_id = ans.quiz_id
                         WHERE ans.attempt_id = qa.id AND ans.quiz_id = q.id AND ans.is_correct = 1),
                        qa.score
                    ),
                    qa.status = IF(q.violation_limit > 0 AND qa.violations_count + 1 >= q.violation_limit, 'completed', qa.status),
                    qa.completion_reason = IF(q.violation_limit > 0 AND qa.violations_count + 1 >= q.violation_limit, 'disqualified', qa.completion_reason),
                    qa.submit_time = IF(q.violation_limit > 0 AND qa.violations_count + 1 >= q.violation_limit, NOW(), qa.submit_time),
                    qa.violations_count = qa.violations_count + 1
                WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?
                  AND qa.status = 'ongoing' AND NOW() < qa.end_time AND NOW() < q.end_time");
            if (!$stmt) throw new RuntimeException('Violation update could not be prepared.');
            $stmt->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                $stmt->close();
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'This quiz attempt is no longer active.'];
            }
            $stmt->close();

            $chk = $this->conn->prepare("SELECT qa.quiz_id, qa.violations_count, qa.status, qa.completion_reason, qa.score,
                                               qa.student_name_snapshot, qa.roll_no_snapshot,
                                               q.title AS quiz_title, q.violation_limit, q.total_marks, q.passing_percentage
                                        FROM quiz_attempts qa
                                        JOIN quizzes q ON qa.quiz_id = q.id
                                        WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
            $chk->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
            $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$row) throw new RuntimeException('Updated violation state could not be read.');

            $violations = (int)$row['violations_count'];
            $limit = (int)$row['violation_limit'];
            $disqualified = ($row['completion_reason'] ?? '') === 'disqualified';
            $terminalOutcome = $disqualified ? 'disqualified' : 'recorded';
            $incidentQuizId = (int)$row['quiz_id'];
            $incidentQuizTitle = (string)$row['quiz_title'];
            $incidentStudentName = $row['student_name_snapshot'];
            $incidentRollNo = $row['roll_no_snapshot'];
            $incident = $this->conn->prepare("INSERT INTO quiz_violation_events
                (institution_id, quiz_id, attempt_id, student_id, quiz_title_snapshot, student_name_snapshot,
                 roll_no_snapshot, event_type, violation_number, violation_limit, terminal_outcome, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'focus_loss', ?, ?, ?, DATE_ADD(NOW(), INTERVAL 12 MONTH))");
            if (!$incident) throw new RuntimeException('Quiz violation evidence could not be prepared.');
            $incident->bind_param(
                'iiiisssiis',
                $this->institution_id,
                $incidentQuizId,
                $attempt_id,
                $student_id,
                $incidentQuizTitle,
                $incidentStudentName,
                $incidentRollNo,
                $violations,
                $limit,
                $terminalOutcome
            );
            if (!$incident->execute()) throw new RuntimeException('Quiz violation evidence could not be recorded.');
            $incident->close();
            if ($disqualified) {
                $score = (float)$row['score'];
                $totalMarks = max(1.0, (float)$row['total_marks']);
                $percentage = ($score / $totalMarks) * 100;
                $auditRecorded = $this->audit()->record([
                    'institution_id' => $this->institution_id,
                    'actor_category' => 'student',
                    'actor_student_id' => $student_id,
                    'action_code' => 'QUIZ_ATTEMPT_SUBMITTED',
                    'module' => 'quiz',
                    'target_type' => 'quiz_attempt',
                    'target_id' => (string)$attempt_id,
                    'target_label' => 'Quiz #' . (int)$row['quiz_id'] . ' Attempt #' . $attempt_id,
                    'outcome' => 'success',
                    'severity' => 'info',
                    'retention_class' => 'student_activity',
                    'summary' => "Student quiz attempt #{$attempt_id} was disqualified (Score: {$score}/{$totalMarks})",
                    'details' => "Quiz attempt #{$attempt_id} reached {$violations}/{$limit} violations and was atomically disqualified.",
                    'metadata' => [
                        'attempt_id' => $attempt_id,
                        'quiz_id' => (int)$row['quiz_id'],
                        'student_id' => $student_id,
                        'score' => $score,
                        'total_marks' => $totalMarks,
                        'percentage' => round($percentage, 1),
                        'passed' => false,
                        'completion_reason' => 'disqualified',
                        'disqualified' => true,
                        'violations_count' => $violations,
                        'violation_limit' => $limit,
                    ],
                ]);
                if (!$auditRecorded) throw new RuntimeException('Quiz disqualification audit event could not be recorded.');
            }

            $this->conn->commit();
            return [
                'status' => 'success',
                'violations_count' => $violations,
                'violation_limit' => $limit,
                'disqualified' => $disqualified,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Quiz violation recording failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The violation could not be securely recorded.'];
        }
    }

    /**
     * Toggle flag on question for review
     */
    public function toggleQuestionFlag(int $attempt_id, int $student_id, int $question_id): array {
        try {
            $this->conn->begin_transaction();
            $chk = $this->conn->prepare("SELECT qa.id, qa.quiz_id FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id JOIN quiz_questions qq ON qq.quiz_id = q.id AND qq.id = ? WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ? AND qa.status = 'ongoing' AND NOW() < qa.end_time AND NOW() < q.end_time FOR UPDATE");
            $chk->bind_param("iiii", $question_id, $attempt_id, $student_id, $this->institution_id);
            $chk->execute();
            $flagAttempt = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$flagAttempt) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Unauthorized'];
            }

            $flagQuizId = (int)$flagAttempt['quiz_id'];
            $stmt = $this->conn->prepare("INSERT INTO quiz_answers (attempt_id, quiz_id, question_id, is_flagged) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE is_flagged = IF(is_flagged = 1, 0, 1)");
            $stmt->bind_param("iii", $attempt_id, $flagQuizId, $question_id);
            if (!$stmt->execute()) throw new RuntimeException('Question flag could not be saved.');
            $stmt->close();
            $this->conn->commit();
            return ['status' => 'success'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Quiz question flag failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Question flag could not be saved securely.'];
        }
    }

    /**
     * Submit and auto-grade a Quiz Attempt
     */
    public function submitQuizAttempt(int $attempt_id, int $student_id): array {
        return $this->finalizeQuizAttempt($attempt_id, $student_id, 'manual');
    }

    /**
     * Finalize an attempt with a reason selected exclusively by trusted server flow.
     */
    private function finalizeQuizAttempt(int $attempt_id, int $student_id, string $completionReason): array {
        if (!in_array($completionReason, ['manual', 'expired', 'disqualified'], true)) {
            return ['status' => 'error', 'message' => 'Invalid quiz completion reason.'];
        }
        try {
            $this->conn->begin_transaction();
            $chk = $this->conn->prepare("SELECT qa.*, q.total_marks, q.passing_percentage, q.violation_limit, (NOW() >= LEAST(qa.end_time, q.end_time)) AS server_expired FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ? FOR UPDATE");
            $chk->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
            $chk->execute();
            $attempt = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$attempt) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Attempt not found'];
            }

            if ($attempt['status'] === 'completed') {
                $this->conn->commit();
                return [
                    'status' => 'success',
                    'message' => 'Already submitted',
                    'score' => $attempt['score'],
                    'completion_reason' => $attempt['completion_reason'] ?? 'manual',
                    'disqualified' => ($attempt['completion_reason'] ?? '') === 'disqualified',
                ];
            }
            if ($completionReason === 'manual' && (int)($attempt['server_expired'] ?? 0) === 1) {
                $completionReason = 'expired';
            }
            if ((int)($attempt['violation_limit'] ?? 0) > 0
                && (int)($attempt['violations_count'] ?? 0) >= (int)$attempt['violation_limit']) {
                $completionReason = 'disqualified';
            }

            // Calculate total score based on correct questions and marks
            $score_sql = "SELECT COALESCE(SUM(qq.marks), 0) as earned_score
                          FROM quiz_answers qa
                          JOIN quiz_questions qq ON qa.question_id = qq.id
                          WHERE qa.attempt_id = ? AND qa.quiz_id = ? AND qq.quiz_id = ? AND qa.is_correct = 1";
            $s_stmt = $this->conn->prepare($score_sql);
            $attemptQuizId = (int)$attempt['quiz_id'];
            $s_stmt->bind_param("iii", $attempt_id, $attemptQuizId, $attemptQuizId);
            $s_stmt->execute();
            $score = floatval($s_stmt->get_result()->fetch_assoc()['earned_score'] ?? 0);
            $s_stmt->close();

            $upd = $this->conn->prepare("UPDATE quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id SET qa.status = 'completed', qa.completion_reason = ?, qa.score = ?, qa.submit_time = NOW() WHERE qa.id = ? AND q.institution_id = ? AND qa.status = 'ongoing'");
            $upd->bind_param("sdii", $completionReason, $score, $attempt_id, $this->institution_id);
            $upd->execute();
            if ($upd->affected_rows !== 1) {
                $upd->close();
                throw new RuntimeException('Quiz attempt state changed before submission.');
            }
            $upd->close();

            $total_marks = floatval($attempt['total_marks'] ?? 1);
            $percentage = ($total_marks > 0) ? (($score / $total_marks) * 100) : 0;
            $disqualified = $completionReason === 'disqualified';
            $passed = !$disqualified && ($percentage >= ($attempt['passing_percentage'] ?? 50));

            $auditRecorded = $this->audit()->record([
            'institution_id' => $this->institution_id,
            'actor_category' => 'student',
            'actor_student_id' => $student_id,
            'action_code' => 'QUIZ_ATTEMPT_SUBMITTED',
            'module' => 'quiz',
            'target_type' => 'quiz_attempt',
            'target_id' => (string)$attempt_id,
            'target_label' => 'Quiz #' . ($attempt['quiz_id'] ?? 0) . ' Attempt #' . $attempt_id,
            'outcome' => 'success',
            'severity' => 'info',
            'retention_class' => 'student_activity',
            'summary' => "Student submitted quiz attempt #{$attempt_id} (Score: {$score}/{$total_marks})",
            'details' => "Quiz attempt #{$attempt_id} submitted. Score: {$score}/{$total_marks} (" . round($percentage, 1) . "%). Passed: " . ($passed ? 'yes' : 'no') . ". Completion reason: {$completionReason}",
            'metadata' => [
                'attempt_id' => $attempt_id,
                'quiz_id' => (int)($attempt['quiz_id'] ?? 0),
                'student_id' => $student_id,
                'score' => $score,
                'total_marks' => $total_marks,
                'percentage' => round($percentage, 1),
                'passed' => $passed,
                'completion_reason' => $completionReason,
                'disqualified' => $disqualified,
            ],
            ]);
            if (!$auditRecorded) {
                throw new RuntimeException('Quiz submission audit event could not be recorded.');
            }
            $this->conn->commit();

            return [
                'status' => 'success',
                'score' => $score,
                'total_marks' => $total_marks,
                'percentage' => round($percentage, 1),
                'passed' => $passed,
                'completion_reason' => $completionReason,
                'disqualified' => $disqualified
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Quiz submission failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Quiz could not be submitted securely. Please try again.'];
        }
    }

    /**
     * Get Student Attempt Review (Questions, Selected vs Correct options)
     */
    public function getStudentAttemptReview(int $attempt_id, int $student_id, int $expectedQuizId = 0, array $allowedTechnologyIds = [], bool $isRestricted = false): ?array {
        $scopeSql = '';
        $scopeParams = [];
        $scopeTypes = '';
        if ($isRestricted) {
            $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
            if (!$allowedTechnologyIds) return null;
            $scopeSql = ' AND qa.technology_id_snapshot IN (' . implode(',', array_fill(0, count($allowedTechnologyIds), '?')) . ')';
            $scopeParams = $allowedTechnologyIds;
            $scopeTypes = str_repeat('i', count($allowedTechnologyIds));
        }
        $stmt = $this->conn->prepare("SELECT qa.*, q.title, q.title AS quiz_title, q.description, q.total_marks, q.passing_percentage, q.duration_minutes, q.end_time AS quiz_end_time, (q.end_time <= NOW()) AS answers_released, s.subject_name
                                      FROM quiz_attempts qa
                                      JOIN quizzes q ON qa.quiz_id = q.id
                                      LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                                      WHERE qa.id = ? AND q.institution_id = ? AND (qa.student_id = ? OR ? = 0) AND (? = 0 OR q.id = ?){$scopeSql}");
        if (!$stmt) return null;
        $params = array_merge([$attempt_id, $this->institution_id, $student_id, $student_id, $expectedQuizId, $expectedQuizId], $scopeParams);
        $stmt->bind_param('iiiiii' . $scopeTypes, ...$params);
        $stmt->execute();
        $attempt = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$attempt) return null;

        $attempt['answers_released'] = $student_id === 0 || (int)($attempt['answers_released'] ?? 0) === 1;
        if (!$attempt['answers_released']) {
            $attempt['questions'] = [];
            return $attempt;
        }

        // Fetch Questions with student answers only after the server-controlled release time.
        $q_sql = "SELECT qq.*, ans.selected_option, ans.selected_option AS user_answer, qq.correct_option AS correct_answer, ans.is_correct, ans.is_flagged
                  FROM quiz_questions qq
                  LEFT JOIN quiz_answers ans ON qq.id = ans.question_id AND ans.attempt_id = ?
                  WHERE qq.quiz_id = ?
                  ORDER BY qq.id ASC";
        $q_stmt = $this->conn->prepare($q_sql);
        $q_stmt->bind_param("ii", $attempt_id, $attempt['quiz_id']);
        $q_stmt->execute();
        $questions = $q_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $q_stmt->close();

        $attempt['questions'] = $questions;
        if ($student_id === 0) {
            $incidentStmt = $this->conn->prepare("SELECT event_type, violation_number, violation_limit, terminal_outcome, occurred_at, expires_at
                                                  FROM quiz_violation_events
                                                  WHERE institution_id = ? AND attempt_id = ?
                                                  ORDER BY occurred_at ASC, id ASC");
            if (!$incidentStmt) return null;
            $incidentStmt->bind_param('ii', $this->institution_id, $attempt_id);
            $incidentStmt->execute();
            $attempt['violation_events'] = $incidentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $incidentStmt->close();
        }
        return $attempt;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. ANALYTICS & RESULTS DASHBOARD
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Get aggregate statistics for a quiz
     */
    public function getQuizAnalytics(int $quiz_id, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $stats = [
            'total_attempts' => 0,
            'completed' => 0,
            'passed' => 0,
            'failed' => 0,
            'disqualified' => 0,
            'avg_score' => 0,
            'highest_score' => 0,
            'lowest_score' => 0,
            'pass_rate' => 0,
            'violations' => 0
        ];

        $scopeSql = '';
        $scopeParams = [];
        $scopeTypes = '';
        if ($isRestricted) {
            $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
            if (!$allowedTechnologyIds) return $stats;
            $scopeSql = ' AND qa.technology_id_snapshot IN (' . implode(',', array_fill(0, count($allowedTechnologyIds), '?')) . ')';
            $scopeParams = $allowedTechnologyIds;
            $scopeTypes = str_repeat('i', count($allowedTechnologyIds));
        }

        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as total_attempts,
                   SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                   SUM(CASE WHEN status = 'completed' AND completion_reason = 'disqualified' THEN 1 ELSE 0 END) as disqualified,
                   AVG(CASE WHEN status = 'completed' AND COALESCE(completion_reason, 'manual') <> 'disqualified' THEN score ELSE NULL END) as avg_score,
                   MAX(CASE WHEN status = 'completed' AND COALESCE(completion_reason, 'manual') <> 'disqualified' THEN score ELSE NULL END) as highest_score,
                   MIN(CASE WHEN status = 'completed' AND COALESCE(completion_reason, 'manual') <> 'disqualified' THEN score ELSE NULL END) as lowest_score,
                   SUM(CASE WHEN violations_count > 0 THEN 1 ELSE 0 END) as violations
            FROM quiz_attempts qa
            JOIN quizzes q ON q.id = qa.quiz_id
            WHERE qa.quiz_id = ? AND q.institution_id = ?{$scopeSql}
        ");
        if ($stmt) {
            $params = array_merge([$quiz_id, $this->institution_id], $scopeParams);
            $stmt->bind_param('ii' . $scopeTypes, ...$params);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $stats['total_attempts'] = intval($row['total_attempts'] ?? 0);
                $stats['completed'] = intval($row['completed'] ?? 0);
                $stats['disqualified'] = intval($row['disqualified'] ?? 0);
                $stats['avg_score'] = round(floatval($row['avg_score'] ?? 0), 1);
                $stats['highest_score'] = floatval($row['highest_score'] ?? 0);
                $stats['lowest_score'] = floatval($row['lowest_score'] ?? 0);
                $stats['violations'] = intval($row['violations'] ?? 0);
            }
        }

        // Pass / Fail distribution
        $quiz = $this->getQuizById($quiz_id);
        $passing_pct = intval($quiz['passing_percentage'] ?? 50);
        $total_marks = max(1, intval($quiz['total_marks'] ?? 1));
        $passing_marks = ($total_marks * $passing_pct) / 100;

        $p_stmt = $this->conn->prepare("SELECT COUNT(*) as passed FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.quiz_id = ? AND q.institution_id = ? AND qa.status = 'completed' AND COALESCE(qa.completion_reason, 'manual') <> 'disqualified' AND qa.score >= ?{$scopeSql}");
        if ($p_stmt) {
            $passParams = array_merge([$quiz_id, $this->institution_id, $passing_marks], $scopeParams);
            $p_stmt->bind_param('iid' . $scopeTypes, ...$passParams);
            $p_stmt->execute();
            $stats['passed'] = intval($p_stmt->get_result()->fetch_assoc()['passed'] ?? 0);
            $eligibleCompleted = max(0, $stats['completed'] - $stats['disqualified']);
            $stats['failed'] = max(0, $eligibleCompleted - $stats['passed']);
            $stats['pass_rate'] = ($eligibleCompleted > 0) ? round(($stats['passed'] / $eligibleCompleted) * 100, 1) : 0;
            $p_stmt->close();
        }

        return $stats;
    }

    /**
     * Get paginated student submissions for a quiz
     */
    public function getStudentAttempts(int $quiz_id, array $filters = [], int $page = 1, int $limit = 25, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $offset = ($page - 1) * $limit;
        $where = ["qa.quiz_id = ?", "q.institution_id = ?"];
        $params = [$quiz_id, $this->institution_id];
        $types = "ii";

        $rankScopeSql = '';
        $rankScopeParams = [];
        $rankScopeTypes = '';
        if ($isRestricted) {
            $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
            if (!$allowedTechnologyIds) {
                return ['attempts' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'total_pages' => 0];
            }
            $scopePlaceholders = implode(',', array_fill(0, count($allowedTechnologyIds), '?'));
            $where[] = "qa.technology_id_snapshot IN ({$scopePlaceholders})";
            $params = array_merge($params, $allowedTechnologyIds);
            $types .= str_repeat('i', count($allowedTechnologyIds));
            $rankScopeSql = " AND ranked_attempt.technology_id_snapshot IN ({$scopePlaceholders})";
            $rankScopeParams = $allowedTechnologyIds;
            $rankScopeTypes = str_repeat('i', count($allowedTechnologyIds));
        }

        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $where[] = "(COALESCE(NULLIF(qa.student_name_snapshot, ''), s.name, '') LIKE ? OR COALESCE(NULLIF(qa.roll_no_snapshot, ''), s.roll_no, '') LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $types .= "ss";
        }

        if (!empty($filters['status'])) {
            $where[] = "qa.status = ?";
            $params[] = $filters['status'];
            $types .= "s";
        }

        $whereClause = implode(" AND ", $where);

        // Count
        $countSql = "SELECT COUNT(*) as total FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id LEFT JOIN students s ON qa.student_id = s.id AND s.institution_id = q.institution_id WHERE $whereClause";
        $stmt = $this->conn->prepare($countSql);
        if (!$stmt) {
            error_log("QuizService Count Query Failed: " . $this->conn->error);
            return ['attempts' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'total_pages' => 0];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $total = intval($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();

        // Data
        $sql = "SELECT qa.*,
                       ranked.result_rank,
                       COALESCE(NULLIF(qa.student_name_snapshot, ''), s.name, 'Deleted Student') as student_name,
                       COALESCE(NULLIF(qa.roll_no_snapshot, ''), s.roll_no, '-') as roll_no,
                       s.student_image,
                       COALESCE(NULLIF(qa.class_name_snapshot, ''), s.class_name, '-') as class_name,
                       COALESCE(NULLIF(qa.section_snapshot, ''), s.section, '') as section,
                       (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id AND is_correct = 1) as correct_answers,
                       (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id) as answered_count
                FROM quiz_attempts qa
                JOIN quizzes q ON q.id = qa.quiz_id
                LEFT JOIN (
                    SELECT ranked_attempt.id,
                           ROW_NUMBER() OVER (
                               PARTITION BY ranked_attempt.quiz_id
                               ORDER BY ranked_attempt.score DESC, ranked_attempt.submit_time ASC, ranked_attempt.id ASC
                           ) AS result_rank
                    FROM quiz_attempts ranked_attempt
                    WHERE ranked_attempt.status = 'completed'
                      AND COALESCE(ranked_attempt.completion_reason, 'manual') <> 'disqualified'
                      {$rankScopeSql}
                ) ranked ON ranked.id = qa.id
                LEFT JOIN students s ON qa.student_id = s.id AND s.institution_id = q.institution_id
                WHERE $whereClause
                ORDER BY CASE
                             WHEN ranked.result_rank IS NOT NULL THEN 0
                             WHEN qa.status = 'completed' THEN 1
                             ELSE 2
                         END,
                         ranked.result_rank ASC,
                         qa.start_time ASC,
                         qa.id ASC
                LIMIT ? OFFSET ?";
        
        $params = array_merge($rankScopeParams, $params, [$limit, $offset]);
        $types = $rankScopeTypes . $types . 'ii';

        $attempts = [];
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("QuizService Data Query Failed: " . $this->conn->error);
            return ['attempts' => [], 'total' => $total, 'page' => $page, 'limit' => $limit, 'total_pages' => ceil($total / max(1, $limit))];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $attempts[] = $r;
        }
        $stmt->close();

        return [
            'attempts' => $attempts,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / max(1, $limit))
        ];
    }

    /**
     * Reset / Delete Student Attempts
     */
    public function deleteAttempts(array $attempt_ids, int $quiz_id, array $userTechnologyIds = [], bool $isRestricted = false): bool {
        if (empty($attempt_ids)) return false;
        $placeholders = implode(',', array_fill(0, count($attempt_ids), '?'));
        $types = str_repeat('i', count($attempt_ids)) . 'i';
        $params = array_merge($attempt_ids, [$quiz_id]);

        try {
            $this->conn->begin_transaction();
            $scopeStmt = $this->conn->prepare('SELECT technology_id FROM quizzes WHERE id = ? AND institution_id = ? FOR UPDATE');
            if (!$scopeStmt) throw new RuntimeException('Could not lock quiz scope for attempt reset.');
            $scopeStmt->bind_param('ii', $quiz_id, $this->institution_id);
            if (!$scopeStmt->execute()) throw new RuntimeException('Could not verify quiz scope for attempt reset.');
            $lockedQuiz = $scopeStmt->get_result()->fetch_assoc();
            $scopeStmt->close();
            $userTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $userTechnologyIds))));
            if (!$lockedQuiz || ($isRestricted && !in_array((int)$lockedQuiz['technology_id'], $userTechnologyIds, true))) {
                $this->conn->rollback();
                return false;
            }

            $stmt = $this->conn->prepare("DELETE qa FROM quiz_attempts qa JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.id IN ($placeholders) AND qa.quiz_id = ? AND q.institution_id = ?");
            if (!$stmt) throw new RuntimeException('Could not prepare attempt reset.');
            $types .= 'i';
            $params[] = $this->institution_id;
            $stmt->bind_param($types, ...$params);
            $res = $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();
            if (!$res || $deleted <= 0) {
                $this->conn->rollback();
                return false;
            }

            $auditRecorded = $this->audit()->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                'action_code' => 'QUIZ_ATTEMPTS_RESET',
                'module' => 'quiz',
                'target_type' => 'quiz',
                'target_id' => (string)$quiz_id,
                'target_label' => 'Quiz #' . $quiz_id,
                'outcome' => 'success',
                'severity' => 'warning',
                'retention_class' => 'operational',
                'summary' => "Reset {$deleted} attempts for quiz ID: {$quiz_id}",
                'details' => "Reset attempts for quiz ID {$quiz_id}. Attempt IDs: " . implode(', ', array_map('intval', $attempt_ids)),
                'metadata' => [
                    'quiz_id' => $quiz_id,
                    'attempt_count' => $deleted,
                    'attempt_ids' => array_values(array_map('intval', $attempt_ids)),
                ],
            ]);
            if (!$auditRecorded) {
                throw new RuntimeException('Quiz attempt reset audit event could not be recorded.');
            }
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Quiz attempt reset failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Retrieve active class names for institution
     */
    public function getClasses(): array {
        $configured = (new AcademicClassService($this->conn, $this->institution_id))->getActiveClasses();
        if ($configured) return array_column($configured, 'class_name');

        $classes = [];
        $stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active'");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $classes[] = $r['class_name'];
            }
            $stmt->close();
        }
        return $classes;
    }

    public function getClassSections(): array {
        $sessionId = $this->active_session_id > 0 ? $this->active_session_id : -1;
        $stmt = $this->conn->prepare("SELECT DISTINCT cohort.class_name, cohort.section, cohort.department_id, cohort.technology_id
                                     FROM (
                                         SELECT sa.class_name, sa.section, sa.department_id, sa.technology_id
                                         FROM students s
                                         JOIN student_admissions sa ON sa.id = (
                                             SELECT sa2.id FROM student_admissions sa2
                                             WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id AND sa2.status = 'active'
                                             ORDER BY sa2.id DESC LIMIT 1
                                         )
                                         WHERE s.institution_id = ? AND s.status = 'active'
                                           AND (sa.academic_session_id = ? OR ? = -1)
                                           AND sa.section IS NOT NULL AND sa.section != ''
                                         UNION
                                         SELECT s.class_name, s.section, s.department_id, s.technology_id
                                         FROM students s
                                         WHERE s.institution_id = ? AND s.status = 'active'
                                           AND (s.session_id = ? OR ? = -1)
                                           AND s.section IS NOT NULL AND s.section != ''
                                           AND NOT EXISTS (
                                               SELECT 1 FROM student_admissions sah
                                               WHERE sah.institution_id = s.institution_id AND sah.student_id = s.id
                                           )
                                     ) cohort");
        $stmt->bind_param('iiiiii', $this->institution_id, $sessionId, $sessionId, $this->institution_id, $sessionId, $sessionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function getAudiencePreview(array $data, array $allowedTechnologyIds = [], bool $isRestricted = false): array {
        $className = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $departmentId = !empty($data['department_id']) ? (int)$data['department_id'] : null;
        $technologyId = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;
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
        }
        $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds))));
        if ($isRestricted && (!$technologyId || !in_array($technologyId, $allowedTechnologyIds, true))) {
            return ['success' => false, 'message' => 'You can only publish quizzes for an assigned program.'];
        }

        $requestedSessionId = isset($data['session_id']) ? (int)$data['session_id'] : 0;
        $sessionId = $this->active_session_id > 0 ? $this->active_session_id : $requestedSessionId;
        $activeSql = "SELECT sa.student_id
                      FROM students s
                      JOIN student_admissions sa ON sa.id = (
                          SELECT sa2.id FROM student_admissions sa2
                          WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id AND sa2.status = 'active'
                          ORDER BY sa2.id DESC LIMIT 1
                      )
                      WHERE s.institution_id = ? AND s.status = 'active' AND sa.class_name = ?";
        $legacySql = "SELECT s.id
                      FROM students s
                      WHERE s.institution_id = ? AND s.status = 'active' AND s.class_name = ?
                        AND NOT EXISTS (
                            SELECT 1 FROM student_admissions sah
                            WHERE sah.institution_id = s.institution_id AND sah.student_id = s.id
                        )";
        $activeParams = [$this->institution_id, $className];
        $legacyParams = [$this->institution_id, $className];
        $activeTypes = $legacyTypes = 'is';
        $filters = [
            [$sessionId > 0, 'academic_session_id', 'session_id', $sessionId, 'i'],
            [$departmentId !== null, 'department_id', 'department_id', $departmentId, 'i'],
            [$technologyId !== null, 'technology_id', 'technology_id', $technologyId, 'i'],
            [$section !== '', 'section', 'section', $section, 's'],
        ];
        foreach ($filters as [$apply, $admissionColumn, $studentColumn, $value, $type]) {
            if (!$apply) continue;
            $activeSql .= " AND sa.{$admissionColumn} = ?";
            $legacySql .= " AND s.{$studentColumn} = ?";
            $activeParams[] = $value;
            $legacyParams[] = $value;
            $activeTypes .= $type;
            $legacyTypes .= $type;
        }
        $sql = "SELECT COUNT(*) AS total FROM (({$activeSql}) UNION ({$legacySql})) cohort";
        $params = array_merge($activeParams, $legacyParams);
        $types = $activeTypes . $legacyTypes;
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $count > 0
            ? ['success' => true, 'count' => $count]
            : ['success' => false, 'count' => 0, 'message' => 'No active students match this quiz audience.'];
    }

    /**
     * Retrieve departments with technology programs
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
     * Retrieve subjects list
     */
    public function getSubjects(): array {
        $subjects = [];
        $stmt = $this->conn->prepare("SELECT id, subject_name, class_name, section, technology_id FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 ORDER BY subject_name ASC");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $subjects[] = $r;
            }
            $stmt->close();
        }
        return $subjects;
    }

    /**
     * Retrieve user assigned technology IDs
     */
    public function getUserAssignedTechnologyIds(int $userId): array {
        if ($userId <= 0) return [];
        $tech_ids = [];
        $stmt = $this->conn->prepare("SELECT ut.technology_id FROM user_technologies ut JOIN technologies t ON t.id = ut.technology_id JOIN departments d ON d.id = t.dept_id WHERE ut.user_id = ? AND d.institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $userId, $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $tech_ids[] = (int)$r['technology_id'];
            }
            $stmt->close();
        }
        return $tech_ids;
    }

    /**
     * Retrieve student demographic metadata, available quizzes, and completed history
     */
    public function getStudentPortalQuizzesData(int $student_id): array {
        $stmt = $this->conn->prepare("SELECT s.class_name, s.section, s.session_id, s.department_id, s.technology_id,
                                            sa.id AS admission_id, sa.class_name AS admission_class_name,
                                            sa.section AS admission_section, sa.academic_session_id AS admission_session_id,
                                            sa.department_id AS admission_department_id, sa.technology_id AS admission_technology_id,
                                            EXISTS(SELECT 1 FROM student_admissions sah WHERE sah.institution_id = s.institution_id AND sah.student_id = s.id) AS has_admissions
                                     FROM students s
                                     LEFT JOIN student_admissions sa ON sa.id = (
                                         SELECT sa2.id FROM student_admissions sa2
                                         WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id AND sa2.status = 'active'
                                         ORDER BY sa2.id DESC LIMIT 1
                                     )
                                     WHERE s.id = ? AND s.institution_id = ?");
        $student_data = [];
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $this->institution_id);
            $stmt->execute();
            $student_data = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();
        }

        $hasActiveAdmission = !empty($student_data['admission_id']);
        $legacyWithoutAdmissions = empty($student_data['has_admissions']);
        $class_name      = $hasActiveAdmission ? (string)($student_data['admission_class_name'] ?? '') : ($legacyWithoutAdmissions ? (string)($student_data['class_name'] ?? '') : '');
        $section         = $hasActiveAdmission ? (string)($student_data['admission_section'] ?? '') : ($legacyWithoutAdmissions ? (string)($student_data['section'] ?? '') : '');
        $session_id      = $hasActiveAdmission ? (int)($student_data['admission_session_id'] ?? 0) : ($legacyWithoutAdmissions ? (int)($student_data['session_id'] ?? 0) : 0);
        $student_dept_id = $hasActiveAdmission ? (int)($student_data['admission_department_id'] ?? 0) : ($legacyWithoutAdmissions ? (int)($student_data['department_id'] ?? 0) : 0);
        $student_tech_id = $hasActiveAdmission ? (int)($student_data['admission_technology_id'] ?? 0) : ($legacyWithoutAdmissions ? (int)($student_data['technology_id'] ?? 0) : 0);

        $quizzes = $this->getStudentQuizzes($student_id, $class_name, $session_id, $section, $student_dept_id, $student_tech_id);

        $available_quizzes = [];
        $completed_quizzes = $this->getStudentCompletedQuizHistory($student_id);

        foreach ($quizzes as $q) {
            if ($q['attempt_status'] !== 'completed') {
                $available_quizzes[] = $q;
            }
        }

        return [
            'class_name'        => $class_name,
            'section'           => $section,
            'available_quizzes' => $available_quizzes,
            'completed_quizzes' => $completed_quizzes
        ];
    }

    /**
     * Completed history belongs to the student attempt, not the student's
     * mutable current class/program placement.
     */
    public function getStudentCompletedQuizHistory(int $student_id): array {
        $stmt = $this->conn->prepare("SELECT q.*, (q.end_time <= NOW()) AS answers_released, s.subject_name,
                                            qa.id AS attempt_id, qa.status AS attempt_status, qa.completion_reason,
                                            qa.score, qa.submit_time, qa.violations_count,
                                            (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) AS question_count,
                                            (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id AND is_correct = 1) AS correct_count
                                     FROM quiz_attempts qa
                                     JOIN quizzes q ON q.id = qa.quiz_id AND q.institution_id = ?
                                     LEFT JOIN subjects s ON s.id = q.subject_id AND s.institution_id = q.institution_id
                                     WHERE qa.student_id = ? AND qa.status = 'completed'
                                     ORDER BY qa.submit_time DESC, qa.id DESC");
        if (!$stmt) return [];
        $stmt->bind_param('ii', $this->institution_id, $student_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) {
            $row['total_questions'] = (int)($row['question_count'] ?? 0);
            $row['pass_percentage'] = (int)($row['passing_percentage'] ?? 50);
            $row['pass_marks'] = (int)ceil(((int)$row['total_marks'] * $row['pass_percentage']) / 100);
            $row['percentage'] = ((int)$row['total_marks'] > 0)
                ? (((float)($row['score'] ?? 0) / (int)$row['total_marks']) * 100)
                : 0.0;
        }
        unset($row);
        return $rows;
    }

    /**
     * Resolve quiz ID from unique share token.
     */
    public function getQuizIdByToken(string $token): int {
        if (empty($token)) return 0;
        $stmt = $this->conn->prepare("SELECT id FROM quizzes WHERE token = ? AND institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $token, $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $res ? (int)$res['id'] : 0;
        }
        return 0;
    }

    /**
     * Fetch saved student answers for a specific quiz attempt.
     */
    public function getSavedAttemptAnswers(int $attemptId): array {
        $answers = [];
        if ($attemptId <= 0) return $answers;
        $stmt = $this->conn->prepare("SELECT ans.question_id, ans.selected_option FROM quiz_answers ans JOIN quiz_attempts qa ON qa.id = ans.attempt_id JOIN quizzes q ON q.id = qa.quiz_id WHERE ans.attempt_id = ? AND q.institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $attemptId, $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $answers[$r['question_id']] = $r['selected_option'];
            }
            $stmt->close();
        }
        return $answers;
    }

    /**
     * Get distinct active class names for filter dropdowns.
     */
    public function getActiveClassNames(): array {
        $configured = (new AcademicClassService($this->conn, $this->institution_id))->getActiveClasses();
        if ($configured) return array_column($configured, 'class_name');

        $classes = [];
        $stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name ASC");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                if (!empty($row['class_name'])) {
                    $classes[] = $row['class_name'];
                }
            }
            $stmt->close();
        }
        return $classes;
    }
}
