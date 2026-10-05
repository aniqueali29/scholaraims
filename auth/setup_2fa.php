<?php
/**
 * ScholarAIMS - Two-Factor Authentication Setup Controller
 * Refactored Orchestrator Controller (Step 65)
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');
require_once('../includes/AuthService.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$helper      = new SecurityHelper($conn);
$authService = new AuthService($conn);
$appBase     = getAppBaseUrl();
$userId      = (int)$_SESSION['user_id'];
$institutionId = (int)($_SESSION['institution_id'] ?? 0);
$email       = $_SESSION['email'] ?? 'User';

$status2FA      = $authService->get2FAStatus($userId, $institutionId);
$is_enabled     = $status2FA['enabled'];
$current_secret = $status2FA['secret'];

$message = '';
$new_secret = $current_secret;

// Initial Generation if empty
if (empty($new_secret)) {
    $new_secret = $helper->generate2FASecret();
    $authService->save2FASecret($userId, $new_secret, $institutionId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken()) {
        $message = "Invalid security token. Please refresh the page and try again.";
    } else {
        if (isset($_POST['enable'])) {
            $code = trim($_POST['code'] ?? '');
            if ($helper->verifyTOTP($new_secret, $code)) {
                if ($authService->toggle2FA($userId, true, $institutionId)) {
                    $is_enabled = 1;
                    $message = "Two-Factor Authentication is now ENABLED.";
                    $helper->logActivity($userId, $email, '2FA Update', 'Enabled 2FA');
                }
            } else {
                $message = "Invalid Code. Please try again.";
            }
        } elseif (isset($_POST['disable'])) {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $code = trim((string)($_POST['disable_code'] ?? ''));
            if (!$authService->verifyCurrentPassword($userId, $institutionId, $currentPassword)) {
                $message = "Current password is incorrect.";
            } elseif (!$helper->verifyTOTP($current_secret, $code)) {
                $message = "Authenticator code is invalid.";
            } elseif ($authService->toggle2FA($userId, false, $institutionId)) {
                $is_enabled = 0;
                $new_secret = $helper->generate2FASecret(); // Reset for next time
                $authService->save2FASecret($userId, $new_secret, $institutionId);
                $message = "Two-Factor Authentication is now DISABLED.";
                $helper->logActivity($userId, $email, '2FA Update', 'Disabled 2FA');
            }
        }
    }
}

$otpAuthUri = "otpauth://totp/" . rawurlencode("ScholarAIMS:" . $email) . "?secret=" . rawurlencode($new_secret) . "&issuer=" . rawurlencode("ScholarAIMS");

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/setup_2fa_layout.php');
