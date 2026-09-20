<?php
/**
 * ScholarAIMS - One-Time Password Setup Controller
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/AuthService.php');
require_once('../includes/StaffPasswordTokenService.php');

$appBase = getAppBaseUrl();
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenData = StaffPasswordTokenService::findValid($conn, $token);
$message = '';
$message_type = '';
$redirectToLogin = false;

if (!$tokenData) {
    $message = 'This password link is invalid or expired. Ask your administrator to send a new link.';
    $message_type = 'danger';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_password'])) {
    if (!$tokenData) {
        $message = 'This password link is invalid or expired. Ask your administrator to send a new link.';
        $message_type = 'danger';
    } elseif (!verifyCSRFToken()) {
        $message = 'Invalid security token. Please refresh the page.';
        $message_type = 'danger';
    } else {
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($newPassword !== $confirmPassword) {
            $message = 'Passwords do not match.';
            $message_type = 'danger';
        } else {
            $result = StaffPasswordTokenService::consume($conn, $token, $newPassword);
            $message = $result['message'];
            $message_type = $result['success'] ? 'success' : 'danger';
            $redirectToLogin = !empty($result['success']);
            if ($redirectToLogin) {
                $tokenData = null;
            }
        }
    }
}

$instId = !empty($tokenData['institution_id']) ? (int)$tokenData['institution_id'] : null;
$displayLogo = AuthService::getAuthLogoPath($conn, $appBase, $instId);
$displayBrandName = $tokenData['institution_name'] ?? AuthService::getAuthBrandName($conn, $instId);

require_once(__DIR__ . '/views/staff_set_password_layout.php');
