<?php
/**
 * ScholarAIMS - Invoices & Fee Billing Management Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 2,095-line monolith into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

require_once('../includes/app_context.php');
require_once('../includes/FeeService.php');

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
$sms_settings = $feeService->getFinanceSettings();

$is_email_enabled = !((isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false'));
$is_sms_enabled = !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

$active_tab = trim($_GET['tab'] ?? 'invoices');
if (!in_array($active_tab, ['invoices', 'bank_scroll'], true)) {
    $active_tab = 'invoices';
}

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
$filter_dt         = $overview['filter_dt'];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoices &amp; Bank Reconciliation - Students Portal</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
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

    <!-- Segmented Navigation Tabs: Invoices vs Bank Reconciliation -->
    <ul class="nav nav-pills mb-4 payroll-tabbar finance-tabbar" id="invoiceTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $active_tab !== 'bank_scroll' ? 'active' : '' ?> rounded-pill px-4" id="tab-invoices-btn" data-bs-toggle="tab" data-bs-target="#invoices_tab" type="button" role="tab" aria-controls="invoices_tab" aria-selected="<?= $active_tab !== 'bank_scroll' ? 'true' : 'false' ?>">
                <i class="fas fa-file-invoice me-2"></i>Invoices &amp; Challans
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $active_tab === 'bank_scroll' ? 'active' : '' ?> rounded-pill px-4" id="tab-bank-scroll-btn" data-bs-toggle="tab" data-bs-target="#bank_scroll" type="button" role="tab" aria-controls="bank_scroll" aria-selected="<?= $active_tab === 'bank_scroll' ? 'true' : 'false' ?>">
                <i class="fas fa-university me-2"></i>Bank Scroll Reconciliation
            </button>
        </li>
    </ul>

    <div class="tab-content" id="invoiceTabContent">
        <!-- Invoices Tab Pane -->
        <div class="tab-pane fade <?= $active_tab !== 'bank_scroll' ? 'show active' : '' ?>" id="invoices_tab" role="tabpanel" aria-labelledby="tab-invoices-btn">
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
        </div>

        <!-- Bank Scroll Reconciliation Tab Pane -->
        <?php if (file_exists(__DIR__ . '/views/fees/tab_bank_scroll.php')) include(__DIR__ . '/views/fees/tab_bank_scroll.php'); ?>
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

(function() {
    function setupInvoiceTabs() {
        const tabs = document.querySelectorAll('#invoiceTabs button[data-bs-toggle="tab"]');
        tabs.forEach(btn => {
            if (btn.dataset.tabListenerBound) return;
            btn.dataset.tabListenerBound = 'true';
            btn.addEventListener('shown.bs.tab', function(e) {
                const target = e.target.getAttribute('data-bs-target');
                const isScroll = (target === '#bank_scroll');
                const url = new URL(window.location.href);
                if (isScroll) {
                    url.searchParams.set('tab', 'bank_scroll');
                    if (typeof window.loadScrollBatches === 'function') {
                        window.loadScrollBatches();
                    }
                } else {
                    url.searchParams.delete('tab');
                }
                window.history.replaceState(window.history.state, '', url);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupInvoiceTabs);
    } else {
        setupInvoiceTabs();
    }
})();
</script>
<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_invoices.js?v=<?php echo getAssetVersion(); ?>"></script>
<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/bank_scroll.js?v=<?php echo getAssetVersion(); ?>.1"></script>

<?php 
if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
