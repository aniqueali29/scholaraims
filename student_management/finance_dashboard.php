<?php
/**
 * ScholarAIMS - Cross-Module Finance Dashboard Controller
 * Decoupled Controller -> Service Layer (FinanceOverviewService, DaybookService) -> View Partials architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit;
    }
    header("Location: " . getLoginUrl());
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/url_helpers.php');
require_once('../includes/FinanceOverviewService.php');
require_once('../includes/DaybookService.php');

// Canonical Clean URL Enforcement
enforceCleanAppRoute('finance_dashboard.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Throwable $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
    error_log("Invalid Timezone for Inst ID $institution_id: $inst_tz_name");
}

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$userEmail = $_SESSION['email'] ?? '';
$userRole = $_SESSION['role'] ?? '';

// RBAC Permission Check
$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices') || in_array($userRole, ['admin', 'institution_admin', 'super_admin', 'accountant'], true);
if (!$can_manage_finance) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Finance permission required.']);
        exit;
    }
    header("Location: index.php?error=unauthorized");
    exit;
}

// Instantiate Service Layers
$overviewService = new FinanceOverviewService($conn, $institution_id, $active_session_id, $inst_tz);
$daybookService = new DaybookService($conn, $institution_id);

// Date Presets & Filter Parameters
$preset = trim($_GET['preset'] ?? 'this_month');
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

$validPresets = ['today', 'this_week', 'this_month', 'last_month', 'this_year', 'all', 'custom'];
if (!in_array($preset, $validPresets, true)) {
    $preset = 'this_month';
}

$filters = [
    'preset'     => $preset,
    'start_date' => $startDate,
    'end_date'   => $endDate,
    'session_id' => $active_session_id
];

// Handle CSV Export
if (isset($_GET['action']) && $_GET['action'] === 'export_finance_rollup') {
    $filters = [
        'preset'     => trim($_GET['preset'] ?? 'this_month'),
        'start_date' => trim($_GET['start_date'] ?? ''),
        'end_date'   => trim($_GET['end_date'] ?? ''),
        'session_id' => $active_session_id
    ];
    $instName = (string)($institution['name'] ?? ('Institution #' . $institution_id));
    $overviewService->exportFinanceOverviewCsv($filters, $instName);
    exit;
}

// Redirect all view traffic to the unified /dashboard?view=finance&mode=executive
$redirectParams = $_GET;
$redirectParams['view'] = 'finance';
if (empty($redirectParams['mode'])) {
    $redirectParams['mode'] = 'executive';
}
$targetUrl = getAppBaseUrl() . 'dashboard?' . http_build_query($redirectParams);
header("Location: " . $targetUrl, true, 302);
exit;

// Fetch Realtime Liquidity & Book Balances
$cashBook = $daybookService->getCashBook();
$bankBook = $daybookService->getBankBook();
$cashClosingBalance = (float)($cashBook['closing_balance'] ?? 0.0);
$bankClosingBalance = (float)($bankBook['closing_balance'] ?? 0.0);

// Fetch Recent Daybook Vouchers (Limit 10)
$recentVouchers = $daybookService->getRecentVouchers(10);

// Unpack Report Structures for View
$period       = $report['period'];
$kpis         = $report['kpis'];
$fees         = $report['fees'];
$receivables  = $report['receivables'];
$expenses     = $report['expenses'];
$payroll      = $report['payroll'];
$statutory    = $report['statutory'];
$daybook      = $report['daybook'];
$recon        = $report['reconciliation'];
$warnings     = $report['warnings'];

$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR';
$currencyCode   = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

// Render View
require_once(__DIR__ . '/views/finance_dashboard/layout.php');

ob_end_flush();
