<?php
/**
 * ScholarAIMS - SMS & Communication Timeline Report Controller
 * Refactored Orchestrator Controller (Step 89)
 */
ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/SmsService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);

$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!$institution) exit;

if (!isModuleEnabled('communication_logs', $institution) || !checkPermission('communication_logs')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied: Communication Logs are unavailable for this institution.']));
    }
    die("<div class='alert alert-danger m-4'>Error 403: Communication Logs are unavailable for this institution.</div>");
}
$institution_id = (int)$institution['id'];
$reportTimezone = syncInstitutionTimezone($conn, $institution['timezone'] ?? null);

// Filter parameters
$student_id  = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;
$user_id     = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
$phoneInput  = isset($_GET['phone']) ? trim($_GET['phone']) : null;
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';
$page        = max(1, (int)($_GET['page'] ?? 1));
$phone       = null;

if (!empty($phoneInput)) {
    $cleanPhone = preg_replace('/[^\d+]/', '', $phoneInput);
    if (preg_match('/^\+?\d{7,15}$/', $cleanPhone)) {
        $phone = $cleanPhone;
    }
}

// Pre-fetch Data via Service Layer for Selected Recipient
$report_data   = ($phone || $student_id || $user_id) ? SmsService::getSmsReportData($conn, $institution_id, $student_id, $phone, $searchQuery, $page, 50, $user_id) : [];
$person_name   = $report_data['person_name'] ?? 'Recipient';
$person_meta   = $report_data['person_meta'] ?? '';
$person_email  = $report_data['person_email'] ?? '';
$person_avatar = $report_data['person_avatar'] ?? '';
$phone         = $report_data['phone'] ?? $phone;
$user_id       = $report_data['user_id'] ?? $user_id;
$logs          = $report_data['logs'] ?? [];
$stats         = $report_data['stats'] ?? ['delivered' => 0, 'accepted' => 0, 'failed' => 0, 'pending' => 0];
$page          = (int)($report_data['page'] ?? $page);
$total_pages   = (int)($report_data['total_pages'] ?? 1);
$total_rows    = (int)($report_data['total_rows'] ?? 0);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/sms/report/sms_report_layout.php');
