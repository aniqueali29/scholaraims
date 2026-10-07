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

// Global Attendance / Finance Settings
$sms_settings = $feeService->getFinanceSettings();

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
        header('Location: ' . getAppBaseUrl() . 'student_management/fee_invoices.php?ajax=1', true, 302);
    } else {
        header('Location: ' . getAppBaseUrl() . 'invoices', true, 302);
    }
    exit;
}

$active_tab = 'structures';
$active_subview = trim($_GET['subview'] ?? 'plans');
if (!in_array($active_subview, ['plans', 'scholarships', 'catalog'], true)) {
    $active_subview = 'plans';
}
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);
$userRole = strtolower((string)($_SESSION['role'] ?? ''));
$can_manage_admissions = checkPermission('admission_lifecycle')
    || in_array($userRole, ['admin', 'super_admin'], true);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// RBAC Permission Check
$can_manage_finance = checkPermission('fee_management') || checkPermission('finance') || checkPermission('fee_invoices');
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

    $invoiceActions = [
        'create_invoice',
        'record_payment',
        'void_payment',
        'find_invoice_by_ref',
        'collect_admission_form_voucher',
        'create_admission_form_voucher',
        'search_students',
        'get_student_ledger',
        'get_bulk_student_count',
        'get_fee_plan_details',
        'bulk_generate',
        'delete_invoice',
        'bulk_delete_invoices',
        'bulk_mark_paid',
        'bulk_get_tokens',
        'resend_invoice_email',
        'resend_invoice_sms',
        'apply_discount',
        'split_invoice',
        'scan_late_fees',
        'apply_late_fees',
        'export_invoices',
    ];
    if (in_array($action, $invoiceActions, true) && !checkPermission('fee_invoices')) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Invoice permission required.']);
        exit;
    }


    // Rate Limiting on search & lookup
    if (in_array($action, ['find_invoice_by_ref', 'search_students'])) {
        $ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '');
        $limit_check = $rateLimiter->check($ip_hash, 'fees_' . $action, 60, 60);
        if (!$limit_check['allowed']) {
            header('Content-Type: application/json');
            die(json_encode(['status' => 'error', 'message' => 'Too many requests. Please wait a minute.']));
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
                trim($_POST['description'] ?? '')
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
                $userEmail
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
                trim($_POST['short_code'] ?? '')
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
                !empty($_POST['policy_id']) ? intval($_POST['policy_id']) : null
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
            $feePlanId = !empty($_POST['fee_plan_id']) ? intval($_POST['fee_plan_id']) : null;
            $selectedPlanItemIds = null;
            if ($feePlanId !== null) {
                $rawItemIds = $_POST['fee_plan_item_ids'] ?? [];
                $selectedPlanItemIds = is_array($rawItemIds) ? array_map('intval', $rawItemIds) : [];
            }
            $response = $feeService->createInvoice(
                intval($_POST['student_id'] ?? 0),
                trim($_POST['title'] ?? ''),
                floatval($_POST['amount'] ?? 0),
                $_POST['due_date'] ?? date('Y-m-d'),
                $feePlanId,
                $userId,
                $userEmail,
                $institution,
                $sms_settings,
                false,
                $selectedPlanItemIds
            );
            break;

        case 'record_payment':
            $invoiceId = intval($_POST['invoice_id'] ?? 0);
            $amount = round(floatval($_POST['amount'] ?? 0), 2);
            $response = $feeService->recordPayment(
                $invoiceId,
                $amount,
                $_POST['method'] ?? 'cash',
                $userId,
                $userEmail,
                $institution
            );
            break;

        case 'void_payment':
            $response = $feeService->voidPayment(intval($_POST['payment_id'] ?? 0), $userEmail, $userId);
            break;

        case 'find_invoice_by_ref':
            $response = $feeService->findInvoiceByRef(trim($_POST['ref'] ?? ''));
            if (($response['status'] ?? '') !== 'success') {
                $afvResponse = $admissionFormVoucherService->findByRef(trim($_POST['ref'] ?? ''));
                if (($afvResponse['status'] ?? '') === 'success') {
                    $voucher = $afvResponse['voucher'];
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

        case 'collect_admission_form_voucher':
            $response = $admissionFormVoucherService->collectByRef(trim($_POST['ref'] ?? ''), $userEmail, (string)($_POST['method'] ?? 'cash'));
            break;

        case 'create_admission_form_voucher':
            $response = $admissionFormVoucherService->create($_POST, $userEmail);
            break;

        case 'search_students':
            $response = [
                'status' => 'success',
                'students' => $feeService->searchStudents(trim($_POST['q'] ?? '')),
            ];
            break;

        case 'get_student_ledger':
            $response = $feeService->getStudentLedger(intval($_POST['student_id'] ?? 0));
            break;

        case 'get_bulk_student_count':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $count = $feeService->getBulkStudentCount($_POST['target_class'] ?? 'All', $dept_id, $tech_id);
            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'count' => $count]);
            exit;

        case 'get_fee_plan_details':
            $studentId = !empty($_POST['student_id']) ? intval($_POST['student_id']) : null;
            $response = $feeService->getFeePlanDetails(intval($_POST['plan_id'] ?? 0), $studentId);
            break;

        case 'bulk_generate':
            $dt_parts = explode('_', $_POST['target_dept_tech'] ?? '');
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;
            $response = $feeService->bulkGenerateInvoices(
                $_POST['billing_mode'] ?? 'auto',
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
                $sms_settings
            );
            break;

        case 'delete_invoice':
            $response = $feeService->deleteInvoice(intval($_POST['id'] ?? 0), $userId, $userEmail);
            break;

        case 'bulk_delete_invoices':
            $response = $feeService->bulkDeleteInvoices($_POST['ids'] ?? [], $userId, $userEmail);
            break;

        case 'bulk_mark_paid':
            $response = $feeService->bulkMarkPaid($_POST['ids'] ?? [], $userId, $userEmail, $institution, (string)($_POST['method'] ?? 'cash'));
            break;

        case 'bulk_get_tokens':
            $response = $feeService->bulkGetTokens($_POST['ids'] ?? []);
            break;

        case 'resend_invoice_email':
            $response = $feeService->resendInvoiceEmail(intval($_POST['id'] ?? 0), $institution);
            break;

        case 'resend_invoice_sms':
            $response = $feeService->resendInvoiceSMS(intval($_POST['id'] ?? 0), $institution, $sms_settings);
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

        case 'scan_late_fees':
            $response = $feeService->scanLateFees();
            break;

        case 'apply_late_fees':
            $response = $feeService->applyLateFees($userId, $userEmail, $sms_settings);
            break;

        case 'export_invoices':
            $auditService = new AuditEventService($conn);
            $auditService->record([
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
                    'filters' => array_intersect_key($_POST, array_flip(['q_inv', 'f_sess', 'filter_dt', 'f_status', 'f_type']))
                ],
            ]);
            $feeService->exportInvoicesCsv($_POST);
            exit;

        // --- Finance Settings ---
        case 'save_settings':
            $_POST['actor_user_id'] = $userId;
            $response = $feeService->saveFinanceSettings($_POST);
            break;

        // --- Bank Scroll Reconciliation (Temporarily Retired) ---
        case 'upload_bank_scroll':
        case 'get_bank_scroll_batches':
        case 'get_bank_scroll_batch_rows':
        case 'post_bank_scroll_rows':
        case 'export_bank_scroll_exceptions':
            $response = ['status' => 'error', 'message' => 'Bank reconciliation is temporarily disabled.'];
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

<div class="sa-module-page finance-container">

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
