<?php
/**
 * Controller: Subject Attendance Records & Historical Analytics
 * ScholarAIMS Service-Layer Architecture
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/AttendanceService.php');

// 1. Require Authentication
if (empty($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$isAjax = isset($_GET['ajax']);

// 3. Permission Check
if (!checkPermission('attendance')) {
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

// 4. Standard SPA Redirect
if (!$isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header("Location: index.php?module=attendance_records.php" . $queryString);
    exit;
}

// 5. CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 6. Initialize Attendance Service Layer & Fetch Filter Options
$attendanceService = new AttendanceService($conn, $institution_id, $active_session_id, $user_id);
$classes = $attendanceService->getClasses();
$sections = $attendanceService->getSections();

// Fetch Technologies with department name for dropdown
$technologies = [];
$tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
               FROM technologies t 
               JOIN departments d ON t.dept_id = d.id 
               WHERE d.institution_id = ? 
               ORDER BY d.name, t.name";
if ($stmt = $conn->prepare($tech_query)) {
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($result && $row = $result->fetch_assoc()) {
        $technologies[] = $row;
    }
    $stmt->close();
}

// Fetch Subjects
$subjects = [];
$sub_query = "SELECT id, subject_name, code FROM subjects WHERE institution_id = ? ORDER BY subject_name ASC";
if ($stmt = $conn->prepare($sub_query)) {
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($result && $row = $result->fetch_assoc()) {
        $subjects[] = $row;
    }
    $stmt->close();
}

// Fetch Students for Filter
$all_students = [];
$st_sql = "SELECT id, name, roll_no, class_name, section FROM students WHERE institution_id = ? AND status='active'";
$st_params = [$institution_id];
$st_types = "i";

if ($active_session_id != -1) {
    $st_sql .= " AND session_id = ?";
    $st_params[] = $active_session_id;
    $st_types .= "i";
}
$st_sql .= " ORDER BY name ASC";

if ($stmt = $conn->prepare($st_sql)) {
    $stmt->bind_param($st_types, ...$st_params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($result && $row = $result->fetch_assoc()) {
        $all_students[] = $row;
    }
    $stmt->close();
}
?>

<link rel="stylesheet" href="assets/css/attendance_records.css?v=<?php echo file_exists('assets/css/attendance_records.css') ? filemtime('assets/css/attendance_records.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" id="att_records_csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<div class="container-fluid px-4 py-4">
    <!-- Header Partial -->
    <?php require __DIR__ . '/views/attendance/records/header_filters.php'; ?>

    <!-- Summary KPIs Metric Cards Partial -->
    <?php require __DIR__ . '/views/attendance/records/summary_kpis.php'; ?>

    <!-- 2-Column Sidebar & Records Table Partial -->
    <?php require __DIR__ . '/views/attendance/records/records_table.php'; ?>
</div>

<!-- Session Details Modal Partial -->
<?php require __DIR__ . '/views/attendance/records/session_modal.php'; ?>

<script src="assets/js/attendance_records.js?v=<?php echo file_exists('assets/js/attendance_records.js') ? filemtime('assets/js/attendance_records.js') : time(); ?>"></script>
