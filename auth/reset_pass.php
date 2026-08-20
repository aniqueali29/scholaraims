<?php
/**
 * ScholarAIMS - Reset Password Request Controller
 * Refactored Orchestrator Controller (Step 67)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/email_service.php'); 
require_once('../includes/security.php');
require_once('../includes/AuthService.php');

$authService  = new AuthService($conn);
$appBase      = getAppBaseUrl();
$message      = "";
$message_type = "";

if (isset($_SESSION['info'])) {
    $message = $_SESSION['info'];
    $message_type = "info";
    unset($_SESSION['info']);
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reset'])) {
    if (!verifyCSRFToken()) {
        $message = 'Invalid security token. Please refresh the page and try again.';
        $message_type = "danger";
    } else {
        $email = trim($_POST['email'] ?? '');
        if (!empty($email)) {
            $authService->requestPasswordResetOTP($email);
            $_SESSION['info'] = 'An OTP has been sent to your email for password reset.';
            header("Location: verify_reset_otp.php");
            exit;
        } else {
            $message = 'Please enter your email address.';
            $message_type = "danger";
        }
    }
}

// Resolve Institution Logo
$displayLogo = AuthService::getAuthLogoPath($conn, $appBase);
$displayBrandName = AuthService::getAuthBrandName($conn);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/reset_pass_layout.php');
