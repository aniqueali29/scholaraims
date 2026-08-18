<?php
/**
 * ScholarAIMS - Academic Performance & Gradebook Service
 * 
 * Provides business logic for student performance tracking:
 * - Session, technology, class, and section filter cascading
 * - Aggregate exam, quiz, and homework performance computation
 * - Weighted academic performance indexing and KPI analytics
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/performance_helper.php');

class PerformanceService {

    /**
     * Pre-fetch all filter dropdown options for performance analytics.
     */
    public static function getPerformanceFilterData(mysqli $conn, int $institution_id, array $institution): array {
        $sessions_list = [];
        $technologies  = [];
        $exam_types    = [];
        $classes       = [];
        $sections      = [];
        $all_students  = [];

        try {
            // Sessions
            $sess_query = "SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC";
            if ($stmt = $conn->prepare($sess_query)) {
                $stmt->bind_param("i", $institution_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $sessions_list[] = $row;
                }
                $stmt->close();
            }

            // Technologies
            $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                           FROM technologies t 
                           JOIN departments d ON t.dept_id = d.id 
                           WHERE d.institution_id = ? 
                           ORDER BY d.name, t.name";
            if ($stmt = $conn->prepare($tech_query)) {
                $stmt->bind_param("i", $institution_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $technologies[] = $row;
                }
                $stmt->close();
            }

            // Exam Types
            $et_query = "SELECT DISTINCT p.exam_type FROM performance p JOIN students s ON p.student_id = s.id WHERE s.institution_id = ? AND s.status = 'active'";
            $et_params = [$institution_id];
            $et_types = "i";
            
            if (($institution['active_session_id'] ?? 0) != -1) {
                $et_query .= " AND s.session_id = ?";
                $et_params[] = (int)$institution['active_session_id'];
                $et_types .= "i";
            }
            $et_query .= " ORDER BY exam_type ASC LIMIT 100";
            
            if ($stmt = $conn->prepare($et_query)) {
                $stmt->bind_param($et_types, ...$et_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $exam_types[] = $row['exam_type'];
                }
                $stmt->close();
            }

            // Classes
            $class_query = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
            $c_params = [$institution_id];
            $c_types = "i";

            if (($institution['active_session_id'] ?? 0) != -1) {
                $class_query .= " AND session_id = ?";
                $c_params[] = (int)$institution['active_session_id'];
                $c_types .= "i";
            }
            $class_query .= " ORDER BY class_name ASC LIMIT 100";

            if ($stmt = $conn->prepare($class_query)) {
                $stmt->bind_param($c_types, ...$c_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $classes[] = $row['class_name'];
                }
                $stmt->close();
            }

            // Sections
            $section_query = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' AND status='active'";
            $s_params = [$institution_id];
            $s_types = "i";

            if (($institution['active_session_id'] ?? 0) != -1) {
                $section_query .= " AND session_id = ?";
                $s_params[] = (int)$institution['active_session_id'];
                $s_types .= "i";
            }
            $section_query .= " ORDER BY section ASC LIMIT 100";

            if ($stmt = $conn->prepare($section_query)) {
                $stmt->bind_param($s_types, ...$s_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $sections[] = $row['section'];
                }
                $stmt->close();
            }

            // Students
            $student_query = "SELECT id, name, roll_no FROM students WHERE institution_id = ? AND status='active'";
            $st_params = [$institution_id];
            $st_types = "i";

            if (($institution['active_session_id'] ?? 0) != -1) {
                $student_query .= " AND session_id = ?";
                $st_params[] = (int)$institution['active_session_id'];
                $st_types .= "i";
            }
            $student_query .= " ORDER BY name ASC LIMIT 500";

            if ($stmt = $conn->prepare($student_query)) {
                $stmt->bind_param($st_types, ...$st_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $all_students[] = $row;
                }
                $stmt->close();
            }
        } catch (Throwable $e) {
            error_log("PerformanceService Error: " . $e->getMessage());
        }

        return [
            'sessions_list' => $sessions_list,
            'technologies'  => $technologies,
            'exam_types'    => $exam_types,
            'classes'       => $classes,
            'sections'      => $sections,
            'all_students'  => $all_students
        ];
    }

    /**
     * Compute comprehensive 360° Academic, Attendance, and Billing Dossier for a Student
     */
    public static function getStudentPerformanceDossier(mysqli $conn, int $student_id, int $institution_id): ?array {
        // 1. Student demographic profile
        $stmt = $conn->prepare("SELECT * FROM students WHERE id = ? AND institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $student_id, $institution_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) return null;

        $student_class = $student['class_name'] ?? '';

        // 2. Attendance statistics (Global Attendance)
        $attendance_query = "SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) as excused
            FROM global_attendance 
            WHERE student_id = ? AND institution_id = ?";
        $att_stmt = $conn->prepare($attendance_query);
        $att_stmt->bind_param("ii", $student_id, $institution_id);
        $att_stmt->execute();
        $attendance_stats = $att_stmt->get_result()->fetch_assoc() ?: ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        $att_stmt->close();

        $attendance_percentage = (int)$attendance_stats['total_days'] > 0 
            ? round((((int)$attendance_stats['present'] + (int)$attendance_stats['late']) / (int)$attendance_stats['total_days']) * 100, 1) 
            : 0.0;

        // 3. Academic performance statistics
        $perf_query = "SELECT 
            COUNT(*) as total_exams,
            AVG(percentage) as avg_percentage,
            MAX(percentage) as max_percentage,
            MIN(percentage) as min_percentage
            FROM performance 
            WHERE student_id = ?";
        $perf_stmt = $conn->prepare($perf_query);
        $perf_stmt->bind_param("i", $student_id);
        $perf_stmt->execute();
        $perf_stats = $perf_stmt->get_result()->fetch_assoc() ?: ['total_exams' => 0, 'avg_percentage' => 0.0, 'max_percentage' => 0.0, 'min_percentage' => 0.0];
        $perf_stmt->close();

        // 4. Subject-wise performance breakdown
        $subject_perf = [];
        $subj_query = "SELECT 
            s.subject_name,
            AVG(p.percentage) as avg_percentage,
            COUNT(*) as exam_count,
            MAX(p.percentage) as max_percentage,
            MIN(p.percentage) as min_percentage
            FROM performance p
            JOIN subjects s ON p.subject_id = s.id
            WHERE p.student_id = ?
            GROUP BY s.id, s.subject_name
            ORDER BY avg_percentage DESC";
        $subj_stmt = $conn->prepare($subj_query);
        $subj_stmt->bind_param("i", $student_id);
        $subj_stmt->execute();
        $s_res = $subj_stmt->get_result();
        while ($row = $s_res->fetch_assoc()) {
            $subject_perf[] = $row;
        }
        $subj_stmt->close();

        // 5. Recent exam results (top 10)
        $recent_performance = [];
        $recent_perf_query = "SELECT p.*, s.subject_name 
                              FROM performance p
                              JOIN subjects s ON p.subject_id = s.id
                              WHERE p.student_id = ?
                              ORDER BY p.exam_date DESC, p.created_at DESC
                              LIMIT 10";
        $r_stmt = $conn->prepare($recent_perf_query);
        $r_stmt->bind_param("i", $student_id);
        $r_stmt->execute();
        $r_res = $r_stmt->get_result();
        while ($row = $r_res->fetch_assoc()) {
            $recent_performance[] = $row;
        }
        $r_stmt->close();

        // 6. Recent Homework
        $homework_list = [];
        if ($student_class) {
            $hw_q = "SELECT h.*, s.subject_name FROM homework h 
                     LEFT JOIN subjects s ON h.subject_id = s.id
                     WHERE h.institution_id = ? AND h.class_name = ? 
                     ORDER BY h.due_date DESC LIMIT 5";
            $hw_stmt = $conn->prepare($hw_q);
            $hw_stmt->bind_param("is", $institution_id, $student_class);
            $hw_stmt->execute();
            $h_res = $hw_stmt->get_result();
            while ($row = $h_res->fetch_assoc()) $homework_list[] = $row;
            $hw_stmt->close();
        }

        // 7. Recent Quizzes
        $quizzes_list = [];
        if ($student_class) {
            $quiz_q = "SELECT q.*, s.subject_name 
                       FROM quizzes q 
                       LEFT JOIN subjects s ON q.subject_id = s.id
                       WHERE q.institution_id = ? AND q.class_name = ?
                       ORDER BY q.start_time DESC LIMIT 5";
            $q_stmt = $conn->prepare($quiz_q);
            $q_stmt->bind_param("is", $institution_id, $student_class);
            $q_stmt->execute();
            $q_res = $q_stmt->get_result();
            while ($row = $q_res->fetch_assoc()) $quizzes_list[] = $row;
            $q_stmt->close();
        }

        // 8. Class Rank
        $class_rank = '-';
        $total_students_in_class = 0;
        if ($student_class) {
            $rank_q = "SELECT p.student_id, AVG(p.percentage) as agg_score 
                       FROM performance p
                       JOIN students s ON p.student_id = s.id
                       WHERE s.class_name = ? AND s.institution_id = ? AND s.status = 'active'
                       GROUP BY p.student_id
                       ORDER BY agg_score DESC";
            $rk_stmt = $conn->prepare($rank_q);
            $rk_stmt->bind_param("si", $student_class, $institution_id);
            $rk_stmt->execute();
            $rk_res = $rk_stmt->get_result();
            
            $rank_counter = 1;
            $found = false;
            $total_students_in_class = $rk_res->num_rows;
            
            while ($row = $rk_res->fetch_assoc()) {
                if ((int)$row['student_id'] === $student_id) {
                    $class_rank = $rank_counter;
                    $found = true;
                    break;
                }
                $rank_counter++;
            }
            $rk_stmt->close();
            
            if (!$found && $total_students_in_class > 0) {
                $class_rank = 'N/A';
            }
        }

        // 9. Fee Summary
        $fee_summary = [
            'total_billed' => 0.0,
            'total_paid'   => 0.0,
            'balance'      => 0.0,
            'status'       => 'N/A'
        ];
        $fee_query = "SELECT 
            SUM(total_amount) as total_billed,
            SUM(paid_amount) as total_paid,
            SUM(total_amount - paid_amount) as balance
            FROM fee_invoices 
            WHERE student_id = ? AND institution_id = ?";
        $fee_stmt = $conn->prepare($fee_query);
        $fee_stmt->bind_param("ii", $student_id, $institution_id);
        $fee_stmt->execute();
        $f_res = $fee_stmt->get_result()->fetch_assoc();
        if ($f_res && $f_res['total_billed'] !== null) {
            $fee_summary['total_billed'] = (float)$f_res['total_billed'];
            $fee_summary['total_paid']   = (float)$f_res['total_paid'];
            $fee_summary['balance']      = (float)$f_res['balance'];
            $fee_summary['status']       = ($fee_summary['balance'] <= 0) ? 'CLEAR' : 'PENDING';
        }
        $fee_stmt->close();

        // 10. Strongest & Weakest Subjects
        $strongest_subject = empty($subject_perf) ? null : $subject_perf[0];
        $weakest_subject = empty($subject_perf) ? null : end($subject_perf);

        // 11. Performance Trend Data
        $trend_labels = [];
        $trend_data = [];
        $trend_names = [];
        $trend_q = "SELECT percentage, exam_date, exam_name 
                    FROM performance 
                    WHERE student_id = ? 
                    ORDER BY exam_date ASC LIMIT 20";
        $t_stmt = $conn->prepare($trend_q);
        $t_stmt->bind_param("i", $student_id);
        $t_stmt->execute();
        $t_res = $t_stmt->get_result();
        while ($row = $t_res->fetch_assoc()) {
            $trend_labels[] = date('M d', strtotime($row['exam_date']));
            $trend_data[] = (float)$row['percentage'];
            $trend_names[] = $row['exam_name'] ?? 'Exam';
        }
        $t_stmt->close();

        // 12. Student Attachments from Registration Submission
        $attachments = [];
        $submission_id = 0;
        if (!empty($student['email'])) {
            $sub_stmt = $conn->prepare("SELECT s.id FROM reg_submissions s 
                                      JOIN reg_submission_data d ON s.id = d.submission_id 
                                      WHERE d.field_name = 'email' AND d.field_value = ? 
                                      ORDER BY s.created_at DESC LIMIT 1");
            $sub_stmt->bind_param("s", $student['email']);
            $sub_stmt->execute();
            $sub_res = $sub_stmt->get_result();
            if ($sub_row = $sub_res->fetch_assoc()) {
                $submission_id = (int)$sub_row['id'];
                
                $att_stmt = $conn->prepare("SELECT d.field_name, d.field_value, f.field_label 
                                           FROM reg_submission_data d 
                                           JOIN reg_form_fields f ON d.field_name = f.field_name 
                                           JOIN reg_form_steps s ON f.step_id = s.id 
                                           WHERE d.submission_id = ? AND s.inst_id = ? AND f.field_type = 'file' AND d.field_value != ''");
                $att_stmt->bind_param("ii", $submission_id, $institution_id);
                $att_stmt->execute();
                $att_res = $att_stmt->get_result();
                while ($att_row = $att_res->fetch_assoc()) {
                    $attachments[] = $att_row;
                }
                $att_stmt->close();
            }
            $sub_stmt->close();
        }

        return [
            'student'                 => $student,
            'attendance_stats'        => $attendance_stats,
            'attendance_percentage'   => $attendance_percentage,
            'perf_stats'              => $perf_stats,
            'subject_perf'            => $subject_perf,
            'recent_performance'      => $recent_performance,
            'homework_list'           => $homework_list,
            'quizzes_list'            => $quizzes_list,
            'class_rank'              => $class_rank,
            'total_students_in_class' => $total_students_in_class,
            'fee_summary'             => $fee_summary,
            'strongest_subject'       => $strongest_subject,
            'weakest_subject'         => $weakest_subject,
            'trend_labels'            => $trend_labels,
            'trend_data'              => $trend_data,
            'trend_names'             => $trend_names,
            'attachments'             => $attachments,
            'submission_id'           => $submission_id
        ];
    }

    /**
     * Compute Student Portal Performance view metrics (Exams, Quizzes, HW, Weighted index)
     */
    public static function getStudentPortalPerformance(mysqli $conn, int $student_id): array {
        // 1. Fetch exam records
        $exams = [];
        $exam_q = "SELECT p.*, s.subject_name 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id 
                   WHERE p.student_id = ? 
                   ORDER BY p.exam_date DESC";
        $stmt = $conn->prepare($exam_q);
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $exams[] = $row;
        $stmt->close();

        // 2. Chart Data (Average per Subject)
        $chart_data = ['labels' => [], 'data' => []];
        $subj_q = "SELECT s.subject_name, AVG(p.percentage) as avg_score 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id 
                   WHERE p.student_id = ? 
                   GROUP BY s.id";
        $stmt = $conn->prepare($subj_q);
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $chart_data['labels'][] = $row['subject_name'];
            $chart_data['data'][]   = round((float)$row['avg_score'], 1);
        }
        $stmt->close();

        // 3. Exam Avg
        $stmt = $conn->prepare("SELECT AVG(percentage) as avg FROM performance WHERE student_id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $exam_raw = $stmt->get_result()->fetch_assoc()['avg'];
        $stmt->close();

        // 4. Quiz Avg
        $stmt = $conn->prepare("SELECT AVG((qa.score / NULLIF(qz.total_marks, 0)) * 100) as avg 
                                FROM quiz_attempts qa JOIN quizzes qz ON qa.quiz_id = qz.id 
                                WHERE qa.student_id = ? AND qa.status = 'completed'");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $quiz_raw = $stmt->get_result()->fetch_assoc()['avg'];
        $stmt->close();

        // 5. Homework Avg
        $stmt = $conn->prepare("SELECT AVG(CAST(grade AS DECIMAL(10,2))) as avg 
                                FROM homework_submissions WHERE student_id = ? AND (status = 'approved' OR (grade IS NOT NULL AND grade != ''))");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $hw_raw = $stmt->get_result()->fetch_assoc()['avg'];
        $stmt->close();

        // Weighted Index
        $weights = [];
        $scores  = [];

        if ($exam_raw !== null) {
            $weights[] = 0.60;
            $scores[]  = floatval($exam_raw) * 0.60;
        }
        if ($quiz_raw !== null) {
            $weights[] = 0.25;
            $scores[]  = floatval($quiz_raw) * 0.25;
        }
        if ($hw_raw !== null) {
            $weights[] = 0.15;
            $scores[]  = floatval($hw_raw) * 0.15;
        }

        $sum_weights = array_sum($weights);
        $weighted_index = $sum_weights > 0 ? array_sum($scores) / $sum_weights : 0.0;

        return [
            'exams'          => $exams,
            'chart_data'     => $chart_data,
            'weighted_index' => (float)$weighted_index,
            'exam_avg'       => floatval($exam_raw ?? 0),
            'quiz_avg'       => floatval($quiz_raw ?? 0),
            'hw_avg'         => floatval($hw_raw ?? 0)
        ];
    }

    /**
     * Fetch aggregated student performance history across exams, homework, and quizzes.
     */
    public static function getPerformanceHistory(mysqli $conn, int $institutionId, array $filters, array $institution): array {
        $default_start = $institution['active_session_start'] ?? date('Y-01-01');
        $default_end   = $institution['active_session_end'] ?? date('Y-12-31');

        $session_id = intval($filters['session_id'] ?? -1);
        $start_date = !empty($filters['start_date']) ? $filters['start_date'] : $default_start;
        $end_date   = !empty($filters['end_date']) ? $filters['end_date'] : $default_end;

        // 1. Initial Format Check (SQL Injection & Malformed Protection)
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
            return ['success' => false, 'message' => 'Invalid date format. Use YYYY-MM-DD.'];
        }

        // 2. Semantic Validation (Real calendar dates)
        $f_start = DateTime::createFromFormat('Y-m-d', $start_date);
        $f_end   = DateTime::createFromFormat('Y-m-d', $end_date);
        
        if (!$f_start || $f_start->format('Y-m-d') !== $start_date || !$f_end || $f_end->format('Y-m-d') !== $end_date) {
            return ['success' => false, 'message' => 'Invalid calendar date provided.'];
        }

        // 3. Logical Order Check
        if ($f_start > $f_end) {
            return ['success' => false, 'message' => 'Start date must be before end date'];
        }

        // SESSION VALIDATION
        if ($session_id != -1) {
            $chk_sess = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
            if ($chk_sess) {
                $chk_sess->bind_param("ii", $session_id, $institutionId);
                $chk_sess->execute();
                if ($chk_sess->get_result()->num_rows === 0) {
                    $chk_sess->close();
                    return ['success' => false, 'message' => 'Invalid Session ID'];
                }
                $chk_sess->close();
            }
        }
        
        $exam_type = trim($filters['exam_type'] ?? '');
        $class_name = trim($filters['class_name'] ?? '');
        $section = trim($filters['section'] ?? '');
        $tech_id = intval($filters['technology_id'] ?? $filters['technology'] ?? 0);
        $student_id = intval($filters['student_id'] ?? 0);

        // 1. Build Base Where Clause
        $where = "s.institution_id = ? AND s.status = 'active'";
        $params = [$institutionId];
        $types = "i";

        if ($session_id != -1) {
            $where .= " AND s.session_id = ?";
            $params[] = $session_id;
            $types .= "i";
        }
        if (!empty($class_name)) {
            $where .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if (!empty($section)) {
            $where .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }
        if ($tech_id > 0) {
            $where .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($student_id > 0) {
            $verify = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
            if ($verify) {
                $verify->bind_param("ii", $student_id, $institutionId);
                $verify->execute();
                if ($verify->get_result()->num_rows === 0) {
                    $verify->close();
                    return ['success' => false, 'message' => 'Invalid student access'];
                }
                $verify->close();
            }

            $where .= " AND s.id = ?";
            $params[] = $student_id;
            $types .= "i";
        }

        $perf_where = "p.exam_date BETWEEN ? AND ? AND p.institution_id = ?";
        $perf_params = [$start_date, $end_date, $institutionId];
        $perf_types = "ssi";

        if (!empty($exam_type)) {
            $perf_where .= " AND p.exam_type = ?";
            $perf_params[] = $exam_type;
            $perf_types .= "s";
        }

        // 2. Fetch Student Aggregates (Optimized with JOINs)
        $query = "SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.username as student_token, 
                         COUNT(p.id) as exams_taken, 
                         COALESCE(AVG(p.percentage), 0) as avg_exam_score,
                         hw_stats.avg_hw_score,
                         quiz_stats.avg_quiz_score
                         
                  FROM students s
                  LEFT JOIN performance p ON s.id = p.student_id AND $perf_where
                  
                  LEFT JOIN (
                      SELECT hs.student_id, AVG(CAST(NULLIF(hs.grade, '') AS DECIMAL(10,2))) as avg_hw_score 
                      FROM homework_submissions hs 
                      JOIN homework h ON hs.homework_id = h.id
                      WHERE h.institution_id = ? AND (hs.status = 'approved' OR (hs.grade IS NOT NULL AND hs.grade != '')) AND hs.submitted_at BETWEEN ? AND ?
                      GROUP BY hs.student_id
                  ) hw_stats ON s.id = hw_stats.student_id
                  
                  LEFT JOIN (
                      SELECT qa.student_id, AVG((qa.score / NULLIF(qz.total_marks, 0)) * 100) as avg_quiz_score 
                      FROM quiz_attempts qa 
                      JOIN quizzes qz ON qa.quiz_id = qz.id 
                      WHERE qz.institution_id = ? AND qa.status = 'completed' AND qz.total_marks > 0
                      AND qa.submit_time BETWEEN ? AND ?
                      GROUP BY qa.student_id
                  ) quiz_stats ON s.id = quiz_stats.student_id

                  WHERE $where
                  GROUP BY s.id 
                  ORDER BY s.class_name, s.roll_no
                  LIMIT 2001";

        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Prepare failed: ' . $conn->error];
        }

        $sub_hw_params = [$institutionId, $start_date, $end_date];
        $sub_hw_types = "iss";
        $sub_quiz_params = [$institutionId, $start_date, $end_date];
        $sub_quiz_types = "iss";
        
        $all_params = array_merge($perf_params, $sub_hw_params, $sub_quiz_params, $params);
        $all_types = $perf_types . $sub_hw_types . $sub_quiz_types . $types;
        
        $stmt->bind_param($all_types, ...$all_params);
        $stmt->execute();
        $res = $stmt->get_result();
        
        $students = [];
        $total_weighted_pct = 0;
        $top_weighted_score = 0;
        $top_performer = 'N/A';
        
        $cat_stats = [
            'exam_sum' => 0, 'exam_count' => 0,
            'quiz_sum' => 0, 'quiz_count' => 0,
            'hw_sum' => 0, 'hw_count' => 0
        ];

        while ($row = $res->fetch_assoc()) {
            $exam_avg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
            $quiz_avg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
            $hw_avg = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;
            
            $weighted_score = calculateWeightedScore($exam_avg, $quiz_avg, $hw_avg);
             
            $row['weighted_score'] = $weighted_score;
            $row['avg_exam_score'] = $exam_avg !== null ? round($exam_avg, 1) : null;
            $row['avg_quiz_score'] = $quiz_avg !== null ? round($quiz_avg, 1) : null;
            $row['avg_hw_score'] = $hw_avg !== null ? round($hw_avg, 1) : null;
            
            $students[] = $row;
            
            if ($exam_avg > 0) { $cat_stats['exam_sum'] += $exam_avg; $cat_stats['exam_count']++; }
            if ($quiz_avg > 0) { $cat_stats['quiz_sum'] += $quiz_avg; $cat_stats['quiz_count']++; }
            if ($hw_avg > 0) { $cat_stats['hw_sum'] += $hw_avg; $cat_stats['hw_count']++; }
            
            if ($weighted_score > $top_weighted_score) {
                $top_weighted_score = $weighted_score;
                $top_performer = explode(' ', $row['name'])[0] . ' (' . round($weighted_score, 1) . '%)';
            }
            
            $total_weighted_pct += $weighted_score;
        }
        $stmt->close();

        // 3. Fetch Total Unique Exams (Date + Type)
        $exams_count_query = "SELECT COUNT(DISTINCT p.exam_date, p.exam_type) as total_exams 
                              FROM performance p 
                              JOIN students s ON p.student_id = s.id 
                              WHERE $where AND $perf_where";
        $stmt = $conn->prepare($exams_count_query);
        $count_types = $types . $perf_types;
        $count_params = array_merge($params, $perf_params);
        
        $total_exams = 0;
        if ($stmt) {
            $stmt->bind_param($count_types, ...$count_params);
            $stmt->execute();
            $total_exams = $stmt->get_result()->fetch_assoc()['total_exams'] ?? 0;
            $stmt->close();
        }

        return [
            'success' => true,
            'students' => $students,
            'stats' => [
                'avg' => $cat_stats['exam_count'] > 0 || $cat_stats['quiz_count'] > 0 || $cat_stats['hw_count'] > 0 
                         ? round($total_weighted_pct / max(1, count($students)), 1) : 0,
                'exam_avg' => $cat_stats['exam_count'] > 0 ? round($cat_stats['exam_sum'] / $cat_stats['exam_count'], 1) : 0,
                'quiz_avg' => $cat_stats['quiz_count'] > 0 ? round($cat_stats['quiz_sum'] / $cat_stats['quiz_count'], 1) : 0,
                'hw_avg' => $cat_stats['hw_count'] > 0 ? round($cat_stats['hw_sum'] / $cat_stats['hw_count'], 1) : 0,
                'total_exams' => (int)$total_exams,
                'top_performer' => $top_performer
            ]
        ];
    }

    /**
     * Fetch cascading dropdown filter options (technologies, classes, sections, students, and session dates).
     */
    public static function getSessionFilters(mysqli $conn, int $institutionId, array $filters): array {
        $session_id = intval($filters['session_id'] ?? -1);
        $class_name = trim($filters['class_name'] ?? '');
        $section    = trim($filters['section'] ?? '');
        $tech_id    = intval($filters['technology_id'] ?? 0);
        
        // 0. Fetch Technologies
        $technologies = [];
        $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                       FROM technologies t 
                       JOIN departments d ON t.dept_id = d.id 
                       WHERE d.institution_id = ? 
                       ORDER BY d.name, t.name";
        if ($stmt = $conn->prepare($tech_query)) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && $row = $result->fetch_assoc()) {
                $technologies[] = $row;
            }
            $stmt->close();
        }
        
        // 1. Fetch Classes
        $classes = [];
        $class_query = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
        $c_params = [$institutionId];
        $c_types = "i";
        if ($session_id != -1) {
            $class_query .= " AND session_id = ?";
            $c_params[] = $session_id;
            $c_types .= "i";
        }
        if ($tech_id > 0) {
            $class_query .= " AND technology_id = ?";
            $c_params[] = $tech_id;
            $c_types .= "i";
        }
        $class_query .= " ORDER BY class_name ASC";
        if ($stmt = $conn->prepare($class_query)) {
            $stmt->bind_param($c_types, ...$c_params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $classes[] = $row['class_name'];
            $stmt->close();
        }

        // 2. Fetch Sections
        $sections = [];
        $section_query = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' AND status='active'";
        $s_params = [$institutionId];
        $s_types = "i";
        if ($session_id != -1) {
            $section_query .= " AND session_id = ?";
            $s_params[] = $session_id;
            $s_types .= "i";
        }
        if (!empty($class_name)) {
            $section_query .= " AND class_name = ?";
            $s_params[] = $class_name;
            $s_types .= "s";
        }
        if ($tech_id > 0) {
            $section_query .= " AND technology_id = ?";
            $s_params[] = $tech_id;
            $s_types .= "i";
        }
        $section_query .= " ORDER BY section ASC";
        if ($stmt = $conn->prepare($section_query)) {
            $stmt->bind_param($s_types, ...$s_params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $sections[] = $row['section'];
            $stmt->close();
        }

        // 3. Fetch Student List
        $students = [];
        $student_query = "SELECT id, name FROM students WHERE institution_id = ? AND status='active'";
        $st_params = [$institutionId];
        $st_types = "i";
        if ($session_id != -1) {
            $student_query .= " AND session_id = ?";
            $st_params[] = $session_id;
            $st_types .= "i";
        }
        if (!empty($class_name)) {
            $student_query .= " AND class_name = ?";
            $st_params[] = $class_name;
            $st_types .= "s";
        }
        if (!empty($section)) {
            $student_query .= " AND section = ?";
            $st_params[] = $section;
            $st_types .= "s";
        }
        if ($tech_id > 0) {
            $student_query .= " AND technology_id = ?";
            $st_params[] = $tech_id;
            $st_types .= "i";
        }
        $student_query .= " ORDER BY name ASC";
        if ($stmt = $conn->prepare($student_query)) {
            $stmt->bind_param($st_types, ...$st_params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $students[] = $row;
            $stmt->close();
        }

        // 4. Fetch Date Range for selected session
        $dates = ['start' => date('Y-01-01'), 'end' => date('Y-12-31')];
        if ($session_id != -1) {
            $dt_q = "SELECT start_date, end_date FROM academic_sessions WHERE id = ? AND institution_id = ?";
            if ($stmt = $conn->prepare($dt_q)) {
                $stmt->bind_param("ii", $session_id, $institutionId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $dates['start'] = $row['start_date'];
                    $dates['end'] = $row['end_date'];
                }
                $stmt->close();
            }
        }

        return [
            'success' => true,
            'technologies' => $technologies,
            'classes' => $classes,
            'sections' => $sections,
            'students' => $students,
            'dates' => $dates
        ];
    }

    /**
     * Fetch academic performance data for CSV and PDF/Print exports.
     */
    public static function getPerformanceExportData(mysqli $conn, int $institutionId, array $filters): array {
        $sessionId = intval($filters['session_id'] ?? -1);
        $startDate = $filters['start_date'] ?? date('Y-01-01');
        $endDate   = $filters['end_date'] ?? date('Y-12-31');
        $examType  = trim($filters['exam_type'] ?? '');
        $className = trim($filters['class_name'] ?? '');
        $section   = trim($filters['section'] ?? '');
        $studentId = intval($filters['student_id'] ?? 0);

        if (strlen($className) > 50) $className = substr($className, 0, 50);
        if (strlen($section) > 20) $section = substr($section, 0, 20);
        if (strlen($examType) > 50) $examType = substr($examType, 0, 50);

        // Validate Session Ownership
        if ($sessionId !== -1) {
            $chkSess = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
            if ($chkSess) {
                $chkSess->bind_param("ii", $sessionId, $institutionId);
                $chkSess->execute();
                if ($chkSess->get_result()->num_rows === 0) {
                    $chkSess->close();
                    return ['success' => false, 'message' => "Invalid Session ID: $sessionId"];
                }
                $chkSess->close();
            }
        }

        // Validate Student Ownership
        if ($studentId > 0) {
            $verify = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
            if ($verify) {
                $verify->bind_param("ii", $studentId, $institutionId);
                $verify->execute();
                if ($verify->get_result()->num_rows === 0) {
                    $verify->close();
                    return ['success' => false, 'message' => 'Invalid student access'];
                }
                $verify->close();
            }
        }

        $where = "s.institution_id = ?";
        $params = [$institutionId];
        $types = "i";

        if ($sessionId !== -1) {
            $where .= " AND s.session_id = ?";
            $params[] = $sessionId;
            $types .= "i";
        }
        if (!empty($className)) {
            $where .= " AND s.class_name = ?";
            $params[] = $className;
            $types .= "s";
        }
        if (!empty($section)) {
            $where .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }
        if ($studentId > 0) {
            $where .= " AND s.id = ?";
            $params[] = $studentId;
            $types .= "i";
        }

        $perfWhere = "p.exam_date BETWEEN ? AND ? AND p.institution_id = ?";
        $perfParams = [$startDate, $endDate, $institutionId];
        $perfTypes = "ssi";

        if (!empty($examType)) {
            $perfWhere .= " AND p.exam_type = ?";
            $perfParams[] = $examType;
            $perfTypes .= "s";
        }

        $query = "SELECT s.id, s.roll_no, s.name as student_name, s.class_name, s.section, 
                         s.father_name, s.gender, s.dob, s.phone, s.address,
                         COUNT(p.id) as exams_taken,
                         COALESCE(AVG(p.percentage), 0) as avg_exam_score,
                         hw_stats.avg_hw_score,
                         quiz_stats.avg_quiz_score,
                         COALESCE(att_stats.att_percentage, 0) as att_percentage,
                         COALESCE(fee_stats.fee_balance, 0) as fee_balance
                  FROM students s
                  LEFT JOIN performance p ON s.id = p.student_id AND $perfWhere
                  LEFT JOIN (
                      SELECT student_id, 
                             COUNT(*) as total_att_days,
                             SUM(status = 'present') as present_days,
                             (SUM(status = 'present') / COUNT(*)) * 100 as att_percentage
                      FROM global_attendance
                      WHERE institution_id = ?
                      GROUP BY student_id
                  ) att_stats ON s.id = att_stats.student_id
                  LEFT JOIN (
                      SELECT student_id, SUM(total_amount - paid_amount) as fee_balance
                      FROM fee_invoices
                      WHERE institution_id = ?
                      GROUP BY student_id
                  ) fee_stats ON s.id = fee_stats.student_id
                  LEFT JOIN (
                      SELECT hs.student_id, AVG(CAST(NULLIF(hs.grade, '') AS DECIMAL(10,2))) as avg_hw_score 
                      FROM homework_submissions hs 
                      JOIN homework h ON hs.homework_id = h.id
                      WHERE (hs.status = 'approved' OR (hs.grade IS NOT NULL AND hs.grade != '')) AND hs.submitted_at BETWEEN ? AND ?
                      GROUP BY hs.student_id
                  ) hw_stats ON s.id = hw_stats.student_id
                  LEFT JOIN (
                      SELECT qa.student_id, AVG((qa.score / NULLIF(qz.total_marks, 0)) * 100) as avg_quiz_score 
                      FROM quiz_attempts qa 
                      JOIN quizzes qz ON qa.quiz_id = qz.id 
                      WHERE qa.status = 'completed' AND qz.total_marks > 0
                      AND qa.submit_time BETWEEN ? AND ?
                      GROUP BY qa.student_id
                  ) quiz_stats ON s.id = quiz_stats.student_id
                  WHERE $where
                  GROUP BY s.id 
                  ORDER BY s.class_name, s.roll_no
                  LIMIT 2001";

        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database prepare failed'];
        }

        $subHwParams = [$startDate, $endDate];
        $subQuizParams = [$startDate, $endDate];
        $subTypes = "ssss";

        $allParams = array_merge($perfParams, [$institutionId, $institutionId], $subHwParams, $subQuizParams, $params);
        $allTypes = $perfTypes . "ii" . $subTypes . $types;

        $stmt->bind_param($allTypes, ...$allParams);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $examAvg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
            $quizAvg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
            $hwAvg   = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;
            $row['weighted_index'] = calculateWeightedScore($examAvg, $quizAvg, $hwAvg);
            $rows[] = $row;
        }
        $stmt->close();

        $isSingleStudent = ($studentId > 0 && count($rows) === 1);
        $singleStudent = $isSingleStudent ? $rows[0] : null;

        return [
            'success' => true,
            'rows' => $rows,
            'is_single_student' => $isSingleStudent,
            'single_student' => $singleStudent
        ];
    }

    /**
     * Retrieve individual student detailed exam records.
     */
    public static function getStudentExamHistory(mysqli $conn, int $institutionId, int $studentId): array {
        $exams = [];
        $stmt = $conn->prepare("SELECT p.*, s.subject_name FROM performance p JOIN subjects s ON p.subject_id = s.id WHERE p.student_id = ? AND p.institution_id = ? ORDER BY p.exam_date DESC");
        if ($stmt) {
            $stmt->bind_param("ii", $studentId, $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $exams[] = $row;
            }
            $stmt->close();
        }
        return $exams;
    }

    /**
     * Stream CSV export directly to output buffer.
     */
    public static function streamPerformanceCsv(array $data, ?array $singleStudent = null, array $examHistory = []): void {
        $isSingle = ($singleStudent !== null);
        $filename = $isSingle ? "individual_report_" . $singleStudent['id'] . "_" . date('Y-m-d') . ".csv" : "unified_performance_" . date('Y-m-d_H-i') . ".csv";

        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');

        if ($isSingle) {
            fputcsv($output, ['INDIVIDUAL PERFORMANCE REPORT']);
            fputcsv($output, ['Generated', date('Y-m-d H:i')]);
            fputcsv($output, []);
            fputcsv($output, ['STUDENT DETAILS']);
            fputcsv($output, sanitizeCsvRow(['Name', $singleStudent['student_name']]));
            fputcsv($output, sanitizeCsvRow(['Roll No', $singleStudent['roll_no']]));
            fputcsv($output, sanitizeCsvRow(['Father Name', $singleStudent['father_name'] ?: '-']));
            fputcsv($output, sanitizeCsvRow(['Gender', $singleStudent['gender'] ?: '-']));
            fputcsv($output, sanitizeCsvRow(['DOB', $singleStudent['dob'] ?: '-']));
            fputcsv($output, sanitizeCsvRow(['Phone', $singleStudent['phone'] ?: '-']));
            fputcsv($output, sanitizeCsvRow(['Address', $singleStudent['address'] ?: '-']));
            fputcsv($output, sanitizeCsvRow(['Class/Section', $singleStudent['class_name'] . ' (' . ($singleStudent['section'] ?: '-') . ')']));
            fputcsv($output, []);

            fputcsv($output, ['OVERALL STATS']);
            fputcsv($output, sanitizeCsvRow(["Final Avg (Exams)", round(floatval($singleStudent['avg_exam_score'] ?? 0), 1) . '%']));
            fputcsv($output, sanitizeCsvRow(["Final Avg (Quizzes)", round(floatval($singleStudent['avg_quiz_score'] ?? 0), 1) . '%']));
            fputcsv($output, sanitizeCsvRow(["Final Avg (Homework)", round(floatval($singleStudent['avg_hw_score'] ?? 0), 1) . '%']));
            fputcsv($output, sanitizeCsvRow(["Attendance (%)", round(floatval($singleStudent['att_percentage'] ?? 0), 1) . '%']));
            fputcsv($output, sanitizeCsvRow(["Fee Balance", (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.') . " " . number_format(floatval($singleStudent['fee_balance'] ?? 0), 0)]));
            fputcsv($output, sanitizeCsvRow(["Weighted Index", $singleStudent['weighted_index'] . '%']));
            fputcsv($output, []);

            fputcsv($output, ['EXAM HISTORY']);
            fputcsv($output, ['Date', 'Type', 'Title', 'Subject', 'Marks/Total', 'Percentage', 'Grade']);
            foreach ($examHistory as $p) {
                fputcsv($output, sanitizeCsvRow([
                    $p['exam_date'], $p['exam_type'], $p['exam_name'], $p['subject_name'],
                    $p['marks_obtained'] . '/' . $p['total_marks'], round($p['percentage'], 1) . '%', $p['grade']
                ]));
            }
        } else {
            fputcsv($output, [
                'Student Name', 'Roll No', 'Father Name', 'Gender', 'DOB', 'Phone', 'Address', 
                'Class', 'Section', 'Exam Avg', 'Quiz Avg', 'HW Avg', 'Att. %', 'Fee Balance', 'Weighted Index'
            ]);

            foreach ($data as $row) {
                $examAvg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
                $quizAvg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
                $hwAvg   = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;

                $eStr = $examAvg !== null ? round($examAvg, 1) . '%' : 'N/A';
                $qStr = $quizAvg !== null ? round($quizAvg, 1) . '%' : 'N/A';
                $hStr = $hwAvg   !== null ? round($hwAvg, 1) . '%' : 'N/A';

                fputcsv($output, sanitizeCsvRow([
                    $row['student_name'], $row['roll_no'], $row['father_name'] ?: '-', $row['gender'] ?: '-', $row['dob'] ?: '-', $row['phone'] ?: '-', $row['address'] ?: '-', 
                    $row['class_name'], $row['section'] ?: '-', $eStr, $qStr, $hStr, round(floatval($row['att_percentage']), 1) . '%', 'Rs. ' . number_format($row['fee_balance'], 0), $row['weighted_index'] . '%'
                ]));
            }
        }
        fclose($output);
        exit;
    }

    /**
     * Helper for Grade Color and Label
     */
    public static function getGradeDetails(?float $percentage): array {
        if ($percentage === null) return ['grade' => '-', 'class' => 'grade-muted'];
        $pct = floatval($percentage);
        if ($pct >= 90) return ['grade' => 'A+', 'class' => 'grade-good'];
        if ($pct >= 80) return ['grade' => 'A', 'class' => 'grade-good'];
        if ($pct >= 70) return ['grade' => 'B', 'class' => 'grade-blue'];
        if ($pct >= 60) return ['grade' => 'C', 'class' => 'grade-warn'];
        if ($pct >= 50) return ['grade' => 'D', 'class' => 'grade-muted'];
        return ['grade' => 'F', 'class' => 'grade-bad'];
    }

    /**
     * Get complete student performance overview including exam history, subject averages, and weighted composite KPIs
     */
    public static function getStudentPerformanceOverview(mysqli $conn, int $student_id): array {
        // 1. Get Student Class for Breadcrumb
        $class_name = 'Class';
        $stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $class_name = $row['class_name'] ?? 'Class';
            $stmt->close();
        }

        // 2. Fetch exam records
        $exams = [];
        $exam_q = "SELECT p.*, s.subject_name 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id 
                   WHERE p.student_id = ? 
                   ORDER BY p.exam_date DESC";
        if ($stmt = $conn->prepare($exam_q)) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $exams[] = $row;
            }
            $stmt->close();
        }

        // 3. Prepare Chart Data (Average per Subject)
        $chart_data = ['labels' => [], 'data' => []];
        $subj_q = "SELECT s.subject_name, AVG(p.percentage) as avg_score 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id 
                   WHERE p.student_id = ? 
                   GROUP BY s.id";
        if ($stmt = $conn->prepare($subj_q)) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $chart_data['labels'][] = $row['subject_name'];
                $chart_data['data'][] = round(floatval($row['avg_score']), 1);
            }
            $stmt->close();
        }

        // 4. Exam Avg
        $exam_raw = null;
        if ($stmt = $conn->prepare("SELECT AVG(percentage) as avg FROM performance WHERE student_id = ?")) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $exam_raw = $stmt->get_result()->fetch_assoc()['avg'] ?? null;
            $stmt->close();
        }

        // 5. Quiz Avg
        $quiz_raw = null;
        $quiz_q = "SELECT AVG((qa.score / NULLIF(qz.total_marks, 0)) * 100) as avg 
                   FROM quiz_attempts qa JOIN quizzes qz ON qa.quiz_id = qz.id 
                   WHERE qa.student_id = ? AND qa.status = 'completed'";
        if ($stmt = $conn->prepare($quiz_q)) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $quiz_raw = $stmt->get_result()->fetch_assoc()['avg'] ?? null;
            $stmt->close();
        }

        // 6. Homework Avg
        $hw_raw = null;
        $hw_q = "SELECT AVG(CAST(grade AS DECIMAL(10,2))) as avg 
                 FROM homework_submissions WHERE student_id = ? AND (status = 'approved' OR (grade IS NOT NULL AND grade != ''))";
        if ($stmt = $conn->prepare($hw_q)) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $hw_raw = $stmt->get_result()->fetch_assoc()['avg'] ?? null;
            $stmt->close();
        }

        // 7. Dynamically distribute weights based on available categories
        $weights = [];
        $scores = [];

        if ($exam_raw !== null) {
            $weights[] = 0.60;
            $scores[] = floatval($exam_raw) * 0.60;
        }
        if ($quiz_raw !== null) {
            $weights[] = 0.25;
            $scores[] = floatval($quiz_raw) * 0.25;
        }
        if ($hw_raw !== null) {
            $weights[] = 0.15;
            $scores[] = floatval($hw_raw) * 0.15;
        }

        $sum_weights = array_sum($weights);
        $weighted_index = $sum_weights > 0 ? array_sum($scores) / $sum_weights : 0;

        return [
            'class_name'     => $class_name,
            'exams'          => $exams,
            'chart_data'     => $chart_data,
            'exam_avg'       => floatval($exam_raw ?? 0),
            'quiz_avg'       => floatval($quiz_raw ?? 0),
            'hw_avg'         => floatval($hw_raw ?? 0),
            'weighted_index' => floatval($weighted_index)
        ];
    }

    /**
     * Resolve target student ID by username token or integer student ID
     */
    public static function resolveStudentId(mysqli $conn, int $institution_id, ?string $token = null, int $sid = 0): int {
        if (!empty($token)) {
            $stmt = $conn->prepare("SELECT id FROM students WHERE username = ? AND institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("si", $token, $institution_id);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res) return (int)$res['id'];
            }
        }

        if ($sid > 0) {
            $stmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $sid, $institution_id);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res) return (int)$res['id'];
            }
        }

        return 0;
    }
}

if (!function_exists('getGradeDetails')) {
    function getGradeDetails($percentage) {
        return PerformanceService::getGradeDetails($percentage !== null ? floatval($percentage) : null);
    }
}


