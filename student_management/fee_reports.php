<?php
/**
 * ScholarAIMS - Fee Reports Controller
 * Refactored Orchestrator Controller (Step 80)
 */

ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/security.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/FeeService.php');
require_once('../includes/ExamPolicyService.php');
require_once('../includes/FinanceOverviewService.php');
require_once('../includes/FeeReportService.php');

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
$daily_filters = [
    'date'           => $_GET['daily_date'] ?? '',
    'start_date'     => $_GET['daily_start_date'] ?? '',
    'end_date'       => $_GET['daily_end_date'] ?? '',
    'payment_method' => $_GET['payment_method'] ?? '',
    'cashier_id'     => isset($_GET['cashier_id']) && $_GET['cashier_id'] !== '' ? (int)$_GET['cashier_id'] : null,
    'technology_id'  => isset($_GET['daily_technology_id']) ? (int)$_GET['daily_technology_id'] : 0,
    'shift'          => $_GET['daily_shift'] ?? 'all',
    'academic_year'  => $_GET['daily_academic_year'] ?? 'all',
    'search'         => trim($_GET['search'] ?? ''),
];
$challan_filters = [
    'start_date'    => $_GET['challan_start_date'] ?? '',
    'end_date'      => $_GET['challan_end_date'] ?? '',
    'status'        => $_GET['challan_status'] ?? 'all',
    'technology_id' => isset($_GET['challan_technology_id']) ? (int)$_GET['challan_technology_id'] : 0,
    'shift'         => $_GET['challan_shift'] ?? 'all',
    'academic_year' => $_GET['challan_academic_year'] ?? 'all',
    'search'        => trim($_GET['challan_search'] ?? ''),
];
$installment_filters = [
    'academic_year' => $_GET['installment_academic_year'] ?? 'all',
    'installment_no' => $_GET['installment_no'] ?? 'all',
    'balance_status' => $_GET['installment_balance_status'] ?? 'all',
    'technology_id' => isset($_GET['installment_technology_id']) ? (int)$_GET['installment_technology_id'] : 0,
    'shift' => $_GET['installment_shift'] ?? 'all',
    'search' => trim($_GET['installment_search'] ?? ''),
];
$clearance_filters = [
    'policy_id' => isset($_GET['clearance_policy_id']) ? (int)$_GET['clearance_policy_id'] : 0,
    'rule_group' => $_GET['clearance_rule_group'] ?? 'all',
    'clearance_status' => $_GET['clearance_status'] ?? 'all',
    'technology_id' => isset($_GET['clearance_technology_id']) ? (int)$_GET['clearance_technology_id'] : 0,
    'class_name' => trim($_GET['clearance_class_name'] ?? ''),
    'shift' => $_GET['clearance_shift'] ?? 'all',
    'academic_year' => $_GET['clearance_academic_year'] ?? 'all',
    'search' => trim($_GET['clearance_search'] ?? ''),
];
$other_fee_filters = [
    'start_date' => $_GET['other_fee_start_date'] ?? '',
    'end_date' => $_GET['other_fee_end_date'] ?? '',
    'category' => $_GET['other_fee_category'] ?? 'all',
    'balance_status' => $_GET['other_fee_balance_status'] ?? 'all',
    'technology_id' => isset($_GET['other_fee_technology_id']) ? (int)$_GET['other_fee_technology_id'] : 0,
    'shift' => $_GET['other_fee_shift'] ?? 'all',
    'academic_year' => $_GET['other_fee_academic_year'] ?? 'all',
    'search' => trim($_GET['other_fee_search'] ?? ''),
];
$concession_filters = [
    'concession_category' => $_GET['concession_category'] ?? 'all',
    'technology_id'       => isset($_GET['concession_technology_id']) ? (int)$_GET['concession_technology_id'] : 0,
    'shift'               => $_GET['concession_shift'] ?? 'all',
    'academic_year'       => $_GET['concession_academic_year'] ?? 'all',
    'status'              => $_GET['concession_status'] ?? 'all',
    'search'              => trim($_GET['concession_search'] ?? ''),
];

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

// Handle direct CSV export for Daily Cash Collection Register
if ($action === 'export_daily_cash_csv') {
    FeeService::exportDailyCashCollectionCsv($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $daily_filters, $institution['timezone'] ?? 'Asia/Karachi', $institution['institution_name'] ?? '');
    exit;
}

if ($action === 'export_challan_register_csv') {
    FeeService::exportChallanRegisterCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $challan_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
    exit;
}

if ($action === 'export_student_installment_balances_csv') {
    FeeService::exportStudentInstallmentBalanceCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $installment_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
    exit;
}

if ($action === 'export_admit_card_clearance_csv') {
    $examPolicyService = new ExamPolicyService($conn, (int)$institution_id);
    $examPolicyService->exportAdmitCardClearanceCsv(
        $active_session_id ? (int)$active_session_id : null,
        $clearance_filters
    );
    exit;
}

if ($action === 'export_other_fee_csv') {
    FeeService::exportOtherFeeCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $other_fee_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
    exit;
}

if ($action === 'export_concession_csv') {
    FeeService::exportConcessionCsv(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $concession_filters,
        $institution['timezone'] ?? 'Asia/Karachi',
        $institution['institution_name'] ?? 'Institution'
    );
    exit;
}

// Resolve active report slug or legacy tab key
$catalog = FeeReportService::getReportCatalog();
$requested_report = $_GET['report'] ?? null;
$requested_tab = $_GET['tab'] ?? null;
$active_report = FeeReportService::resolveReportSlug($requested_report, $requested_tab) ?? 'overview';
$report_meta = $active_report ? ($catalog[$active_report] ?? null) : null;

// Map canonical slug to active_tab for partial and test compatibility
$slug_to_tab = [
    'overview'             => 'rollup',
    'daily-cash'           => 'daily_cash',
    'payments'             => 'collections',
    'challan-register'     => 'challans',
    'defaulters'           => 'defaulters',
    'installment-balances' => 'installments',
    'fee-heads'            => 'fee-heads',
    'other-fees'           => 'other_fees',
    'concessions'          => 'concessions',
    'student-ledger'       => 'ledger',
    'admit-card-clearance' => 'clearance',
    'reconciliation'       => 'reconciliation',
];
$active_tab = $slug_to_tab[$active_report] ?? $active_report;

// Initialize safe default variables
$payments = [];
$defaulters = [];
$payment_methods = [];
$invoice_titles = [];
$fee_heads_summary = [];
$reconciliation = [];
$ledger_analytics = [];
$finance_overview = [];
$daily_cash_report = null;
$challan_register = null;
$installment_balance_report = null;
$admit_card_clearance_report = null;
$other_fee_report = null;
$concession_report = null;
$summary = [
    'total_billed'      => 0.0,
    'total_collected'   => 0.0,
    'total_discount'    => 0.0,
    'total_pending'     => 0.0,
    'total_outstanding' => 0.0,
    'collection_rate'   => 0.0,
];
$total_billed = 0.0;
$total_collected = 0.0;
$total_discount = 0.0;
$total_pending = 0.0;
$total_outstanding = 0.0;
$collection_rate = 0.0;

// Resolve institution-specific board label for customer-facing fee classifications
$board_label = ExamPolicyService::resolveBoardLabel($conn, (int)$institution_id);

// Strictly conditional data retrieval: only execute queries required by the active report
if ($active_report === 'overview') {
    $report = FeeService::getPaymentReport($conn, $institution_id, $active_session_id, $filter_preset, $custom_start, $custom_end, $inst_tz, $board_label);
    extract($report);
    $finance_overview = $overviewService->getFinanceOverviewReport([
        'filter'     => $filter_preset,
        'start_date' => $custom_start,
        'end_date'   => $custom_end,
    ]);
} elseif (in_array($active_report, ['payments', 'defaulters', 'fee-heads', 'student-ledger', 'reconciliation'], true)) {
    $report = FeeService::getPaymentReport($conn, $institution_id, $active_session_id, $filter_preset, $custom_start, $custom_end, $inst_tz, $board_label);
    extract($report);
} elseif ($active_report === 'daily-cash') {
    $daily_cash_report = FeeService::getDailyCashCollectionReport($conn, (int)$institution_id, $active_session_id ? (int)$active_session_id : null, $daily_filters, $institution['timezone'] ?? 'Asia/Karachi');
} elseif ($active_report === 'challan-register') {
    $challan_register = FeeService::getChallanRegisterReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $challan_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
} elseif ($active_report === 'installment-balances') {
    $installment_balance_report = FeeService::getStudentInstallmentBalanceReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $installment_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
} elseif ($active_report === 'admit-card-clearance') {
    $examPolicyService = new ExamPolicyService($conn, (int)$institution_id);
    $admit_card_clearance_report = $examPolicyService->getAdmitCardClearanceReport(
        $active_session_id ? (int)$active_session_id : null,
        $clearance_filters
    );
} elseif ($active_report === 'other-fees') {
    $other_fee_report = FeeService::getOtherFeeReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $other_fee_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
} elseif ($active_report === 'concessions') {
    $concession_report = FeeService::getConcessionReport(
        $conn,
        (int)$institution_id,
        $active_session_id ? (int)$active_session_id : null,
        $concession_filters,
        $institution['timezone'] ?? 'Asia/Karachi'
    );
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/fees/fee_reports_layout.php');
