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

class QuizService {
    private mysqli $conn;
    private int $institution_id;
    private int $active_session_id;
    private int $user_id;

    public function __construct(mysqli $conn, int $institution_id, int $active_session_id = -1, int $user_id = 0) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->active_session_id = $active_session_id;
        $this->user_id = $user_id;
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
            $where[] = "(q.session_id = ? OR q.session_id = 0 OR q.session_id IS NULL)";
            $params[] = $this->active_session_id;
            $types .= "i";
        }

        if ($is_restricted && !empty($user_tech_ids)) {
            $placeholders = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $where[] = "(q.technology_id IS NULL OR q.technology_id = 0 OR q.technology_id IN ($placeholders))";
            $params = array_merge($params, $user_tech_ids);
            $types .= str_repeat('i', count($user_tech_ids));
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
                       (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as question_count,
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
                // Compute status relative to current timestamp
                $now = date('Y-m-d H:i:s');
                if ($now < $r['start_time']) {
                    $r['status_label'] = 'Upcoming';
                    $r['status_badge'] = 'info';
                } elseif ($now > $r['end_time']) {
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
    public function getQuizById(int $quiz_id): ?array {
        $stmt = $this->conn->prepare("SELECT q.*, s.subject_name, d.name as department_name, t.name as technology_name
                                      FROM quizzes q
                                      LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                                      LEFT JOIN departments d ON q.department_id = d.id AND d.institution_id = q.institution_id
                                      LEFT JOIN technologies t ON q.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = q.institution_id)
                                      WHERE q.id = ? AND q.institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $quiz_id, $this->institution_id);
        $stmt->execute();
        $quiz = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $quiz ?: null;
    }

    /**
     * Fetch questions for a quiz
     */
    public function getQuizQuestions(int $quiz_id): array {
        $stmt = $this->conn->prepare("SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY id ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $quiz_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $questions = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $questions;
    }

    /**
     * Create or Update a Quiz with full ACID transaction for Questions synchronization
     */
    public function saveQuiz(array $quizData, array $questions, ?int $edit_id = null): int {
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
            $session_id = $this->active_session_id > 0 ? $this->active_session_id : ($quizData['session_id'] ?? null);

            // Compute total marks from questions
            $total_marks = 0;
            foreach ($questions as $q) {
                $total_marks += intval($q['marks'] ?? 1);
            }

            if ($edit_id && $edit_id > 0) {
                // Update Quiz
                $stmt = $this->conn->prepare("UPDATE quizzes SET class_name=?, department_id=?, technology_id=?, section=?, subject_id=?, title=?, description=?, start_time=?, end_time=?, duration_minutes=?, total_marks=?, passing_percentage=? WHERE id=? AND institution_id=?");
                if (!$stmt) throw new Exception("Prepare failed: " . $this->conn->error);
                $stmt->bind_param("siisissssiiiii", $class_name, $dept_id, $tech_id, $section, $subject_id, $title, $description, $start_time, $end_time, $duration, $total_marks, $passing_percentage, $edit_id, $this->institution_id);
                if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
                $stmt->close();
                $quiz_id = $edit_id;
            } else {
                // Create New Quiz with unique token
                $token = bin2hex(random_bytes(16));
                $stmt = $this->conn->prepare("INSERT INTO quizzes (token, institution_id, session_id, department_id, technology_id, section, class_name, subject_id, title, description, start_time, end_time, duration_minutes, total_marks, passing_percentage) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmt) throw new Exception("Prepare failed: " . $this->conn->error);
                $stmt->bind_param("siiiiissssssiii", $token, $this->institution_id, $session_id, $dept_id, $tech_id, $section, $class_name, $subject_id, $title, $description, $start_time, $end_time, $duration, $total_marks, $passing_percentage);
                if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
                $quiz_id = $this->conn->insert_id;
                $stmt->close();
            }

            // Sync Questions (Detect deletions, update existing, insert new)
            $existing_ids = [];
            if ($edit_id) {
                $e_stmt = $this->conn->prepare("SELECT id FROM quiz_questions WHERE quiz_id = ?");
                $e_stmt->bind_param("i", $quiz_id);
                $e_stmt->execute();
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
                    $u_stmt->bind_param("ssssssiii", $q_text, $opt_a, $opt_b, $opt_c, $opt_d, $correct, $marks, $q_id, $quiz_id);
                    $u_stmt->execute();
                    $u_stmt->close();
                } else {
                    // Insert
                    $i_stmt = $this->conn->prepare("INSERT INTO quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $i_stmt->bind_param("issssssi", $quiz_id, $q_text, $opt_a, $opt_b, $opt_c, $opt_d, $correct, $marks);
                    $i_stmt->execute();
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
                    $del_types = str_repeat('i', count($to_delete)) . 'i';
                    $del_params = array_merge(array_values($to_delete), [$quiz_id]);
                    $del_stmt->bind_param($del_types, ...$del_params);
                    $del_stmt->execute();
                    $del_stmt->close();
                }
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
        if ($is_restricted) {
            $chk = $this->conn->prepare("SELECT technology_id FROM quizzes WHERE id = ? AND institution_id = ?");
            $chk->bind_param("ii", $quiz_id, $this->institution_id);
            $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$row || !in_array(intval($row['technology_id']), $user_tech_ids, true)) {
                return false;
            }
        }

        $stmt = $this->conn->prepare("DELETE FROM quizzes WHERE id = ? AND institution_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $quiz_id, $this->institution_id);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. STUDENT EXAM ENGINE & REAL-TIME ATTEMPTS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Fetch quizzes available for a student
     */
    public function getStudentQuizzes(int $student_id, string $class_name, int $session_id, string $section = '', int $dept_id = 0, int $tech_id = 0): array {
        $sql = "SELECT q.*, s.subject_name,
                       qa.id as attempt_id, qa.status as attempt_status, qa.score, qa.violations_count,
                       (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as question_count,
                       (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id AND is_correct = 1) as correct_count
                FROM quizzes q
                LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id AND qa.student_id = ?
                WHERE q.institution_id = ? AND q.class_name = ? AND (q.session_id = ? OR q.session_id = 0 OR q.session_id IS NULL)
                  AND (q.section = ? OR q.section = '' OR q.section = '0' OR q.section IS NULL)
                  AND (q.department_id = ? OR q.department_id IS NULL OR q.department_id = 0)
                  AND (q.technology_id = ? OR q.technology_id IS NULL OR q.technology_id = 0)
                ORDER BY q.start_time DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("iisisii", $student_id, $this->institution_id, $class_name, $session_id, $section, $dept_id, $tech_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $quizzes = [];
        $now = date('Y-m-d H:i:s');

        while ($row = $res->fetch_assoc()) {
            $start = $row['start_time'];
            $end = $row['end_time'];

            if ($row['attempt_status'] === 'completed') {
                $percentage = ($row['total_marks'] > 0) ? (($row['score'] / $row['total_marks']) * 100) : 0;
                $passing = $row['passing_percentage'] ?? 50;
                $row['display_status'] = ($percentage >= $passing) ? 'Passed' : 'Failed';
                $row['display_class'] = ($percentage >= $passing) ? 'success' : 'danger';
            } elseif ($row['attempt_status'] === 'ongoing') {
                if ($now > $end) {
                    $row['display_status'] = 'Expired';
                    $row['display_class'] = 'danger';
                } else {
                    $row['display_status'] = 'Resume';
                    $row['display_class'] = 'warning';
                }
            } elseif ($now < $start) {
                $row['display_status'] = 'Upcoming';
                $row['display_class'] = 'info';
            } elseif ($now > $end) {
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
    public function startOrResumeAttempt(int $quiz_id, int $student_id): array {
        $quiz = $this->getQuizById($quiz_id);
        if (!$quiz) {
            return ['status' => 'error', 'message' => 'Quiz not found'];
        }

        $now = date('Y-m-d H:i:s');
        if ($now < $quiz['start_time']) {
            return ['status' => 'error', 'message' => 'This quiz has not started yet.'];
        }
        if ($now > $quiz['end_time']) {
            return ['status' => 'error', 'message' => 'This quiz has already expired.'];
        }

        // Check for existing attempt
        $stmt = $this->conn->prepare("SELECT * FROM quiz_attempts WHERE quiz_id = ? AND student_id = ?");
        $stmt->bind_param("ii", $quiz_id, $student_id);
        $stmt->execute();
        $attempt = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($attempt) {
            if ($attempt['status'] === 'completed') {
                return ['status' => 'completed', 'attempt' => $attempt, 'quiz' => $quiz];
            }
            return ['status' => 'ongoing', 'attempt' => $attempt, 'quiz' => $quiz];
        }

        // Create new attempt
        $duration = intval($quiz['duration_minutes'] ?? 30);
        $start_time = date('Y-m-d H:i:s');
        $end_time = date('Y-m-d H:i:s', strtotime("+$duration minutes"));

        // If quiz end_time is sooner than duration end_time, clamp it
        if ($end_time > $quiz['end_time']) {
            $end_time = $quiz['end_time'];
        }

        $stmt = $this->conn->prepare("INSERT INTO quiz_attempts (quiz_id, student_id, status, start_time, end_time, violations_count) VALUES (?, ?, 'ongoing', ?, ?, 0)");
        $stmt->bind_param("iiss", $quiz_id, $student_id, $start_time, $end_time);
        $stmt->execute();
        $attempt_id = $this->conn->insert_id;
        $stmt->close();

        $attempt = [
            'id' => $attempt_id,
            'quiz_id' => $quiz_id,
            'student_id' => $student_id,
            'status' => 'ongoing',
            'start_time' => $start_time,
            'end_time' => $end_time,
            'violations_count' => 0
        ];

        return ['status' => 'ongoing', 'attempt' => $attempt, 'quiz' => $quiz];
    }

    /**
     * Save question answer in real-time
     */
    public function saveQuestionAnswer(int $attempt_id, int $student_id, int $question_id, string $option): array {
        // Validate attempt ownership
        $chk = $this->conn->prepare("SELECT qa.id, qa.status FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $chk->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
        $chk->execute();
        $att = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$att || $att['status'] !== 'ongoing') {
            return ['status' => 'error', 'message' => 'Invalid or completed attempt'];
        }

        $option = strtoupper(trim($option));
        if (!in_array($option, ['A', 'B', 'C', 'D'], true)) {
            return ['status' => 'error', 'message' => 'Invalid option format'];
        }

        // Verify question & determine correctness
        $q_stmt = $this->conn->prepare("SELECT qq.correct_option FROM quiz_questions qq JOIN quiz_attempts qa ON qa.quiz_id = qq.quiz_id JOIN quizzes q ON q.id = qa.quiz_id WHERE qq.id = ? AND qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $q_stmt->bind_param("iiii", $question_id, $attempt_id, $student_id, $this->institution_id);
        $q_stmt->execute();
        $q_res = $q_stmt->get_result()->fetch_assoc();
        $q_stmt->close();

        if (!$q_res) {
            return ['status' => 'error', 'message' => 'Question not found'];
        }

        $is_correct = ($q_res['correct_option'] === $option) ? 1 : 0;

        $stmt = $this->conn->prepare("INSERT INTO quiz_answers (attempt_id, question_id, selected_option, is_correct) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE selected_option = VALUES(selected_option), is_correct = VALUES(is_correct)");
        $stmt->bind_param("iisi", $attempt_id, $question_id, $option, $is_correct);
        $res = $stmt->execute();
        $stmt->close();

        return $res ? ['status' => 'success'] : ['status' => 'error', 'message' => 'Database error'];
    }

    /**
     * Record Anti-Cheat tab-switch / window blur violation
     */
    public function recordViolation(int $attempt_id, int $student_id): array {
        $stmt = $this->conn->prepare("UPDATE quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id SET qa.violations_count = qa.violations_count + 1 WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $stmt->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
        $stmt->execute();
        $stmt->close();

        // Get updated count and violation limit
        $chk = $this->conn->prepare("SELECT qa.violations_count, q.violation_limit FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $chk->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();

        $violations = intval($row['violations_count'] ?? 0);
        $limit = intval($row['violation_limit'] ?? 3);

        $disqualified = ($limit > 0 && $violations >= $limit);
        if ($disqualified) {
            $this->submitQuizAttempt($attempt_id, $student_id, true);
        }

        return [
            'status' => 'success',
            'violations_count' => $violations,
            'violation_limit' => $limit,
            'disqualified' => $disqualified
        ];
    }

    /**
     * Toggle flag on question for review
     */
    public function toggleQuestionFlag(int $attempt_id, int $student_id, int $question_id): array {
        $chk = $this->conn->prepare("SELECT qa.id FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id JOIN quiz_questions qq ON qq.quiz_id = q.id WHERE qa.id = ? AND qa.student_id = ? AND qq.id = ? AND q.institution_id = ?");
        $chk->bind_param("iiii", $attempt_id, $student_id, $question_id, $this->institution_id);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $chk->close();
            return ['status' => 'error', 'message' => 'Unauthorized'];
        }
        $chk->close();

        $stmt = $this->conn->prepare("INSERT INTO quiz_answers (attempt_id, question_id, is_flagged) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_flagged = IF(is_flagged = 1, 0, 1)");
        $stmt->bind_param("ii", $attempt_id, $question_id);
        $res = $stmt->execute();
        $stmt->close();

        return $res ? ['status' => 'success'] : ['status' => 'error'];
    }

    /**
     * Submit and auto-grade a Quiz Attempt
     */
    public function submitQuizAttempt(int $attempt_id, int $student_id, bool $forced_timeout = false): array {
        $chk = $this->conn->prepare("SELECT qa.*, q.total_marks, q.passing_percentage FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $chk->bind_param("iii", $attempt_id, $student_id, $this->institution_id);
        $chk->execute();
        $attempt = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$attempt) {
            return ['status' => 'error', 'message' => 'Attempt not found'];
        }

        if ($attempt['status'] === 'completed') {
            return ['status' => 'success', 'message' => 'Already submitted', 'score' => $attempt['score']];
        }

        // Calculate total score based on correct questions and marks
        $score_sql = "SELECT COALESCE(SUM(qq.marks), 0) as earned_score
                      FROM quiz_answers qa
                      JOIN quiz_questions qq ON qa.question_id = qq.id
                      WHERE qa.attempt_id = ? AND qa.is_correct = 1";
        $s_stmt = $this->conn->prepare($score_sql);
        $s_stmt->bind_param("i", $attempt_id);
        $s_stmt->execute();
        $score = floatval($s_stmt->get_result()->fetch_assoc()['earned_score'] ?? 0);
        $s_stmt->close();

        $submit_time = date('Y-m-d H:i:s');
        $upd = $this->conn->prepare("UPDATE quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id SET qa.status = 'completed', qa.score = ?, qa.submit_time = ? WHERE qa.id = ? AND qa.student_id = ? AND q.institution_id = ?");
        $upd->bind_param("dsiii", $score, $submit_time, $attempt_id, $student_id, $this->institution_id);
        $upd->execute();
        $upd->close();

        $total_marks = floatval($attempt['total_marks'] ?? 1);
        $percentage = ($total_marks > 0) ? (($score / $total_marks) * 100) : 0;
        $passed = ($percentage >= ($attempt['passing_percentage'] ?? 50));

        return [
            'status' => 'success',
            'score' => $score,
            'total_marks' => $total_marks,
            'percentage' => round($percentage, 1),
            'passed' => $passed,
            'forced_timeout' => $forced_timeout
        ];
    }

    /**
     * Get Student Attempt Review (Questions, Selected vs Correct options)
     */
    public function getStudentAttemptReview(int $attempt_id, int $student_id): ?array {
        $stmt = $this->conn->prepare("SELECT qa.*, q.title, q.description, q.total_marks, q.passing_percentage, q.duration_minutes, s.subject_name
                                      FROM quiz_attempts qa
                                      JOIN quizzes q ON qa.quiz_id = q.id
                                      LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                                      WHERE qa.id = ? AND (qa.student_id = ? OR ? = 0) AND q.institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("iiii", $attempt_id, $student_id, $student_id, $this->institution_id);
        $stmt->execute();
        $attempt = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$attempt) return null;

        // Fetch Questions with student answers
        $q_sql = "SELECT qq.*, ans.selected_option, ans.is_correct, ans.is_flagged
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
        return $attempt;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. ANALYTICS & RESULTS DASHBOARD
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Get aggregate statistics for a quiz
     */
    public function getQuizAnalytics(int $quiz_id): array {
        $stats = [
            'total_attempts' => 0,
            'completed' => 0,
            'passed' => 0,
            'failed' => 0,
            'avg_score' => 0,
            'highest_score' => 0,
            'lowest_score' => 0,
            'pass_rate' => 0
        ];

        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as total_attempts,
                   SUM(CASE WHEN qa.status = 'completed' THEN 1 ELSE 0 END) as completed,
                   AVG(CASE WHEN qa.status = 'completed' THEN qa.score ELSE NULL END) as avg_score,
                   MAX(CASE WHEN qa.status = 'completed' THEN qa.score ELSE NULL END) as highest_score,
                   MIN(CASE WHEN qa.status = 'completed' THEN qa.score ELSE NULL END) as lowest_score
            FROM quiz_attempts qa
            JOIN quizzes q ON qa.quiz_id = q.id
            WHERE qa.quiz_id = ? AND q.institution_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("ii", $quiz_id, $this->institution_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $stats['total_attempts'] = intval($row['total_attempts'] ?? 0);
                $stats['completed'] = intval($row['completed'] ?? 0);
                $stats['avg_score'] = round(floatval($row['avg_score'] ?? 0), 1);
                $stats['highest_score'] = floatval($row['highest_score'] ?? 0);
                $stats['lowest_score'] = floatval($row['lowest_score'] ?? 0);
            }
        }

        // Pass / Fail distribution
        $quiz = $this->getQuizById($quiz_id);
        $passing_pct = intval($quiz['passing_percentage'] ?? 50);
        $total_marks = max(1, intval($quiz['total_marks'] ?? 1));
        $passing_marks = ($total_marks * $passing_pct) / 100;

        $p_stmt = $this->conn->prepare("SELECT COUNT(*) as passed FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE qa.quiz_id = ? AND q.institution_id = ? AND qa.status = 'completed' AND qa.score >= ?");
        if ($p_stmt) {
            $p_stmt->bind_param("iid", $quiz_id, $this->institution_id, $passing_marks);
            $p_stmt->execute();
            $stats['passed'] = intval($p_stmt->get_result()->fetch_assoc()['passed'] ?? 0);
            $stats['failed'] = max(0, $stats['completed'] - $stats['passed']);
            $stats['pass_rate'] = ($stats['completed'] > 0) ? round(($stats['passed'] / $stats['completed']) * 100, 1) : 0;
            $p_stmt->close();
        }

        return $stats;
    }

    /**
     * Get paginated student submissions for a quiz
     */
    public function getStudentAttempts(int $quiz_id, array $filters = [], int $page = 1, int $limit = 25): array {
        $offset = ($page - 1) * $limit;
        $where = ["qa.quiz_id = ?", "q.institution_id = ?"];
        $params = [$quiz_id, $this->institution_id];
        $types = "ii";

        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $where[] = "(s.name LIKE ? OR s.roll_no LIKE ?)";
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
        $countSql = "SELECT COUNT(*) as total
                     FROM quiz_attempts qa
                     JOIN quizzes q ON qa.quiz_id = q.id
                     JOIN students s ON qa.student_id = s.id AND s.institution_id = q.institution_id
                     WHERE $whereClause";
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
        $sql = "SELECT qa.*, s.name as student_name, s.roll_no, s.student_image, s.class_name, s.section,
                       (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id AND is_correct = 1) as correct_answers,
                       (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id) as answered_count
                FROM quiz_attempts qa
                JOIN quizzes q ON qa.quiz_id = q.id
                JOIN students s ON qa.student_id = s.id AND s.institution_id = q.institution_id
                WHERE $whereClause
                ORDER BY qa.score DESC, qa.submit_time ASC
                LIMIT ? OFFSET ?";
        
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";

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
    public function deleteAttempts(array $attempt_ids, int $quiz_id): bool {
        if (empty($attempt_ids)) return false;

        $placeholders = implode(',', array_fill(0, count($attempt_ids), '?'));
        $types = str_repeat('i', count($attempt_ids)) . 'ii';
        $params = array_merge($attempt_ids, [$quiz_id, $this->institution_id]);

        $stmt = $this->conn->prepare("DELETE qa FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE qa.id IN ($placeholders) AND qa.quiz_id = ? AND q.institution_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param($types, ...$params);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }

    /**
     * Retrieve active class names for institution
     */
    public function getClasses(): array {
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

    /**
     * Retrieve departments with technology programs
     */
    public function getDepartmentsWithPrograms(): array {
        $departments = [];
        $dept_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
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

        $prog_stmt = $this->conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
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
        $stmt = $this->conn->prepare("SELECT id, subject_name FROM subjects WHERE institution_id = ? ORDER BY subject_name ASC");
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
        $stmt = $this->conn->prepare("
            SELECT ut.technology_id
            FROM user_technologies ut
            JOIN users u ON ut.user_id = u.id
            JOIN technologies t ON ut.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = u.institution_id)
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = u.institution_id
            WHERE ut.user_id = ? AND u.institution_id = ?
        ");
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
        $stmt = $this->conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ? AND institution_id = ?");
        $student_data = [];
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $this->institution_id);
            $stmt->execute();
            $student_data = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();
        }

        $class_name      = $student_data['class_name'] ?? '';
        $section         = $student_data['section'] ?? '';
        $session_id      = (int)($student_data['session_id'] ?? 0);
        $student_dept_id = (int)($student_data['department_id'] ?? 0);
        $student_tech_id = (int)($student_data['technology_id'] ?? 0);

        $quizzes = $this->getStudentQuizzes($student_id, $class_name, $session_id, $section, $student_dept_id, $student_tech_id);

        $available_quizzes = [];
        $completed_quizzes = [];

        foreach ($quizzes as $q) {
            if ($q['attempt_status'] === 'completed') {
                $completed_quizzes[] = $q;
            } else {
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
        $stmt = $this->conn->prepare("SELECT question_id, selected_option FROM quiz_answers WHERE attempt_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $attemptId);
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
