<?php
/**
 * View Partial: Admin Executive Dashboard Home Layout
 */
if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | ScholarAIMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="db-wrap">
    <!-- Welcome Header Banner Partial -->
    <?php include(__DIR__ . '/header.php'); ?>

    <!-- 4-Column Key Metrics Grid Partial -->
    <?php include(__DIR__ . '/kpi_cards.php'); ?>

    <!-- 3-Column Financial & Messaging Insights Partial -->
    <?php include(__DIR__ . '/financial_kpis.php'); ?>

    <!-- Main 2-Column Workstation Grid -->
    <div class="grid-main">
        <!-- Left Column: Quick Actions, Attendance Trends & Notice Board -->
        <div>
            <div class="db-card" style="margin-bottom:1.25rem">
                <?php include(__DIR__ . '/quick_actions.php'); ?>
                <?php include(__DIR__ . '/attendance_chart.php'); ?>
                <?php include(__DIR__ . '/notice_board.php'); ?>
            </div>
        </div>

        <!-- Right Column: Live Activity Pulse & System Overview -->
        <div>
            <?php include(__DIR__ . '/activity_pulse.php'); ?>
            <?php include(__DIR__ . '/system_overview.php'); ?>
        </div>
    </div>
</div>

<!-- Initial Setup Wizard Modal Partial -->
<?php include(__DIR__ . '/setup_wizard_modal.php'); ?>

<script nonce="<?= CSP_NONCE ?>">
    window.dashboardChartLabels = <?php echo json_encode($chart_labels); ?>;
    window.dashboardChartValues = <?php echo json_encode($chart_values); ?>;
    window.dashboardAttPresent  = <?php echo (int)($att_stats['present'] ?? 0); ?>;
    window.dashboardAttAbsent   = <?php echo (int)($att_stats['absent'] ?? 0); ?>;
    window.dashboardAttLate     = <?php echo (int)($att_stats['late'] ?? 0); ?>;
</script>
<script src="assets/js/dashboard_home.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
<?php include('../includes/toast_notifications.php'); ?>
</body>
</html>
<?php endif; ?>
