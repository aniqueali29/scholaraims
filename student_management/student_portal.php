<?php
/**
 * ScholarAIMS - Student Portal Orchestrator
 * Step 53 Refactored Controller
 */
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/StudentPortalService.php');
require_once('../includes/StudentNotificationService.php');

// 1. Enforce License & Login
LicenseHelper::enforce();

requireLogin($_SERVER['REQUEST_URI'] ?? null);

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
$enabledStudentPortalModules = array_values(array_filter(
    array_keys(ModuleService::getStudentPortalModuleCatalog()),
    static fn(string $module): bool => isStudentPortalModuleEnabled($module, $institution)
));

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
$notificationModuleMap = ['quiz' => 'quizzes', 'online_class' => 'online_classes', 'homework' => 'homework', 'announcement' => 'announcements'];
$studentNotifications = array_values(array_filter($studentNotifications, static function(array $notice) use ($notificationModuleMap, $enabledStudentPortalModules): bool {
    $module = $notificationModuleMap[$notice['source_type'] ?? ''] ?? null;
    return $module === null || in_array($module, $enabledStudentPortalModules, true);
}));
$studentNotificationUnreadCount = count(array_filter($studentNotifications, static fn(array $notice): bool => empty($notice['is_read'])));
$studentAnnouncementUnreadCount = count(array_filter($studentNotifications, static fn(array $notice): bool => empty($notice['is_read']) && ($notice['source_type'] ?? '') === 'announcement'));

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

// Check Force Password Change or Self-Service Password Change
require_once(__DIR__ . '/../includes/StudentCredentialService.php');
$credService = new StudentCredentialService($conn, $institution_id);
$credSettings = $credService->getSettings();

$userId = (int)($_SESSION['user_id'] ?? 0);
$forcePasswordChange = false;
$currentPasswordHash = '';
$currentPasswordLoaded = false;
if ($userId > 0) {
    $pwdStatus = $credService->getUserPasswordStatus($userId);
    if ($pwdStatus) {
        $currentPasswordHash = $pwdStatus['password_hash'];
        $currentPasswordLoaded = $currentPasswordHash !== '';
        $forcePasswordChange = $pwdStatus['force_password_change']
            && !is_array($_SESSION['impersonation'] ?? null);
    }
}

// Handle Student Portal Password Change POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'portal_change_password') {
    if (!verifyCSRFToken()) {
        $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Security token mismatch. Please try again.'];
    } else {
        $newPass = trim((string)($_POST['new_password'] ?? ''));
        $confirmPass = trim((string)($_POST['confirm_password'] ?? ''));
        $currentPassInput = (string)($_POST['current_password'] ?? '');
        $minLen = (int)($credSettings['min_password_length'] ?? 6);

        if (!$forcePasswordChange && empty($credSettings['allow_portal_self_service'])) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Student self-service password updates are disabled by the Super Admin.'];
        } elseif (!$forcePasswordChange && (!$currentPasswordLoaded || !password_verify($currentPassInput, $currentPasswordHash))) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Your current password was incorrect. Please try again.'];
        } elseif (strlen($newPass) < $minLen) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => "New password must be at least {$minLen} characters long."];
        } elseif ($newPass !== $confirmPass) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'New passwords do not match.'];
        } elseif (!$currentPasswordLoaded) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Could not verify your current password. Please try again.'];
        } elseif (password_verify($newPass, $currentPasswordHash)) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Please choose a new password different from your current password.'];
        } else {
            if ($credService->updatePortalPassword($userId, $newPass, (int)$student_id)) {
                unset($_SESSION['force_password_change']);
                $_SESSION['portal_toast'] = ['type' => 'success', 'message' => 'Your password has been updated successfully!'];
                header("Location: " . $base_url . "/portal");
                exit;
            }
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Password update failed. Please try again.'];
        }
    }
}

// 7. Render Layout Shell
require_once(__DIR__ . '/views/student_portal/student_portal_layout.php');
