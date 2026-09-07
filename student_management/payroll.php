<?php
/**
 * ScholarAIMS - Staff Payroll & EOBI Management Console
 * Orchestrator Controller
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
require_once('../includes/security.php');
require_once('../includes/PayrollService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check
$can_manage_payroll = checkPermission('staff_management') || checkPermission('finance') || in_array($user_role, ['admin', 'institution_admin', 'accountant'], true);
if (!$can_manage_payroll) {
    http_response_code(403);
    die("Access Denied: Insufficient permissions for Payroll & EOBI management.");
}

$payrollService = new PayrollService($conn);

// Fetch data for view presentation via service layer
$eobi_slabs = $payrollService->getEobiSlabs($institution_id);
$tax_slabs = $payrollService->getIncomeTaxSlabs($institution_id);
$sessi_policies = $payrollService->getSessiPolicies($institution_id);
$payroll_settings = $payrollService->getPayrollSettings($institution_id);
$payroll_runs = $payrollService->getPayrollRuns($institution_id, 12);
$salary_structures = $payrollService->getSalaryStructures($institution_id);
$staff_users = $payrollService->getEligibleStaffUsers($institution_id);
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

if (isset($_GET['tab']) && $_GET['tab'] === 'settings') {
    $redirectRoute = function_exists('getCleanModuleRoute') ? getCleanModuleRoute('finance_settings') : 'finance_settings.php';
    header("Location: " . $redirectRoute . "?tab=salary_policy", true, 302);
    exit;
}

$allowed_tabs = ['runs', 'structures', 'loans', 'bank', 'eobi'];
$active_tab = trim($_GET['tab'] ?? 'runs');
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'runs';
}
$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Render View Partial Layout
require_once(__DIR__ . '/views/payroll/payroll_layout.php');

ob_end_flush();
