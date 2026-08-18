<?php
/**
 * ScholarAIMS - SMS & Communication Timeline Report Presentation Layout Shell
 * Extracted View Partial (Step 89)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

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

    <?php include(__DIR__ . '/search_landing.php'); ?>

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
    <?php include(__DIR__ . '/recipient_card.php'); ?>

    <!-- Timeline Stream Partial -->
    <?php include(__DIR__ . '/timeline.php'); ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/sms_report.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php require_once('../includes/layout/footer.php'); ?>
</body>
</html>
<?php endif; 
ob_end_flush();
