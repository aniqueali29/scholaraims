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
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<link rel="stylesheet" href="assets/css/learning_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/learning_workspace.css') ?>">
<div class="sa-module-page learn-page performance-page-wrap" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <?php include(__DIR__ . '/header.php'); ?>

    <?php include(__DIR__ . '/stats_kpi.php'); ?>

    <?php include(__DIR__ . '/filters_sidebar.php'); ?>

    <?php include(__DIR__ . '/charts_section.php'); ?>

    <?php include(__DIR__ . '/table_view.php'); ?>
</div>

<!-- Academic Risk Policy Configuration Modal (Shared Component) -->
<div class="modal fade cg-settings-modal academic-risk-modal" id="academicRiskModal" tabindex="-1" aria-labelledby="academicRiskModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <?php
        $is_modal = true;
        include(__DIR__ . '/../settings/components/academic_risk_policy.php');
        ?>
    </div>
</div>

<!-- Student Quick Preview Offcanvas Drawer -->
<?php include(__DIR__ . '/student_preview_drawer.php'); ?>

<script src="assets/js/performance.js?v=<?= filemtime(__DIR__ . '/../../assets/js/performance.js') ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
