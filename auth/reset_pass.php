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

enforceCleanPublicRoute('reset_pass.php', 'password-reset');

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
            $queued = $authService->requestPasswordResetOTP($email);
            if ($queued && isset($_SESSION['reset_email'], $_SESSION['reset_otp'])) {
                unset($_SESSION['info']);
                header('Location: ' . $appBase . 'password-reset/verify');
                exit;
            }
            $message = $queued
                ? 'If an account matches that address, a reset code will arrive shortly.'
                : 'The reset code could not be queued. Please try again shortly.';
            $message_type = $queued ? 'info' : 'danger';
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
