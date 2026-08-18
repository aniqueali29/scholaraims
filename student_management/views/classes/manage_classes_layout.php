<?php
/**
 * ScholarAIMS - Grade & Class Management Presentation Layout Shell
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
    <title>Manage Classes — Student Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<!-- External Module Stylesheet -->
<link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">

<div class="container-fluid px-4 py-4">
    <?php include(__DIR__ . '/overview.php'); ?>

    <?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?> rounded-4 mb-4 border-0 shadow-sm px-4 py-3">
        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle text-success' : 'exclamation-triangle text-danger'; ?> me-2"></i>
        <span class="fw-600"><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php
        include(__DIR__ . '/class_list.php');
        include(__DIR__ . '/section_list.php');
        ?>
    </div>
</div>

<?php include(__DIR__ . '/modals.php'); ?>

<!-- Module Client JavaScript -->
<script src="assets/js/classes.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
