<?php
/**
 * ScholarAIMS - Audit Logs & Security Trails Presentation Layout Shell
 * Extracted View Partial (Step 98)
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
    <title>Audit & Security - ScholarAIMS</title>
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/audit_logs.css?v=<?php echo file_exists('assets/css/audit_logs.css') ? filemtime('assets/css/audit_logs.css') : getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<?php if ($isAjax): ?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/audit_logs.css?v=<?php echo file_exists('assets/css/audit_logs.css') ? filemtime('assets/css/audit_logs.css') : getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page audit-page-wrap">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/header.php'); ?>

    <?php if (empty($stats['writer_health']['healthy'])): ?>
        <div class="audit-health-alert" role="alert">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <div>
                <strong>Audit recording needs attention</strong>
                <span><?= number_format((int)($stats['writer_health']['open_failures'] ?? 0)) ?> writer failures are unresolved. Last detected <?= htmlspecialchars((string)($stats['writer_health']['last_failed_at'] ?? 'unknown')) ?>.</span>
            </div>
        </div>
    <?php endif; ?>

    <!-- KPI Metric Cards Partial -->
    <?php include(__DIR__ . '/kpi_cards.php'); ?>

    <!-- Unified Main Table Panel (Tabs + Filter + Table + Pagination) -->
    <?php include(__DIR__ . '/table_panel.php'); ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/audit_logs.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
