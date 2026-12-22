<?php
/**
 * ScholarAIMS - Fee Management Controller
 * Clean, decoupled controller handling routing, AJAX dispatching, and view orchestration.
 */

ob_start();

require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);

require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';
require_once __DIR__ . '/../includes/PaymentMethodService.php';
require_once __DIR__ . '/../includes/AdmissionLifecycleService.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';
require_once __DIR__ . '/../includes/FeePaymentOverrideService.php';
require_once __DIR__ . '/../includes/EmergencyReceiptService.php';
require_once __DIR__ . '/../includes/FeeCollectionReconciliationService.php';
require_once __DIR__ . '/../includes/BankDepositClaimService.php';
require_once __DIR__ . '/../includes/PaymentChannelPolicyService.php';

$rateLimiter = new DatabaseRateLimiter($conn);
$securityHelper = new SecurityHelper($conn);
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

// Instantiate Service Layer
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);
$admissionFormVoucherService = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
$admissionLifecycleService = new AdmissionLifecycleService($conn, $institution_id, $active_session_id, $inst_tz);
$paymentMethods = PaymentMethodService::all();
$studentFeePlanService = new StudentFeePlanService($conn, $institution_id, $active_session_id, $inst_tz);
$feePaymentOverrideService = new FeePaymentOverrideService($conn, $institution_id);
$bankDepositClaimService = new BankDepositClaimService($conn, $institution_id, $active_session_id, $inst_tz);
$paymentChannelPolicyService = new PaymentChannelPolicyService($conn, $institution_id);
$businessDate = (new DateTimeImmutable('now', $inst_tz))->format('Y-m-d');

// Global Attendance / Finance Settings
$sms_settings = $feeService->getFinanceSettings();
$due_date_defaults = $feeService->getDueDateDefaults($inst_tz);

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
if (isset($_GET['tab']) && $_GET['tab'] === 'settings') {
    $redirectRoute = function_exists('getCleanModuleRoute') ? getCleanModuleRoute('finance_settings') : 'finance_settings.php';
    header("Location: " . $redirectRoute . "?tab=voucher_bank", true, 302);
    exit;
}

if (isset($_GET['tab']) && $_GET['tab'] === 'expenses') {
    header('Location: ' . getAppBaseUrl() . 'expense-management', true, 302);
    exit;
}

if (empty($_POST['action']) && isset($_GET['tab']) && $_GET['tab'] === 'bank_scroll') {
    if (!empty($isAjax)) {
        header('Location: ' . getAppBaseUrl() . 'student_management/bank_reconciliation.php?ajax=1', true, 302);
    } else {
        header('Location: ' . getAppBaseUrl() . 'bank-reconciliation', true, 302);
    }
    exit;
}

$bankReconciliationActions = ['stage_manual_bank_transaction', 'stage_pasted_bank_transactions', 'upload_bank_scroll', 'get_bank_scroll_batches', 'get_bank_scroll_batch_rows', 'post_bank_scroll_rows', 'export_bank_scroll_exceptions'];
if (in_array(trim((string)($_POST['action'] ?? '')), $bankReconciliationActions, true)) {
    require __DIR__ . '/bank_reconciliation.php';
    exit;
}

$active_tab = 'structures';
$active_subview = trim($_GET['subview'] ?? 'plans');
if (!in_array($active_subview, ['plans', 'scholarships', 'catalog'], true)) {
    $active_subview = 'plans';
}
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);
$emergencyReceiptService = new EmergencyReceiptService($conn, $institution_id, $active_session_id, $userId, $inst_tz);
$collectionReconciliationService = new FeeCollectionReconciliationService($conn, $institution_id, $userId, $inst_tz);
$userRole = strtolower((string)($_SESSION['role'] ?? ''));
$can_manage_admissions = checkPermission('admission_lifecycle');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// RBAC Permission Check
$financePermissions = [
    'fee_invoice_view', 'fee_invoice_issue',
    'fee_payment_collect', 'fee_payment_reverse', 'fee_payment_date_adjust', 'fee_collection_source_correct', 'admission_form_payment_date_adjust', 'fee_invoice_discount', 'fee_invoice_adjust',
    'fee_invoice_delete', 'fee_plan_configure', 'fee_invoice_notify', 'fee_invoice_export',
    'approve_fee_exemption', 'finance_settings',
];
$can_manage_finance = checkPermission('fee_management') || checkPermission('finance') || checkPermission('fee_invoices');
foreach ($financePermissions as $financePermission) {
    if (checkPermission($financePermission)) {
        $can_manage_finance = true;
        break;
    }
}
if (!$can_manage_finance) {
    if ($isAjax || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']))) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Finance permission required.']);
        exit;
    }
    header("Location: index.php?error=unauthorized");
    exit;
}

// ==========================================
// AJAX ACTION DISPATCHER (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action'] ?? '');

    // CSRF Verification
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        die(json_encode([
            'status' => 'error',
            'message' => 'Invalid or expired security token. Please try again.',
            'new_csrf' => $_SESSION['csrf_token'] ?? '',
        ]));
    }

    $actionPermissions = [
        'save_structure' => ['fee_plan_configure'],
        'update_structure' => ['fee_plan_configure'],
        'delete_structure' => ['fee_plan_configure'],
        'toggle_structure' => ['fee_plan_configure'],
        'save_plan' => ['fee_plan_configure'],
        'get_plan_details' => ['fee_management', 'fee_plan_configure'],
        'delete_plan' => ['fee_plan_configure'],
        'clone_fee_plan' => ['fee_plan_configure'],
        'save_concession_policy' => ['approve_fee_exemption'],
        'toggle_concession_policy' => ['approve_fee_exemption'],
        'delete_concession_policy' => ['approve_fee_exemption'],
        'create_invoice' => ['fee_invoice_issue'],
        'record_payment' => ['fee_payment_collect'],
        'get_collection_correction_options' => ['fee_collection_source_correct', 'emergency_receipt_reconcile'],
        'correct_payment_collection_source' => ['fee_collection_source_correct', 'emergency_receipt_reconcile'],
        'correct_emergency_collection_source' => ['fee_collection_source_correct', 'emergency_receipt_reconcile'],
        'correct_collection_sources_batch' => ['fee_collection_source_correct', 'emergency_receipt_reconcile'],
        'get_collection_amendment_options' => ['fee_collection_source_correct', 'emergency_receipt_reconcile'],
        'amend_collection_sources' => ['fee_collection_source_correct', 'emergency_receipt_reconcile'],
        'request_payment_override_otp' => ['fee_payment_collect'],
        'void_payment' => ['fee_payment_reverse'],
        'adjust_payment_date' => ['fee_payment_date_adjust'],
        'adjust_invoice_issue_date' => ['fee_invoice_adjust'],
        'adjust_admission_form_payment_date' => ['admission_form_payment_date_adjust'],
        'find_invoice_by_ref' => ['fee_invoice_view', 'fee_invoices'],
        'lookup_emergency_voucher_student' => ['fee_payment_collect'],
        'collect_emergency_voucher' => ['fee_payment_collect'],
        'collect_admission_form_voucher' => ['fee_payment_collect', 'admission_collect_fees'],
        'search_students' => ['fee_invoice_view', 'fee_invoices'],
        'get_student_ledger' => ['fee_invoice_view', 'fee_invoices'],
        'get_bulk_student_count' => ['fee_invoice_issue'],
        'preview_bulk_one_off_run' => ['fee_invoice_issue'],
        'export_bulk_one_off_preview' => ['fee_invoice_export'],
        'preview_scheduled_billing_run' => ['fee_invoice_issue'],
        'export_scheduled_billing_preview' => ['fee_invoice_export'],
        'issue_scheduled_billing_run' => ['fee_invoice_issue'],
        'get_promise_date_candidates' => ['fee_invoice_adjust'],
        'assign_promise_dates' => ['fee_invoice_adjust'],
        'preview_package_balance_run' => ['fee_invoice_issue'],
        'issue_package_balance_run' => ['fee_invoice_issue'],
        'get_fee_plan_details' => ['fee_invoice_view', 'fee_invoices'],
        'bulk_generate' => ['fee_invoice_issue'],
        'delete_invoice' => ['fee_invoice_delete'],
        'bulk_delete_invoices' => ['fee_invoice_delete'],
        'bulk_mark_paid' => ['fee_payment_collect'],
        'bulk_get_tokens' => ['fee_invoice_view', 'fee_invoices'],
        'resend_invoice_email' => ['fee_invoice_notify'],
        'resend_invoice_sms' => ['fee_invoice_notify'],
        'apply_discount' => ['fee_invoice_discount'],
        'split_invoice' => ['fee_invoice_adjust'],
        'reissue_invoice_voucher' => ['fee_invoice_adjust'],
        'bulk_reissue_invoice_vouchers' => ['fee_invoice_adjust'],
        'reschedule_package_invoices' => ['fee_invoice_adjust'],
        'update_future_fee_arrangement' => ['fee_invoice_adjust'],
        'get_fee_arrangement_history' => ['fee_invoice_adjust'],
        'scan_late_fees' => ['fee_invoice_view', 'fee_invoices'],
        'apply_late_fees' => ['fee_invoice_adjust'],
        'export_invoices' => ['fee_invoice_export'],
        'save_settings' => ['finance_settings'],
    ];
    if (!array_key_exists($action, $actionPermissions)) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid finance action.']);
        exit;
    }
    $requiredPermissions = $actionPermissions[$action];
    $actionAuthorized = false;
    foreach ($requiredPermissions as $requiredPermission) {
        if (checkPermission($requiredPermission)) {
            $actionAuthorized = true;
            break;
        }
    }
    if (!$actionAuthorized) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access for this finance action.']);
        exit;
    }
    if (in_array($action, ['lookup_emergency_voucher_student', 'collect_emergency_voucher'], true)
        && !checkPermission('emergency_receipt_reconcile')) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Emergency receipt reconciliation permission is required.']);
        exit;
    }
    if (in_array($action, ['preview_scheduled_billing_run', 'export_scheduled_billing_preview', 'issue_scheduled_billing_run'], true)
        && ($_POST['run_type'] ?? '') === 'final_settlement'
        && !checkPermission('fee_invoice_adjust')) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Final settlement requires both invoice issue and schedule-adjustment permission.']);
        exit;
    }
    $notifyRequested = !empty($_POST['notify_email']) || !empty($_POST['notify_phone']);
    if ($notifyRequested
        && in_array($action, ['issue_scheduled_billing_run', 'issue_package_balance_run', 'bulk_generate'], true)
        && !checkPermission('fee_invoice_notify')) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'You do not have permission to send invoice notifications.']);
        exit;
    }


    // Rate Limiting on search & lookup
    if (in_array($action, ['find_invoice_by_ref', 'lookup_emergency_voucher_student', 'search_students'])) {
        $ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '');
        $limit_check = $rateLimiter->check($ip_hash, 'fees_' . $action, 60, 60);
        if (!$limit_check['allowed']) {
            header('Content-Type: application/json');
            die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please wait a minute.']));
        }
    }

    $bulkMutationActions = ['issue_scheduled_billing_run', 'assign_promise_dates', 'issue_package_balance_run', 'bulk_generate', 'bulk_delete_invoices', 'bulk_mark_paid', 'bulk_reissue_invoice_vouchers'];
    if (in_array($action, $bulkMutationActions, true)) {
        $bulkIdentifier = hash('sha256', $institution_id . '|' . $userId . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $limitCheck = $rateLimiter->check($bulkIdentifier, 'fees_' . $action, 10, 60);
        if (!$limitCheck['allowed']) {
            header('Content-Type: application/json');
            die(json_encode(['status' => 'error', 'message' => 'Too many bulk finance requests. Please wait one minute.']));
        }
    }

    $notificationActions = ['resend_invoice_email', 'resend_invoice_sms'];
    if (in_array($action, $notificationActions, true)) {
        $invoiceId = (int)($_POST['id'] ?? 0);
        $notificationIdentifier = hash('sha256', $institution_id . '|' . $userId . '|' . $invoiceId);
        $limitCheck = $rateLimiter->check($notificationIdentifier, 'fees_' . $action, 3, 300);
        if (!$limitCheck['allowed']) {
            header('Content-Type: application/json');
            http_response_code(429);
            die(json_encode(['status' => 'error', 'message' => 'Too many notification requests for this invoice. Please wait five minutes.']));
        }
    }

    $response = ['status' => 'error', 'message' => 'Invalid action'];

    switch ($action) {
        // --- One-off invoice templates ---
        case 'save_structure':
            $dt_parts = explode('_', $_POST['department_technology'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->saveStructure(
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['frequency'] ?? 'monthly',
                $_POST['class_name'] ?? null,
                $dept_id,
                $tech_id,
                $userEmail,
                trim($_POST['category'] ?? 'General'),
                trim($_POST['description'] ?? ''),
                !empty($_POST['fee_head_id']) ? (int)$_POST['fee_head_id'] : null
            );
            break;

        case 'update_structure':
            $dt_parts = explode('_', $_POST['department_technology'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->updateStructure(
                intval($_POST['id'] ?? 0),
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['frequency'] ?? 'monthly',
                trim($_POST['category'] ?? 'General'),
                trim($_POST['description'] ?? ''),
                $_POST['class_name'] ?? null,
                $dept_id,
                $tech_id,
                $userEmail,
                !empty($_POST['fee_head_id']) ? (int)$_POST['fee_head_id'] : null
            );
            break;

        case 'delete_structure':
            $response = $feeService->deleteStructure(intval($_POST['id'] ?? 0), $userEmail);
            break;

        case 'toggle_structure':
            $response = $feeService->toggleStructure(intval($_POST['id'] ?? 0));
            break;

        // --- Fee Plans ---
        case 'save_plan':
            $dt_parts = explode('_', $_POST['department_technology'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->savePlan(
                intval($_POST['plan_id'] ?? 0),
                trim($_POST['name'] ?? ''),
                $_POST['plan_type'] ?? 'custom',
                trim($_POST['description'] ?? ''),
                trim($_POST['applies_to_class'] ?? '') ?: null,
                $dept_id,
                $tech_id,
                !empty($_POST['plan_session_id']) ? intval($_POST['plan_session_id']) : null,
                $_POST['item_label'] ?? [],
                $_POST['item_amount'] ?? [],
                $_POST['item_installment_no'] ?? [],
                $_POST['item_academic_year_no'] ?? [],
                $_POST['item_skip_for_direct_entry'] ?? [],
                $_POST['item_notes'] ?? [],
                $_POST['item_mandatory'] ?? [],
                $userEmail,
                $_POST['item_fee_head_id'] ?? [],
                trim($_POST['short_code'] ?? ''),
                !empty($_POST['force_overwrite'])
            );
            break;

        case 'get_plan_details':
            $response = $feeService->getPlanDetails(intval($_POST['id'] ?? 0));
            break;

        case 'delete_plan':
            $response = $feeService->deletePlan(intval($_POST['id'] ?? 0), $userEmail);
            break;

        case 'clone_fee_plan':
            $response = $feeService->clonePlan(
                intval($_POST['source_id'] ?? 0),
                intval($_POST['target_session_id'] ?? 0),
                trim($_POST['new_name'] ?? ''),
                $userEmail
            );
            break;

        case 'save_concession_policy':
            $response = $feeService->saveConcessionPolicy(
                intval($_POST['fee_plan_id'] ?? 0),
                trim($_POST['name'] ?? ''),
                trim($_POST['discount_type'] ?? 'percent'),
                floatval($_POST['discount_value'] ?? 0),
                trim($_POST['reason'] ?? ''),
                !empty($_POST['is_active']),
                !empty($_POST['policy_id']) ? intval($_POST['policy_id']) : null,
                [
                    'discount_scope' => $_POST['discount_scope'] ?? 'package',
                    'payment_condition' => $_POST['payment_condition'] ?? 'none',
                    'academic_year_no' => $_POST['academic_year_no'] ?? null,
                    'session_id' => $_POST['session_id'] ?? null,
                    'effective_from' => $_POST['effective_from'] ?? null,
                    'effective_to' => $_POST['effective_to'] ?? null,
                ]
            );
            break;

        case 'toggle_concession_policy':
            $response = $feeService->toggleConcessionPolicy(intval($_POST['policy_id'] ?? 0));
            break;

        case 'delete_concession_policy':
            $response = $feeService->deleteConcessionPolicy(intval($_POST['policy_id'] ?? 0));
            break;

        // --- Invoicing & Payments ---
        case 'create_invoice':
            $assignmentId = intval($_POST['fee_assignment_id'] ?? 0);
            if ($assignmentId > 0) {
                $response = $feeService->createAssignmentCharge(
                    intval($_POST['student_id'] ?? 0),
                    $assignmentId,
                    trim((string)($_POST['package_amount_mode'] ?? 'scheduled')),
                    floatval($_POST['package_fixed_amount'] ?? 0),
                    trim((string)($_POST['due_date'] ?? $due_date_defaults['tuition_first_due_date'])),
                    $userId,
                    $userEmail,
                    $institution,
                    $sms_settings
                );
                break;
            }
            $feePlanId = !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null;
            if ($feePlanId !== null) {
                $response = ['status' => 'error', 'message' => 'Select an active student fee contract for package billing. Direct package invoices are not allowed.'];
                break;
            }
            $selectedPlanItemIds = null;
            if ($feePlanId !== null) {
                $rawItemIds = $_POST['fee_plan_item_ids'] ?? [];
                $selectedPlanItemIds = is_array($rawItemIds) ? array_map('intval', $rawItemIds) : [];
            }
            $response = $feeService->createInvoice(
                intval($_POST['student_id'] ?? 0),
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['due_date'] ?? $due_date_defaults['one_off_invoice_due_date'],
                $feePlanId,
                $userId,
                $userEmail,
                $institution,
                $sms_settings,
                false,
                $selectedPlanItemIds,
                null,
                0.0,
                null,
                null,
                !empty($_POST['structure_id']) ? (int)$_POST['structure_id'] : null
            );
            break;

        case 'record_payment':
            $invoiceId = intval($_POST['invoice_id'] ?? 0);
            $amount = round(floatval($_POST['amount'] ?? 0), 2);
            $paymentMethod = (string)($_POST['method'] ?? 'cash');
            $transactionReference = trim((string)($_POST['transaction_ref'] ?? ''));
            if (PaymentMethodService::isBankMethod($paymentMethod) && $paymentChannelPolicyService->requiresManualBankReconciliation()) {
                $response = $bankDepositClaimService->create([
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'method' => $paymentMethod,
                    'reference' => $transactionReference,
                    'claim_date' => $_POST['payment_date'] ?? null,
                    'request_key' => $_POST['payment_request_key'] ?? '',
                    'notes' => $_POST['payment_notes'] ?? '',
                ], $userId, $userEmail);
                break;
            }
            $override = $feePaymentOverrideService->authorize(
                $invoiceId,
                $userId,
                $amount,
                (string)($_POST['payment_override_otp'] ?? ''),
                $paymentMethod,
                $transactionReference,
                !empty($_POST['documented_multi_invoice'])
            );
            if (empty($override['success'])) {
                $response = ['status' => 'error', 'message' => (string)($override['message'] ?? 'Payment authorization failed.')];
                break;
            }
            $response = $feeService->recordPayment(
                $invoiceId,
                $amount,
                $paymentMethod,
                $userId,
                $userEmail,
                $institution,
                $_POST['payment_date'] ?? null,
                $_POST['payment_notes'] ?? null,
                !empty($override['authorized']),
                $transactionReference !== '' ? $transactionReference : null,
                null,
                ['name'=>$_POST['payer_name'] ?? '','relationship'=>$_POST['payer_relationship'] ?? '','cnic'=>$_POST['payer_cnic'] ?? '','phone'=>$_POST['payer_phone'] ?? '','signature_ref'=>$_POST['payer_signature_ref'] ?? ''],
                [
                    'allow_payment_before_issue_date' => checkPermission('fee_payment_date_adjust'),
                    'idempotency_key' => $_POST['payment_request_key'] ?? '',
                    'allocation_authorization_source' => $override['authorization_source'] ?? null,
                ]
            );
            if (($response['status'] ?? '') === 'success' && ($override['authorization_source'] ?? '') === 'otp') {
                $feePaymentOverrideService->consume();
            }
            break;

        case 'get_collection_correction_options':
            $response = $collectionReconciliationService->paymentCorrectionOptions((int)($_POST['payment_id'] ?? 0));
            break;

        case 'correct_payment_collection_source':
            $response = $collectionReconciliationService->recordForPayment(
                (int)($_POST['payment_id'] ?? 0),
                [[
                    'source_kind' => 'local_voucher',
                    'reference_no' => (string)($_POST['voucher_no'] ?? ''),
                    'amount' => (float)($_POST['amount'] ?? 0),
                    'received_date' => (string)($_POST['received_date'] ?? ''),
                ]],
                (string)($_POST['reason'] ?? '')
            );
            break;

        case 'correct_emergency_collection_source':
            $response = $collectionReconciliationService->recordForCredit(
                (int)($_POST['student_credit_id'] ?? 0),
                [
                    ['source_kind'=>'emergency_voucher','reference_no'=>(string)($_POST['source_1_reference'] ?? ''),'amount'=>(float)($_POST['source_1_amount'] ?? 0),'received_date'=>(string)($_POST['source_1_date'] ?? '')],
                    ['source_kind'=>'local_voucher','reference_no'=>(string)($_POST['source_2_reference'] ?? ''),'amount'=>(float)($_POST['source_2_amount'] ?? 0),'received_date'=>(string)($_POST['source_2_date'] ?? '')],
                ],
                (string)($_POST['reason'] ?? '')
            );
            break;

        case 'correct_collection_sources_batch':
            $corrections = json_decode((string)($_POST['corrections'] ?? ''), true);
            $response = is_array($corrections)
                ? $collectionReconciliationService->recordBatch($corrections, (string)($_POST['reason'] ?? ''))
                : ['status'=>'error','message'=>'The collection correction list is invalid.'];
            break;

        case 'get_collection_amendment_options':
            $response = $collectionReconciliationService->amendmentOptions((int)($_POST['reconciliation_id'] ?? 0));
            break;

        case 'amend_collection_sources':
            $sources = json_decode((string)($_POST['sources'] ?? ''), true);
            $response = is_array($sources)
                ? $collectionReconciliationService->amendCorrection(
                    (int)($_POST['reconciliation_id'] ?? 0),
                    $sources,
                    (string)($_POST['reason'] ?? '')
                )
                : ['status'=>'error','message'=>'The amended collection sources are invalid.'];
            break;

        case 'request_payment_override_otp':
            $otpResult = $feePaymentOverrideService->requestOtp(
                intval($_POST['invoice_id'] ?? 0),
                $userId,
                $userEmail
            );
            $response = [
                'status' => !empty($otpResult['success']) ? 'success' : 'error',
                'message' => (string)($otpResult['message'] ?? 'Unable to request a verification code.'),
                'otp_email' => (string)($otpResult['otp_email'] ?? ''),
            ];
            break;

        case 'void_payment':
            $response = $feeService->voidPayment(intval($_POST['payment_id'] ?? 0), $userEmail, $userId);
            break;

        case 'adjust_payment_date':
            $response = $feeService->adjustPaymentDate(
                intval($_POST['payment_id'] ?? 0),
                trim((string)($_POST['payment_date'] ?? '')),
                trim((string)($_POST['reason'] ?? '')),
                $userId,
                $userEmail
            );
            break;

        case 'adjust_invoice_issue_date':
            $response = $feeService->adjustInvoiceIssueDate(
                intval($_POST['invoice_id'] ?? 0),
                trim((string)($_POST['issue_date'] ?? '')),
                trim((string)($_POST['reason'] ?? '')),
                $userId,
                $userEmail
            );
            break;

        case 'adjust_admission_form_payment_date':
            $response = $admissionFormVoucherService->adjustPaymentDate(
                intval($_POST['voucher_id'] ?? 0),
                trim((string)($_POST['payment_date'] ?? '')),
                trim((string)($_POST['reason'] ?? '')),
                $userId,
                $userEmail
            );
            break;

        case 'find_invoice_by_ref':
            $lookupRef = strtoupper(trim((string)($_POST['ref'] ?? '')));
            if (str_starts_with($lookupRef, 'F-')
                && (!checkPermission('fee_payment_collect') || !checkPermission('emergency_receipt_reconcile'))) {
                $response = ['status'=>'error','message'=>'Fee collection and emergency receipt reconciliation permissions are required for emergency vouchers.'];
                break;
            }
            $response = preg_match('/^F-\d{5,}$/', $lookupRef)
                ? $emergencyReceiptService->prepareCollection($lookupRef)
                : $feeService->findInvoiceByRef($lookupRef);
            if (($response['status'] ?? '') !== 'success' && !str_starts_with($lookupRef, 'F-')) {
                $afvResponse = $admissionFormVoucherService->findByRef($lookupRef);
                if (($afvResponse['status'] ?? '') === 'success') {
                    $voucher = $afvResponse['voucher'];
                    if ((string)$voucher['status'] === 'cancelled') {
                        $response = ['status' => 'error', 'message' => (string)($voucher['legacy_source'] ?? '') === 'deleted_voucher_recovery'
                            ? 'This is a locked recovered voucher. Its stamped payment must be reconciled with the original cash or bank record before finance can restore it; no new fee can be collected on this number.'
                            : 'This admission form voucher is cancelled and cannot receive a payment.'];
                        break;
                    }
                    $response = [
                        'status' => 'success',
                        'type' => 'admission_form_voucher',
                        'admission_voucher' => [
                            'id' => (int)$voucher['id'],
                            'voucher_no' => (string)$voucher['voucher_no'],
                            'candidate_name' => (string)$voucher['candidate_name'],
                            'father_name' => (string)($voucher['father_name'] ?? ''),
                            'phone' => (string)($voucher['phone'] ?? ''),
                            'session_name' => (string)($voucher['session_name'] ?? ''),
                            'technology_name' => (string)($voucher['technology_name'] ?? ''),
                            'amount' => (float)$voucher['amount'],
                            'paid_amount' => (float)$voucher['paid_amount'],
                            'status_text' => (string)$voucher['status'],
                            'student_id' => (int)($voucher['student_id'] ?? 0),
                        ],
                    ];
                }
            }
            break;

        case 'lookup_emergency_voucher_student':
            $response = $emergencyReceiptService->lookupForCollection(
                (string)($_POST['receipt_code'] ?? ''),
                (string)($_POST['verification_code'] ?? ''),
                (string)($_POST['roll_no'] ?? '')
            );
            break;

        case 'collect_emergency_voucher':
            $response = $emergencyReceiptService->collectForCollection(
                (string)($_POST['receipt_code'] ?? ''),
                (string)($_POST['verification_code'] ?? ''),
                (string)($_POST['roll_no'] ?? ''),
                (float)($_POST['amount'] ?? 0),
                (string)($_POST['received_date'] ?? ''),
                (string)($_POST['notes'] ?? ''),
                $institution,
                $userEmail,
                (string)($_POST['target_kind'] ?? ''),
                (int)($_POST['target_id'] ?? 0),
                $_POST['fee_purposes'] ?? (string)($_POST['fee_purpose'] ?? ''),
                (string)($_POST['fee_description'] ?? ''),
                is_array($_POST['target_ids'] ?? null) ? $_POST['target_ids'] : []
            );
            break;

        case 'collect_admission_form_voucher':
            $response = $admissionFormVoucherService->collectByRef(trim($_POST['ref'] ?? ''), $userEmail, (string)($_POST['method'] ?? 'cash'));
            break;

        case 'search_students':
            $response = [
                'status' => 'success',
                'students' => $feeService->searchStudents(trim($_POST['q'] ?? '')),
            ];
            break;

        case 'get_student_ledger':
            $ledgerSession = trim((string)($_POST['session_id'] ?? ''));
            $allLedgerSessions = $ledgerSession === 'all';
            $response = $feeService->getStudentLedger(
                intval($_POST['student_id'] ?? 0),
                !$allLedgerSessions && ctype_digit($ledgerSession) && (int)$ledgerSession > 0 ? (int)$ledgerSession : null,
                $allLedgerSessions
            );
            break;

        case 'get_bulk_student_count':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $count = $feeService->getBulkStudentCount(
                $_POST['target_class'] ?? 'All',
                $dept_id,
                $tech_id,
                !empty($_POST['structure_id']) ? (int)$_POST['structure_id'] : null,
                !empty($_POST['due_date']) ? trim((string)$_POST['due_date']) : null
            );
            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'count' => $count]);
            exit;

        case 'preview_bulk_one_off_run':
        case 'export_bulk_one_off_preview':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $structureId = !empty($_POST['structure_id']) ? (int)$_POST['structure_id'] : null;
            $targetClass = trim((string)($_POST['target_class'] ?? 'All'));
            $dueDate = trim((string)($_POST['due_date'] ?? $due_date_defaults['bulk_invoice_due_date']));
            if ($action === 'preview_bulk_one_off_run') {
                $response = $feeService->getBulkOneOffRunPreview($structureId, $targetClass, $dept_id, $tech_id, $dueDate);
                break;
            }
            $csv = $feeService->buildBulkOneOffPreviewCsv(
                $structureId,
                $targetClass,
                $dept_id,
                $tech_id,
                $dueDate,
                trim((string)($_POST['preview_key'] ?? '')),
                (string)($institution['institution_name'] ?? $institution['name'] ?? 'Institution'),
                isset($_POST['selected_student_ids']) && is_array($_POST['selected_student_ids']) ? $_POST['selected_student_ids'] : []
            );
            if (($csv['status'] ?? '') !== 'success') {
                $response = $csv;
                break;
            }
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . basename((string)$csv['filename']) . '"');
            header('X-Content-Type-Options: nosniff');
            echo "\xEF\xBB\xBF" . (string)$csv['content'];
            exit;

        case 'preview_scheduled_billing_run':
        case 'export_scheduled_billing_preview':
        case 'issue_scheduled_billing_run':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $billingMonth = trim((string)($_POST['billing_month'] ?? ''));
            $targetClass = trim((string)($_POST['target_class'] ?? 'All'));
            $runType = trim((string)($_POST['run_type'] ?? 'monthly_installments'));
            $studentId = !empty($_POST['student_id']) ? (int)$_POST['student_id'] : null;
            if ($action === 'export_scheduled_billing_preview') {
                $csv = $feeService->buildScheduledBillingPreviewCsv(
                    $billingMonth,
                    $targetClass,
                    $dept_id,
                    $tech_id,
                    $runType,
                    $studentId,
                    trim((string)($_POST['preview_key'] ?? '')),
                    (string)($institution['institution_name'] ?? $institution['name'] ?? 'Institution'),
                    isset($_POST['selected_assignment_ids']) && is_array($_POST['selected_assignment_ids']) ? $_POST['selected_assignment_ids'] : []
                );
                if (($csv['status'] ?? '') !== 'success') {
                    $response = $csv;
                    break;
                }
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . basename((string)$csv['filename']) . '"');
                header('X-Content-Type-Options: nosniff');
                echo "\xEF\xBB\xBF" . (string)$csv['content'];
                exit;
            }
            $response = $action === 'issue_scheduled_billing_run'
                ? $feeService->issueScheduledBillingRun(
                    $billingMonth,
                    $targetClass,
                    $dept_id,
                    $tech_id,
                    $userId,
                    $userEmail,
                    $institution,
                    $sms_settings,
                    !empty($_POST['notify_email']),
                    !empty($_POST['notify_phone']),
                    trim((string)($_POST['preview_key'] ?? '')),
                    $runType,
                    $studentId,
                    isset($_POST['selected_assignment_ids']) && is_array($_POST['selected_assignment_ids']) ? $_POST['selected_assignment_ids'] : []
                )
                : $feeService->getScheduledBillingRunPreview($billingMonth, $targetClass, $dept_id, $tech_id, $runType, $studentId);
            break;

        case 'update_future_fee_arrangement':
            $response = $studentFeePlanService->updateFutureArrangement(
                (int)($_POST['student_id'] ?? 0),
                (int)($_POST['assignment_id'] ?? 0),
                [
                    'billing_mode' => $_POST['billing_mode'] ?? '',
                    'installment_count' => $_POST['installment_count'] ?? null,
                    'recurring_amount' => $_POST['recurring_amount'] ?? null,
                    'interval_months' => $_POST['interval_months'] ?? 1,
                    'next_due_date' => $_POST['next_due_date'] ?? null,
                    'promise_due_date' => $_POST['promise_due_date'] ?? null,
                    'arrangement_notes' => $_POST['arrangement_notes'] ?? '',
                ],
                $userEmail
            );
            break;

        case 'get_promise_date_candidates':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $studentFeePlanService->getDeferredPromiseCandidates(
                trim((string)($_POST['target_class'] ?? 'All')),
                $dept_id,
                $tech_id,
                !empty($_POST['student_id']) ? (int)$_POST['student_id'] : null
            );
            break;

        case 'assign_promise_dates':
            $rawAssignmentIds = $_POST['assignment_ids'] ?? [];
            $response = $studentFeePlanService->assignDeferredPromiseDates(
                is_array($rawAssignmentIds) ? $rawAssignmentIds : [],
                trim((string)($_POST['promise_due_date'] ?? '')),
                trim((string)($_POST['reason'] ?? '')),
                !empty($_POST['override_existing']),
                $userEmail
            );
            break;

        case 'get_fee_arrangement_history':
            $response = $studentFeePlanService->getArrangementHistory((int)($_POST['student_id'] ?? 0));
            break;

        case 'preview_package_balance_run':
        case 'issue_package_balance_run':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $amountMode = ($_POST['billing_mode'] ?? '') === 'package_remaining' ? 'remaining' : 'fixed';
            $fixedAmount = floatval($_POST['custom_amount'] ?? 0);
            $targetClass = trim((string)($_POST['target_class'] ?? 'All'));
            $dueDate = trim((string)($_POST['due_date'] ?? ''));
            $response = $action === 'issue_package_balance_run'
                ? $feeService->issuePackageBalanceRun($amountMode, $fixedAmount, $targetClass, $dept_id, $tech_id, $dueDate, $userId, $userEmail, $institution, $sms_settings, trim((string)($_POST['preview_key'] ?? '')), !empty($_POST['notify_email']), !empty($_POST['notify_phone']))
                : $feeService->getPackageBalanceRunPreview($amountMode, $fixedAmount, $targetClass, $dept_id, $tech_id, $dueDate);
            break;

        case 'get_fee_plan_details':
            $studentId = !empty($_POST['student_id']) ? intval($_POST['student_id']) : null;
            $response = $feeService->getFeePlanDetails(intval($_POST['plan_id'] ?? 0), $studentId);
            break;

        case 'bulk_generate':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->bulkGenerateInvoices(
                $_POST['billing_mode'] ?? 'fixed',
                !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null,
                !empty($_POST['structure_id']) ? intval($_POST['structure_id']) : null,
                floatval($_POST['custom_amount'] ?? 0),
                $_POST['target_class'] ?? 'All',
                $dept_id,
                $tech_id,
                trim($_POST['due_date'] ?? ''),
                $userId,
                $userEmail,
                $institution,
                $sms_settings,
                trim((string)($_POST['preview_key'] ?? '')),
                !empty($_POST['notify_email']),
                !empty($_POST['notify_phone']),
                isset($_POST['selected_student_ids']) && is_array($_POST['selected_student_ids']) ? $_POST['selected_student_ids'] : []
            );
            break;

        case 'delete_invoice':
            $response = $feeService->deleteInvoice(intval($_POST['id'] ?? 0), $userId, $userEmail);
            break;

        case 'bulk_delete_invoices':
            $response = $feeService->bulkDeleteInvoices($_POST['ids'] ?? [], $userId, $userEmail);
            break;

        case 'bulk_mark_paid':
            $response = $feeService->bulkMarkPaid(
                $_POST['ids'] ?? [],
                $userId,
                $userEmail,
                $institution,
                (string)($_POST['method'] ?? 'cash'),
                isset($_POST['payment_date']) ? (string)$_POST['payment_date'] : null,
                isset($_POST['notes']) ? (string)$_POST['notes'] : null,
                isset($_POST['transaction_ref']) ? (string)$_POST['transaction_ref'] : null,
                [
                    'name' => (string)($_POST['payer_name'] ?? ''),
                    'relationship' => (string)($_POST['payer_relationship'] ?? ''),
                    'cnic' => (string)($_POST['payer_cnic'] ?? ''),
                    'phone' => (string)($_POST['payer_phone'] ?? ''),
                    'signature_ref' => (string)($_POST['payer_signature_ref'] ?? ''),
                ]
            );
            break;

        case 'bulk_get_tokens':
            $response = $feeService->bulkGetTokens($_POST['ids'] ?? []);
            break;

        case 'resend_invoice_email':
            $response = $feeService->resendInvoiceEmail(intval($_POST['id'] ?? 0), $institution, $userId, $userEmail);
            break;

        case 'resend_invoice_sms':
            $response = $feeService->resendInvoiceSMS(intval($_POST['id'] ?? 0), $institution, $sms_settings, $userId, $userEmail);
            break;

        case 'apply_discount':
            $response = $feeService->applyDiscount(
                intval($_POST['invoice_id'] ?? 0),
                floatval($_POST['discount_amount'] ?? 0),
                trim($_POST['discount_reason'] ?? $_POST['reason'] ?? ''),
                $userEmail
            );
            break;

        case 'split_invoice':
            $response = $feeService->splitInvoice(
                intval($_POST['invoice_id'] ?? 0),
                intval($_POST['parts'] ?? 2),
                $_POST['due_dates'] ?? [],
                $userEmail
            );
            break;

        case 'reschedule_package_invoices':
            $response = $feeService->reschedulePackageInvoices(
                intval($_POST['student_id'] ?? 0),
                $_POST['invoice_ids'] ?? [],
                $_POST['due_dates'] ?? [],
                trim($_POST['reason'] ?? ''),
                $userEmail
            );
            break;

        case 'reissue_invoice_voucher':
            $response = $feeService->reissueInvoiceVoucher(
                intval($_POST['invoice_id'] ?? 0),
                trim($_POST['due_date'] ?? ''),
                trim($_POST['reason'] ?? ''),
                $userId,
                $userEmail
            );
            break;

        case 'bulk_reissue_invoice_vouchers':
            $response = $feeService->bulkReissueInvoiceVouchers(
                $_POST['ids'] ?? [],
                trim($_POST['due_date'] ?? ''),
                trim($_POST['reason'] ?? ''),
                $userId,
                $userEmail
            );
            break;

        case 'scan_late_fees':
            $response = $feeService->scanLateFees();
            break;

        case 'apply_late_fees':
            $response = $feeService->applyLateFees($userId, $userEmail, $sms_settings);
            break;

        case 'export_invoices':
            $feeService->exportInvoicesCsv($_POST, static function(int $rowCount) use ($conn, $institution_id, $userId, $userEmail): void {
                $auditService = new AuditEventService($conn);
                if (!$auditService->record([
                    'institution_id' => $institution_id,
                    'actor_user_id' => $userId > 0 ? $userId : null,
                    'actor_email' => $userEmail,
                    'action_code' => 'FEE_INVOICES_EXPORTED',
                    'module' => 'finance',
                    'target_type' => 'invoices',
                    'outcome' => 'success',
                    'severity' => 'notice',
                    'retention_class' => 'critical',
                    'summary' => 'Exported fee invoices CSV',
                    'metadata' => [
                        'format' => 'csv',
                        'row_count' => $rowCount,
                        'filters' => array_intersect_key($_POST, array_flip(['q_inv', 'f_sess', 'filter_dt', 'f_status', 'f_type', 'fee_head_id']))
                    ],
                ])) {
                    throw new RuntimeException('Unable to record the invoice export audit event.');
                }
            });
            exit;

        // --- Finance Settings ---
        case 'save_settings':
            $_POST['actor_user_id'] = $userId;
            $response = $feeService->saveFinanceSettings($_POST);
            break;

    }

    $response['new_csrf'] = $_SESSION['csrf_token'] ?? '';

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// ==========================================
// DATA AGGREGATION & VIEW PRESENTATION
// ==========================================
$f_sess = trim($_GET['session'] ?? 'all');
$dashboardData = $feeService->getDashboardData($f_sess, $active_tab);

$structures         = $dashboardData['structures'];
$fee_plans          = $dashboardData['fee_plans'];
$sessions           = $dashboardData['sessions'];
$departments        = $dashboardData['departments'];
$class_list         = $dashboardData['class_list'];
$stats              = $dashboardData['stats'];
$concession_policies = $feeService->getConcessionPolicies(false);
$fee_heads           = $feeService->getFeeHeads(null, true);
$concession_usage_counts = $admissionLifecycleService->getConcessionUsageCounts();

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fee Management - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <script src="assets/vendors/chart.js/chart.umd.js"></script>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <?php include __DIR__ . '/views/layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace finance-container">

    <!-- Overview Metrics & Header Partial -->
    <?php include(__DIR__ . '/views/fees/overview_metrics.php'); ?>

    <!-- Fee Plans & Structures Workspace -->
    <div class="tab-content">
        <?php include(__DIR__ . '/views/fees/tab_plans.php'); ?>
    </div>

</div>

<!-- Fee Management Modals -->
<?php $includeExpenseModals = false; include(__DIR__ . '/views/fees/modals.php'); ?>

<!-- Externalized Client JavaScript -->
<script nonce="<?= CSP_NONCE ?>">
window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') ?>;
window.INST_CURRENCY_CODE = <?= json_encode(defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR') ?>;
window.currentCsrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
window.AVAILABLE_FEE_HEADS = <?= json_encode($feeService->getFeeHeads(null, true)) ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/fees.js?v=<?= time() ?>"></script>

<?php if (!$isAjax): ?>
<?php include __DIR__ . '/views/layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
