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
require_once(__DIR__ . '/GradingEngine.php');

class PerformanceService {

    private static function getSubjectNamesByIds(mysqli $conn, array $subjectIds, int $institutionId = 0): array {
        $subjectIds = array_values(array_filter(array_map('intval', $subjectIds), static fn($id) => $id > 0));
        if (empty($subjectIds)) return [];

        $placeholders = implode(',', array_fill(0, count($subjectIds), '?'));
        $types = str_repeat('i', count($subjectIds));
        $params = $subjectIds;
        $scope = '';

        if ($institutionId > 0) {
            $scope = ' AND institution_id = ?';
            $types .= 'i';
            $params[] = $institutionId;
        }

        $subjectNames = [];
        $stmt = $conn->prepare("SELECT id, subject_name FROM subjects WHERE id IN ($placeholders)$scope");
        if (!$stmt) return $subjectNames;

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $subjectNames[(int)$row['id']] = $row['subject_name'];
        }
        $stmt->close();

        return $subjectNames;
    }

    public static function getActiveAssessmentEvents(mysqli $conn, int $institution_id, int $session_id, array $user_tech_ids = []): array {
        $events = [];
        $q = "SELECT e.*, c.name as category_name, c.weight_percentage as category_weight, s.name as scheme_name,
                     subj.subject_name, subj.class_name, subj.section, subj.technology_id
              FROM assessment_events e
              JOIN grading_categories c ON e.category_id = c.id
              JOIN grading_schemes s ON c.scheme_id = s.id
              JOIN subjects subj ON e.subject_id = subj.id AND subj.institution_id = e.institution_id
              WHERE e.institution_id = ? AND e.academic_session_id = ? AND e.status = 'Active'";
        $types = "ii";
        $params = [$institution_id, $session_id];
        
        if (!empty($user_tech_ids)) {
            $user_tech_ids = array_values(array_filter(array_map('intval', $user_tech_ids), static fn($id) => $id > 0));
            if (!empty($user_tech_ids)) {
                $placeholders = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $q .= " AND subj.technology_id IN ($placeholders)";
                $types .= str_repeat('i', count($user_tech_ids));
                array_push($params, ...$user_tech_ids);
            }
        }
        
        $q .= " ORDER BY e.created_at DESC";
        $stmt = $conn->prepare($q);
        if (!$stmt) return $events;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $events[] = $row;
        }
        $stmt->close();
        return $events;
    }

    public static function getEventRoster(mysqli $conn, int $institution_id, int $session_id, int $event_id, array $user_tech_ids = [], bool $isAdmin = false): array {
        $roster = [];
        
        // 1. Verify Event and get class/section scope
        $q = "SELECT e.*, subj.class_name, subj.section, subj.technology_id 
              FROM assessment_events e 
              JOIN subjects subj ON e.subject_id = subj.id AND subj.institution_id = e.institution_id
              WHERE e.id = ? AND e.institution_id = ? AND e.academic_session_id = ?";
        $types = "iii";
        $params = [$event_id, $institution_id, $session_id];
        
        if (!$isAdmin && !empty($user_tech_ids)) {
            $user_tech_ids = array_values(array_filter(array_map('intval', $user_tech_ids), static fn($id) => $id > 0));
            if (!empty($user_tech_ids)) {
                $placeholders = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $q .= " AND subj.technology_id IN ($placeholders)";
                $types .= str_repeat('i', count($user_tech_ids));
                array_push($params, ...$user_tech_ids);
            }
        }
        
        $stmt = $conn->prepare($q);
        if (!$stmt) return $roster;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $event = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if (!$event) return $roster; // Unauthorized or not found
        
        $className = $event['class_name'];
        $section = $event['section'];
        $techId = $event['technology_id'];
        
        // 2. Fetch Enrolled Students for this scope
        // Assuming students table has class_name, section, technology_id
        $qStud = "SELECT s.id, s.roll_no, s.name as student_name 
                  FROM students s 
                  WHERE s.institution_id = ? AND s.status = 'active'";
        $params = [$institution_id];
        $types = "i";
        
        if (!empty($className)) {
            $qStud .= " AND s.class_name = ?";
            $params[] = $className;
            $types .= "s";
        }
        if (!empty($section)) {
            $qStud .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }
        if (!empty($techId)) {
            $qStud .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= "i";
        }
        $qStud .= " ORDER BY s.roll_no ASC";
        
        $stmtS = $conn->prepare($qStud);
        $stmtS->bind_param($types, ...$params);
        $stmtS->execute();
        $studRes = $stmtS->get_result();
        
        $students = [];
        $studentIds = [];
        while ($row = $studRes->fetch_assoc()) {
            $students[$row['id']] = $row;
            $students[$row['id']]['existing_marks'] = null;
            $studentIds[] = $row['id'];
        }
        $stmtS->close();
        
        if (empty($studentIds)) return $roster;
        
        // 3. Fetch existing marks for these students
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $qMarks = "SELECT student_id, marks FROM performance WHERE assessment_event_id = ? AND institution_id = ? AND student_id IN ($placeholders)";
        $stmtM = $conn->prepare($qMarks);
        $markTypes = 'ii' . str_repeat('i', count($studentIds));
        $markParams = [$event_id, $institution_id, ...$studentIds];
        $stmtM->bind_param($markTypes, ...$markParams);
        $stmtM->execute();
        $marksRes = $stmtM->get_result();
        while ($row = $marksRes->fetch_assoc()) {
            if (isset($students[$row['student_id']])) {
                $students[$row['student_id']]['existing_marks'] = floatval($row['marks']);
            }
        }
        $stmtM->close();
        
        return array_values($students);
    }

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

        $student_session = (int)($student['session_id'] ?? 1);
        // 3. Academic performance statistics (Configurable Engine)
        $gradingMetrics = GradingEngine::computeAcademicMetrics($conn, $student_id, $institution_id, $student_session);
        $perf_stats = [
            'total_exams' => 0, // Backward compatibility
            'avg_percentage' => $gradingMetrics['academic_average'],
            'coverage' => $gradingMetrics['assessment_coverage'],
            'earned_points' => $gradingMetrics['earned_points']
        ];

        // 4. Subject-wise performance breakdown
        $subject_perf = [];
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, [$student_id], $institution_id, $student_session);
        $studentSubjMetrics = $subjectMetrics[$student_id] ?? [];
        
        if (!empty($studentSubjMetrics)) {
            $subjectNames = self::getSubjectNamesByIds($conn, array_keys($studentSubjMetrics), $institution_id);
            
            foreach ($studentSubjMetrics as $sub_id => $metrics) {
                if ($metrics['subject_academic_average'] === null) continue;
                
                $max_pct = null;
                $min_pct = null;
                
                foreach ($metrics['category_breakdown'] as $cat) {
                    foreach ($cat['events'] as $ev) {
                        $pct = ($ev['max'] > 0) ? ($ev['obtained'] / $ev['max']) * 100 : 0;
                        if ($max_pct === null || $pct > $max_pct) $max_pct = $pct;
                        if ($min_pct === null || $pct < $min_pct) $min_pct = $pct;
                    }
                }
                
                $subject_perf[] = [
                    'subject_name' => $subjectNames[$sub_id] ?? 'Unknown',
                    'avg_percentage' => $metrics['subject_academic_average'], // Legacy compatibility alias
                    'subject_academic_average' => $metrics['subject_academic_average'],
                    'coverage' => $metrics['subject_coverage'],
                    'evidence_status' => $metrics['evidence_status'],
                    'category_breakdown' => $metrics['category_breakdown'],
                    'exam_count' => $metrics['graded_assessment_count'],
                    'max_percentage' => $max_pct ?? 0,
                    'min_percentage' => $min_pct ?? 0
                ];
            }
            
            usort($subject_perf, function($a, $b) {
                return $b['avg_percentage'] <=> $a['avg_percentage'];
            });
        }

        // 5. Recent exam results (top 10)
        $recent_performance = [];
        $recent_perf_query = "SELECT p.*, s.subject_name, ae.title as event_title 
                              FROM performance p
                              JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                              LEFT JOIN assessment_events ae ON p.assessment_event_id = ae.id
                              WHERE p.student_id = ? AND p.institution_id = ? AND s.institution_id = ?
                              ORDER BY p.exam_date DESC, p.created_at DESC
                              LIMIT 10";
        $r_stmt = $conn->prepare($recent_perf_query);
        $r_stmt->bind_param("iii", $student_id, $institution_id, $institution_id);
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
                     LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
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
                       LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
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
            $class_students_q = "SELECT id FROM students WHERE class_name = ? AND institution_id = ? AND status = 'active'";
            $cs_stmt = $conn->prepare($class_students_q);
            $cs_stmt->bind_param("si", $student_class, $institution_id);
            $cs_stmt->execute();
            $cs_res = $cs_stmt->get_result();
            
            $class_student_ids = [];
            while ($row = $cs_res->fetch_assoc()) {
                $class_student_ids[] = (int)$row['id'];
            }
            $cs_stmt->close();
            
            $total_students_in_class = count($class_student_ids);
            
            if ($total_students_in_class > 0) {
                $student_session = (int)($student['session_id'] ?? 1);
                $classMetrics = GradingEngine::computeBulkAcademicMetrics($conn, $class_student_ids, $institution_id, $student_session);
                
                $scores = [];
                foreach ($classMetrics as $sid => $m) {
                    $scores[$sid] = $m['academic_average'];
                }
                
                arsort($scores); // Sort descending by score
                
                $rank_counter = 1;
                foreach ($scores as $sid => $score) {
                    if ($sid === $student_id) {
                        $class_rank = $rank_counter;
                        break;
                    }
                    $rank_counter++;
                }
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
        $student_session = 1;
        $institution_id = 0;
        if ($studentStmt = $conn->prepare("SELECT institution_id, session_id FROM students WHERE id = ? LIMIT 1")) {
            $studentStmt->bind_param("i", $student_id);
            $studentStmt->execute();
            $studentRow = $studentStmt->get_result()->fetch_assoc();
            $studentStmt->close();
            if (!$studentRow) {
                return ['exams' => [], 'chart_data' => ['labels' => [], 'data' => []], 'weighted_index' => 0.0, 'exam_avg' => 0.0, 'quiz_avg' => 0.0, 'hw_avg' => 0.0];
            }
            $institution_id = (int)$studentRow['institution_id'];
            $student_session = max(1, (int)($studentRow['session_id'] ?? 1));
        } else {
            return ['exams' => [], 'chart_data' => ['labels' => [], 'data' => []], 'weighted_index' => 0.0, 'exam_avg' => 0.0, 'quiz_avg' => 0.0, 'hw_avg' => 0.0];
        }

        // 1. Fetch exam records
        $exams = [];
        $exam_q = "SELECT p.*, s.subject_name 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                   WHERE p.student_id = ? AND p.institution_id = ?
                   ORDER BY p.exam_date DESC";
        $stmt = $conn->prepare($exam_q);
        $stmt->bind_param("ii", $student_id, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $exams[] = $row;
        $stmt->close();

        // 2. Chart Data (Average per Subject)
        $chart_data = ['labels' => [], 'data' => []];
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, [$student_id], $institution_id, $student_session);
        $studentSubjMetrics = $subjectMetrics[$student_id] ?? [];
        
        if (!empty($studentSubjMetrics)) {
            $subjectNames = self::getSubjectNamesByIds($conn, array_keys($studentSubjMetrics), $institution_id);
            
            foreach ($studentSubjMetrics as $sub_id => $metrics) {
                if ($metrics['subject_academic_average'] === null) continue;
                $chart_data['labels'][] = $subjectNames[$sub_id] ?? 'Unknown';
                $chart_data['data'][]   = round((float)$metrics['subject_academic_average'], 1); // Canonical value
            }
        }

        $metrics = GradingEngine::computeAcademicMetrics($conn, $student_id, $institution_id, $student_session);
        
        $weighted_index = $metrics['academic_average'];
        $exam_raw = $metrics['academic_average']; // for legacy fallback
        $quiz_raw = 0;
        $hw_raw = 0;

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
                         COUNT(p.id) as exams_taken
                         
                  FROM students s
                  LEFT JOIN performance p ON s.id = p.student_id AND $perf_where

                  WHERE $where
                  GROUP BY s.id 
                  ORDER BY s.class_name, s.roll_no
                  LIMIT 2001";

        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Prepare failed: ' . $conn->error];
        }

        $all_params = array_merge($perf_params, $params);
        $all_types = $perf_types . $types;
        
        $stmt->bind_param($all_types, ...$all_params);
        $stmt->execute();
        $res = $stmt->get_result();
        
        $raw_students = [];
        $student_ids = [];
        while ($row = $res->fetch_assoc()) {
            $raw_students[] = $row;
            $student_ids[] = (int)$row['id'];
        }
        $stmt->close();

        // 3. Compute bulk grading metrics & subject metrics
        $session_id_calc = $institution['active_session_id'] > 0 ? $institution['active_session_id'] : 1;
        $gradingMetrics = GradingEngine::computeBulkAcademicMetrics($conn, $student_ids, $institutionId, $session_id_calc);
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, $student_ids, $institutionId, $session_id_calc);
        
        $riskSettings = AcademicRiskService::getSettings($conn, $institutionId, $session_id_calc);
        $riskSettings = AcademicRiskService::resolveSettings($riskSettings);

        $students = [];
        $total_weighted_pct = 0;
        $top_weighted_score = 0;
        $top_performer = 'N/A';
        $eligible_student_found = false;
        $at_risk_count = 0;
        $global_categories = [];
        
        foreach ($raw_students as $row) {
            $sid = (int)$row['id'];
            $metrics = $gradingMetrics[$sid] ?? ['academic_average' => 0.0, 'assessment_coverage' => 0.0, 'earned_points' => 0.0, 'categories' => []];
            $subjMet = $subjectMetrics[$sid] ?? [];
            
            // Aggregate categories globally (GradingEngine keys: name, weight_percentage, events)
            foreach ($metrics['categories'] as $cat) {
                $cname = $cat['name'] ?? ($cat['category_name'] ?? '');
                if (empty($cname)) continue;
                $catWeight = $cat['weight_percentage'] ?? ($cat['weight'] ?? 0);
                if (!isset($global_categories[$cname])) {
                    $global_categories[$cname] = ['obtained' => 0, 'max' => 0, 'weight' => $catWeight];
                }
                // Sum from events array (GradingEngine provides events per cat)
                foreach ($cat['events'] ?? [] as $ev) {
                    $global_categories[$cname]['obtained'] += floatval($ev['obtained'] ?? 0);
                    $global_categories[$cname]['max']      += floatval($ev['max'] ?? 0);
                }
            }
            
            $failedSubjects = 0;
            foreach ($subjMet as $sub => $sm) {
                if ($sm['subject_academic_average'] !== null && $sm['subject_academic_average'] < AcademicRiskService::SCHOLARAIMS_BASELINE_PASS_MARK) {
                    $failedSubjects++;
                }
            }
            
            $weighted_score = $metrics['academic_average'];
             
            $row['weighted_score'] = $weighted_score;
            $row['assessment_coverage'] = $metrics['assessment_coverage'];
            $row['avg_exam_score'] = $weighted_score; // fallback for legacy views
            $row['avg_quiz_score'] = 0; // legacy
            $row['avg_hw_score'] = 0; // legacy
            $row['rank_eligible'] = $metrics['assessment_coverage'] > 0 ? true : false;
            
            $riskStats = [
                'academic_average' => $metrics['academic_average'],
                'academic_data_available' => $metrics['assessment_coverage'] > 0,
                'graded_assessment_count' => 0, // Fallback if missing
                'failed_subjects' => $failedSubjects,
                'attendance_data_available' => false // attendance not fetched yet in bulk history
            ];
            $riskEvaluation = AcademicRiskService::evaluateStudentRisk($riskStats, $riskSettings);
            $row['is_at_risk'] = $riskEvaluation['is_at_risk'] ?? false;
            $row['risk_status'] = $row['rank_eligible'] ? ($row['is_at_risk'] ? 'At Risk' : 'Good Standing') : 'Insufficient Data';
            $row['risk_reasons'] = $riskEvaluation['reasons'] ?? [];
            
            if ($row['is_at_risk']) $at_risk_count++;
            
            $students[] = $row;
            
            if ($row['rank_eligible']) {
                if ($weighted_score > $top_weighted_score || !$eligible_student_found) {
                    $top_weighted_score = $weighted_score;
                    $top_performer = explode(' ', $row['name'])[0] . ' (' . round($weighted_score, 1) . '%)';
                    $eligible_student_found = true;
                }
            }
            
            $total_weighted_pct += $weighted_score;
        }
        
        if (!$eligible_student_found) {
            $top_performer = "—";
        }

        // Format Global Categories
        $category_breakdown = [];
        foreach ($global_categories as $cname => $cdata) {
            $pct = $cdata['max'] > 0 ? ($cdata['obtained'] / $cdata['max']) * 100 : 0;
            $category_breakdown[] = [
                'name' => $cname,
                'average' => round($pct, 1),
                'weight' => $cdata['weight']
            ];
        }

        // 4. Fetch Time Series Trend Data
        $trend_labels = [];
        $trend_data = [];
        $trend_q = "SELECT p.exam_date, AVG(p.percentage) as avg_pct 
                    FROM performance p 
                    JOIN students s ON p.student_id = s.id AND s.institution_id = p.institution_id
                    WHERE $where AND $perf_where 
                    GROUP BY p.exam_date 
                    ORDER BY p.exam_date ASC";
        
        $t_stmt = $conn->prepare($trend_q);
        if ($t_stmt) {
            $count_types = $types . $perf_types;
            $count_params = array_merge($params, $perf_params);
            $t_stmt->bind_param($count_types, ...$count_params);
            $t_stmt->execute();
            $t_res = $t_stmt->get_result();
            while ($t_row = $t_res->fetch_assoc()) {
                $trend_labels[] = date('M d', strtotime($t_row['exam_date']));
                $trend_data[] = round((float)$t_row['avg_pct'], 1);
            }
            $t_stmt->close();
        }

        // 5. Overall Pass Rate
        $passed_count = 0;
        $assessed_count = 0;
        foreach ($students as $stu) {
            if ($stu['rank_eligible']) {
                $assessed_count++;
                if ($stu['weighted_score'] >= AcademicRiskService::SCHOLARAIMS_BASELINE_PASS_MARK) {
                    $passed_count++;
                }
            }
        }
        $pass_rate = $assessed_count > 0 ? round(($passed_count / $assessed_count) * 100, 1) : 0;
        $insufficient_data_count = count($students) - $assessed_count;

        $total_students = max(1, count($students));
        $avg_coverage = 0;
        foreach ($students as $stu) $avg_coverage += $stu['assessment_coverage'];
        $avg_coverage = round($avg_coverage / $total_students, 1);

        return [
            'success' => true,
            'students' => $students,
            'stats' => [
                'avg' => round($total_weighted_pct / $total_students, 1),
                'pass_rate' => $pass_rate,
                'assessed_count' => $assessed_count,
                'total_enrolled' => count($students),
                'top_performer' => $top_performer,
                'at_risk_count' => $at_risk_count,
                'insufficient_data_count' => $insufficient_data_count,
                'coverage' => $avg_coverage,
                'risk_policy' => $riskSettings,
                'category_breakdown' => $category_breakdown,
                'trend_labels' => $trend_labels,
                'trend_data' => $trend_data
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
                  WHERE $where
                  GROUP BY s.id 
                  ORDER BY s.class_name, s.roll_no
                  LIMIT 2001";

        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database prepare failed'];
        }

        $allParams = array_merge($perfParams, [$institutionId, $institutionId], $params);
        $allTypes = $perfTypes . "ii" . $types;

        $stmt->bind_param($allTypes, ...$allParams);
        $stmt->execute();
        $res = $stmt->get_result();
        
        $raw_rows = [];
        $student_ids = [];
        while ($row = $res->fetch_assoc()) {
            $raw_rows[] = $row;
            $student_ids[] = (int)$row['id'];
        }
        $stmt->close();
        
        $session_id_calc = $sessionId > 0 ? $sessionId : 1;
        $gradingMetrics = GradingEngine::computeBulkAcademicMetrics($conn, $student_ids, $institutionId, $session_id_calc);

        $rows = [];
        foreach ($raw_rows as $row) {
            $sid = (int)$row['id'];
            $metrics = $gradingMetrics[$sid] ?? ['academic_average' => null, 'assessment_coverage' => 0.0];
            
            $row['avg_exam_score'] = $metrics['academic_average'];
            $row['avg_quiz_score'] = null; // Deprecated
            $row['avg_hw_score'] = null; // Deprecated
            $row['weighted_index'] = $metrics['academic_average'];
            $row['assessment_coverage'] = $metrics['assessment_coverage'];
            $rows[] = $row;
        }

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
        $stmt = $conn->prepare("SELECT p.*, s.subject_name FROM performance p JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id WHERE p.student_id = ? AND p.institution_id = ? ORDER BY p.exam_date DESC");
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
            fputcsv($output, sanitizeCsvRow(["Academic Average", $singleStudent['weighted_index'] !== null ? round(floatval($singleStudent['weighted_index']), 1) . '%' : '—']));
            fputcsv($output, sanitizeCsvRow(["Assessment Coverage", round(floatval($singleStudent['assessment_coverage'] ?? 0), 1) . '%']));
            fputcsv($output, sanitizeCsvRow(["Attendance (%)", round(floatval($singleStudent['att_percentage'] ?? 0), 1) . '%']));
            fputcsv($output, sanitizeCsvRow(["Fee Balance", (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.') . " " . number_format(floatval($singleStudent['fee_balance'] ?? 0), 0)]));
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
                'Class', 'Section', 'Academic Average', 'Coverage %', 'Att. %', 'Fee Balance'
            ]);

            foreach ($data as $row) {
                $weightedStr = $row['weighted_index'] !== null ? round($row['weighted_index'], 1) . '%' : '—';
                $covStr = round(floatval($row['assessment_coverage'] ?? 0), 1) . '%';
                
                fputcsv($output, sanitizeCsvRow([
                    $row['student_name'], $row['roll_no'], $row['father_name'] ?: '-', $row['gender'] ?: '-', $row['dob'] ?: '-', $row['phone'] ?: '-', $row['address'] ?: '-', 
                    $row['class_name'], $row['section'] ?: '-', $weightedStr, $covStr, round(floatval($row['att_percentage']), 1) . '%', 'Rs. ' . number_format($row['fee_balance'], 0)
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
    public static function getStudentPerformanceOverview(mysqli $conn, int $student_id, int $institution_id): array {
        // 1. Get Student Class for Breadcrumb
        $class_name = 'Class';
        $student_session = 1; // Default fallback session
        $stmt = $conn->prepare("SELECT class_name, session_id FROM students WHERE id = ? AND institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $class_name = $row['class_name'] ?? 'Class';
            $student_session = max(1, (int)($row['session_id'] ?? 1));
            $stmt->close();
        }

        // 2. Fetch exam records
        $exams = [];
        $exam_q = "SELECT p.*, s.subject_name 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                   WHERE p.student_id = ? AND p.institution_id = ? AND s.institution_id = ?
                   ORDER BY p.exam_date DESC";
        if ($stmt = $conn->prepare($exam_q)) {
            $stmt->bind_param("iii", $student_id, $institution_id, $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $exams[] = $row;
            }
            $stmt->close();
        }

        // 3. Prepare Chart Data (Average per Subject)
        $chart_data = ['labels' => [], 'data' => []];

        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, [$student_id], $institution_id, $student_session);
        $studentSubjMetrics = $subjectMetrics[$student_id] ?? [];
        
        if (!empty($studentSubjMetrics)) {
            $subjectNames = self::getSubjectNamesByIds($conn, array_keys($studentSubjMetrics), $institution_id);
            
            foreach ($studentSubjMetrics as $sub_id => $metrics) {
                if ($metrics['subject_academic_average'] === null) continue;
                $chart_data['labels'][] = $subjectNames[$sub_id] ?? 'Unknown';
                $chart_data['data'][] = round(floatval($metrics['subject_academic_average']), 1);
            }
        }

        // 4. Global Weighted Index
        $globalMetrics = GradingEngine::computeAcademicMetrics($conn, $student_id, $institution_id, $student_session);
        $weighted_index = $globalMetrics['academic_average'];

        return [
            'class_name'     => $class_name,
            'exams'          => $exams,
            'chart_data'     => $chart_data,
            'exam_avg'       => floatval($weighted_index), // legacy alias
            'quiz_avg'       => 0, // legacy alias
            'hw_avg'         => 0, // legacy alias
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


