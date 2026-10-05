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

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Permission Check
$can_manage_finance = checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

// Delegate Data Assembly to FeeService
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);
$admissionFormVoucherService = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
$paymentMethods = PaymentMethodService::all();
$sms_settings = $feeService->getFinanceSettings();

$is_email_enabled = MailConfig::isEnabled('FINANCE');
$is_sms_enabled = !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Safely reject retired bank scroll actions (must precede tab redirect for API safety)
$requestedAction = trim($_POST['action'] ?? $_GET['action'] ?? '');
if (in_array($requestedAction, ['upload_bank_scroll', 'get_bank_scroll_batches', 'get_bank_scroll_batch_rows', 'post_bank_scroll_rows', 'export_bank_scroll_exceptions'], true)) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Bank reconciliation is temporarily disabled.']);
    exit;
}

// Fallback / redirect retired bank_scroll tab to normal invoices
if (isset($_GET['tab']) && $_GET['tab'] === 'bank_scroll') {
    $target = getAppBaseUrl() . 'invoices';
    if ($isAjax) {
        $target = 'fee_invoices.php';
    }
    header('Location: ' . $target, true, 302);
    exit;
}

$active_tab = 'invoices';

// Pagination Settings
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? max(5, min(200, intval($_GET['limit']))) : 25;

$overview = $feeService->getInvoicesOverview($_GET, $page, $limit);

$invoices          = $overview['invoices'];
$total_records     = $overview['total_records'];
$total_pages       = $overview['total_pages'];
$page              = $overview['page'];
$limit             = $overview['limit'];
$offset            = $overview['offset'];
$structures        = $overview['structures'];
$fee_plans         = $overview['fee_plans'];
$class_list        = $overview['class_list'];
$sessions          = $overview['sessions'];
$departments       = $overview['departments'];
$q_inv             = $overview['q_inv'];
$f_sess            = $overview['f_sess'];
$f_status          = $overview['f_status'];
$f_type            = $overview['f_type'] ?? 'all';
$filter_dt         = $overview['filter_dt'];
$admissionVoucherStatus = in_array($f_status, ['paid', 'unpaid'], true) ? $f_status : 'all';
$admissionVoucherSession = trim((string)($q_inv ?? '')) !== ''
    ? ''
    : ((($_GET['f_sess'] ?? '') === 'all') ? '' : ($_GET['f_sess'] ?? ''));
$admission_form_vouchers = in_array($f_type, ['all', 'admission_forms'], true) && in_array($f_status, ['all', '', 'paid', 'unpaid'], true)
    ? $admissionFormVoucherService->list([
        'q' => $_GET['q_inv'] ?? '',
        'status' => $admissionVoucherStatus,
        'session_id' => $admissionVoucherSession,
    ])
    : [];
$admission_voucher_options = $admissionFormVoucherService->getFilterOptions();
$admission_voucher_today = (new DateTime('now', $inst_tz))->format('Y-m-d');
$admission_form_fee_default = $admissionFormVoucherService->getDefaultFormFee();
$feeInvoicesJsFile = __DIR__ . '/assets/js/fee_invoices.js';
$feeInvoicesJsVersion = getAssetVersion() . '_' . (file_exists($feeInvoicesJsFile) ? filemtime($feeInvoicesJsFile) : '1');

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
    <?php include __DIR__ . '/views/layout/direct_entry_tour_head.php'; ?>
    <link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/fees.css?v=<?php echo getAssetVersion(); ?>">

<div class="sa-module-page finance-container">

    <!-- Page Header Partial -->
    <?php include(__DIR__ . '/views/fees/invoices_header.php'); ?>

    <!-- Invoice Table Card -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-body p-0">
            <!-- Filter Toolbar Partial -->
            <div class="p-4 pb-2">
                <?php include(__DIR__ . '/views/fees/invoices_toolbar.php'); ?>
            </div>

            <!-- Table and Pagination Partial -->
            <?php include(__DIR__ . '/views/fees/invoices_table.php'); ?>
        </div>
    </div>

</div><!-- end finance-container -->

<!-- Multi-Select Action Bar Partial -->
<?php include(__DIR__ . '/views/fees/invoices_action_bar.php'); ?>

<!-- Modals Partial -->
<?php include(__DIR__ . '/views/fees/invoices_modals.php'); ?>

<!-- Client JavaScript Assets -->
<script nonce="<?php echo CSP_NONCE; ?>">
window.ACTION_HUB = 'fees.php?ajax=1';
window.MODULE_SELF = 'fee_invoices.php';
window.INST_CURRENCY_SYMBOL = <?php echo json_encode(INST_CURRENCY_SYMBOL); ?>;
window.INST_CURRENCY_CODE = <?php echo json_encode(INST_CURRENCY_CODE); ?>;
window.currentCsrfToken = <?php echo json_encode($_SESSION['csrf_token']); ?>;
window.currentPage = <?php echo (int)$page; ?>;
window.currentLimit = <?php echo (int)$limit; ?>;
window.institutionName = <?php echo json_encode($institution['institution_name'] ?? 'ScholarAIMS'); ?>;
window.institutionAddress = <?php echo json_encode($institution['address'] ?? ''); ?>;
window.institutionLogo = <?php echo json_encode(!empty($institution['logo_path']) ? '../' . ltrim($institution['logo_path'], '/') : ''); ?>;
window.AUTO_OPEN_PAYMENT_INVOICE_ID = <?php echo max(0, (int)($_GET['open_payment'] ?? 0)); ?>;
</script>
<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_invoices.js?v=<?php echo htmlspecialchars($feeInvoicesJsVersion, ENT_QUOTES, 'UTF-8'); ?>"></script>

<?php 
if (!$isAjax): ?>
<?php include __DIR__ . '/views/layout/direct_entry_tour_footer.php'; ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
