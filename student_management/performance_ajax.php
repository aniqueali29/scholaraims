<?php
header('Content-Type: application/json');
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/performance_helper.php'); 

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}

if (($_SESSION['role'] ?? '') === 'student' || !empty($_SESSION['student_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission Denied']);
    exit;
}

$inst_check = checkInstitutionApproval($conn);
if (!$inst_check['approved'] || empty($inst_check['institution'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $inst_check['message'] ?? 'Institution is not approved']);
    exit;
}
$institution = $inst_check['institution'];
$GLOBALS['institution'] = $institution;
date_default_timezone_set($institution['timezone'] ?? 'Asia/Karachi');

$institution_id = (int)$institution['id'];
$action = $_POST['action'] ?? '';

if (empty($_SESSION['csrf_token']) || empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

// PERMISSION CHECK
if (!checkPermission('performance')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission Denied']);
    exit;
}

if ($action === 'get_performance_history') {
    $default_start = $institution['active_session_start'] ?? date('Y-01-01');
    $default_end   = $institution['active_session_end'] ?? date('Y-12-31');

    $session_id = intval($_POST['session_id'] ?? -1);
    $start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : $default_start;
    $end_date   = !empty($_POST['end_date']) ? $_POST['end_date'] : $default_end;

    // 1. Initial Format Check (SQL Injection & Malformed Protection)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
        echo json_encode(['success' => false, 'message' => 'Invalid date format. Use YYYY-MM-DD.']);
        exit;
    }

    // 2. Semantic Validation (Real calendar dates)
    $f_start = DateTime::createFromFormat('Y-m-d', $start_date);
    $f_end   = DateTime::createFromFormat('Y-m-d', $end_date);
    
    if (!$f_start || $f_start->format('Y-m-d') !== $start_date || !$f_end || $f_end->format('Y-m-d') !== $end_date) {
        echo json_encode(['success' => false, 'message' => 'Invalid calendar date provided.']);
        exit;
    }

    // 3. Logical Order Check
    if ($f_start > $f_end) {
        echo json_encode(['success' => false, 'message' => 'Start date must be before end date']);
        exit;
    }

    // SESSION VALIDATION (Critical Security Fix)
    if ($session_id != -1) {
        $chk_sess = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
        $chk_sess->bind_param("ii", $session_id, $institution_id);
        $chk_sess->execute();
        if ($chk_sess->get_result()->num_rows === 0) {
             echo json_encode(['success' => false, 'message' => 'Invalid Session ID']);
             exit;
        }
        $chk_sess->close();
    }
    
    $exam_type = trim($_POST['exam_type'] ?? '');
    $class_name = trim($_POST['class_name'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);
    $student_id = intval($_POST['student_id'] ?? 0);

    // 1. Build Base Where Clause
    $where = "s.institution_id = ? AND s.status = 'active'";
    $params = [$institution_id];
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
        // SECURITY CHECK: Verify student belongs to this institution
        $verify = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
        $verify->bind_param("ii", $student_id, $institution_id);
        $verify->execute();
        if ($verify->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid student access']);
            exit;
        }
        $verify->close();

        $where .= " AND s.id = ?";
        $params[] = $student_id;
        $types .= "i";
    }

    // Performance filters (for inner join or exists)
    // SECURITY FIX: Added institution_id check to performance table
    $perf_where = "p.exam_date BETWEEN ? AND ? AND p.institution_id = ?";
    $perf_params = [$start_date, $end_date, $institution_id];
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
    
    // Parameter Order:
    // 1. Performance ($perf_params: start, end, inst_id, [exam_type])
    // 2. HW Stats ($sub_params[0,1]: start, end)
    // 3. Quiz Stats ($sub_params[2,3]: start, end)
    // 4. Students ($params: inst_id, [session, class, section, student])
    
    $sub_hw_params = [$start_date, $end_date];
    $sub_quiz_params = [$start_date, $end_date];
    $sub_types = "ssss"; // 2 for hw, 2 for quiz
    
    $all_params = array_merge($perf_params, $sub_hw_params, $sub_quiz_params, $params);
    $all_types = $perf_types . $sub_types . $types;
    
    $stmt->bind_param($all_types, ...$all_params);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $students = [];
    $total_weighted_pct = 0;
    $top_weighted_score = 0;
    $top_performer = 'N/A';
    
    // Track category averages for overall stats
    $cat_stats = [
        'exam_sum' => 0, 'exam_count' => 0,
        'quiz_sum' => 0, 'quiz_count' => 0,
        'hw_sum' => 0, 'hw_count' => 0
    ];

    while($row = $res->fetch_assoc()) {
        $exam_avg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
        $quiz_avg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
        $hw_avg = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;
        
        // FAIRNESS FIX: Use Shared Fixed Weights Logic
        $weighted_score = calculateWeightedScore($exam_avg, $quiz_avg, $hw_avg);
         
        $row['weighted_score'] = $weighted_score;
        $row['avg_exam_score'] = $exam_avg !== null ? round($exam_avg, 1) : null;
        $row['avg_quiz_score'] = $quiz_avg !== null ? round($quiz_avg, 1) : null;
        $row['avg_hw_score'] = $hw_avg !== null ? round($hw_avg, 1) : null;
        
        $students[] = $row;
        
        // Aggregates for global stats
        if($exam_avg > 0) { $cat_stats['exam_sum'] += $exam_avg; $cat_stats['exam_count']++; }
        if($quiz_avg > 0) { $cat_stats['quiz_sum'] += $quiz_avg; $cat_stats['quiz_count']++; }
        if($hw_avg > 0) { $cat_stats['hw_sum'] += $hw_avg; $cat_stats['hw_count']++; }
        
        if($weighted_score > $top_weighted_score) {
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
    
    // Fix: Use correct types for this specific query (WHERE + PERF_WHERE)
    // $where uses $params ($types)
    // $perf_where uses $perf_params ($perf_types)
    $count_types = $types . $perf_types;
    $count_params = array_merge($params, $perf_params);
    
    $stmt->bind_param($count_types, ...$count_params);
    $stmt->execute();
    $total_exams = $stmt->get_result()->fetch_assoc()['total_exams'] ?? 0;
    $stmt->close();

    echo json_encode([
        'success' => true,
        'students' => $students,
        'stats' => [
            'avg' => $cat_stats['exam_count'] > 0 || $cat_stats['quiz_count'] > 0 || $cat_stats['hw_count'] > 0 
                     ? round($total_weighted_pct / max(1, count($students)), 1) : 0,
            'exam_avg' => $cat_stats['exam_count'] > 0 ? round($cat_stats['exam_sum'] / $cat_stats['exam_count'], 1) : 0,
            'quiz_avg' => $cat_stats['quiz_count'] > 0 ? round($cat_stats['quiz_sum'] / $cat_stats['quiz_count'], 1) : 0,
            'hw_avg' => $cat_stats['hw_count'] > 0 ? round($cat_stats['hw_sum'] / $cat_stats['hw_count'], 1) : 0,
            'total_exams' => $total_exams,
            'top_performer' => $top_performer
        ]
    ]);
} elseif ($action === 'get_session_filters') {
    $session_id = intval($_POST['session_id'] ?? -1);
    $class_name = trim($_POST['class_name'] ?? '');
    $section    = trim($_POST['section'] ?? '');
    $tech_id    = intval($_POST['technology_id'] ?? 0);
    
    // 0. Fetch Technologies
    $technologies = [];
    $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                   FROM technologies t 
                   JOIN departments d ON t.dept_id = d.id 
                   WHERE d.institution_id = ? 
                   ORDER BY d.name, t.name";
    if ($stmt = $conn->prepare($tech_query)) {
        $stmt->bind_param("i", $institution_id);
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
    $c_params = [$institution_id];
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
        while($row = $res->fetch_assoc()) $classes[] = $row['class_name'];
        $stmt->close();
    }

    // 2. Fetch Sections
    $sections = [];
    $section_query = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' AND status='active'";
    $s_params = [$institution_id];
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
        while($row = $res->fetch_assoc()) $sections[] = $row['section'];
        $stmt->close();
    }

    // 3. Fetch Student List
    $students = [];
    $student_query = "SELECT id, name FROM students WHERE institution_id = ? AND status='active'";
    $st_params = [$institution_id];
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
        while($row = $res->fetch_assoc()) $students[] = $row;
        $stmt->close();
    }

    // 4. Fetch Date Range for selected session
    $dates = ['start' => date('Y-01-01'), 'end' => date('Y-12-31')];
    if ($session_id != -1) {
        $dt_q = "SELECT start_date, end_date FROM academic_sessions WHERE id = ? AND institution_id = ?";
        if ($stmt = $conn->prepare($dt_q)) {
            $stmt->bind_param("ii", $session_id, $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $dates['start'] = $row['start_date'];
                $dates['end'] = $row['end_date'];
            }
            $stmt->close();
        }
    }

    echo json_encode([
        'success' => true,
        'technologies' => $technologies,
        'classes' => $classes,
        'sections' => $sections,
        'students' => $students,
        'dates' => $dates
    ]);
}
?>
