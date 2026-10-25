<?php
/**
 * View Partial: Dashboard Home Master Layout (Phase 1, 2, 3 & 4)
 * Orchestrates role-specific dashboard views.
 */
if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php
        $view = $capabilities['dashboard_view'] ?? '';
        echo match($view) {
            'faculty'    => 'Faculty Dashboard',
            'finance'    => 'Finance Dashboard',
            'admissions' => 'Admissions Dashboard',
            'library'    => 'Library Dashboard',
            default      => 'Admin Dashboard',
        };
    ?> | ScholarAIMS</title>
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <script src="assets/vendors/chart.js/chart.umd.js"></script>
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?= filemtime(__DIR__ . '/../../assets/css/dashboard_home.css') ?>">
    <?php if (($capabilities['dashboard_view'] ?? '') === 'finance'): ?>
        <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
        <link rel="stylesheet" href="assets/css/finance_dashboard.css?v=<?= file_exists(__DIR__ . '/../../assets/css/finance_dashboard.css') ? filemtime(__DIR__ . '/../../assets/css/finance_dashboard.css') : getAssetVersion() ?>">
    <?php endif; ?>
    <?php if (($capabilities['dashboard_view'] ?? '') === 'library'): ?>
        <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
        <link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">
    <?php endif; ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?= filemtime(__DIR__ . '/../../assets/css/dashboard_home.css') ?>">
    <?php if (($capabilities['dashboard_view'] ?? '') === 'finance'): ?>
        <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
        <link rel="stylesheet" href="assets/css/finance_dashboard.css?v=<?= file_exists(__DIR__ . '/../../assets/css/finance_dashboard.css') ? filemtime(__DIR__ . '/../../assets/css/finance_dashboard.css') : getAssetVersion() ?>">
    <?php endif; ?>
    <?php if (($capabilities['dashboard_view'] ?? '') === 'library'): ?>
        <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
        <link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">
    <?php endif; ?>
<?php endif; ?>

<div class="sa-module-page db-wrap"
     data-dashboard-view="<?= htmlspecialchars($capabilities['dashboard_view'] ?? 'super_admin') ?>"
     data-needs-initial-setup="<?= !empty($needs_initial_setup) ? '1' : '0' ?>">
    <!-- Role-Aware Welcome Header Banner Partial -->
    <?php include(__DIR__ . '/header.php'); ?>

    <!-- Role-Specific Dashboard Composition -->
    <?php
    $dashView = $capabilities['dashboard_view'] ?? 'super_admin';
    $viewFile = match($dashView) {
        'faculty'    => __DIR__ . '/dashboards/faculty.php',
        'finance'    => __DIR__ . '/dashboards/finance.php',
        'admissions' => __DIR__ . '/dashboards/admissions.php',
        'library'    => __DIR__ . '/dashboards/library.php',
        'general'    => __DIR__ . '/dashboards/general.php',
        default      => __DIR__ . '/dashboards/super_admin.php',
    };
    if (file_exists($viewFile)) {
        include($viewFile);
    } else {
        include(__DIR__ . '/dashboards/super_admin.php');
    }
    ?>
</div>

<!-- Initial Setup Wizard Modal Partial (Admin Only) -->
<?php if (($capabilities['dashboard_view'] ?? '') === 'super_admin'): ?>
    <?php include(__DIR__ . '/setup_wizard_modal.php'); ?>
<?php endif; ?>

<script nonce="<?= CSP_NONCE ?>">
    window.dashboardChartLabels = <?php echo json_encode($chart_labels ?? []); ?>;
    window.dashboardChartValues = <?php echo json_encode($chart_values ?? []); ?>;
    window.dashboardAttPresent  = <?php echo (int)($att_stats['present'] ?? 0); ?>;
    window.dashboardAttAbsent   = <?php echo (int)($att_stats['absent'] ?? 0); ?>;
    window.dashboardAttLate     = <?php echo (int)($att_stats['late'] ?? 0); ?>;
</script>
<script src="assets/js/dashboard_home.js?v=<?= filemtime(__DIR__ . '/../../assets/js/dashboard_home.js') ?>"></script>
<?php if (($capabilities['dashboard_view'] ?? '') === 'library'): ?>
<script src="assets/js/library_analytics.js?v=<?= filemtime(__DIR__ . '/../../assets/js/library_analytics.js') ?>"></script>
<?php endif; ?>

<?php if (!$isAjax): ?>
<?php include('../includes/toast_notifications.php'); ?>
</body>
</html>
<?php endif; ?>
