<?php
/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

// 0. Prevent Caching of sensitive monitoring data
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/sms_helper.php');
require_once('../includes/SmsService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id']) || !checkPermission('sms_monitoring')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to monitor SMS logs.']));
    }
    http_response_code(403);
    die("Access Denied: You do not have permission to monitor SMS logs.");
}

$institution    = requireInstitutionApproval($conn, 'index.php');
$institution_id = (int)$institution['id'];
$user_email     = $_SESSION['email'] ?? 'System';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle State-Modifying POST Actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] !== 'run_live_test') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $msg = "Security Error: Invalid or expired CSRF token. Please refresh the page.";
        if ($isAjax) {
            header('Content-Type: application/json');
            exit(json_encode(['success' => false, 'message' => $msg]));
        }
        die('<div class="alert alert-danger">' . $msg . '</div>');
    }

    $res = SmsService::executeDebugAction($conn, $institution_id, $_POST['action'], $_POST, $institution, $user_email);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }
    header("Location: sms_debug.php");
    exit;
}

// Pre-fetch Data via Service Layer
$page     = max(1, (int)($_GET['page'] ?? 1));
$per_page = 100;
$sms_data = SmsService::getSmsDebugData($conn, $institution_id, $institution, $page, $per_page);

$settings    = $sms_data['settings'];
$counts      = $sms_data['counts'];
$total_count = $sms_data['total_count'];
$total_pages = $sms_data['total_pages'];
$queue       = $sms_data['queue'];

// Handle Live API Test if triggered
$api_result = null;
$test_msg   = null;
$test_error = null;
$test_phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['run_live_test']) || (isset($_POST['action']) && $_POST['action'] === 'run_live_test'))) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $msg = "Security Error: Invalid or expired CSRF token. Please refresh and try again.";
        if ($isAjax) {
            header('Content-Type: application/json');
            exit(json_encode(['success' => false, 'status' => 'failed', 'error' => $msg]));
        }
        die('<div class="alert alert-danger">' . $msg . '</div>');
    }

    $test_res = SmsService::runLiveTest($conn, $institution_id, $settings, $_POST['test_phone'] ?? '', $institution);
    
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($test_res);
        exit;
    }

    if ($test_res['success']) {
        $api_result = $test_res['api_result'];
        $test_msg   = $test_res['test_msg'];
        $test_phone = $test_res['test_phone'];
    } else {
        $test_error = $test_res['error'];
        $test_phone = $_POST['test_phone'] ?? '';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Monitoring Console - ScholarAims</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/sms_debug.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>

<div class="container-fluid px-4 py-4" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/views/sms/debug/header.php'); ?>

    <!-- Stats Row Partial -->
    <?php include(__DIR__ . '/views/sms/debug/stats_chips.php'); ?>

    <!-- Live Test Result Partial -->
    <?php include(__DIR__ . '/views/sms/debug/live_test_result.php'); ?>

    <!-- Queue Table Partial -->
    <?php include(__DIR__ . '/views/sms/debug/queue_table.php'); ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>">
    var CSRF_TOKEN = '<?php echo $_SESSION['csrf_token']; ?>';
    var SMS_AUTO_SEND = <?= (int)($settings['auto_send_sms'] ?? 0) ?>;
    var SMS_BATCH_SIZE = <?= (int)($settings['sms_batch_size'] ?? 10) ?>;
    var SMS_BATCH_DELAY = <?= (int)($settings['sms_batch_delay'] ?? 2000) ?>;
</script>
<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/sms_debug.js?v=<?php echo getAssetVersion(); ?>"></script>

</body>
</html>
<?php 
ob_end_flush();
?>
