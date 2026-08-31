<?php
/**
 * ScholarAIMS - Student Portal Orchestrator
 * Step 53 Refactored Controller
 */
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/StudentPortalService.php');
require_once('../includes/StudentNotificationService.php');

// 1. Enforce License & Login
LicenseHelper::enforce();

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// 2. Access Control: Students Only (or demo session preview)
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (!isset($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    die("Access Denied. Students only.");
}

// 3. Check Institution Approval
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    $message = $check['message'] ?? 'Institution Not Available';
    include __DIR__ . '/views/student_portal/restricted.php';
    exit;
}
$institution = $check['institution'];
$institution_id = (int)$institution['id'];

// 4. Identify Student & Resolve Profile
$student_id = getStudentIdForSession($conn);
$portalService = new StudentPortalService($conn, $institution_id, (int)($institution['active_session_id'] ?? -1), (int)$student_id);

$student = $student_id ? $portalService->getStudentProfile($student_id) : null;
$studentName = $student['name'] ?? 'Student';
$className   = $student['class_name'] ?? '';
$sectionName = $student['section'] ?? '';
$techName    = $student['technology_name'] ?? '';

// 5. Resolve User Email & Avatar via Domain Service
$u_email = $_SESSION['email'] ?? null;
if (!$u_email && isset($_SESSION['user_id'])) {
    $u_email = $portalService->getUserEmailById((int)$_SESSION['user_id']);
    if ($u_email) {
        $_SESSION['email'] = $u_email;
    }
}
$profilePic = $portalService->getStudentAvatarUrl($student, $u_email, (int)$_SESSION['user_id']);
$notificationService = new StudentNotificationService($conn, $institution_id);
$studentNotifications = $student_id ? $notificationService->getForStudent((int)$student_id) : [];
$studentNotificationUnreadCount = $student_id ? $notificationService->getUnreadCount((int)$student_id) : 0;

// 6. Resolve Branding Logos
$base_url = rtrim(getAppBaseUrl(), '/');
$logoPath = $base_url . '/student_management/assets/img/scholaraims_logo.png';
$miniLogoPath = $base_url . '/student_management/assets/img/scholaraims_favicon.png';

if (!empty($institution['logo_path']) && file_exists(__DIR__ . '/../' . $institution['logo_path'])) {
    $logoPath = $base_url . '/' . $institution['logo_path'];
}
if (!empty($institution['logo_small_path']) && file_exists(__DIR__ . '/../' . $institution['logo_small_path'])) {
    $miniLogoPath = $base_url . '/' . $institution['logo_small_path'];
} elseif (!empty($institution['favicon_path']) && file_exists(__DIR__ . '/../' . $institution['favicon_path'])) {
    $miniLogoPath = $base_url . '/' . $institution['favicon_path'];
}

// 7. Render Layout Shell
require_once(__DIR__ . '/views/student_portal/student_portal_layout.php');
