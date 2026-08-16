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

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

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

// Fetch Global Settings for SMS/Late Fee info displayed in modals
$set_stmt = $conn->prepare("SELECT enable_sms, enable_sms_fees, late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
$set_stmt->bind_param("i", $institution_id);
$set_stmt->execute();
$sms_settings = $set_stmt->get_result()->fetch_assoc() ?? [];
$set_stmt->close();

$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$is_email_enabled = !((isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false'));
$is_sms_enabled = !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Pagination Settings
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? max(5, min(200, intval($_GET['limit']))) : 25;

// Delegate Data Assembly to FeeService
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);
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
    <title>Invoices - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo getAssetVersion(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo getAssetVersion(); ?>">

<div class="finance-container">
<div class="container-fluid px-2 px-md-4 pt-4">

    <!-- Page Header Partial -->
    <?php include(__DIR__ . '/views/fees/invoices_header.php'); ?>

    <!-- Invoice Table Card -->
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <!-- Filter Toolbar Partial -->
            <?php include(__DIR__ . '/views/fees/invoices_toolbar.php'); ?>

            <!-- Table and Pagination Partial -->
            <?php include(__DIR__ . '/views/fees/invoices_table.php'); ?>
        </div>
    </div>

</div><!-- end container-fluid -->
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
</script>
<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_invoices.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php 
if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
