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
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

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

// 10. Render View Layout Partial Shell
require __DIR__ . '/views/attendance/attendance_layout.php';
