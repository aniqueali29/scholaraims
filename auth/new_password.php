<?php
/**
 * ScholarAIMS - Set New Password Controller
 * Refactored Orchestrator Controller (Step 66)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/email_service.php');
require_once('../includes/security.php');
require_once('../includes/AuthService.php');

enforceCleanPublicRoute('new_password.php', 'password-reset/new-password');

if (!isset($_SESSION['reset_email'], $_SESSION['reset_user_id'], $_SESSION['reset_institution_id'])
    || !isset($_SESSION['otp_verified']) || $_SESSION['otp_verified'] !== true
    || (time() - (int)($_SESSION['reset_verified_time'] ?? 0)) > 900) {
    header('Location: ' . getAppBaseUrl() . 'password-reset/verify');
    exit;
}

$authService  = new AuthService($conn);
$appBase      = getAppBaseUrl();
$message      = "";
$message_type = "";
$redirectToLogin = false;

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reset_password'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid security token. Please refresh the page.";
        $message_type = "danger";
    } else {
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (!AuthService::isValidPassword($new_password)) {
            $message = "Password must be between 8 and 1024 characters.";
            $message_type = "danger";
        } elseif ($new_password !== $confirm_password) {
            $message = "Passwords do not match.";
            $message_type = "danger";
        } else {
            $email = $_SESSION['reset_email'];

            if ($authService->resetPassword($email, $new_password)) {
                session_unset();
                session_destroy();
                $message = "Password updated successfully! Redirecting to login...";
                $message_type = "success";
                $redirectToLogin = true;
            } else {
                $message = "Failed to update password. Please try again.";
                $message_type = "danger";
            }
        }
    }
}

// Resolve Institution Logo
$resetInstitutionId = (int)($_SESSION['reset_institution_id'] ?? 0);
$displayLogo = AuthService::getAuthLogoPath($conn, $appBase, $resetInstitutionId);
$displayBrandName = AuthService::getAuthBrandName($conn, $resetInstitutionId);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/new_password_layout.php');
