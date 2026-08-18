<?php
/**
 * ScholarAIMS - Subjects Module Layout Shell Partial - Step 46 Deconstruction
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves all document wrappers, navbar inclusions, stylesheets, toast scripts, form/list sub-partials, and JS script tags.
 */
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Subjects - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<!-- External Module Stylesheets -->
<link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">

<div class="container pt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="head-header mb-0"><i class="fas fa-book me-2 text-primary"></i>Academic Subjects</h2>
            <p class="text-secondary mb-0"><i class="fas fa-globe me-1"></i> Global Configuration: Applies to all academic sessions</p>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <script nonce="<?php echo CSP_NONCE; ?>">
            (function() {
                const msg = <?php echo json_encode($message); ?>;
                const type = "<?php echo $messageType === 'success' ? 'success' : 'danger'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <div class="row g-4">
        <?php
        include(__DIR__ . '/form.php');
        include(__DIR__ . '/list.php');
        ?>
    </div>
</div>

<!-- Module JavaScript Asset -->
<script src="assets/js/subjects.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
