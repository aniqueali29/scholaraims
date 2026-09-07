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
require_once('../includes/FinanceOverviewService.php');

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
$action        = trim($_GET['action'] ?? '');

$overviewService = new FinanceOverviewService($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $inst_tz);

// Handle direct CSV export for Executive Finance Rollup
if (in_array($action, ['export_rollup_csv', 'export_finance_rollup'], true)) {
    $overviewService->exportFinanceOverviewCsv([
        'filter'     => $filter_preset,
        'start_date' => $custom_start,
        'end_date'   => $custom_end,
    ], $institution['institution_name'] ?? '');
    exit;
}

// Resolve institution-specific board label for customer-facing fee classifications
$board_label = ExamPolicyService::resolveBoardLabel($conn, (int)$institution_id);

// Fetch Financial Report Overview via Service Layer
$report = FeeService::getPaymentReport($conn, $institution_id, $active_session_id, $filter_preset, $custom_start, $custom_end, $inst_tz, $board_label);
extract($report);

// Fetch Cross-Module Executive Finance Rollup
$finance_overview = $overviewService->getFinanceOverviewReport([
    'filter'     => $filter_preset,
    'start_date' => $custom_start,
    'end_date'   => $custom_end,
]);

// Determine active tab (default: collections)
$allowed_tabs = ['collections', 'defaulters', 'reconciliation', 'fee-heads', 'ledger', 'rollup'];
$active_tab = isset($_GET['tab']) && in_array($_GET['tab'], $allowed_tabs, true) ? $_GET['tab'] : 'collections';

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/fees/fee_reports_layout.php');
