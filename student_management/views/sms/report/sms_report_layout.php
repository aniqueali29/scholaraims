<?php
/**
 * ScholarAIMS - Communication Logs Presentation Layout Shell
 * Extracted View Partial (Step 89)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (!$phone && !$student_id && !$user_id && empty($person_email)) {
    if (!$isAjax): ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>SMS &amp; WhatsApp History - ScholarAims</title>
        <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
        <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
        <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
        <link rel="stylesheet" href="assets/css/sms_report.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/sms_report.css') ?>">
<link rel="stylesheet" href="assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/communication_pages.css') ?>">
    </head>
    <body>
        <?php include('../includes/layout/nav.php'); ?>
    <?php else: ?>
        <link rel="stylesheet" href="assets/css/sms_report.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/sms_report.css') ?>">
<link rel="stylesheet" href="assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/communication_pages.css') ?>">
    <?php endif; ?>

    <?php include(__DIR__ . '/search_landing.php'); ?>

    <script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/sms_report.js?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/js/sms_report.js') ?>"></script>
    <?php if (!$isAjax): ?>
        <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>
    <?php endif;
    ob_end_flush();
    exit;
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>SMS &amp; WhatsApp History - <?php echo htmlspecialchars($person_name); ?></title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/sms_report.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/sms_report.css') ?>">
<link rel="stylesheet" href="assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/communication_pages.css') ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/sms_report.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/sms_report.css') ?>">
<link rel="stylesheet" href="assets/css/communication_pages.css?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/css/communication_pages.css') ?>">
<?php endif; ?>

<div class="sa-module-page comm-page sms-report-container comm-history">
    <header class="comm-heading"><div><h2>Communication logs</h2></div><button type="button" class="comm-primary js-btn-load-module" data-module="sms_report.php"><i class="ti ti-search"></i>Change recipient</button></header>
    <!-- Recipient Profile Header Partial -->
    <?php include(__DIR__ . '/recipient_card.php'); ?>

    <!-- Timeline Stream Partial -->
    <?php include(__DIR__ . '/timeline.php'); ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/sms_report.js?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/js/sms_report.js') ?>"></script>

<?php if (!$isAjax): ?>
    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; 
ob_end_flush();
