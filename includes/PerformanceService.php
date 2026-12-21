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
require_once(__DIR__ . '/AttachmentService.php');
require_once(__DIR__ . '/AcademicClassService.php');

class PerformanceService {
    private static function technologyScopeClause(?array $technologyIds, string $column): string {
        if ($technologyIds === null) return '';
        $ids = array_values(array_unique(array_filter(array_map('intval', $technologyIds))));
        return $ids ? " AND {$column} IN (" . implode(',', $ids) . ')' : ' AND 1 = 0';
    }
    private static array $tableExistsCache = [];

    private static function tableExists(mysqli $conn, string $table): bool {
        if (isset(self::$tableExistsCache[$table])) {
            return self::$tableExistsCache[$table];
        }

        $stmt = $conn->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
        if (!$stmt) {
            return self::$tableExistsCache[$table] = false;
        }
        $stmt->bind_param("s", $table);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return self::$tableExistsCache[$table] = $exists;
    }

    public static function getStudentDossierProfile(mysqli $conn, int $student_id, int $institution_id): ?array {
        if (self::tableExists($conn, 'student_admissions')) {
            $stmt = $conn->prepare("
                SELECT s.*,
                       sa.id AS current_admission_id,
                       sa.roll_number AS admission_roll_no,
                       sa.admission_form_no AS admission_form_no_current,
                       sa.academic_session_id AS admission_session_id,
                       sa.department_id AS admission_department_id,
                       sa.technology_id AS admission_technology_id,
                       sa.class_name AS admission_class_name,
                       sa.section AS admission_section,
                       sa.admission_type AS admission_type_current,
                       sa.shift AS admission_shift,
                       sa.status AS admission_status,
                       sa.admission_date AS admission_enrollment_date,
                       sa.concession_type AS admission_concession_type,
                       sa.remarks AS admission_remarks,
                       COALESCE((
                           SELECT sh.old_roll_number
                           FROM student_admission_status_history sh
                           WHERE sh.institution_id = s.institution_id
                             AND sh.student_id = s.id
                             AND sh.admission_id = sa.id
                             AND sh.action_type = 'transfer_technology'
                           ORDER BY sh.id DESC
                           LIMIT 1
                       ), '') AS technology_transfer_from_roll,
                       COALESCE((
                           SELECT sh.old_roll_number
                           FROM student_admission_status_history sh
                           WHERE sh.institution_id = s.institution_id
                             AND sh.student_id = s.id
                             AND sh.admission_id = sa.id
                             AND sh.action_type = 'transfer_shift'
                           ORDER BY sh.id DESC
                           LIMIT 1
                       ), '') AS shift_transfer_from_roll,
                       t.name AS technology_name,
                       t.dept_id AS technology_department_id,
                       d.name AS department_name,
                       sess.session_name
                FROM students s
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id
                    FROM student_admissions sa2
                    WHERE sa2.student_id = s.id
                      AND sa2.institution_id = s.institution_id
                    ORDER BY (sa2.status = 'active') DESC,
                             (sa2.academic_session_id = s.session_id) DESC,
                             sa2.id DESC
                    LIMIT 1
                )
                LEFT JOIN technologies t ON t.id = COALESCE(sa.technology_id, s.technology_id)
                LEFT JOIN departments d ON d.id = COALESCE(sa.department_id, t.dept_id) AND d.institution_id = s.institution_id
                LEFT JOIN academic_sessions sess ON sess.id = COALESCE(sa.academic_session_id, s.session_id) AND sess.institution_id = s.institution_id
                WHERE s.id = ? AND s.institution_id = ?
                LIMIT 1
            ");
        } else {
            $stmt = $conn->prepare("
                SELECT s.*,
                       NULL AS current_admission_id,
                       NULL AS technology_transfer_from_roll,
                       NULL AS shift_transfer_from_roll,
                       t.name AS technology_name,
                       t.dept_id AS technology_department_id,
                       d.name AS department_name,
                       sess.session_name
                FROM students s
                LEFT JOIN technologies t ON s.technology_id = t.id
                LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                LEFT JOIN academic_sessions sess ON s.session_id = sess.id AND sess.institution_id = s.institution_id
                WHERE s.id = ? AND s.institution_id = ?
                LIMIT 1
            ");
        }

        if (!$stmt) return null;
        $stmt->bind_param("ii", $student_id, $institution_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) return null;

        $overrides = [
            'roll_no' => 'admission_roll_no',
            'admission_form_no' => 'admission_form_no_current',
            'session_id' => 'admission_session_id',
            'department_id' => 'admission_department_id',
            'technology_id' => 'admission_technology_id',
            'class_name' => 'admission_class_name',
            'section' => 'admission_section',
            'admission_type' => 'admission_type_current',
            'shift' => 'admission_shift',
            'status' => 'admission_status',
            'enrollment_date' => 'admission_enrollment_date',
            'concession_type' => 'admission_concession_type',
        ];
        foreach ($overrides as $target => $source) {
            if (array_key_exists($source, $student) && trim((string)$student[$source]) !== '') {
                $student[$target] = $student[$source];
            }
        }
        if (empty($student['department_id']) && !empty($student['technology_department_id'])) {
            $student['department_id'] = $student['technology_department_id'];
        }
        $student['admission_id'] = (int)($student['current_admission_id'] ?? 0);

        return $student;
    }

    public static function getActiveAssessmentEvents(mysqli $conn, int $institution_id, int $session_id, ?array $user_tech_ids = null): array {
        $events = [];
        $q = "SELECT e.*, c.name as category_name, c.weight_percentage as category_weight, s.name as scheme_name,
                     subj.subject_name, subj.class_name, subj.section, subj.technology_id
              FROM assessment_events e
              JOIN grading_categories c ON e.category_id = c.id
              JOIN grading_schemes s ON c.scheme_id = s.id
              JOIN subjects subj ON e.subject_id = subj.id AND subj.institution_id = e.institution_id
              WHERE e.institution_id = ? AND e.academic_session_id = ? AND e.status = 'Active'";
        
        $q .= self::technologyScopeClause($user_tech_ids, 'subj.technology_id');
        
        $q .= " ORDER BY e.created_at DESC";
        $stmt = $conn->prepare($q);
        if (!$stmt) return $events;
        $stmt->bind_param("ii", $institution_id, $session_id);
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
        if (!$isAdmin && empty(array_filter(array_map('intval', $user_tech_ids)))) return $roster;
        
        // 1. Verify Event and get class/section scope
        $q = "SELECT e.*, subj.class_name, subj.section, subj.technology_id 
              FROM assessment_events e 
              JOIN subjects subj ON e.subject_id = subj.id AND subj.institution_id = e.institution_id
              WHERE e.id = ? AND e.institution_id = ? AND e.academic_session_id = ?";
        
        if (!$isAdmin && !empty($user_tech_ids)) {
            $ids = implode(',', array_map('intval', $user_tech_ids));
            $q .= " AND subj.technology_id IN ($ids)";
        }
        
        $stmt = $conn->prepare($q);
        if (!$stmt) return $roster;
        $stmt->bind_param("iii", $event_id, $institution_id, $session_id);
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
        $idList = implode(',', $studentIds);
        $qMarks = "SELECT student_id, marks FROM performance WHERE assessment_event_id = ? AND student_id IN ($idList)";
        $stmtM = $conn->prepare($qMarks);
        $stmtM->bind_param("i", $event_id);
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
    public static function getPerformanceFilterData(mysqli $conn, int $institution_id, array $institution, ?array $allowedTechnologyIds = null): array {
        $sessions_list = [];
        $technologies  = [];
        $exam_types    = [];
        $classes       = [];
        $sections      = [];
        $all_students  = [];

        try {
            // Sessions
            $sess_query = "SELECT id, session_name, is_active, start_date, end_date FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC";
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
                           WHERE d.institution_id = ?";
            $tech_query .= self::technologyScopeClause($allowedTechnologyIds, 't.id') . " ORDER BY d.name, t.name";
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
            $et_query .= self::technologyScopeClause($allowedTechnologyIds, 's.technology_id');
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
            $configured = $allowedTechnologyIds === null ? (new AcademicClassService($conn, $institution_id))->getActiveClasses() : [];
            $classes = array_column($configured, 'class_name');
            if (!$classes) {
                $class_query = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
                $c_params = [$institution_id];
                $c_types = 'i';
                if (($institution['active_session_id'] ?? 0) != -1) {
                    $class_query .= ' AND session_id = ?';
                    $c_params[] = (int)$institution['active_session_id'];
                    $c_types .= 'i';
                }
                $class_query .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
                $class_query .= ' ORDER BY class_name ASC LIMIT 100';
                if ($stmt = $conn->prepare($class_query)) {
                    $stmt->bind_param($c_types, ...$c_params);
                    $stmt->execute();
                    $classes = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                    $stmt->close();
                }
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
            $section_query .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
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
            $student_query .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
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
        $student = self::getStudentDossierProfile($conn, $student_id, $institution_id);
        if (!$student) return null;

        $student_class = $student['class_name'] ?? '';
        $student_section = trim((string)($student['section'] ?? ''));
        $student_shift = trim((string)($student['shift'] ?? ''));
        $student_technology = (int)($student['technology_id'] ?? 0);
        $student_department = (int)($student['department_id'] ?? 0);
        $student_session = (int)($student['session_id'] ?? 1);

        // 2. Attendance statistics (Global Attendance)
        $attendance_query = "SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) as excused
            FROM global_attendance 
            WHERE student_id = ? AND institution_id = ? AND session_id = ?";
        $att_stmt = $conn->prepare($attendance_query);
        if ($att_stmt) {
            $att_stmt->bind_param("iii", $student_id, $institution_id, $student_session);
            $att_stmt->execute();
            $attendance_stats = $att_stmt->get_result()->fetch_assoc() ?: ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
            $att_stmt->close();
        } else {
            $attendance_stats = ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        }

        $attendance_percentage = (int)$attendance_stats['total_days'] > 0 
            ? round((((int)$attendance_stats['present'] + (int)$attendance_stats['late']) / (int)$attendance_stats['total_days']) * 100, 1) 
            : 0.0;

        // 3. Academic performance statistics (Configurable Engine)
        $gradingMetrics = GradingEngine::computeAcademicMetrics($conn, $student_id, $institution_id, $student_session);
        $perf_stats = [
            'total_exams' => 0, // Backward compatibility
            'avg_percentage' => $gradingMetrics['academic_average'],
            'coverage' => $gradingMetrics['assessment_coverage'],
            'earned_points' => $gradingMetrics['earned_points'] ?? 0
        ];

        // 4. Subject-wise performance breakdown
        $subject_perf = [];
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, [$student_id], $institution_id, $student_session);
        $studentSubjMetrics = $subjectMetrics[$student_id] ?? [];
        
        if (!empty($studentSubjMetrics)) {
            $subjIds = array_keys($studentSubjMetrics);
            $idList = implode(',',array_fill(0,count($subjIds),'?'));
            $subjects = $conn->prepare("SELECT id, subject_name FROM subjects WHERE institution_id = ? AND id IN ($idList)");
            $subjects->bind_param(str_repeat('i',count($subjIds)+1),$institution_id,...$subjIds);
            $subjects->execute();
            $s_res = $subjects->get_result();
            $subjectNames = [];
            if ($s_res) {
                while ($row = $s_res->fetch_assoc()) $subjectNames[$row['id']] = $row['subject_name'];
            }
            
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
                              WHERE p.student_id = ? AND p.institution_id = ?
                              ORDER BY p.exam_date DESC, p.created_at DESC
                              LIMIT 10";
        $r_stmt = $conn->prepare($recent_perf_query);
        if ($r_stmt) {
            $r_stmt->bind_param("ii", $student_id, $institution_id);
            $r_stmt->execute();
            $r_res = $r_stmt->get_result();
            while ($row = $r_res->fetch_assoc()) {
                $recent_performance[] = $row;
            }
            $r_stmt->close();
        }

        // 6. Recent Homework
        $homework_list = [];
        if ($student_class) {
            $hw_q = "SELECT h.*, s.subject_name FROM homework h 
                     LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                     WHERE h.institution_id = ? AND h.class_name = ? 
                       AND (h.session_id = ? OR h.session_id = -1 OR h.session_id IS NULL)
                       AND (COALESCE(h.section, '') = '' OR COALESCE(h.section, '') = ?)
                       AND (COALESCE(h.technology_id, 0) = 0 OR h.technology_id = ?)
                     ORDER BY h.due_date DESC LIMIT 5";
            $hw_stmt = $conn->prepare($hw_q);
            if ($hw_stmt) {
                $hw_stmt->bind_param("isisi", $institution_id, $student_class, $student_session, $student_section, $student_technology);
                $hw_stmt->execute();
                $h_res = $hw_stmt->get_result();
                while ($row = $h_res->fetch_assoc()) $homework_list[] = $row;
                $hw_stmt->close();
            }
        }

        // 7. Recent Quizzes
        $quizzes_list = [];
        if ($student_class) {
            $quiz_q = "SELECT q.*, s.subject_name 
                       FROM quizzes q 
                       LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                       WHERE q.institution_id = ? AND q.class_name = ?
                       AND (q.session_id = ? OR q.session_id IS NULL)
                       AND (COALESCE(q.section, '') IN ('', '0') OR COALESCE(q.section, '') = ?)
                       AND (COALESCE(q.technology_id, 0) = 0 OR q.technology_id = ?)
                       AND (COALESCE(q.department_id, 0) = 0 OR q.department_id = ?)
                       ORDER BY q.start_time DESC LIMIT 5";
            $q_stmt = $conn->prepare($quiz_q);
            if ($q_stmt) {
                $q_stmt->bind_param("isisii", $institution_id, $student_class, $student_session, $student_section, $student_technology, $student_department);
                $q_stmt->execute();
                $q_res = $q_stmt->get_result();
                while ($row = $q_res->fetch_assoc()) $quizzes_list[] = $row;
                $q_stmt->close();
            }
        }

        // 8. Class Rank
        $class_rank = '-';
        $total_students_in_class = 0;
        if ($student_class) {
            if (self::tableExists($conn, 'student_admissions') && !empty($student['admission_id'])) {
                $class_students_q = "SELECT DISTINCT student_id AS id
                                     FROM student_admissions
                                     WHERE institution_id = ?
                                       AND academic_session_id = ?
                                       AND status = 'active'
                                       AND class_name = ?
                                       AND COALESCE(section, '') = ?
                                       AND COALESCE(technology_id, 0) = ?
                                       AND COALESCE(shift, '') = ?";
                $cs_stmt = $conn->prepare($class_students_q);
                if ($cs_stmt) {
                    $cs_stmt->bind_param("iissis", $institution_id, $student_session, $student_class, $student_section, $student_technology, $student_shift);
                }
            } else {
                $class_students_q = "SELECT id
                                     FROM students
                                     WHERE institution_id = ?
                                       AND status = 'active'
                                       AND session_id = ?
                                       AND class_name = ?
                                       AND COALESCE(section, '') = ?
                                       AND COALESCE(technology_id, 0) = ?
                                       AND COALESCE(shift, '') = ?";
                $cs_stmt = $conn->prepare($class_students_q);
                if ($cs_stmt) {
                    $cs_stmt->bind_param("iissis", $institution_id, $student_session, $student_class, $student_section, $student_technology, $student_shift);
                }
            }
            $class_student_ids = [];
            if ($cs_stmt) {
                $cs_stmt->execute();
                $cs_res = $cs_stmt->get_result();
                while ($row = $cs_res->fetch_assoc()) {
                    $class_student_ids[] = (int)$row['id'];
                }
                $cs_stmt->close();
            }
            
            $total_students_in_class = count($class_student_ids);
            
            if ($total_students_in_class > 0) {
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
            WHERE student_id = ? AND institution_id = ?
              AND (session_id = ? OR session_id IS NULL)";
        $fee_stmt = $conn->prepare($fee_query);
        if ($fee_stmt) {
            $fee_stmt->bind_param("iii", $student_id, $institution_id, $student_session);
            $fee_stmt->execute();
            $f_res = $fee_stmt->get_result()->fetch_assoc();
            if ($f_res && $f_res['total_billed'] !== null) {
                $fee_summary['total_billed'] = (float)$f_res['total_billed'];
                $fee_summary['total_paid']   = (float)$f_res['total_paid'];
                $fee_summary['balance']      = (float)$f_res['balance'];
                $fee_summary['status']       = ($fee_summary['balance'] <= 0) ? 'CLEAR' : 'PENDING';
            }
            $fee_stmt->close();
        }

        // 10. Concession approval record for the current admission/session.
        $concession_approval = null;
        if (self::tableExists($conn, 'fee_exemptions')) {
            $approval_stmt = $conn->prepare("SELECT fe.requested_concession_type, fe.status, fe.reason,
                    fe.authority_reference, fe.external_reference, fe.requested_at, fe.approved_at,
                    fe.rejected_at, fe.rejection_reason, ru.name AS requested_by_name,
                    au.name AS approved_by_name, ju.name AS rejected_by_name,
                    (SELECT GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ', ')
                     FROM fee_exemption_assignees fea
                     INNER JOIN users u ON u.id = fea.approver_user_id AND u.institution_id = fea.institution_id
                     WHERE fea.exemption_id = fe.id AND fea.institution_id = fe.institution_id
                    ) AS assigned_approver_names
                FROM fee_exemptions fe
                LEFT JOIN users ru ON ru.id = fe.requested_by_user_id AND ru.institution_id = fe.institution_id
                LEFT JOIN users au ON au.id = fe.approved_by_user_id AND au.institution_id = fe.institution_id
                LEFT JOIN users ju ON ju.id = fe.rejected_by_user_id AND ju.institution_id = fe.institution_id
                WHERE fe.institution_id = ? AND fe.student_id = ? AND fe.session_id = ?
                ORDER BY (fe.admission_id = ?) DESC, fe.id DESC
                LIMIT 1");
            if ($approval_stmt) {
                $admission_id = (int)($student['admission_id'] ?? 0);
                $approval_stmt->bind_param('iiii', $institution_id, $student_id, $student_session, $admission_id);
                $approval_stmt->execute();
                $concession_approval = $approval_stmt->get_result()->fetch_assoc() ?: null;
                $approval_stmt->close();
            }
        }

        // 11. Strongest & Weakest Subjects
        $strongest_subject = empty($subject_perf) ? null : $subject_perf[0];
        $weakest_subject = empty($subject_perf) ? null : end($subject_perf);

        // 12. Performance Trend Data
        $trend_labels = [];
        $trend_data = [];
        $trend_names = [];
        $trend_q = "SELECT percentage, exam_date, exam_name 
                    FROM performance 
                    WHERE student_id = ? AND institution_id = ?
                    ORDER BY exam_date ASC LIMIT 20";
        $t_stmt = $conn->prepare($trend_q);
        if ($t_stmt) {
            $t_stmt->bind_param("ii", $student_id, $institution_id);
            $t_stmt->execute();
            $t_res = $t_stmt->get_result();
            while ($row = $t_res->fetch_assoc()) {
                $trend_labels[] = date('M d', strtotime($row['exam_date']));
                $trend_data[] = (float)$row['percentage'];
                $trend_names[] = $row['exam_name'] ?? 'Exam';
            }
            $t_stmt->close();
        }

        // 13. Student Attachments from Registration Submission
        $attachments = [];
        $submission_id = 0;
        $sub_stmt = null;
        if (!empty($student['id'])) {
            $sub_stmt = $conn->prepare("SELECT s.id FROM reg_submissions s
                                      WHERE s.student_id = ?
                                        AND s.session_id = ?
                                      ORDER BY s.created_at DESC LIMIT 1");
            if ($sub_stmt) {
                $sub_stmt->bind_param("ii", $student_id, $student_session);
            }
        }
        if (!$sub_stmt && !empty($student['email'])) {
            $sub_stmt = $conn->prepare("SELECT s.id FROM reg_submissions s
                                      JOIN reg_submission_data d ON s.id = d.submission_id
                                      WHERE d.field_name = 'email' AND d.field_value = ?
                                        AND s.session_id = ?
                                      ORDER BY s.created_at DESC LIMIT 1");
            if ($sub_stmt) {
                $sub_stmt->bind_param("si", $student['email'], $student_session);
            }
        }
        if ($sub_stmt) {
            $sub_stmt->execute();
            $sub_res = $sub_stmt->get_result();
            if ($sub_row = $sub_res->fetch_assoc()) {
                $submission_id = (int)$sub_row['id'];
                
                $att_stmt = $conn->prepare("SELECT d.field_name, d.field_value, f.field_label 
                                           FROM reg_submission_data d 
                                           JOIN reg_form_fields f ON d.field_name = f.field_name 
                                           JOIN reg_form_steps s ON f.step_id = s.id 
                                           WHERE d.submission_id = ? AND s.inst_id = ? AND f.field_type = 'file' AND d.field_value != ''");
                if ($att_stmt) {
                    $att_stmt->bind_param("ii", $submission_id, $institution_id);
                    $att_stmt->execute();
                    $att_res = $att_stmt->get_result();
                    while ($att_row = $att_res->fetch_assoc()) {
                        $attachments[] = $att_row;
                    }
                    $att_stmt->close();
                }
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
            'concession_approval'     => $concession_approval,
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
     * Get compact academic performance snapshot for a student (Quick Preview Drawer).
     */
    public static function getStudentPerformanceSnapshot(
        mysqli $conn,
        int $institution_id,
        int $student_id,
        array $user_tech_ids = [],
        bool $isAdmin = false
    ): array {
        // Non-admin callers must have explicit technology assignments; fail closed otherwise
        if (!$isAdmin && empty($user_tech_ids)) {
            return ['success' => false, 'message' => 'Student not found or access denied'];
        }

        // 1. Student identity & demographics (strictly tenant-scoped & current-admission aware)
        $student = self::getStudentDossierProfile($conn, $student_id, $institution_id);
        if (!$student) {
            return ['success' => false, 'message' => 'Student not found or access denied'];
        }

        $technologyId = (int)($student['technology_id'] ?? 0);
        $departmentId = (int)($student['department_id'] ?? 0);
        if (!$isAdmin && !in_array($technologyId, array_map('intval', $user_tech_ids), true)) {
            return ['success' => false, 'message' => 'Student not found or access denied'];
        }

        $session_id = (int)($student['session_id'] ?? 1);
        $className = $student['class_name'] ?? '';
        $section = $student['section'] ?? '';
        $imageFile = basename((string)($student['student_image'] ?? ''));
        $photoUrl = '';
        if ($imageFile !== '' && !in_array($imageFile, ['placeholder.png', 'student_default.png'], true) && AttachmentService::resolveFilePath($imageFile)) {
            $photoUrl = (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/') . 'attachment/' . rawurlencode($imageFile);
        }

        // 2. Attendance Summary
        $attStmt = $conn->prepare("SELECT
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) as excused
            FROM global_attendance
            WHERE student_id = ? AND institution_id = ? AND session_id = ?");
        $attStats = ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        if ($attStmt) {
            $attStmt->bind_param("iii", $student_id, $institution_id, $session_id);
            $attStmt->execute();
            $attRes = $attStmt->get_result()->fetch_assoc();
            if ($attRes) $attStats = $attRes;
            $attStmt->close();
        }

        $totalDays = (int)($attStats['total_days'] ?? 0);
        $presentDays = (int)($attStats['present'] ?? 0) + (int)($attStats['late'] ?? 0);
        $attendancePercentage = $totalDays > 0 ? round(($presentDays / $totalDays) * 100, 1) : null;

        // 3. Academic Metrics & Subject Breakdown (GradingEngine)
        $gradingMetrics = GradingEngine::computeAcademicMetrics($conn, $student_id, $institution_id, $session_id);
        $subjectMetricsMap = GradingEngine::computeBulkSubjectMetrics($conn, [$student_id], $institution_id, $session_id);
        $studentSubjMetrics = $subjectMetricsMap[$student_id] ?? [];

        $subjectNames = [];
        $subjectStmt = $conn->prepare("SELECT id, subject_name
                                     FROM subjects
                                     WHERE institution_id = ?
                                       AND (technology_id = ? OR technology_id = 0 OR technology_id IS NULL)
                                       AND (class_name = ? OR class_name = '' OR class_name IS NULL)
                                       AND (section = ? OR section = '' OR section IS NULL)
                                       AND (is_archived = 0 OR is_archived IS NULL)
                                     ORDER BY subject_name ASC");
        if ($subjectStmt) {
            $subjectStmt->bind_param("iiss", $institution_id, $technologyId, $className, $section);
            $subjectStmt->execute();
            $sRes = $subjectStmt->get_result();
            while ($r = $sRes->fetch_assoc()) {
                $subjectNames[(int)$r['id']] = $r['subject_name'];
            }
            $subjectStmt->close();
        }

        foreach ($studentSubjMetrics as $subId => $_m) {
            $subId = (int)$subId;
            if (!isset($subjectNames[$subId])) {
                $subjectNames[$subId] = 'Subject #' . $subId;
            }
        }

        $failedSubjectsCount = 0;
        $subjectBreakdown = [];
        foreach ($subjectNames as $subId => $subjectName) {
            $m = $studentSubjMetrics[$subId] ?? null;
            $subAvg = $m['subject_academic_average'] ?? null;
            $gradeDetails = self::getGradeDetails($subAvg);
            if ($subAvg !== null && $subAvg < 50.0) {
                $failedSubjectsCount++;
            }
            $subjectBreakdown[] = [
                'subject_id' => $subId,
                'subject_name' => $subjectName,
                'average' => $subAvg !== null ? round($subAvg, 1) : null,
                'grade' => $gradeDetails['grade'] ?? '-',
                'coverage' => round($m['subject_coverage'] ?? 0, 1),
                'evidence_status' => $m['evidence_status'] ?? 'No Assessments'
            ];
        }

        usort($subjectBreakdown, function($a, $b) {
            if ($a['average'] === null && $b['average'] === null) return 0;
            if ($a['average'] === null) return 1;
            if ($b['average'] === null) return -1;
            return $b['average'] <=> $a['average'];
        });

        // 4. Academic Risk Evaluation
        require_once __DIR__ . '/AcademicRiskService.php';
        $riskSettings = AcademicRiskService::getEffectiveSettings($conn, $institution_id, $session_id);
        $riskEvidence = [
            'student_id'                => $student_id,
            'academic_average'          => $gradingMetrics['academic_average'],
            'academic_data_available'   => ($gradingMetrics['academic_average'] !== null),
            'graded_assessment_count'   => ($gradingMetrics['assessment_coverage'] ?? 0) > 0 ? 1 : 0,
            'attendance_rate'           => $attendancePercentage,
            'total_att_days'            => $totalDays,
            'attendance_data_available' => ($totalDays > 0),
            'attendance_data_complete'  => ($totalDays > 0),
            'assessed_subjects_count'   => count($studentSubjMetrics),
            'failed_subjects_count'     => $failedSubjectsCount
        ];
        $riskEval = AcademicRiskService::evaluateStudentRisk($riskEvidence, $riskSettings);

        // 5. Missed Assessments (Past Due Homework & Past Quizzes without submission/attempt)
        $missedAssessments = [];
        if (!empty($className)) {
            // Overdue unsubmitted homework
            $hwStmt = $conn->prepare("SELECT h.id, h.title, h.due_date, s.subject_name
                                     FROM homework h
                                     LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                                     WHERE h.institution_id = ? AND h.class_name = ?
                                       AND (h.session_id = ? OR h.session_id = 0 OR h.session_id IS NULL)
                                       AND (h.technology_id = ? OR h.technology_id = 0 OR h.technology_id IS NULL)
                                       AND (h.section = ? OR h.section = '' OR h.section IS NULL)
                                       AND h.due_date < CURDATE()
                                       AND NOT EXISTS (
                                           SELECT 1 FROM homework_submissions hs
                                           WHERE hs.homework_id = h.id AND hs.student_id = ?
                                       )
                                     ORDER BY h.due_date DESC
                                     LIMIT 5");
            if ($hwStmt) {
                $hwStmt->bind_param("isiisi", $institution_id, $className, $session_id, $technologyId, $section, $student_id);
                $hwStmt->execute();
                $hwRes = $hwStmt->get_result();
                while ($row = $hwRes->fetch_assoc()) {
                    $missedAssessments[] = [
                        'type' => 'Assignment',
                        'title' => $row['title'],
                        'subject' => $row['subject_name'] ?? 'General',
                        'due_date' => $row['due_date']
                    ];
                }
                $hwStmt->close();
            }

            // Past unattempted quizzes
            $quizStmt = $conn->prepare("SELECT q.id, q.title, q.end_time, s.subject_name
                                       FROM quizzes q
                                       LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                                       WHERE q.institution_id = ? AND q.class_name = ?
                                         AND (q.session_id = ? OR q.session_id IS NULL)
                                         AND (q.technology_id = ? OR q.technology_id = 0 OR q.technology_id IS NULL)
                                         AND (q.department_id = ? OR q.department_id = 0 OR q.department_id IS NULL)
                                         AND (q.section = ? OR q.section = '' OR q.section IS NULL)
                                         AND q.end_time < NOW()
                                         AND NOT EXISTS (
                                             SELECT 1 FROM quiz_attempts qa
                                             WHERE qa.quiz_id = q.id AND qa.student_id = ?
                                         )
                                       ORDER BY q.end_time DESC
                                       LIMIT 5");
            if ($quizStmt) {
                $quizStmt->bind_param("isiiisi", $institution_id, $className, $session_id, $technologyId, $departmentId, $section, $student_id);
                $quizStmt->execute();
                $quizRes = $quizStmt->get_result();
                while ($row = $quizRes->fetch_assoc()) {
                    $dueStr = (!empty($row['end_time']) && strpos($row['end_time'], '0000') === false) ? substr($row['end_time'], 0, 10) : 'Overdue';
                    $missedAssessments[] = [
                        'type' => 'Quiz',
                        'title' => $row['title'],
                        'subject' => $row['subject_name'] ?? 'General',
                        'due_date' => $dueStr
                    ];
                }
                $quizStmt->close();
            }
        }


        // 6. Recent Results (Exam / Performance entries)
        $recentResults = [];
        $recStmt = $conn->prepare("SELECT p.id, p.marks, p.max_marks, p.percentage, p.grade, p.exam_date, p.exam_type, p.exam_name,
                                          s.subject_name, ae.title as event_title
                                   FROM performance p
                                   JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                                   LEFT JOIN assessment_events ae ON p.assessment_event_id = ae.id
                                   WHERE p.student_id = ? AND p.institution_id = ?
                                   ORDER BY p.exam_date DESC, p.created_at DESC
                                   LIMIT 6");
        if ($recStmt) {
            $recStmt->bind_param("ii", $student_id, $institution_id);
            $recStmt->execute();
            $recRes = $recStmt->get_result();
            while ($row = $recRes->fetch_assoc()) {
                $marks = (float)$row['marks'];
                $maxMarks = (float)$row['max_marks'];
                $pct = $row['percentage'] !== null ? (float)$row['percentage'] : ($maxMarks > 0 ? round(($marks / $maxMarks) * 100, 1) : null);
                $recentResults[] = [
                    'id' => (int)$row['id'],
                    'exam_date' => $row['exam_date'],
                    'exam_type' => $row['exam_type'] ?: 'Assessment',
                    'exam_name' => $row['exam_name'] ?: ($row['event_title'] ?: $row['exam_type']),
                    'subject_name' => $row['subject_name'],
                    'marks' => $marks,
                    'max_marks' => $maxMarks,
                    'percentage' => $pct,
                    'grade' => $row['grade'] ?: '-'
                ];
            }
            $recStmt->close();
        }

        $overallGrade = self::getGradeDetails($gradingMetrics['academic_average']);

        return [
            'success' => true,
            'data' => [
                'student' => [
                    'id' => (int)$student['id'],
                    'name' => $student['name'],
                    'roll_no' => $student['roll_no'] ?: 'N/A',
                    'class_name' => $student['class_name'] ?: 'N/A',
                    'section' => $student['section'] ?: '-',
                    'technology_name' => $student['technology_name'] ?? '',
                    'student_token' => $student['username'] ?? '',
                    'photo_url' => $photoUrl
                ],
                'summary' => [
                    'academic_average' => $gradingMetrics['academic_average'] !== null ? round($gradingMetrics['academic_average'], 1) : null,
                    'coverage' => round($gradingMetrics['assessment_coverage'] ?? 0, 1),
                    'grade' => $overallGrade['grade'] ?? 'N/A',
                    'grade_class' => $overallGrade['class'] ?? 'grade-muted',
                    'attendance_percentage' => $attendancePercentage,
                    'attendance_present' => (int)$attStats['present'] + (int)$attStats['late'],
                    'attendance_total' => $totalDays,
                    'failed_subjects_count' => $failedSubjectsCount,
                    'missed_assessments_count' => count($missedAssessments)
                ],
                'risk' => [
                    'status' => $riskEval['status'] ?? 'Insufficient Data',
                    'is_at_risk' => !empty($riskEval['is_at_risk']),
                    'status_badge_class' => $riskEval['status_badge_class'] ?? 'status-insufficient',
                    'matched_rules' => $riskEval['matched_rules'] ?? [],
                    'reasons' => $riskEval['reasons'] ?? []
                ],
                'subject_breakdown' => $subjectBreakdown,
                'missed_assessments' => $missedAssessments,
                'recent_results' => $recentResults
            ]
        ];
    }

    /**
     * Compute Student Portal Performance view metrics (Exams, Quizzes, HW, Weighted index)
     */
    public static function getStudentPortalPerformance(mysqli $conn, int $student_id): array {
        $institution_id = 0;
        $student_session = 1;
        $student_stmt = $conn->prepare("SELECT institution_id FROM students WHERE id = ? LIMIT 1");
        if ($student_stmt) {
            $student_stmt->bind_param("i", $student_id);
            $student_stmt->execute();
            if ($s_row = $student_stmt->get_result()->fetch_assoc()) {
                $institution_id = (int)($s_row['institution_id'] ?? 0);
            }
            $student_stmt->close();
        }

        if ($institution_id <= 0) {
            return [
                'exams'          => [],
                'chart_data'     => ['labels' => [], 'data' => []],
                'weighted_index' => 0.0,
                'exam_avg'       => 0.0,
                'quiz_avg'       => 0.0,
                'hw_avg'         => 0.0
            ];
        }

        $student = self::getStudentDossierProfile($conn, $student_id, $institution_id);
        if ($student) {
            $student_session = (int)($student['session_id'] ?? 1);
        }

        // 1. Fetch exam records
        $exams = [];
        $exam_q = "SELECT p.*, s.subject_name 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                   WHERE p.student_id = ? AND p.institution_id = ?
                   ORDER BY p.exam_date DESC";
        $stmt = $conn->prepare($exam_q);
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $exams[] = $row;
            $stmt->close();
        }

        // 2. Chart Data (Average per Subject)
        $chart_data = ['labels' => [], 'data' => []];
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, [$student_id], $institution_id, $student_session);
        $studentSubjMetrics = $subjectMetrics[$student_id] ?? [];

        if (!empty($studentSubjMetrics)) {
            $subjIds = array_keys($studentSubjMetrics);
            $idList = implode(',', array_map('intval', $subjIds));
            $s_res = $conn->query("SELECT id, subject_name FROM subjects WHERE institution_id = " . intval($institution_id) . " AND id IN ($idList)");
            $subjectNames = [];
            if ($s_res) {
                while ($row = $s_res->fetch_assoc()) $subjectNames[$row['id']] = $row['subject_name'];
            }
            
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
    public static function getPerformanceHistory(mysqli $conn, int $institutionId, array $filters, array $institution, ?array $allowedTechnologyIds = null): array {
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
        $where .= self::technologyScopeClause($allowedTechnologyIds, 's.technology_id');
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
            if ($allowedTechnologyIds !== null && !in_array($tech_id, array_map('intval', $allowedTechnologyIds), true)) {
                return ['success' => false, 'message' => 'Technology access denied.'];
            }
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
        $session_id_calc = $session_id > 0
            ? $session_id
            : (($institution['active_session_id'] ?? 0) > 0 ? (int)$institution['active_session_id'] : 1);
        $gradingMetrics = GradingEngine::computeBulkAcademicMetrics($conn, $student_ids, $institutionId, $session_id_calc);
        $subjectMetrics = GradingEngine::computeBulkSubjectMetrics($conn, $student_ids, $institutionId, $session_id_calc);
        
        $riskSettings = AcademicRiskService::getSettings($conn, $institutionId, $session_id_calc);
        $riskSettings = AcademicRiskService::resolveSettings($riskSettings);

        $students = [];
        $top_weighted_score = 0;
        $top_performer = 'N/A';
        $eligible_student_found = false;
        $at_risk_count = 0;
        $global_categories = [];
        
        $grade_bands = [
            'A+' => ['count' => 0, 'min_pct' => 90.0, 'max_pct' => 100.0, 'label' => 'A+ (90-100%)', 'color' => '#10b981'],
            'A'  => ['count' => 0, 'min_pct' => 80.0, 'max_pct' => 89.9,  'label' => 'A (80-89%)',   'color' => '#059669'],
            'B'  => ['count' => 0, 'min_pct' => 70.0, 'max_pct' => 79.9,  'label' => 'B (70-79%)',   'color' => '#3b82f6'],
            'C'  => ['count' => 0, 'min_pct' => 60.0, 'max_pct' => 69.9,  'label' => 'C (60-69%)',   'color' => '#f59e0b'],
            'D'  => ['count' => 0, 'min_pct' => 50.0, 'max_pct' => 59.9,  'label' => 'D (50-59%)',   'color' => '#64748b'],
            'F'  => ['count' => 0, 'min_pct' => 0.0,  'max_pct' => 49.9,  'label' => 'F (<50%)',     'color' => '#ef4444'],
        ];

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
            $assessedSubjects = 0;
            foreach ($subjMet as $sub => $sm) {
                if ($sm['subject_academic_average'] !== null) $assessedSubjects++;
                if ($sm['subject_academic_average'] !== null && $sm['subject_academic_average'] < AcademicRiskService::SCHOLARAIMS_BASELINE_PASS_MARK) {
                    $failedSubjects++;
                }
            }
            
            $weighted_score = $metrics['academic_average'];
             
            $row['weighted_score'] = $weighted_score;
            $row['academic_average'] = $weighted_score;
            $row['assessment_coverage'] = $metrics['assessment_coverage'];
            $row['avg_exam_score'] = $weighted_score; // fallback for legacy views
            $row['avg_quiz_score'] = 0; // legacy
            $row['avg_hw_score'] = 0; // legacy
            $row['rank_eligible'] = $metrics['assessment_coverage'] > 0 ? true : false;

            if ($row['rank_eligible'] && $weighted_score !== null) {
                $gradeDetails = self::getGradeDetails($weighted_score);
                $g = $gradeDetails['grade'];
                if (isset($grade_bands[$g])) {
                    $grade_bands[$g]['count']++;
                }
                $row['grade'] = $g;
                $row['grade_class'] = $gradeDetails['class'];
            } else {
                $row['grade'] = '-';
                $row['grade_class'] = 'grade-muted';
            }
            
            $row['assessed_subjects_count'] = $assessedSubjects;
            $row['failed_subjects_count'] = $failedSubjects;
            $riskStats = [
                'academic_average' => $metrics['academic_average'],
                'academic_data_available' => $metrics['assessment_coverage'] > 0,
                'graded_assessment_count' => 0, // Fallback if missing
                'failed_subjects_count' => $failedSubjects,
                'assessed_subjects_count' => $assessedSubjects,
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
                    JOIN students s ON p.student_id = s.id 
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

        // 5. Overall Pass Rate, Average Score & Grade Distribution
        $passed_count = 0;
        $assessed_count = 0;
        $assessed_weighted_sum = 0.0;
        foreach ($students as $stu) {
            if ($stu['rank_eligible'] && $stu['weighted_score'] !== null) {
                $assessed_count++;
                $assessed_weighted_sum += (float)$stu['weighted_score'];
                if ($stu['weighted_score'] >= AcademicRiskService::SCHOLARAIMS_BASELINE_PASS_MARK) {
                    $passed_count++;
                }
            }
        }
        $pass_rate = $assessed_count > 0 ? round(($passed_count / $assessed_count) * 100, 1) : 0;
        $avg_score = $assessed_count > 0 ? round($assessed_weighted_sum / $assessed_count, 1) : 0;
        $insufficient_data_count = count($students) - $assessed_count;

        $grade_distribution = [];
        foreach ($grade_bands as $gKey => $gMeta) {
            $count = $gMeta['count'];
            $pct = $assessed_count > 0 ? round(($count / $assessed_count) * 100, 1) : 0.0;
            $grade_distribution[] = [
                'grade' => $gKey,
                'label' => $gMeta['label'],
                'count' => $count,
                'percentage' => $pct,
                'color' => $gMeta['color']
            ];
        }

        $total_students = max(1, count($students));
        $avg_coverage = 0;
        foreach ($students as $stu) $avg_coverage += $stu['assessment_coverage'];
        $avg_coverage = round($avg_coverage / $total_students, 1);

        return [
            'success' => true,
            'students' => $students,
            'stats' => [
                'avg' => $avg_score,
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
                'trend_data' => $trend_data,
                'grade_distribution' => $grade_distribution
            ]
        ];
    }

    /**
     * Fetch cascading dropdown filter options (technologies, classes, sections, students, and session dates).
     */
    public static function getSessionFilters(mysqli $conn, int $institutionId, array $filters, ?array $allowedTechnologyIds = null): array {
        $session_id = intval($filters['session_id'] ?? -1);
        $class_name = trim($filters['class_name'] ?? '');
        $section    = trim($filters['section'] ?? '');
        $tech_id    = intval($filters['technology_id'] ?? 0);
        if ($tech_id > 0 && $allowedTechnologyIds !== null && !in_array($tech_id, array_map('intval', $allowedTechnologyIds), true)) {
            return ['success' => false, 'message' => 'Technology access denied.'];
        }
        
        // 0. Fetch Technologies
        $technologies = [];
        $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                       FROM technologies t 
                       JOIN departments d ON t.dept_id = d.id 
                       WHERE d.institution_id = ?";
        $tech_query .= self::technologyScopeClause($allowedTechnologyIds, 't.id') . " ORDER BY d.name, t.name";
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
        $configured = $allowedTechnologyIds === null ? (new AcademicClassService($conn, $institutionId))->getActiveClasses() : [];
        $classes = array_column($configured, 'class_name');
        if (!$classes) {
            $class_query = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
            $c_params = [$institutionId];
            $c_types = 'i';
            if ($session_id != -1) {
                $class_query .= ' AND session_id = ?';
                $c_params[] = $session_id;
                $c_types .= 'i';
            }
            if ($tech_id > 0) {
                $class_query .= ' AND technology_id = ?';
                $c_params[] = $tech_id;
                $c_types .= 'i';
            }
            $class_query .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
            $class_query .= ' ORDER BY class_name ASC';
            if ($stmt = $conn->prepare($class_query)) {
                $stmt->bind_param($c_types, ...$c_params);
                $stmt->execute();
                $classes = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                $stmt->close();
            }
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
        $section_query .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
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
        $student_query .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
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
    public static function getPerformanceExportData(mysqli $conn, int $institutionId, array $filters, ?array $allowedTechnologyIds = null): array {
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
            $verifySql = "SELECT id FROM students WHERE id = ? AND institution_id = ?";
            $verifySql .= self::technologyScopeClause($allowedTechnologyIds, 'technology_id');
            $verify = $conn->prepare($verifySql);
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
        $where .= self::technologyScopeClause($allowedTechnologyIds, 's.technology_id');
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
        
        $session_id_calc = $sessionId > 0 ? $sessionId : max(1, (int)($filters['active_session_id'] ?? 0));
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
        $student = $institution_id > 0 ? self::getStudentDossierProfile($conn, $student_id, $institution_id) : null;
        if (!$student) throw new DomainException('Student unavailable in this institution.');
        $class_name = $student['class_name'] ?? 'Class';
        $student_session = (int)($student['session_id'] ?? 1);

        // 2. Fetch exam records
        $exams = [];
        $exam_q = "SELECT p.*, s.subject_name 
                   FROM performance p 
                   JOIN subjects s ON p.subject_id = s.id AND s.institution_id = p.institution_id
                   WHERE p.student_id = ? AND p.institution_id = ?
                   ORDER BY p.exam_date DESC";
        if ($stmt = $conn->prepare($exam_q)) {
            $stmt->bind_param("ii", $student_id, $institution_id);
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
            $subjIds = array_keys($studentSubjMetrics);
            $idList = implode(',', array_map('intval', $subjIds));
            $s_res = $conn->query("SELECT id, subject_name FROM subjects WHERE institution_id = " . intval($institution_id) . " AND id IN ($idList)");
            $subjectNames = [];
            if ($s_res) {
                while ($row = $s_res->fetch_assoc()) $subjectNames[$row['id']] = $row['subject_name'];
            }
            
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
