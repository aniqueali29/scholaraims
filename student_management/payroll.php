<?php
/**
 * ScholarAIMS - Staff Payroll & EOBI Management Console
 * Orchestrator Controller
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);
require_once('../includes/PayrollService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check
$can_manage_payroll = checkPermission('payroll');
if (!$can_manage_payroll) {
    http_response_code(403);
    die("Access Denied: Insufficient permissions for Payroll & EOBI management.");
}

$canExportPayroll = checkPermission('payroll_export');
$action = trim((string)($_GET['action'] ?? ''));
if (str_starts_with($action, 'export_') && !$canExportPayroll) {
    http_response_code(403);
    exit('Payroll export permission is required.');
}

$payrollService = new PayrollService($conn, (int)($_SESSION['user_id'] ?? 0));

// Fetch data for view presentation via service layer
$eobi_slabs = $payrollService->getEobiSlabs($institution_id);
$tax_slabs = $payrollService->getIncomeTaxSlabs($institution_id);
$sessi_policies = $payrollService->getSessiPolicies($institution_id);
$payroll_settings = $payrollService->getPayrollSettings($institution_id);
$payroll_runs = $payrollService->getPayrollRuns($institution_id, 12);
$salary_structures = $payrollService->getSalaryStructures($institution_id);
$staff_users = $payrollService->getEligibleStaffUsers($institution_id);
$missing_salary_count = $payrollService->getActiveStaffMissingSalaryCount($institution_id);
$configured_staff_ids = array_map('intval', array_column($salary_structures, 'staff_id'));
$loan_accounts = $payrollService->getStaffLoanAccounts($institution_id);
$loan_summary = $payrollService->getStaffLoanSummary($institution_id);

// Calculate summary metrics
$total_configured_staff = count($salary_structures);
$total_payroll_volume = 0.0;
$total_eobi_remittance = 0.0;
$total_sessi_remittance = 0.0;
if (!empty($payroll_runs)) {
    $latestRun = $payroll_runs[0];
    $total_payroll_volume = (float)$latestRun['total_net_payable'];
    $total_eobi_remittance = (float)$latestRun['total_eobi_employee'] + (float)$latestRun['total_eobi_employer'];
    $total_sessi_remittance = (float)($latestRun['total_sessi_employee'] ?? 0.0) + (float)($latestRun['total_sessi_employer'] ?? 0.0);
}

// Handle CSV export request for payroll & statutory reports
if (in_array($action, ['export_payroll_report', 'export_reports_csv'], true)) {
    $filter_year = !empty($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : null;
    $filter_run_id = !empty($_GET['run_id']) && is_numeric($_GET['run_id']) ? (int)$_GET['run_id'] : null;
    $payrollService->exportPayrollReportCsv($institution_id, $filter_year, $filter_run_id, $institution['institution_name'] ?? '');
    exit;
}

if ($action === 'export_annual_statutory_csv') {
    $filter_year = !empty($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : null;
    $statutory_type = trim($_GET['statutory_type'] ?? 'all');
    $period_type = trim($_GET['period_type'] ?? 'calendar');
    $payrollService->exportAnnualStatutoryCsv($institution_id, $filter_year, $statutory_type, $institution['institution_name'] ?? '', $period_type);
    exit;
}

if ($action === 'export_tax_certificate_csv') {
    $filter_year = !empty($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
    $staff_id = !empty($_GET['staff_id']) && is_numeric($_GET['staff_id']) ? (int)$_GET['staff_id'] : 0;
    $payrollService->exportStaffTaxCertificateCsv($institution_id, $filter_year, $staff_id, $institution['institution_name'] ?? '');
    exit;
}

if ($action === 'export_bank_letter_csv') {
    $letter_id = !empty($_GET['letter_id']) && is_numeric($_GET['letter_id']) ? (int)$_GET['letter_id'] : 0;
    if ($letter_id <= 0) {
        http_response_code(400);
        exit('Choose a payroll record to export.');
    }
    try {
        $payrollService->exportBankLetterCsv($institution_id, $letter_id, $institution['institution_name'] ?? '');
    } catch (InvalidArgumentException $e) {
        http_response_code(404);
        exit('Payroll record not found.');
    }
    exit;
}

if ($action === 'export_pf_schedule_csv') {
    $run_id = !empty($_GET['run_id']) && is_numeric($_GET['run_id']) ? (int)$_GET['run_id'] : 0;
    if ($run_id <= 0) {
        http_response_code(400);
        exit('Choose a payroll record to export.');
    }
    try {
        $payrollService->exportPfScheduleCsv($institution_id, $run_id, $institution['institution_name'] ?? '');
    } catch (InvalidArgumentException $e) {
        http_response_code(404);
        exit('Payroll record not found.');
    }
    exit;
}

if ($action === 'export_loan_balance_csv') {
    $payrollService->exportLoanBalanceCsv($institution_id, $institution['institution_name'] ?? '');
    exit;
}

if (isset($_GET['tab']) && $_GET['tab'] === 'settings') {
    $redirectRoute = function_exists('getCleanModuleRoute') ? getCleanModuleRoute('finance_settings') : 'finance_settings.php';
    header("Location: " . $redirectRoute . "?tab=salary_policy", true, 302);
    exit;
}

$allowed_tabs = ['runs', 'structures', 'loans', 'bank', 'bank_letters', 'pf', 'advances', 'eobi', 'reports', 'annual', 'historical'];
$active_tab = trim($_GET['tab'] ?? 'runs');
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'runs';
}
$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

// Fetch Tab Specific Service Data
$bank_letters = $payrollService->getBankLetters($institution_id);
$pf_policies = $payrollService->getPfPolicies($institution_id);
$expense_advances = $payrollService->getExpenseAdvances($institution_id);
$loan_balance_report = $payrollService->getLoanBalanceReport($institution_id);
$historical_summary = $payrollService->getHistoricalPayrollSummary($institution_id);

// Fetch Payroll & Statutory Report data
$filter_year = !empty($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : null;
$filter_run_id = !empty($_GET['run_id']) && is_numeric($_GET['run_id']) ? (int)$_GET['run_id'] : null;
$period_type = trim($_GET['period_type'] ?? 'calendar');
if (!in_array($period_type, ['calendar', 'fiscal'], true)) {
    $period_type = 'calendar';
}

$payroll_report = $payrollService->getPayrollReport($institution_id, $filter_year, $filter_run_id);

// Fetch Annual Statutory Returns and Staff Tax Certificate data
$annual_statutory_report = $payrollService->getAnnualStatutoryReport($institution_id, $filter_year, $period_type);

$selected_staff_id = !empty($_GET['staff_id']) && is_numeric($_GET['staff_id']) ? (int)$_GET['staff_id'] : 0;
if ($selected_staff_id <= 0 && !empty($annual_statutory_report['all_staff_summaries'])) {
    $selected_staff_id = (int)$annual_statutory_report['all_staff_summaries'][0]['staff_id'];
}
$target_cert_year = $annual_statutory_report['selected_year'] ?? (int)date('Y');
$staff_tax_certificate = $payrollService->getStaffAnnualTaxCertificate($institution_id, $target_cert_year, $selected_staff_id, $period_type);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Render View Partial Layout
require_once(__DIR__ . '/views/payroll/payroll_layout.php');

ob_end_flush();
