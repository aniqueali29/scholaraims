<?php
/**
 * ScholarAIMS - Campus Announcements Presentation Layout Shell
 * Extracted View Partial (Step 90)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Announcements - Institute Management</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page announcements-page-wrap">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/header.php'); ?>

    <?php if (!empty($message)): ?>
        <script nonce="<?= CSP_NONCE ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'error'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <!-- Notice List Partial -->
    <?php include(__DIR__ . '/notice_list.php'); ?>
</div>

<!-- Modal & FAB Partial -->
<?php include(__DIR__ . '/create_modal.php'); ?>

<?php if (!$isAjax): ?>
    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
<script src="assets/js/announcements.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
