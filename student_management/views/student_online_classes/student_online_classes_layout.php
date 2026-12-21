<?php
/**
 * ScholarAIMS - Student Portal Online Classes Presentation Layout Shell
 * Extracted View Partial (Step 101)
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
    <title>Online Classes</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/student_online_classes.css">
</head>
<body class="bg-light p-4">
<?php endif; ?>

<div class="student-online-classes-page">
    <?php
$portalTitle = 'Online classes';
$portalDescription = 'Find scheduled sessions and join your classes.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
<!-- Stat Cards -->
    <?php include __DIR__ . '/stats.php'; ?>

    <!-- Classes Schedule Table -->
    <?php include __DIR__ . '/table.php'; ?>

    <!-- View Class Modal -->
    <?php include __DIR__ . '/modal_view.php'; ?>
</div>

<script src="assets/js/student_online_classes.js"></script>

<?php if (!$isAjax): ?>
    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
