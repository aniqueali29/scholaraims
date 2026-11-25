<?php
/**
 * ScholarAIMS - Attendance Export Controller
 * Modular Controller Layer delegating to AttendanceService
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/AttendanceService.php');
require_once('../includes/AuditEventService.php');

// REQUIRE LOGIN
requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied: Please login.');

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$institution_name = $institution['institution_name'];

// PERMISSION CHECK
if (!checkPermission('attendance_records') && !checkPermission('attendance')) {
    http_response_code(403);
    exit("Access Denied: You do not have permission.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

// CSRF CHECK
if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Access Denied: Invalid Security Token. Please return to the dashboard and try again.");
}

$format = $_POST['format'] ?? 'csv';
if (!in_array($format, ['csv', 'pdf'], true)) {
    http_response_code(400);
    exit("Invalid export format.");
}

$session_id = (int)($institution['active_session_id'] ?? 0);
$user_id = (int)($_SESSION['user_id'] ?? 0);

$attendanceService = new AttendanceService($conn, $institution_id, $session_id, $user_id, (string)($_SESSION['role'] ?? ''));
try {
    $exportData = $attendanceService->getAttendanceExportData($_POST);
} catch (InvalidArgumentException|LengthException $e) {
    http_response_code(400);
    exit($e->getMessage());
}

$rows         = $exportData['rows'];
$student_info = $exportData['student_info'];
$start_date   = $exportData['start_date'];
$end_date     = $exportData['end_date'];
$student_id   = $exportData['student_id'];

$auditService = new AuditEventService($conn);
$auditRecorded = $auditService->record([
    'institution_id' => $institution_id,
    'actor_user_id' => $user_id > 0 ? $user_id : null,
    'actor_email' => (string)($_SESSION['email'] ?? ''),
    'action_code' => 'ATTENDANCE_EXPORTED',
    'module' => 'attendance',
    'target_type' => 'attendance_records',
    'target_id' => (string)count($rows),
    'outcome' => 'success',
    'severity' => 'notice',
    'retention_class' => 'critical',
    'summary' => 'Exported attendance records ' . strtoupper($format) . ' (' . count($rows) . ' rows, ' . $start_date . ' to ' . $end_date . ')',
    'metadata' => [
        'format' => $format,
        'row_count' => count($rows),
        'start_date' => $start_date,
        'end_date' => $end_date,
        'student_id' => $student_id ?: null,
    ],
]);
if (!$auditRecorded) {
    http_response_code(500);
    exit('Export could not be audited. No file was generated.');
}

if ($format === 'csv') {
    $attendanceService->exportAttendanceCsv($rows);
} else {
    include(__DIR__ . '/views/attendance/export_print_layout.php');
}
