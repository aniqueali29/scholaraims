<?php
/**
 * ScholarAIMS - SMS & Communication Timeline Report Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/SmsService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!$institution) exit;

if (!checkPermission('announcements') && !checkPermission('sms_monitoring')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied: You do not have permission to view SMS Monitoring reports.']));
    }
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view SMS Monitoring reports.</div>");
}
$institution_id = (int)$institution['id'];

// Filter parameters
$student_id  = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;
$phoneInput  = isset($_GET['phone']) ? trim($_GET['phone']) : null;
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';
$phone       = null;

if (!empty($phoneInput)) {
    $cleanPhone = preg_replace('/[^\d+]/', '', $phoneInput);
    if (preg_match('/^\+?\d{7,15}$/', $cleanPhone)) {
        $phone = $cleanPhone;
    }
}

// If no recipient is chosen, render the search landing page
if (!$phone && !$student_id) {
    if (!$isAjax): ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Communication History - ScholarAims</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/1.35.0/iconfont/tabler-icons.min.css">
        <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
        <link rel="stylesheet" href="assets/css/sms_report.css?v=<?php echo getAssetVersion(); ?>">
    </head>
    <body>
        <?php include('../includes/layout/nav.php'); ?>
    <?php else: ?>
        <link rel="stylesheet" href="assets/css/sms_report.css?v=<?php echo getAssetVersion(); ?>">
    <?php endif; ?>

    <?php include(__DIR__ . '/views/sms/report/search_landing.php'); ?>

    <script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/sms_report.js?v=<?php echo getAssetVersion(); ?>"></script>
    <?php if (!$isAjax): ?>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        <?php require_once('../includes/layout/footer.php'); ?>
    </body>
    </html>
    <?php endif;
    ob_end_flush();
    exit;
}

// Pre-fetch Data via Service Layer for Selected Recipient
$report_data   = SmsService::getSmsReportData($conn, $institution_id, $student_id, $phone, $searchQuery, 1, 200);
$person_name   = $report_data['person_name'];
$person_meta   = $report_data['person_meta'];
$person_email  = $report_data['person_email'];
$person_avatar = $report_data['person_avatar'];
$phone         = $report_data['phone'];
$logs          = $report_data['logs'];

// Compute stat breakdown
$stats = ['sent' => 0, 'failed' => 0, 'pending' => 0, 'email' => 0];
$allowed_statuses = ['sent', 'failed', 'pending'];
foreach ($logs as $log) {
    if (($log['messaging_mode'] ?? '') === 'email') {
        $stats['email']++;
    } else {
        if (in_array($log['status'], $allowed_statuses)) {
            $stats[$log['status']]++;
        }
    }
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Communication Report - <?php echo htmlspecialchars($person_name); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/1.35.0/iconfont/tabler-icons.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/sms_report.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/sms_report.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="container-fluid px-4 pt-4 pb-5 sms-report-container">
    <!-- Recipient Profile Header Partial -->
    <?php include(__DIR__ . '/views/sms/report/recipient_card.php'); ?>

    <!-- Timeline Stream Partial -->
    <?php include(__DIR__ . '/views/sms/report/timeline.php'); ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/sms_report.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php require_once('../includes/layout/footer.php'); ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
