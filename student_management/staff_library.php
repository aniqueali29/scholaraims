<?php
/**
 * ScholarAIMS - Staff Library Portal Controller
 * Thin controller managing authentication, service delegation, and view orchestration.
 */

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/LibraryService.php');

// Ensure staff session context
if (!isset($_SESSION['user_id'])) {
    die("Access Denied. User authorization required.");
}
if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    die("Access Denied. Staff authorization required.");
}

$user_id = (int)$_SESSION['user_id'];
$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Fetch Library Data via Service Layer
$filters = [
    'search'   => trim($_GET['search'] ?? ''),
    'category' => trim($_GET['category'] ?? '')
];

$overviewData = LibraryService::getStaffLibraryOverview($conn, $user_id, $inst_id, $filters);

$total_borrowed  = $overviewData['total_borrowed'];
$currently_held  = $overviewData['currently_held'];
$total_fines     = $overviewData['total_fines'];
$books           = $overviewData['books'];
$categories      = $overviewData['categories'];
$history         = $overviewData['history'];
$search          = $overviewData['search'];
$category_filter = $overviewData['category_filter'];
?>

<link rel="stylesheet" href="assets/css/staff_library.css?v=<?= getAssetVersion() ?>">

<div class="container-fluid p-4">
    <!-- Header -->
    <div class="mb-4">
        <h4 class="m-0 fw-800 text-slate-800" style="font-size: 1.5rem; letter-spacing: -0.02em;">My Library Portal</h4>
        <p class="text-muted small m-0">Browse library inventory, view physical location, and track your active borrowings &amp; fines</p>
    </div>

    <!-- KPI Row Partial -->
    <?php include __DIR__ . '/views/staff_library/kpis.php'; ?>

    <!-- Navigation Tabs Partial -->
    <?php include __DIR__ . '/views/staff_library/tabs.php'; ?>

    <!-- TAB 1: BROWSE CATALOG -->
    <?php include __DIR__ . '/views/staff_library/catalog_table.php'; ?>

    <!-- TAB 2: BORROW HISTORY -->
    <?php include __DIR__ . '/views/staff_library/history_table.php'; ?>
</div>

<script nonce="<?= CSP_NONCE ?>" src="assets/js/staff_library.js?v=<?= getAssetVersion() ?>"></script>
