<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die("Access Denied: Please login.");
}

// Permission Check
// Ensure function exists via include, if not, logic error but fail safe
if (!function_exists('checkPermission')) {
    require_once('../includes/app_context.php');
}
require_once('../includes/performance_helper.php'); // Shared Logic
if (!checkPermission('performance')) {
    http_response_code(403);
    die("Access Denied: You do not have permission to export performance data.");
}

if (empty($_SESSION['csrf_token']) || empty($_POST['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die("Access Denied: Invalid security token (Please use the Export button)");
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];
$institution_name = $institution['institution_name'];

// Global Timezone - Use institution specific or fallback
date_default_timezone_set($institution['timezone'] ?? 'Asia/Karachi');

$format = $_POST['format'] ?? 'csv';
$session_id = intval($_POST['session_id'] ?? -1);

// VALIDATE SESSION for Security
if ($session_id != -1) {
    $chk_sess = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
    $chk_sess->bind_param("ii", $session_id, $institution_id);
    $chk_sess->execute();
    if ($chk_sess->get_result()->num_rows === 0) {
        die("Invalid Session ID: " . htmlspecialchars($session_id) . " for Institution: " . htmlspecialchars($institution_id));
    }
    $chk_sess->close();
}
// Default: Use Session Dates if available, otherwise fallback
$default_start = $institution['active_session_start'] ?? date('Y-01-01');
$default_end   = $institution['active_session_end'] ?? date('Y-12-31');

$start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : $default_start;
$end_date = !empty($_POST['end_date']) ? $_POST['end_date'] : $default_end;

// 1. Initial Format Check (SQL Injection & Malformed Protection)
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    die("Invalid date format. Please use YYYY-MM-DD.");
}

// 2. Semantic Validation (Real calendar dates)
$f_start = DateTime::createFromFormat('Y-m-d', $start_date);
$f_end   = DateTime::createFromFormat('Y-m-d', $end_date);

if (!$f_start || $f_start->format('Y-m-d') !== $start_date || !$f_end || $f_end->format('Y-m-d') !== $end_date) {
    die("Invalid calendar date provided.");
}

// 3. Logical Order Check
if ($f_start > $f_end) {
    die("Start date must be before end date.");
}

$exam_type = trim($_POST['exam_type'] ?? '');
$class_name = trim($_POST['class_name'] ?? '');
$section = trim($_POST['section'] ?? '');
$student_id = intval($_POST['student_id'] ?? 0);

// Basic Truncation (Prevent DoS via huge strings)
if (strlen($class_name) > 50) $class_name = substr($class_name, 0, 50);
if (strlen($section) > 20) $section = substr($section, 0, 20);
if (strlen($exam_type) > 50) $exam_type = substr($exam_type, 0, 50);

// Build Query
$where = "s.institution_id = ?";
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
if ($student_id > 0) {
    // SECURITY CHECK: Verify student belongs to this institution
    $verify = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
    $verify->bind_param("ii", $student_id, $institution_id);
    $verify->execute();
    if ($verify->get_result()->num_rows === 0) {
        die("Invalid student access");
    }
    $verify->close();

    $where .= " AND s.id = ?";
    $params[] = $student_id;
    $types .= "i";
}

// SECURITY FIX: Added institution_id check to prevent cross-institution data leakage
$perf_where = "p.exam_date BETWEEN ? AND ? AND p.institution_id = ?";
$perf_params = [$start_date, $end_date, $institution_id];
$perf_types = "ssi";

if (!empty($exam_type)) {
    $perf_where .= " AND p.exam_type = ?";
    $perf_params[] = $exam_type;
    $perf_types .= "s";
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
          LEFT JOIN performance p ON s.id = p.student_id AND $perf_where
          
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

// Parameter Bindings
$sub_hw_params = [$start_date, $end_date];
$sub_quiz_params = [$start_date, $end_date];
$sub_types = "ssss";

$all_params = array_merge($perf_params, [$institution_id, $institution_id], $sub_hw_params, $sub_quiz_params, $params);
$all_types = $perf_types . "ii" . $sub_types . $types;


if (!$stmt->bind_param($all_types, ...$all_params)) {
    die("Database error: Failed to bind parameters");
}
if (!$stmt->execute()) {
    die("Database error: Query execution failed");
}
$result = $stmt->get_result();

if ($format === 'csv') {
    $filename = ($student_id > 0) ? "individual_report_" . $student_id . "_" . date('Y-m-d') . ".csv" : "unified_performance_" . date('Y-m-d_H-i') . ".csv";
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');


    if ($student_id > 0 && $result->num_rows === 1) {
        $student = $result->fetch_assoc();
        
        // 1. Profile Section
        fputcsv($output, ['INDIVIDUAL PERFORMANCE REPORT']);
        fputcsv($output, ['Generated', date('Y-m-d H:i')]);
        fputcsv($output, []);
        fputcsv($output, ['STUDENT DETAILS']);
        fputcsv($output, sanitizeCsvRow(['Name', $student['student_name']]));
        fputcsv($output, sanitizeCsvRow(['Roll No', $student['roll_no']]));
        fputcsv($output, sanitizeCsvRow(['Father Name', $student['father_name'] ?: '-']));
        fputcsv($output, sanitizeCsvRow(['Gender', $student['gender'] ?: '-']));
        fputcsv($output, sanitizeCsvRow(['DOB', $student['dob'] ?: '-']));
        fputcsv($output, sanitizeCsvRow(['Phone', $student['phone'] ?: '-']));
        fputcsv($output, sanitizeCsvRow(['Address', $student['address'] ?: '-']));
        fputcsv($output, sanitizeCsvRow(['Class/Section', $student['class_name'] . ' (' . ($student['section'] ?: '-') . ')']));
        fputcsv($output, []);
        
        // 2. Summary Section
        fputcsv($output, ['OVERALL STATS']);
        fputcsv($output, sanitizeCsvRow(["Final Avg (Exams)", round(floatval($student['avg_exam_score'] ?? 0), 1) . '%']));
        fputcsv($output, sanitizeCsvRow(["Final Avg (Quizzes)", round(floatval($student['avg_quiz_score'] ?? 0), 1) . '%']));
        fputcsv($output, sanitizeCsvRow(["Final Avg (Homework)", round(floatval($student['avg_hw_score'] ?? 0), 1) . '%']));
        fputcsv($output, sanitizeCsvRow(["Attendance (%)", round(floatval($student['att_percentage'] ?? 0), 1) . '%']));
        fputcsv($output, sanitizeCsvRow(["Fee Balance", INST_CURRENCY_SYMBOL . " " . number_format(floatval($student['fee_balance'] ?? 0), 0)]));

        $exam_avg = intval($student['exams_taken'] ?? 0) > 0 ? floatval($student['avg_exam_score']) : null;
        $quiz_avg = $student['avg_quiz_score'] !== null ? floatval($student['avg_quiz_score']) : null;
        $hw_avg = $student['avg_hw_score'] !== null ? floatval($student['avg_hw_score']) : null;
        fputcsv($output, sanitizeCsvRow(["Weighted Index", calculateWeightedScore($exam_avg, $quiz_avg, $hw_avg) . '%']));

        fputcsv($output, []);

        
        // 3. Detailed Results Section
        fputcsv($output, ['EXAM HISTORY']);
        fputcsv($output, ['Date', 'Type', 'Title', 'Subject', 'Marks/Total', 'Percentage', 'Grade']);
        
        $det_stmt = $conn->prepare("SELECT p.*, s.subject_name FROM performance p JOIN subjects s ON p.subject_id = s.id WHERE p.student_id = ? AND p.institution_id = ? ORDER BY p.exam_date DESC");
        $det_stmt->bind_param("ii", $student_id, $institution_id);
        $det_stmt->execute();
        $det_res = $det_stmt->get_result();
        while ($p = $det_res->fetch_assoc()) {
            fputcsv($output, sanitizeCsvRow([$p['exam_date'], $p['exam_type'], $p['exam_name'], $p['subject_name'], $p['marks_obtained'] . '/' . $p['total_marks'], round($p['percentage'], 1) . '%', $p['grade']]));
        }
        $det_stmt->close();
    } else {
        fputcsv($output, [
            'Student Name', 'Roll No', 'Father Name', 'Gender', 'DOB', 'Phone', 'Address', 
            'Class', 'Section', 'Exam Avg', 'Quiz Avg', 'HW Avg', 'Att. %', 'Fee Balance', 'Weighted Index'
        ]);
        
        while ($row = $result->fetch_assoc()) {
            $exam_avg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
            $quiz_avg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
            $hw_avg = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;
            $weighted = calculateWeightedScore($exam_avg, $quiz_avg, $hw_avg);

            $e_str = $exam_avg !== null ? round($exam_avg, 1) . '%' : 'N/A';
            $q_str = $quiz_avg !== null ? round($quiz_avg, 1) . '%' : 'N/A';
            $h_str = $hw_avg !== null ? round($hw_avg, 1) . '%' : 'N/A';

            fputcsv($output, sanitizeCsvRow([
                $row['student_name'], $row['roll_no'], $row['father_name'] ?: '-', $row['gender'] ?: '-', $row['dob'] ?: '-', $row['phone'] ?: '-', $row['address'] ?: '-', 
                $row['class_name'], $row['section'] ?: '-', $e_str, $q_str, $h_str, round(floatval($row['att_percentage']), 1) . '%', 'Rs. ' . number_format($row['fee_balance'], 0), $weighted . '%'
            ]));
        }
    }
    fclose($output);
    logAdminAction($conn, $institution_id, $_SESSION['email'], "PERFORMANCE_EXPORT", "Exported performance records to CSV: $filename");
    exit;
}
 else if ($format === 'pdf') {
    logAdminAction($conn, $institution_id, $_SESSION['email'], "PERFORMANCE_GENERATE", "Generated performance report for print/PDF. Student ID: " . ($student_id ?: 'All') . ", Class: " . ($class_name ?: 'All'));
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Performance Report - <?php echo htmlspecialchars($institution_name); ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        
        <style nonce="<?= CSP_NONCE ?>">
            @media print { .no-print { display: none; } @page { margin: 1cm; } }
            body { font-family: 'Segoe UI', sans-serif; font-size: 11px; }
            .header-info { border-bottom: 2px solid #333; margin-bottom: 20px; padding-bottom: 10px; }
            th { background-color: #f8f9fa !important; -webkit-print-color-adjust: exact; }
            .weighted-index { font-weight: 800; color: #4b49ac; }
        </style>
    </head>
    <body>
        <div class="container-fluid py-4">
            <div class="no-print mb-4 text-center">
                <div class="alert alert-info">
                    Performance Report Generated Successfully.
                    <br>
                    <button class="btn btn-primary mt-2" id="btnPrintPerfReport">Print Report</button>
                    <button class="btn btn-secondary mt-2" id="btnClosePerfReport">Close Window</button>
                </div>
            </div>

            <div class="header-info d-flex justify-content-between align-items-end">
                <div>
                    <h4 class="mb-1"><?php echo htmlspecialchars($institution_name); ?></h4>
                </div>
                <div class="text-end">
                    <p class="mb-0"><b>Period:</b> <?php echo htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8'); ?> to <?php echo htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="mb-0 text-muted">Generated on: <?php echo date('Y-m-d H:i'); ?></p>
                </div>
            </div>

            <table class="table table-bordered table-striped table-sm">
                <thead>
                    <tr>
                        <th>Student Details</th>
                        <th class="text-center">Class</th>
                        <th width="80" class="text-center">Exam Avg</th>
                        <th width="80" class="text-center">Quiz Avg</th>
                        <th width="80" class="text-center">HW Avg</th>
                        <th width="100" class="text-center bg-primary bg-opacity-10">Weighted Index</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    if ($result->num_rows === 0) {
                        echo "<tr><td colspan='6' class='text-center py-4'>No performance records found.</td></tr>";
                    } else {
                        while ($row = $result->fetch_assoc()) {
                            $exam_avg = intval($row['exams_taken'] ?? 0) > 0 ? floatval($row['avg_exam_score']) : null;
                            $quiz_avg = $row['avg_quiz_score'] !== null ? floatval($row['avg_quiz_score']) : null;
                            $hw_avg = $row['avg_hw_score'] !== null ? floatval($row['avg_hw_score']) : null;
                            
                            // FAIRNESS FIX: Use Shared Dynamic/Proportional Weights Logic
                            $weighted = calculateWeightedScore($exam_avg, $quiz_avg, $hw_avg);

                            echo "<tr>
                                    <td>
                                        <b>" . htmlspecialchars($row['student_name']) . "</b><br>
                                        <small class='text-muted'>Roll: " . htmlspecialchars($row['roll_no']) . "</small>
                                    </td>
                                    <td class='text-center'>" . htmlspecialchars($row['class_name']) . " " . htmlspecialchars($row['section']) . "</td>
                                    <td class='text-center'>" . round($exam_avg, 1) . "%</td>
                                    <td class='text-center'>" . round($quiz_avg, 1) . "%</td>
                                    <td class='text-center'>" . round($hw_avg, 1) . "%</td>
                                    <td class='text-center weighted-index'>" . $weighted . "%</td>
                                  </tr>";
                        }
                    }
                    ?>
                </tbody>
            </table>
            
            <div class="mt-4 text-center text-muted small">
                Calculated Weights: Exams 60% | Quizzes 25% | Homework 15%
            <script nonce="<?= CSP_NONCE ?>">
                document.getElementById('btnPrintPerfReport')?.addEventListener('click', () => window.print());
                document.getElementById('btnClosePerfReport')?.addEventListener('click', () => window.close());
            </script>
        </div>
    </body>
    </html>
    <?php
}

