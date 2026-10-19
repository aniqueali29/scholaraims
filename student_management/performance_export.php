<?php
/**
 * ScholarAIMS - Academic Performance Export Controller
 * Thin controller managing authentication, authorization, CSRF, and PerformanceService export delegation.
 */
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/PerformanceService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied: Please login.');

if (!checkPermission('performance')) {
    http_response_code(403);
    die("Access Denied: You do not have permission to export performance data.");
}

if (empty($_SESSION['csrf_token']) || empty($_POST['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die("Access Denied: Invalid security token (Please use the Export button)");
}

$institution      = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id   = (int)$institution['id'];
$institution_name = (string)($institution['institution_name'] ?? 'Institution');
date_default_timezone_set($institution['timezone'] ?? 'Asia/Karachi');

$format     = $_POST['format'] ?? 'csv';
$session_id = intval($_POST['session_id'] ?? -1);
$default_start = $institution['active_session_start'] ?? date('Y-01-01');
$default_end   = $institution['active_session_end'] ?? date('Y-12-31');
$start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : $default_start;
$end_date   = !empty($_POST['end_date']) ? $_POST['end_date'] : $default_end;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    die("Invalid date format. Please use YYYY-MM-DD.");
}

$f_start = DateTime::createFromFormat('Y-m-d', $start_date);
$f_end   = DateTime::createFromFormat('Y-m-d', $end_date);
if (!$f_start || $f_start->format('Y-m-d') !== $start_date || !$f_end || $f_end->format('Y-m-d') !== $end_date || $f_start > $f_end) {
    die("Invalid calendar date range provided.");
}

$filters = [
    'session_id' => $session_id,
    'start_date' => $start_date,
    'end_date'   => $end_date,
    'exam_type'  => trim($_POST['exam_type'] ?? ''),
    'class_name' => trim($_POST['class_name'] ?? ''),
    'section'    => trim($_POST['section'] ?? ''),
    'student_id' => intval($_POST['student_id'] ?? 0),
    'active_session_id' => (int)($institution['active_session_id'] ?? 0)
];

$allowedTechnologyIds = hasInstitutionWideAcademicScope()
    ? null
    : DepartmentService::getUserTechnologyIds($conn, (int)($_SESSION['user_id'] ?? 0));
$exportData = PerformanceService::getPerformanceExportData($conn, $institution_id, $filters, $allowedTechnologyIds);
if (!$exportData['success']) {
    die($exportData['message'] ?? 'Export error');
}

if ($format === 'csv') {
    $examHistory = [];
    if ($exportData['is_single_student'] && $exportData['single_student']) {
        $examHistory = PerformanceService::getStudentExamHistory($conn, $institution_id, (int)$exportData['single_student']['id']);
    }
    $logFilename = $exportData['is_single_student'] ? "individual_report_" . $filters['student_id'] . ".csv" : "unified_performance.csv";
    logAdminAction($conn, $institution_id, (string)($_SESSION['email'] ?? ''), "PERFORMANCE_EXPORT", "Exported performance records to CSV: $logFilename");
    PerformanceService::streamPerformanceCsv($exportData['rows'], $exportData['single_student'], $examHistory);
} elseif ($format === 'pdf') {
    logAdminAction($conn, $institution_id, (string)($_SESSION['email'] ?? ''), "PERFORMANCE_GENERATE", "Generated performance report for print/PDF. Student ID: " . ($filters['student_id'] ?: 'All') . ", Class: " . ($filters['class_name'] ?: 'All'));
    $exportRows = $exportData['rows'];
    include(__DIR__ . '/views/performance/export_print_layout.php');
}
