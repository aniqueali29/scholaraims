<?php
/**
 * Controller: Global Physical Gate / Kiosk Scanner Attendance Records
 * ScholarAIMS Service-Layer Architecture
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/AttendanceService.php');

// 1. Require Authentication
requireLogin($_SERVER['REQUEST_URI'] ?? null);

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// 3. Permission Check
if (!checkPermission('attendance_scan_records')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}
if (!hasInstitutionWideScannerScope()) {
    http_response_code(403);
    echo 'Gate scanner records require institution-wide gate scanner scope.';
    exit;
}

// 4. Standard SPA Redirect
if (!$isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header("Location: index.php?module=global_attendance_records.php" . $queryString);
    exit;
}

// 5. CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 6. Initialize Attendance Service Layer & Fetch Filter Options
$attendanceService = new AttendanceService($conn, $institution_id, $active_session_id, $user_id, (string)($_SESSION['role'] ?? ''), scannerScope: true);
$classes = $attendanceService->getClasses();
$sections = $attendanceService->getSections();
$technologies = $attendanceService->getTechnologies();
$all_students = $attendanceService->getAllActiveStudents();
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/global_attendance_records.css?v=<?php echo file_exists('assets/css/global_attendance_records.css') ? filemtime('assets/css/global_attendance_records.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" id="global_att_csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<link rel="stylesheet" href="assets/css/attendance_workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/attendance_workspace.css') ?>">
<div class="sa-module-page att-workspace global-attendance-wrap">
    <!-- Header & Filter Toolbar Partial -->
    <?php require __DIR__ . '/views/attendance/global_records/header_filters.php'; ?>

    <!-- Summary KPIs Metric Cards Partial -->
    <?php require __DIR__ . '/views/attendance/global_records/summary_kpis.php'; ?>

    <!-- Scanner History Table & Pagination Partial -->
    <?php require __DIR__ . '/views/attendance/global_records/logs_table.php'; ?>
</div>

<!-- Session Details Modal Partial -->
<?php require __DIR__ . '/views/attendance/global_records/details_modal.php'; ?>

<script src="assets/js/global_attendance_records.js?v=<?php echo file_exists('assets/js/global_attendance_records.js') ? filemtime('assets/js/global_attendance_records.js') : time(); ?>"></script>
