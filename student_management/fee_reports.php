<?php
/**
 * ScholarAIMS - Fee Reports Controller
 * Refactored Orchestrator Controller (Step 80)
 */

ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/FeeService.php');
require_once('../includes/ExamPolicyService.php');

$securityHelper = new SecurityHelper($conn);
$institution     = requireInstitutionApproval($conn);
$institution_id  = $institution['id'];
$active_session_id = $institution['active_session_id'] ?? null;

$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Timezone
$inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$filter_preset = $_GET['filter'] ?? 'this_month';
$custom_start  = $_GET['start_date'] ?? '';
$custom_end    = $_GET['end_date']   ?? '';

// Resolve institution-specific board label for customer-facing fee classifications
$board_label = ExamPolicyService::resolveBoardLabel($conn, (int)$institution_id);

// Fetch Financial Report Overview via Service Layer
$report = FeeService::getPaymentReport($conn, $institution_id, $active_session_id, $filter_preset, $custom_start, $custom_end, $inst_tz, $board_label);
extract($report);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/fees/fee_reports_layout.php');
