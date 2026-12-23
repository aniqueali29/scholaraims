<?php
/**
 * ScholarAIMS - Classes & Sections Presentation Layout Shell
 * Extracted View Partial (Step 91)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Classes & Sections - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<?php if ($isAjax): ?>
<!-- External Module Stylesheet -->
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/email_center.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page academic-workspace classes-page-wrap">
    <?php include(__DIR__ . '/overview.php'); ?>

    <?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?> rounded-4 mb-4 border-0 shadow-sm px-4 py-3">
        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle text-success' : 'exclamation-triangle text-danger'; ?> me-2"></i>
        <span class="fw-600"><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="glass-panel p-3 p-md-4 mb-4">
        <div class="row g-4">
            <?php include(__DIR__ . '/class_list.php'); ?>
        </div>
    </div>
</div>

<?php include(__DIR__ . '/modals.php'); ?>

<!-- Module Client JavaScript -->
<script src="assets/js/classes.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
