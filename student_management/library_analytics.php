<?php
/**
 * ScholarAIMS - Library Analytics Controller
 * Modernized & Modularized (optimized.md Architecture)
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/version.php');
require_once('../includes/LibraryService.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Authentication required.']);
        exit;
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('library')) {
    http_response_code(403);
    die('<div class="alert alert-danger m-4">Access Denied. You do not have permission to view library analytics.</div>');
}

// Query Analytics via Service Layer
$tx_page = max(1, (int)($_GET['tx_page'] ?? 1));
$tx_per_page = 50;

$analytics = LibraryService::getAnalyticsDashboardData($conn, $inst_id, $tx_per_page, $tx_page);
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">

<div class="sa-module-page">
    <?php include('views/library/analytics/analytics_header.php'); ?>
    <?php include('views/library/analytics/analytics_kpis.php'); ?>
    <?php include('views/library/analytics/analytics_charts.php'); ?>
    <?php include('views/library/analytics/analytics_tables.php'); ?>
</div>

<script src="assets/js/library_analytics.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
