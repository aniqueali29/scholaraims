<?php
/**
 * ScholarAIMS - Executive Analytics Dashboard Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/DashboardService.php');

// Enforce License Check
LicenseHelper::enforce();

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!$isAjax && !defined('APP_SHELL_LOADED')) {
    header("Location: index.php?module=dashboard_home.php");
    exit;
}

// Security Check: Institution Approval
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    echo '<div class="alert alert-warning m-4" role="alert">
            <h4 class="alert-heading"><i class="fas fa-clock me-2"></i>Account Pending</h4>
            <p>' . htmlspecialchars($check['message']) . '</p>
          </div>';
    exit;
}

$institution        = $check['institution'];
$institution_id     = (int)$institution['id'];
$user_role          = $_SESSION['role'] ?? '';
$user_tech_id       = (int)($_SESSION['technology_id'] ?? 0);

if (!function_exists('formatBytes')) {
    function formatBytes($bytes, $precision = 1) {
        $units = ['B','KB','MB','GB','TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}

// Fetch All Dashboard Data via Service Layer
$metrics = DashboardService::getDashboardMetrics($conn, $institution_id, $institution, $user_role, $user_tech_id);

extract($metrics);

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | ScholarAIMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="db-wrap">
    <!-- Welcome Header Banner Partial -->
    <?php include(__DIR__ . '/views/dashboard/header.php'); ?>

    <!-- 4-Column Key Metrics Grid Partial -->
    <?php include(__DIR__ . '/views/dashboard/kpi_cards.php'); ?>

    <!-- 3-Column Financial & Messaging Insights Partial -->
    <?php include(__DIR__ . '/views/dashboard/financial_kpis.php'); ?>

    <!-- Main 2-Column Workstation Grid -->
    <div class="grid-main">
        <!-- Left Column: Quick Actions, Attendance Trends & Notice Board -->
        <div>
            <div class="db-card" style="margin-bottom:1.25rem">
                <?php include(__DIR__ . '/views/dashboard/quick_actions.php'); ?>
                <?php include(__DIR__ . '/views/dashboard/attendance_chart.php'); ?>
                <?php include(__DIR__ . '/views/dashboard/notice_board.php'); ?>
            </div>
        </div>

        <!-- Right Column: Live Activity Pulse & System Overview -->
        <div>
            <?php include(__DIR__ . '/views/dashboard/activity_pulse.php'); ?>
            <?php include(__DIR__ . '/views/dashboard/system_overview.php'); ?>
        </div>
    </div>
</div>

<!-- Initial Setup Wizard Modal Partial -->
<?php include(__DIR__ . '/views/dashboard/setup_wizard_modal.php'); ?>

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
<?php endif; 
ob_end_flush();
?>
