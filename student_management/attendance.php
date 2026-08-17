<?php
/**
 * Attendance Controller - ScholarAIMS Modular Architecture
 * 
 * High-performance subject & class attendance register, instant search,
 * and smart QR scanner integration.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/AttendanceService.php');

// 1. Require Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// 3. Check Module Permissions
if (!checkPermission('attendance')) {
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$isAjax = isset($_GET['ajax']);

// 4. Redirect non-AJAX requests into main application shell
if (!$isAjax) {
    header("Location: index.php?module=attendance.php");
    exit();
}

// 5. CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 6. Initialize Attendance Service
$attendanceService = new AttendanceService($conn, $institution_id, $active_session_id, $user_id);

// 7. Handle POST Actions (Manual Attendance Submission)
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];
        
        if ($action === 'mark_attendance') {
            $attendance_date = $_POST['attendance_date'] ?? date('Y-m-d');
            
            $d = DateTime::createFromFormat('!Y-m-d', $attendance_date);
            if (!$d || $d->format('Y-m-d') !== $attendance_date) {
                if ($isAjax) { echo json_encode(['success' => false, 'message' => 'Invalid date format']); exit; }
                $message = "Invalid date format."; $messageType = 'error';
            } elseif ($d > new DateTime('today')) {
                if ($isAjax) { echo json_encode(['success' => false, 'message' => 'Cannot mark attendance for future dates']); exit; }
                $message = "Cannot mark attendance for future dates."; $messageType = 'error';
            } else {
                $subject_id_get = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : 0;
                $subject_id_post = isset($_POST['subject_id']) ? intval($_POST['subject_id']) : 0;
                $subject_id = $subject_id_get > 0 ? $subject_id_get : $subject_id_post;
                
                $attendance_data = $_POST['attendance'] ?? [];
                $remarks_data = $_POST['remarks'] ?? [];
                
                $result = $attendanceService->markAttendanceBatch($attendance_date, $subject_id, $attendance_data, $remarks_data);
                
                if ($result['success']) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "ATTENDANCE_MARK", "Marked attendance for {$result['marked']} student(s) on $attendance_date (Subject ID: $subject_id)");
                    $message = $result['message'];
                    $messageType = 'success';
                } else {
                    $message = $result['message'];
                    $messageType = 'warning';
                }

                if ($isAjax) {
                    if (ob_get_level() > 0) ob_clean();
                    echo json_encode([
                        'success' => ($messageType === 'success'),
                        'message' => $message,
                        'type' => $messageType
                    ]);
                    exit;
                }
            }
        }
    }
}

// 8. Parse and Sanitize Filters
$selected_date = $_GET['date'] ?? date('Y-m-d');
$d_val = DateTime::createFromFormat('Y-m-d', explode('?', $selected_date)[0]);
$selected_date = $d_val ? $d_val->format('Y-m-d') : date('Y-m-d');

$class_filter = trim($_GET['class'] ?? '');
$section_filter = trim($_GET['section'] ?? '');
$subject_filter = intval($_GET['subject'] ?? 0);
$technology_filter = intval($_GET['technology'] ?? 0);

$active_tab = !empty($class_filter) ? 'manual-mode' : 'individual-mode';

// 9. Query Attendance Data via Service Layer
$all_technologies = $attendanceService->getTechnologies();
$classes = $attendanceService->getClasses();
$sections = $attendanceService->getSections();
$subjects = $attendanceService->getSubjectsForClass($class_filter, $section_filter, $technology_filter);
$students = $attendanceService->getStudentsForAttendance($selected_date, $subject_filter, $class_filter, $section_filter, $technology_filter);
$stats = $attendanceService->getAttendanceStats($selected_date, $subject_filter, $class_filter, $section_filter, $technology_filter);
?>

<link rel="stylesheet" href="assets/css/attendance.css?v=<?php echo file_exists('assets/css/attendance.css') ? filemtime('assets/css/attendance.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<div class="container pt-4 mb-5">
    <!-- Header & Date Navigation Partial -->
    <?php require __DIR__ . '/views/attendance/subject/header_nav.php'; ?>

    <div class="row g-4">
        <!-- Main Content Area -->
        <div class="col-lg-8">
            <div class="glass-panel mb-4">
                <!-- Tabs Bar -->
                <ul class="nav nav-pills nav-fill mb-4 p-1 bg-light rounded-pill border" id="attendanceTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link rounded-pill fw-bold <?php echo $active_tab === 'manual-mode' ? 'active' : ''; ?>" id="manual-tab" data-bs-toggle="pill" data-bs-target="#manual-mode" type="button" title="Manual Mode">
                            <i class="fas fa-clipboard-list"></i> <span class="d-none d-md-inline ms-2">Manual Mode</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill fw-bold <?php echo $active_tab === 'individual-mode' ? 'active' : ''; ?>" id="individual-tab" data-bs-toggle="pill" data-bs-target="#individual-mode" type="button" title="Individual Mode">
                            <i class="fas fa-user"></i> <span class="d-none d-md-inline ms-2">Individual Mode</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill fw-bold" id="qr-tab" data-bs-toggle="pill" data-bs-target="#qr-mode" type="button" title="Smart QR Mode">
                            <i class="fas fa-qrcode"></i> <span class="d-none d-md-inline ms-2">Smart QR Mode</span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Manual Mode Register Partial -->
                    <?php require __DIR__ . '/views/attendance/subject/manual_mode.php'; ?>

                    <!-- Individual Search Mode Partial -->
                    <?php require __DIR__ . '/views/attendance/subject/individual_mode.php'; ?>

                    <!-- Smart QR Mode Session Partial -->
                    <?php require __DIR__ . '/views/attendance/subject/qr_mode.php'; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar: Live KPI Summary Partial -->
        <div class="col-lg-4">
            <?php require __DIR__ . '/views/attendance/subject/summary_sidebar.php'; ?>
        </div>
    </div>
</div>

<!-- Modals Partial -->
<?php require __DIR__ . '/views/attendance/subject/modals.php'; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="assets/js/attendance.js?v=<?php echo file_exists('assets/js/attendance.js') ? filemtime('assets/js/attendance.js') : time(); ?>"></script>
