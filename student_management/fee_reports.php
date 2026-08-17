<?php
/**
 * fee_reports.php — Thin Controller (Step 24 refactor)
 *
 * Responsibilities:
 *  - Authentication & session guard
 *  - Institution approval & tenant scoping
 *  - Permission gate (finance OR fee_invoices)
 *  - AJAX render-mode detection
 *  - Date-range filter parsing from GET
 *  - Delegates all data queries to FeeService::getPaymentReport()
 *  - Includes view partials for presentation
 *
 * HTTP contract preserved exactly:
 *  GET ?filter=this_week|this_month|this_year|custom
 *  GET ?start_date=Y-m-d  &end_date=Y-m-d   (for custom range)
 *  GET|POST ?ajax           → partial HTML fragment (no DOCTYPE/head/nav)
 *
 * Protected: do not change security gates, HTTP contract, or DOM output.
 */

ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/FeeService.php');

$securityHelper = new SecurityHelper($conn);
$institution     = requireInstitutionApproval($conn);
$institution_id  = $institution['id'];
$active_session_id = $institution['active_session_id'] ?? null;

$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Timezone
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}
$today = new DateTime('now', $inst_tz);

// Date-range filter parsing
$filter     = $_GET['filter'] ?? 'this_month';
$start_date = '';
$end_date   = '';

if ($filter === 'this_week') {
    $dayOfWeek  = $today->format('w');
    $start_date = (clone $today)->modify('-' . $dayOfWeek . ' days')->format('Y-m-d');
    $end_date   = (clone $today)->modify('+' . (6 - $dayOfWeek) . ' days')->format('Y-m-d');
} elseif ($filter === 'this_month') {
    $start_date = $today->format('Y-m-01');
    $end_date   = $today->format('Y-m-t');
} elseif ($filter === 'this_year') {
    $start_date = $today->format('Y-01-01');
    $end_date   = $today->format('Y-12-31');
} elseif ($filter === 'custom') {
    $start_date = $_GET['start_date'] ?? $today->format('Y-m-01');
    $end_date   = $_GET['end_date']   ?? $today->format('Y-m-t');
}

// Data layer — delegate to FeeService
$feeService = new FeeService($conn, (int)$institution_id, $active_session_id, $inst_tz);
$reportData = $feeService->getPaymentReport((int)$institution_id, (string)$start_date, (string)$end_date);

$total_collected = $reportData['total_collected'];
$total_discount  = $reportData['total_discount'];
$total_pending   = $reportData['total_pending'];
$payments        = $reportData['payments'];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fee Reports - ScholarAims</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/css/buttons.bootstrap5.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<div class="finance-container">
    <div class="container-fluid px-2 px-md-4 pt-4">

        <?php require __DIR__ . '/views/fee_reports/header.php'; ?>
        <?php require __DIR__ . '/views/fee_reports/filter_form.php'; ?>
        <?php require __DIR__ . '/views/fee_reports/stat_cards.php'; ?>
        <?php require __DIR__ . '/views/fee_reports/payments_table.php'; ?>

    </div>
</div>

<?php if (!$isAjax): ?>
<!-- DataTables Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net@1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/js/dataTables.bootstrap5.min.js"></script>

<!-- Export Buttons -->
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/vfs_fonts.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.print.min.js"></script>
<?php endif; ?>

<script src="assets/js/fee_reports.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
