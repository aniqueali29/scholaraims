<?php
/**
 * ScholarAIMS - Resend Account Verification Controller
 * Refactored Orchestrator Controller (Step 70)
 */

include('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/email_service.php');
require_once('../includes/security.php');
require_once('../includes/AuthService.php');

$authService  = new AuthService($conn);
$appBase      = getAppBaseUrl();
$message      = "";
$message_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email']) && verifyCSRFToken()) {
    $email = trim((string)$_POST['email']);
    $resendResult = $authService->resendVerificationLink($email);

    $message      = $resendResult['message'];
    $message_type = $resendResult['type'];
} else {
    header("location: login.php");
    exit();
}

// Resolve Institution Logo
$displayLogo = AuthService::getAuthLogoPath($conn, $appBase);
$displayBrandName = AuthService::getAuthBrandName($conn);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/resend_verification_layout.php');
