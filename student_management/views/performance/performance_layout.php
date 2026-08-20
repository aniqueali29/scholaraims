<?php
/**
 * ScholarAIMS - Academic Performance & Gradebook Presentation Layout Shell
 * Extracted View Partial (Step 96)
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
    <title>Performance Analysis - Students Portal</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <script src="assets/vendors/chart.js/chart.umd.js"></script>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="performance-page-wrap" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Top Header Partial with Export Dropdown -->
    <?php include(__DIR__ . '/header.php'); ?>

    <div class="row">
        <!-- Filters Sidebar Partial -->
        <div class="col-xl-3 col-lg-4 mb-4">
            <?php include(__DIR__ . '/filters_sidebar.php'); ?>
        </div>

        <!-- Main Content Area -->
        <div class="col-xl-9 col-lg-8">
            <!-- 5-Column Stats KPI Grid Partial -->
            <?php include(__DIR__ . '/stats_kpi.php'); ?>

            <!-- Radar and Trend Charts Section Partial -->
            <?php include(__DIR__ . '/charts_section.php'); ?>

            <!-- Filterable Student Reports Table Partial -->
            <?php include(__DIR__ . '/table_view.php'); ?>
        </div>
    </div>
</div>

<script src="assets/js/performance.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
