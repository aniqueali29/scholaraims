<?php
/**
 * ScholarAIMS - Fee Reports & Payment Analytics Presentation Layout Shell
 * Extracted View Partial (Step 80)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Payment Reports - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light">
<?php else: ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page fee-reports-page-wrap">
    <?php
    include __DIR__ . '/../fee_reports/header.php';
    include __DIR__ . '/../fee_reports/filter_form.php';
    echo '<div id="fee-reports-dynamic-content">';
    include __DIR__ . '/../fee_reports/stat_cards.php';
    include __DIR__ . '/../fee_reports/payments_table.php';
    echo '</div>';
    ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/fee_reports.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
