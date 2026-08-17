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
}
