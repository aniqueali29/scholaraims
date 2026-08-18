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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="container-fluid pt-4 mb-5 px-4">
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
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
<script src="assets/js/announcements.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
    <?php require_once('../includes/layout/footer.php'); ?>
</body>
</html>
<?php endif; 
ob_end_flush();
