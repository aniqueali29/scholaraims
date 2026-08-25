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

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!$institution) exit;

if (!isModuleEnabled('communication_logs', $institution) || (!checkPermission('announcements') && !checkPermission('sms_monitoring'))) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied: Communication Logs are unavailable for this institution.']));
    }
    die("<div class='alert alert-danger m-4'>Error 403: Communication Logs are unavailable for this institution.</div>");
}
$institution_id = (int)$institution['id'];

// Filter parameters
$student_id  = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;
$phoneInput  = isset($_GET['phone']) ? trim($_GET['phone']) : null;
$emailInput  = isset($_GET['email']) ? trim($_GET['email']) : null;
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';
$phone       = null;
$email       = null;

if (!empty($phoneInput)) {
    $cleanPhone = preg_replace('/[^\d+]/', '', $phoneInput);
    if (preg_match('/^\+?\d{7,15}$/', $cleanPhone)) {
        $phone = $cleanPhone;
    }
}

if (!empty($emailInput) && filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
    $email = $emailInput;
}

// Pre-fetch Data via Service Layer for Selected Recipient
$report_data   = ($phone || $student_id || $email) ? SmsService::getSmsReportData($conn, $institution_id, $student_id, $phone, $searchQuery, 1, 200, $email) : [];
$person_name   = $report_data['person_name'] ?? 'Recipient';
$person_meta   = $report_data['person_meta'] ?? '';
$person_email  = $report_data['person_email'] ?? '';
$person_avatar = $report_data['person_avatar'] ?? '';
$phone         = $report_data['phone'] ?? $phone;
$logs          = $report_data['logs'] ?? [];

// Compute stat breakdown
$stats = ['sent' => 0, 'failed' => 0, 'pending' => 0, 'email' => 0];
$allowed_statuses = ['sent', 'failed', 'pending'];
foreach ($logs as $log) {
    if (($log['messaging_mode'] ?? '') === 'email') {
        $stats['email']++;
    } else {
        if (in_array($log['status'] ?? '', $allowed_statuses, true)) {
            $stats[$log['status']]++;
        }
    }
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/sms/report/sms_report_layout.php');
