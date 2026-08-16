<?php
/**
 * ScholarAIMS - Academic Performance & Gradebook Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/PerformanceService.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

// Require Staff Login
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('performance')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Pre-fetch Filter Dropdown Data via Service Layer
$filterData    = PerformanceService::getPerformanceFilterData($conn, $institution_id, $institution);
$sessions_list = $filterData['sessions_list'];
$technologies  = $filterData['technologies'];
$exam_types    = $filterData['exam_types'];
$classes       = $filterData['classes'];
$sections      = $filterData['sections'];
$all_students  = $filterData['all_students'];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Performance Analysis - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="container mt-4 mb-5" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Top Header Partial with Export Dropdown -->
    <?php include(__DIR__ . '/views/performance/header.php'); ?>

    <div class="row">
        <!-- Filters Sidebar Partial -->
        <div class="col-xl-3 col-lg-4 mb-4">
            <?php include(__DIR__ . '/views/performance/filters_sidebar.php'); ?>
        </div>

        <!-- Main Content Area -->
        <div class="col-xl-9 col-lg-8">
            <!-- 5-Column Stats KPI Grid Partial -->
            <?php include(__DIR__ . '/views/performance/stats_kpi.php'); ?>

            <!-- Radar and Trend Charts Section Partial -->
            <?php include(__DIR__ . '/views/performance/charts_section.php'); ?>

            <!-- Filterable Student Reports Table Partial -->
            <?php include(__DIR__ . '/views/performance/table_view.php'); ?>
        </div>
    </div>
</div>

<script src="assets/js/performance.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
