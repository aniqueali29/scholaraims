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

// Check Force Password Change or Self-Service Password Change
require_once(__DIR__ . '/../includes/StudentCredentialService.php');
$credService = new StudentCredentialService($conn, $institution_id);
$credSettings = $credService->getSettings();

$userId = (int)($_SESSION['user_id'] ?? 0);
$forcePasswordChange = false;
$currentPasswordHash = '';
$currentPasswordLoaded = false;
if ($userId > 0) {
    $chkForce = $conn->prepare("SELECT force_password_change, password FROM users WHERE id = ? AND institution_id = ? LIMIT 1");
    if ($chkForce) {
        $chkForce->bind_param("ii", $userId, $institution_id);
        $fRow = null;
        if ($chkForce->execute()) {
            $fRow = $chkForce->get_result()->fetch_assoc();
        }
        $chkForce->close();
        $currentPasswordHash = (string)($fRow['password'] ?? '');
        $currentPasswordLoaded = $currentPasswordHash !== '';
        if (!empty($fRow['force_password_change'])) {
            $forcePasswordChange = true;
        }
    }
}

// Handle Student Portal Password Change POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'portal_change_password') {
    if (!verifyCSRFToken()) {
        $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Security token mismatch. Please try again.'];
    } else {
        $newPass = trim((string)($_POST['new_password'] ?? ''));
        $confirmPass = trim((string)($_POST['confirm_password'] ?? ''));
        $minLen = (int)($credSettings['min_password_length'] ?? 6);

        if (strlen($newPass) < $minLen) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => "New password must be at least {$minLen} characters long."];
        } elseif ($newPass !== $confirmPass) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'New passwords do not match.'];
        } elseif (!$currentPasswordLoaded) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Could not verify your current password. Please try again.'];
        } elseif (password_verify($newPass, $currentPasswordHash)) {
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Please choose a new password different from your current password.'];
        } else {
            $hashed = password_hash($newPass, PASSWORD_DEFAULT);
            $uStmt = $conn->prepare("UPDATE users SET password = ?, force_password_change = 0, last_password_change = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ?");
            if ($uStmt) {
                $uStmt->bind_param("sii", $hashed, $userId, $institution_id);
                if ($uStmt->execute() && $uStmt->affected_rows === 1) {
                    $uStmt->close();
                    unset($_SESSION['force_password_change']);
                    $_SESSION['portal_toast'] = ['type' => 'success', 'message' => 'Your password has been updated successfully!'];
                    header("Location: " . $base_url . "/portal");
                    exit;
                }
                $uStmt->close();
            }
            $_SESSION['portal_toast'] = ['type' => 'danger', 'message' => 'Password update failed. Please try again.'];
        }
    }
}

// 7. Render Layout Shell
require_once(__DIR__ . '/views/student_portal/student_portal_layout.php');
