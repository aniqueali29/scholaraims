<?php
/**
 * ScholarAIMS - Invoices & Fee Billing Management Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

require_once('../includes/app_context.php');
require_once('../includes/FeeService.php');
require_once('../includes/AdmissionFormVoucherService.php');
require_once('../includes/PaymentMethodService.php');
require_once('../includes/Mail/MailConfig.php');
require_once('../includes/FeePaymentOverrideService.php');
require_once('../includes/PaymentChannelPolicyService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$userId = (int)($_SESSION['user_id'] ?? 0);

// Permission Check
$can_manage_finance = checkPermission('fee_invoice_view') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    http_response_code(403);
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    die("Access Denied.");
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$can_issue_invoices = checkPermission('fee_invoice_issue');
$paymentChannelPolicy = (new PaymentChannelPolicyService($conn, $institution_id))->current();
$bankReconciliationRequired = !empty($paymentChannelPolicy['bank_reconciliation_required']);
$can_collect_payments = checkPermission('fee_payment_collect');
$can_reverse_payments = checkPermission('fee_payment_reverse');
$can_adjust_payment_dates = checkPermission('fee_payment_date_adjust');
$can_correct_collection_sources = checkPermission('fee_collection_source_correct') || checkPermission('emergency_receipt_reconcile');
$can_adjust_admission_form_payment_dates = checkPermission('admission_form_payment_date_adjust');
$can_discount_invoices = checkPermission('fee_invoice_discount');
$can_adjust_invoices = checkPermission('fee_invoice_adjust');
$can_delete_invoices = checkPermission('fee_invoice_delete');
$can_notify_invoices = checkPermission('fee_invoice_notify');
$can_export_invoices = checkPermission('fee_invoice_export');
$can_manage_admissions = checkPermission('admission_lifecycle');

$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}
$businessDate = (new DateTimeImmutable('now', $inst_tz))->format('Y-m-d');

// Delegate Data Assembly to FeeService
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);
$paymentMethods = PaymentMethodService::all();
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);
$isListFragment = $isAjax && (($_GET['fragment'] ?? '') === 'invoice-list');
$isInvoiceContentRequest = $isAjax && (($_GET['invoice_content'] ?? '') === '1');
$invoiceDeferred = !$isListFragment && !$isInvoiceContentRequest;

// Compatibility bridge for legacy clients; the dedicated controller owns all policy checks.
$requestedAction = trim($_POST['action'] ?? $_GET['action'] ?? '');
if (in_array($requestedAction, ['stage_manual_bank_transaction', 'stage_pasted_bank_transactions', 'upload_bank_scroll', 'get_bank_scroll_batches', 'get_bank_scroll_batch_rows', 'post_bank_scroll_rows', 'export_bank_scroll_exceptions'], true)) {
    require __DIR__ . '/bank_reconciliation.php';
    exit;
}

// Redirect the legacy tab URL to the dedicated workspace.
if (isset($_GET['tab']) && $_GET['tab'] === 'bank_scroll') {
    $target = getAppBaseUrl() . 'bank-reconciliation';
    if ($isAjax) {
        $target = 'bank_reconciliation.php?ajax=1';
    }
    header('Location: ' . $target, true, 302);
    exit;
}

$active_tab = 'invoices';

// Pagination Settings
$requestedPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$page = $requestedPage;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 25;
if (!in_array($limit, [10, 25, 50, 100], true)) $limit = 25;

$invoices = $admission_form_vouchers = $structures = $fee_heads = $fee_plans = $class_list = $sessions = $departments = $readmission_filters = [];
$total_records = 0;
$total_pages = 1;
$offset = 0;
$q_inv = trim((string)($_GET['q_inv'] ?? ''));
$f_sess = $_GET['f_sess'] ?? 'all';
$f_status = $_GET['f_status'] ?? 'all';
$f_type = $_GET['f_type'] ?? 'all';
$filter_dt = $_GET['filter_dt'] ?? '';
$feePaymentOverrideAvailability = [];
$sms_settings = [];
$due_date_defaults = [];
$due_period_defaults = [];
$is_email_enabled = false;
$is_sms_enabled = false;

if (!$invoiceDeferred) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $feePaymentOverrideAvailability = (new FeePaymentOverrideService($conn, $institution_id))->availability($userId);
    $admissionFormVoucherService = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
    $sms_settings = $feeService->getFinanceSettings();
    $due_date_defaults = $feeService->getDueDateDefaults($inst_tz);
    $due_period_defaults = $feeService->getDuePeriodDefaults();
    $is_email_enabled = MailConfig::isEnabled('FINANCE');
    $is_sms_enabled = !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1);

    $overview = $feeService->getInvoicesOverview($_GET, $page, $limit);
    $invoices          = $overview['invoices'];
    $total_records     = $overview['total_records'];
    $total_pages       = $overview['total_pages'];
    $page              = $overview['page'];
    $limit             = $overview['limit'];
    $offset            = $overview['offset'];
    $structures        = $overview['structures'];
    $fee_heads         = $overview['fee_heads'] ?? [];
    $fee_plans         = $overview['fee_plans'];
    $class_list        = $overview['class_list'];
    $sessions          = $overview['sessions'];
    $departments       = $overview['departments'];
    $q_inv             = $overview['q_inv'];
    $f_sess            = $overview['f_sess'];
    $f_status          = $overview['f_status'];
    $f_type            = $overview['f_type'] ?? 'all';
    $readmission_filters = $overview['readmission_filters'] ?? [];
    $filter_dt         = $overview['filter_dt'];
    $admissionVoucherStatus = in_array($f_status, ['paid', 'unpaid', 'cancelled'], true) ? $f_status : 'all';
    $admissionVoucherSession = $f_sess === 'all'
        ? ''
        : (!empty($f_sess) ? (int)$f_sess : ($active_session_id > 0 ? $active_session_id : ''));
    $admissionVoucherFilterParts = explode('_', (string)$filter_dt, 2);
    $admissionVoucherDepartmentId = (int)($admissionVoucherFilterParts[0] ?? 0);
    $admissionVoucherTechnologyId = (int)($admissionVoucherFilterParts[1] ?? 0);
    $admissionVoucherFilters = [
        'q' => $_GET['q_inv'] ?? '',
        'status' => $admissionVoucherStatus,
        'session_id' => $admissionVoucherSession,
        'department_id' => $admissionVoucherTechnologyId > 0 ? 0 : $admissionVoucherDepartmentId,
        'technology_id' => $admissionVoucherTechnologyId,
    ];
    $includeAdmissionVouchers = in_array($f_type, ['all', 'admission_forms'], true)
        && in_array($f_status, ['all', '', 'paid', 'unpaid', 'cancelled'], true);
    $invoiceRecordCount = $total_records;
    $admissionVoucherCount = $includeAdmissionVouchers ? $admissionFormVoucherService->count($admissionVoucherFilters) : 0;
    $total_records = $invoiceRecordCount + $admissionVoucherCount;
    $total_pages = max(1, (int)ceil($total_records / $limit));
    $page = min($requestedPage, $total_pages);
    $globalOffset = ($page - 1) * $limit;
    if ($globalOffset >= $invoiceRecordCount) {
        $invoices = [];
    }
    $voucherOffset = max(0, $globalOffset - $invoiceRecordCount);
    $voucherLimit = max(0, $limit - count($invoices));
    $admission_form_vouchers = $includeAdmissionVouchers && $voucherLimit > 0
        ? $admissionFormVoucherService->list($admissionVoucherFilters, 1, $voucherLimit, $voucherOffset)
        : [];
    $offset = $globalOffset;
}
$feeInvoicesCssFile = __DIR__ . '/assets/css/fee_invoices.css';
$feeInvoicesCssVersion = getAssetVersion() . '_' . (file_exists($feeInvoicesCssFile) ? filemtime($feeInvoicesCssFile) : '1');
$feeInvoicesJsFile = __DIR__ . '/assets/js/fee_invoices.js';
$feeInvoicesJsVersion = getAssetVersion() . '_' . (file_exists($feeInvoicesJsFile) ? filemtime($feeInvoicesJsFile) : '1');

if ($isInvoiceContentRequest) {
    ?>
    <div id="invoice-list-fragment" data-current-page="<?php echo (int)$page; ?>" data-current-limit="<?php echo (int)$limit; ?>">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-body p-0">
                <div class="p-4 pb-2 invoice-filter-shell"><?php include(__DIR__ . '/views/fees/invoices_toolbar.php'); ?></div>
                <?php include(__DIR__ . '/views/fees/invoices_table.php'); ?>
            </div>
        </div>
    </div>
    <?php
    include(__DIR__ . '/views/fees/invoices_action_bar.php');
    include(__DIR__ . '/views/fees/invoices_modals.php');
    exit;
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoices - Students Portal</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists(__DIR__ . '/assets/css/responsive_filter_drawer.css') ? filemtime(__DIR__ . '/assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
    <?php include __DIR__ . '/views/layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo htmlspecialchars($feeInvoicesCssVersion, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<?php if ($isAjax && !$isListFragment): ?>
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists(__DIR__ . '/assets/css/responsive_filter_drawer.css') ? filemtime(__DIR__ . '/assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo htmlspecialchars($feeInvoicesCssVersion, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="assets/css/fees.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<?php if (!$isListFragment): ?>
<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace finance-container">

    <!-- Page Header Partial -->
    <?php include(__DIR__ . '/views/fees/invoices_header.php'); ?>
<?php endif; ?>

<?php if (!empty($invoiceDeferred)):
    $invoiceLazyParams = $_GET;
    unset($invoiceLazyParams['action'], $invoiceLazyParams['fragment']);
    $invoiceLazyParams['ajax'] = 1;
    $invoiceLazyParams['invoice_content'] = 1;
    $invoiceLazyUrl = 'fee_invoices.php?' . http_build_query($invoiceLazyParams);
?>
    <div id="invoiceDeferredRoot" class="invoice-loading-shell placeholder-glow" data-url="<?php echo htmlspecialchars($invoiceLazyUrl, ENT_QUOTES, 'UTF-8'); ?>" aria-live="polite" aria-busy="true">
        <div class="invoice-loading-filters"><?php for ($i = 0; $i < 6; $i++): ?><span class="placeholder"></span><?php endfor; ?></div>
        <div class="invoice-loading-head"><?php for ($i = 0; $i < 8; $i++): ?><span class="placeholder"></span><?php endfor; ?></div>
        <?php for ($row = 0; $row < 7; $row++): ?>
            <div class="invoice-loading-row"><?php for ($i = 0; $i < 8; $i++): ?><span class="placeholder"></span><?php endfor; ?></div>
        <?php endfor; ?>
        <div class="small text-muted text-center py-3">Loading invoices…</div>
    </div>
<?php else: ?>
    <div id="invoice-list-fragment" data-current-page="<?php echo (int)$page; ?>" data-current-limit="<?php echo (int)$limit; ?>">
    <!-- Invoice Table Card -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-body p-0">
            <!-- Filter Toolbar Partial -->
            <div class="p-4 pb-2 invoice-filter-shell">
                <?php include(__DIR__ . '/views/fees/invoices_toolbar.php'); ?>
            </div>

            <!-- Table and Pagination Partial -->
            <?php include(__DIR__ . '/views/fees/invoices_table.php'); ?>
        </div>
    </div>
    </div>
<?php endif; ?>

<?php if (!$isListFragment): ?>
</div><!-- end finance-container -->

<!-- Multi-Select Action Bar Partial -->
<?php if (empty($invoiceDeferred)) include(__DIR__ . '/views/fees/invoices_action_bar.php'); ?>

<!-- Modals Partial -->
<?php if (empty($invoiceDeferred)) include(__DIR__ . '/views/fees/invoices_modals.php'); ?>

<!-- Client JavaScript Assets -->
<script nonce="<?php echo CSP_NONCE; ?>">
window.ACTION_HUB = 'fees.php?ajax=1';
window.MODULE_SELF = 'fee_invoices.php';
window.INST_CURRENCY_SYMBOL = <?php echo json_encode(INST_CURRENCY_SYMBOL); ?>;
window.INST_CURRENCY_CODE = <?php echo json_encode(INST_CURRENCY_CODE); ?>;
window.FEE_PAYMENT_RECEIPT_URL = <?php echo json_encode(getAppBaseUrl() . 'print-fee-payment-receipt'); ?>;
window.currentCsrfToken = <?php echo json_encode($_SESSION['csrf_token']); ?>;
window.currentPage = <?php echo (int)$page; ?>;
window.currentLimit = <?php echo (int)$limit; ?>;
window.institutionName = <?php echo json_encode($institution['institution_name'] ?? 'ScholarAIMS'); ?>;
window.institutionAddress = <?php echo json_encode($institution['address'] ?? ''); ?>;
window.institutionLogo = <?php echo json_encode(!empty($institution['logo_path']) ? '../' . ltrim($institution['logo_path'], '/') : ''); ?>;
window.AUTO_OPEN_PAYMENT_INVOICE_ID = <?php echo max(0, (int)($_GET['open_payment'] ?? 0)); ?>;
window.CAN_REVERSE_FEE_PAYMENTS = <?php echo $can_reverse_payments ? 'true' : 'false'; ?>;
window.CAN_ADJUST_FEE_PAYMENT_DATES = <?php echo $can_adjust_payment_dates ? 'true' : 'false'; ?>;
window.CAN_CORRECT_COLLECTION_SOURCES = <?php echo $can_correct_collection_sources ? 'true' : 'false'; ?>;
window.CAN_ADJUST_FEE_INVOICE_DATES = <?php echo $can_adjust_invoices ? 'true' : 'false'; ?>;
window.BANK_RECONCILIATION_REQUIRED = <?php echo $bankReconciliationRequired ? 'true' : 'false'; ?>;
window.INSTITUTION_TODAY = <?php echo json_encode((new DateTimeImmutable('today', $inst_tz))->format('Y-m-d')); ?>;
</script>
<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_invoices.js?v=<?php echo htmlspecialchars($feeInvoicesJsVersion, ENT_QUOTES, 'UTF-8'); ?>"></script>
<?php endif; ?>

<?php 
if (!$isAjax): ?>
<?php include __DIR__ . '/views/layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
