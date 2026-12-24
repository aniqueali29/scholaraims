<?php
/**
 * ScholarAIMS - Finance Settings & Policy Configuration Controller
 *
 * Dedicated Finance Settings orchestrator consolidating:
 * - Voucher & Banking Institution Configuration
 * - Challan / Invoice Print & Serial Pattern Policies
 * - Late Fee Automation Rules
 * - Salary Allocation & Deduction Policies
 * - Attendance & Leave Deduction Policies
 * - Income Tax Withholding Policies & Annual Tax Slabs
 * - SESSI Statutory Policies
 * - EOBI Statutory Contribution Slabs
 * - Historical Data Import
 *
 * Architecture: Controller -> Service Layer (FeeService, PayrollService) -> View Partials
 */

ob_start();

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security_headers.php');
include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/security.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

// 1. Fail-closed Authentication
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['status' => 'error', 'message' => 'Session expired. Please log in again.']);

require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/FeeService.php');
require_once(__DIR__ . '/../includes/PayrollService.php');
require_once(__DIR__ . '/../includes/FinancePeriodService.php');
require_once(__DIR__ . '/../includes/PaymentChannelPolicyService.php');

// 2. Multi-Tenant Institution Scope
$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$user_email = $_SESSION['email'] ?? '';

// 3. RBAC Permission Check: Finance permission or Admin role
$can_manage = checkPermission('finance_settings');
if (!$can_manage) {
    if ($isAjax || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']))) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: Insufficient permissions for Finance Settings.']);
        exit;
    }
    header("Location: index.php?error=unauthorized");
    exit;
}

// 4. Timezone & Service Layer Instantiation
$active_session_id = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Throwable $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

require_once __DIR__ . '/../includes/HistoricalFeeImportService.php';
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);
$payrollService = new PayrollService($conn, (int)($_SESSION['user_id'] ?? 0));
$financePeriodService = new FinancePeriodService($conn, $institution_id);
$paymentChannelPolicyService = new PaymentChannelPolicyService($conn, $institution_id);

// 5. CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------------------------------
// 6. CSV Template Download (GET action)
// --------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'download_csv_template') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="historical_finance_template.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, HistoricalFeeImportService::HEADER);
    $today = new DateTimeImmutable('today', $inst_tz);
    fputcsv($output, ['1001', 'CH-2026-0001', $today->format('Y-m-01'), $today->format('Y-m-10'), '5000.00', '5000.00', $today->format('Y-m-d'), 'cash', 'paid']);
    fclose($output);
    exit;
}

// --------------------------------------------------------------------------
// 7. AJAX POST Dispatcher
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');

    $action = trim($_POST['action'] ?? '');
    requirePageAction('finance_settings', $action);

    // Strict CSRF verification
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (empty($submittedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $submittedToken)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid or expired CSRF security token. Please refresh and try again.',
            'new_csrf' => $_SESSION['csrf_token'] ?? ''
        ]);
        exit;
    }

    $response = ['status' => 'error', 'message' => 'Invalid action requested.'];

    try {
        $_POST['actor_user_id'] = $user_id;
        switch ($action) {
            // --- Voucher & Bank Settings (Section-Specific) ---
            case 'save_voucher_bank':
                $response = $feeService->saveVoucherBankSettings($_POST, $_FILES);
                break;

            // --- Challan & Invoice Print Settings (Section-Specific) ---
            case 'save_challan_print':
                $response = $feeService->saveChallanPrintSettings($_POST);
                break;

            case 'save_due_date_defaults':
                $response = $feeService->saveDueDateDefaults($_POST);
                break;

            case 'save_accounting_period':
                $response = $financePeriodService->save(
                    ($_POST['closed_through_date'] ?? '') !== '' ? (string)$_POST['closed_through_date'] : null,
                    (string)($_POST['close_reason'] ?? ''),
                    $user_id
                );
                break;

            case 'save_manual_bank_verification_mode':
                $response = $paymentChannelPolicyService->saveManualBankVerificationMode(
                    (string)($_POST['manual_bank_verification_mode'] ?? 'direct'),
                    (string)$user_email
                );
                break;

            // --- Legacy All-In-One Settings (Safe Hydration) ---
            case 'save_settings':
            case 'save_finance_settings':
                $response = $feeService->saveFinanceSettings($_POST, $_FILES);
                break;

            // --- Historical CSV Import ---
            case 'import_historic_csv':
                if (!isset($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
                    $response = ['status' => 'error', 'message' => 'Please select a valid CSV file to upload.'];
                } else {
                    if (!checkPermission('fee_invoice_issue') || !checkPermission('fee_payment_collect')) {
                        http_response_code(403);
                        $response = ['status'=>'error','message'=>'Invoice issue and payment collection permissions are required.'];
                        break;
                    }
                    $importer = new HistoricalFeeImportService($conn, $institution_id, (int)$active_session_id, $inst_tz);
                    $response = StaffTransfer::run($conn, 'Historical fees', fn() => $importer->import($_FILES['csv_file'], $user_id, $user_email, $institution));
                }
                break;

            // --- Salary Breakdown & Attendance Deduction Policy ---
            case 'save_payroll_settings':
                $saved = $payrollService->savePayrollPolicySettings($institution_id, $_POST);
                $response = [
                    'status'  => $saved ? 'success' : 'error',
                    'message' => $saved ? 'Payroll allocation and deduction policies saved successfully.' : 'Failed to save payroll settings.'
                ];
                break;

            // --- EOBI Slabs ---
            case 'save_eobi_slab':
                $saved = $payrollService->saveEobiSlab($institution_id, $_POST);
                $response = [
                    'status'  => $saved ? 'success' : 'error',
                    'message' => $saved ? 'EOBI policy slab saved successfully.' : 'Failed to save EOBI policy slab.'
                ];
                break;

            case 'get_eobi_slabs':
                $activeOnly = !empty($_POST['active_only']);
                $slabs = $payrollService->getEobiSlabs($institution_id, $activeOnly);
                $response = ['status' => 'success', 'data' => $slabs];
                break;

            // --- Income Tax Policy & Brackets ---
            case 'save_income_tax_policy':
                $saved = $payrollService->saveTaxPolicySettings($institution_id, $_POST);
                $response = [
                    'status'  => $saved ? 'success' : 'error',
                    'message' => $saved ? 'Income tax withholding policy saved successfully.' : 'Failed to save income tax policy.'
                ];
                break;

            case 'save_income_tax_slab':
                $saved = $payrollService->saveIncomeTaxSlab($institution_id, $_POST);
                $response = [
                    'status'  => $saved ? 'success' : 'error',
                    'message' => $saved ? 'Income tax bracket saved successfully.' : 'Failed to save tax slab.'
                ];
                break;

            case 'get_income_tax_slabs':
                $activeOnly = !empty($_POST['active_only']);
                $fiscalYear = !empty($_POST['fiscal_year']) ? trim($_POST['fiscal_year']) : null;
                $slabs = $payrollService->getIncomeTaxSlabs($institution_id, $activeOnly, $fiscalYear);
                $response = ['status' => 'success', 'data' => $slabs];
                break;

            case 'calculate_tax_preview':
                $monthlyTaxable = max(0.0, (float)($_POST['monthly_taxable'] ?? 0.0));
                $fiscalYear = !empty($_POST['fiscal_year']) ? trim($_POST['fiscal_year']) : null;
                $preview = $payrollService->calculateIncomeTax($monthlyTaxable, $institution_id, null, $fiscalYear);
                $response = ['status' => 'success', 'data' => $preview];
                break;

            // --- SESSI Statutory Policy ---
            case 'save_sessi_policy':
                if (isset($_POST['enable_sessi']) && !isset($_POST['policy_name'])) {
                    $saved = $payrollService->saveTaxPolicySettings($institution_id, $_POST);
                    $response = [
                        'status'  => $saved ? 'success' : 'error',
                        'message' => $saved ? 'SESSI settings saved successfully.' : 'Failed to save SESSI settings.'
                    ];
                } else {
                    $saved = $payrollService->saveSessiPolicy($institution_id, $_POST);
                    $response = [
                        'status'  => $saved ? 'success' : 'error',
                        'message' => $saved ? 'SESSI policy saved successfully.' : 'Failed to save SESSI policy.'
                    ];
                }
                break;

            default:
                http_response_code(400);
                $response = ['status' => 'error', 'message' => "Unknown or invalid action '$action'."];
                break;
        }
    } catch (Throwable $e) {
        http_response_code(400);
        $response = [
            'status'  => 'error',
            'message' => $e->getMessage()
        ];
    }

    $response['new_csrf'] = $_SESSION['csrf_token'] ?? '';
    echo json_encode($response);
    exit;
}

// --------------------------------------------------------------------------
// 8. View Data Aggregation
// --------------------------------------------------------------------------
$raw_tab = trim($_GET['tab'] ?? 'voucher_bank');
$tab_aliases = [
    'settings'        => 'voucher_bank',
    'bank'            => 'voucher_bank',
    'voucher'         => 'voucher_bank',
    'challan'         => 'challan_print',
    'print'           => 'challan_print',
    'late_fee'        => 'challan_print',
    'due_dates'       => 'due_date_defaults',
    'period'          => 'accounting_period',
    'salary'          => 'salary_policy',
    'deduction'       => 'salary_policy',
    'attendance'      => 'salary_policy',
    'tax'             => 'tax_statutory',
    'sessi'           => 'tax_statutory',
    'eobi'            => 'eobi_policy',
    'import'          => 'data_import',
];

$active_tab = $tab_aliases[$raw_tab] ?? $raw_tab;
$allowed_tabs = ['voucher_bank', 'challan_print', 'due_date_defaults', 'accounting_period', 'salary_policy', 'tax_statutory', 'eobi_policy', 'data_import'];
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'voucher_bank';
}

$freshInst = $feeService->getInstitutionFinanceSettings();
if ($freshInst) {
    $institution = array_merge($institution, $freshInst);
}

$sms_settings     = $feeService->getFinanceSettings();
$due_date_defaults = $feeService->getDueDateDefaults($inst_tz);
$due_period_defaults = $feeService->getDuePeriodDefaults();
$finance_period_control = $financePeriodService->getControl();
$payment_channel_policy = $paymentChannelPolicyService->current();
$payroll_settings = $payrollService->getPayrollSettings($institution_id);
$eobi_slabs       = $payrollService->getEobiSlabs($institution_id, false);
$tax_slabs        = $payrollService->getIncomeTaxSlabs($institution_id, false);
$sessi_policies   = $payrollService->getSessiPolicies($institution_id, false);

require_once(__DIR__ . '/views/finance_settings/finance_settings_layout.php');

ob_end_flush();
