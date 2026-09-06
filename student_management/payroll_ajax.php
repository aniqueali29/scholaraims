<?php
/**
 * ScholarAIMS - Staff Payroll AJAX Controller
 * Handles salary breakdown calculations, EOBI slabs, monthly compilation,
 * pay slips, and bank transfer list exports.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/PayrollService.php');

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized access.']));
}

$institution    = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role      = $_SESSION['role'] ?? '';

// Restrict access to Admins and Accountants
$allowedRoles = ['admin', 'institution_admin', 'accountant'];
if (!in_array($user_role, $allowedRoles, true)) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Access Denied: Insufficient permissions for payroll.']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['status' => 'error', 'message' => 'Method not allowed.']));
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($csrfToken) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Invalid Request or CSRF token.']));
}

$action = trim($_POST['action'] ?? '');
$payrollService = new PayrollService($conn);
$user_id = (int)$_SESSION['user_id'];

try {
    switch ($action) {
        case 'calculate_breakdown':
            $gross = max(0.0, (float)($_POST['gross_salary'] ?? 0.0));
            $breakdown = $payrollService->calculateSalaryBreakdown($gross, $payrollService->getPayrollSettings($institution_id));
            echo json_encode(['status' => 'success', 'data' => $breakdown]);
            break;

        case 'get_payroll_settings':
            $settings = $payrollService->getPayrollSettings($institution_id);
            echo json_encode(['status' => 'success', 'data' => $settings]);
            break;

        case 'save_payroll_settings':
            $saved = $payrollService->savePayrollSettings($institution_id, $_POST);
            echo json_encode([
                'status'  => $saved ? 'success' : 'error',
                'message' => $saved ? 'Payroll settings saved successfully.' : 'Failed to save payroll settings.'
            ]);
            break;

        case 'save_month_adjustment':
            $result = $payrollService->saveStaffMonthAdjustment($institution_id, $_POST, $user_id);
            echo json_encode([
                'status'  => !empty($result['success']) ? 'success' : 'error',
                'message' => !empty($result['success']) ? 'Monthly attendance adjustment saved.' : 'Failed to save monthly adjustment.',
                'data'    => $result
            ]);
            break;

        case 'get_month_adjustments':
            $month = trim($_POST['month'] ?? date('F'));
            $year = (int)($_POST['year'] ?? date('Y'));
            $adjustments = $payrollService->getMonthAdjustments($institution_id, $month, $year);
            echo json_encode(['status' => 'success', 'data' => $adjustments]);
            break;

        case 'save_eobi_slab':
            $saved = $payrollService->saveEobiSlab($institution_id, $_POST);
            echo json_encode([
                'status'  => $saved ? 'success' : 'error',
                'message' => $saved ? 'EOBI policy saved successfully.' : 'Failed to save EOBI policy.'
            ]);
            break;

        case 'get_eobi_slabs':
            $activeOnly = !empty($_POST['active_only']);
            $slabs = $payrollService->getEobiSlabs($institution_id, $activeOnly);
            echo json_encode(['status' => 'success', 'data' => $slabs]);
            break;

        case 'save_income_tax_policy':
            $saved = $payrollService->savePayrollSettings($institution_id, $_POST);
            echo json_encode([
                'status'  => $saved ? 'success' : 'error',
                'message' => $saved ? 'Income tax withholding policy saved successfully.' : 'Failed to save income tax policy.'
            ]);
            break;

        case 'save_income_tax_slab':
            $saved = $payrollService->saveIncomeTaxSlab($institution_id, $_POST);
            echo json_encode([
                'status'  => $saved ? 'success' : 'error',
                'message' => $saved ? 'Income tax slab saved successfully.' : 'Failed to save income tax slab.'
            ]);
            break;

        case 'get_income_tax_slabs':
            $activeOnly = !empty($_POST['active_only']);
            $fiscalYear = !empty($_POST['fiscal_year']) ? trim($_POST['fiscal_year']) : null;
            $slabs = $payrollService->getIncomeTaxSlabs($institution_id, $activeOnly, $fiscalYear);
            echo json_encode(['status' => 'success', 'data' => $slabs]);
            break;

        case 'calculate_tax_preview':
            $monthlyTaxable = max(0.0, (float)($_POST['monthly_taxable'] ?? 0.0));
            $fiscalYear = !empty($_POST['fiscal_year']) ? trim($_POST['fiscal_year']) : null;
            $preview = $payrollService->calculateIncomeTax($monthlyTaxable, $institution_id, null, $fiscalYear);
            echo json_encode(['status' => 'success', 'data' => $preview]);
            break;

        case 'save_sessi_policy':
            if (isset($_POST['enable_sessi']) && !isset($_POST['policy_name'])) {
                $saved = $payrollService->savePayrollSettings($institution_id, $_POST);
                echo json_encode([
                    'status'  => $saved ? 'success' : 'error',
                    'message' => $saved ? 'SESSI settings saved successfully.' : 'Failed to save SESSI settings.'
                ]);
            } else {
                $saved = $payrollService->saveSessiPolicy($institution_id, $_POST);
                echo json_encode([
                    'status'  => $saved ? 'success' : 'error',
                    'message' => $saved ? 'SESSI policy saved successfully.' : 'Failed to save SESSI policy.'
                ]);
            }
            break;

        case 'get_sessi_policies':
            $activeOnly = !empty($_POST['active_only']);
            $policies = $payrollService->getSessiPolicies($institution_id, $activeOnly);
            echo json_encode(['status' => 'success', 'data' => $policies]);
            break;

        case 'configure_staff_salary':
            $staffId = (int)($_POST['staff_id'] ?? 0);
            if ($staffId <= 0) {
                throw new InvalidArgumentException("Invalid staff member selected.");
            }
            $data = [
                'employee_code'     => trim($_POST['employee_code'] ?? ''),
                'gross_salary'      => (float)($_POST['gross_salary'] ?? 0.0),
                'evening_allowance' => (float)($_POST['evening_allowance'] ?? 0.0),
                'special_allowance' => (float)($_POST['special_allowance'] ?? 0.0),
                'eobi_slab_id'      => !empty($_POST['eobi_slab_id']) ? (int)$_POST['eobi_slab_id'] : null,
                'is_eobi_exempt'    => !empty($_POST['is_eobi_exempt']) ? 1 : 0,
                'is_sessi_active'   => !empty($_POST['is_sessi_active']) ? 1 : 0,
                'sessi_amount'      => (float)($_POST['sessi_amount'] ?? 0.0),
                'is_pf_active'      => !empty($_POST['is_pf_active']) ? 1 : 0,
                'pf_rate_percent'   => (float)($_POST['pf_rate_percent'] ?? 0.0),
                'disbursement_mode' => trim($_POST['disbursement_mode'] ?? 'Bank'),
                'bank_name'         => trim($_POST['bank_name'] ?? ''),
                'bank_account_no'   => trim($_POST['bank_account_no'] ?? ''),
                'status'            => trim($_POST['status'] ?? 'active')
            ];
            $saved = $payrollService->configureStaffSalary($institution_id, $staffId, $data);
            echo json_encode([
                'status'  => $saved ? 'success' : 'error',
                'message' => $saved ? 'Staff salary structure configured successfully.' : 'Failed to save salary structure.'
            ]);
            break;

        case 'get_staff_salary':
            $staffId = (int)($_POST['staff_id'] ?? 0);
            $profile = $payrollService->getStaffSalaryStructure($institution_id, $staffId);
            echo json_encode(['status' => 'success', 'data' => $profile]);
            break;


        case 'save_staff_loan':
            $result = $payrollService->saveStaffLoanAccount($institution_id, $_POST, $user_id);
            echo json_encode([
                'status'  => !empty($result['success']) ? 'success' : 'error',
                'message' => $result['message'] ?? 'Unable to save loan account.',
                'data'    => $result
            ]);
            break;

        case 'update_staff_loan_status':
            $loanId = (int)($_POST['loan_id'] ?? 0);
            $status = trim($_POST['status'] ?? '');
            if ($loanId <= 0) {
                throw new InvalidArgumentException('Invalid loan account selected.');
            }
            $result = $payrollService->updateStaffLoanStatus($institution_id, $loanId, $status);
            echo json_encode([
                'status'  => !empty($result['success']) ? 'success' : 'error',
                'message' => $result['message'] ?? 'Unable to update loan status.',
                'data'    => $result
            ]);
            break;

        case 'record_staff_loan_recovery':
            $loanId = (int)($_POST['loan_id'] ?? 0);
            $amount = (float)($_POST['amount'] ?? 0.0);
            $date = trim($_POST['recovery_date'] ?? date('Y-m-d'));
            $notes = trim($_POST['notes'] ?? '');
            if ($loanId <= 0) {
                throw new InvalidArgumentException('Invalid loan account selected.');
            }
            $result = $payrollService->recordStaffLoanRecovery($institution_id, $loanId, $amount, $date, $user_id, $notes);
            echo json_encode([
                'status'  => !empty($result['success']) ? 'success' : 'error',
                'message' => $result['message'] ?? 'Unable to record recovery.',
                'data'    => $result
            ]);
            break;

        case 'get_staff_loans':
            echo json_encode([
                'status' => 'success',
                'data'   => [
                    'summary' => $payrollService->getStaffLoanSummary($institution_id),
                    'loans'   => $payrollService->getStaffLoanAccounts($institution_id)
                ]
            ]);
            break;

        case 'generate_payroll':
            $month = trim($_POST['month'] ?? date('F'));
            $year = (int)($_POST['year'] ?? date('Y'));
            $adjustments = [];
            if (!empty($_POST['adjustments']) && is_string($_POST['adjustments'])) {
                $adjustments = json_decode($_POST['adjustments'], true) ?: [];
            }
            $result = $payrollService->generateMonthlyPayroll($institution_id, $month, $year, $user_id, $adjustments);
            echo json_encode(['status' => 'success', 'data' => $result]);
            break;

        case 'finalize_payroll':
            $runId = (int)($_POST['payroll_run_id'] ?? 0);
            if ($runId <= 0) {
                throw new InvalidArgumentException("Invalid payroll run ID.");
            }
            $finalized = $payrollService->finalizePayrollRun($institution_id, $runId, $user_id, true);
            $success = is_array($finalized) ? !empty($finalized['success']) : (bool)$finalized;
            $msg = is_array($finalized) ? ($finalized['message'] ?? 'Payroll finalized and locked.') : ($finalized ? 'Payroll finalized and locked.' : 'Unable to finalize payroll run.');
            echo json_encode([
                'status'     => $success ? 'success' : 'error',
                'message'    => $msg,
                'accounting' => is_array($finalized) ? ($finalized['accounting'] ?? null) : null
            ]);
            break;

        case 'get_payroll_summary':
            $runId = (int)($_POST['payroll_run_id'] ?? 0);
            if ($runId <= 0) {
                throw new InvalidArgumentException("Invalid payroll run ID.");
            }
            $summary = $payrollService->getPayrollSummaryByMode($institution_id, $runId);
            echo json_encode(['status' => 'success', 'data' => $summary]);
            break;

        case 'get_pay_slip':
            $runId   = (int)($_POST['payroll_run_id'] ?? 0);
            $staffId = (int)($_POST['staff_id'] ?? 0);
            $slip    = $payrollService->getStaffPaySlip($institution_id, $runId, $staffId);
            echo json_encode(['status' => 'success', 'data' => $slip]);
            break;

        case 'get_eobi_schedule':
            $runId = (int)($_POST['payroll_run_id'] ?? 0);
            if ($runId <= 0) {
                throw new InvalidArgumentException("Invalid payroll run ID.");
            }
            $schedule = $payrollService->getMonthlyEobiSchedule($institution_id, $runId);
            echo json_encode(['status' => 'success', 'data' => $schedule]);
            break;

        case 'get_sessi_schedule':
            $runId = (int)($_POST['payroll_run_id'] ?? 0);
            if ($runId <= 0) {
                throw new InvalidArgumentException("Invalid payroll run ID.");
            }
            $schedule = $payrollService->getMonthlySessiSchedule($institution_id, $runId);
            echo json_encode(['status' => 'success', 'data' => $schedule]);
            break;

        case 'get_cheque_register':
            $runId = (int)($_POST['payroll_run_id'] ?? 0);
            if ($runId <= 0) {
                throw new InvalidArgumentException("Invalid payroll run ID.");
            }
            $register = $payrollService->getMonthlyChequeRegister($institution_id, $runId);
            echo json_encode(['status' => 'success', 'data' => $register]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => "Unknown action '$action'."]);
            break;
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => $e->getMessage()
    ]);
}
