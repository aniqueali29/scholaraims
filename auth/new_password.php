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

if (!isset($_SESSION['reset_email']) || !isset($_SESSION['otp_verified']) || $_SESSION['otp_verified'] !== true
    || (time() - (int)($_SESSION['reset_verified_time'] ?? 0)) > 900) {
    header("Location: verify_reset_otp.php");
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
$displayLogo = AuthService::getAuthLogoPath($conn, $appBase);
$displayBrandName = AuthService::getAuthBrandName($conn);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/new_password_layout.php');
