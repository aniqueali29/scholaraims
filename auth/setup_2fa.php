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

requireLogin();

$helper      = new SecurityHelper($conn);
$authService = new AuthService($conn);
$appBase     = getAppBaseUrl();
$userId      = (int)$_SESSION['user_id'];
$institutionId = (int)($_SESSION['institution_id'] ?? 0);
$email       = $_SESSION['email'] ?? 'User';
$twoFactorRequired = AuthService::requiresMandatory2FA(
    (string)($_SESSION['role'] ?? ''),
    $_SESSION['permissions'] ?? []
);

$status2FA      = $authService->get2FAStatus($userId, $institutionId);
$is_enabled     = $status2FA['enabled'];
$current_secret = $status2FA['secret'];

$message = $twoFactorRequired && !$is_enabled
    ? 'Two-factor authentication is required for your account before you can continue.'
    : '';
// Keep the same enrollment key from the QR display through verification.
// A pending key belongs only to this account in this browser session.
header('Cache-Control: no-store');
$pending = $_SESSION['pending_totp_setup'] ?? [];
$hasPending = !$is_enabled
    && ($pending['user'] ?? null) === $userId
    && ($pending['institution'] ?? null) === $institutionId
    && ($pending['expires'] ?? 0) > time()
    && !empty($pending['secret']);
if (!$hasPending) {
    unset($_SESSION['pending_totp_setup']);
}
$new_secret = $hasPending ? $pending['secret'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $authEvent = static function(string $eventType, string $outcome, string $reason) use ($helper, $institutionId, $userId, $email): void {
        $helper->logAuthenticationEvent([
            'institution_id' => $institutionId,
            'actor_category' => 'user_admin',
            'user_id' => $userId,
            'role_snapshot' => (string)($_SESSION['role'] ?? ''),
            'identifier' => $email,
            'event_type' => $eventType,
            'authentication_stage' => 'two_factor_setup',
            'outcome' => $outcome,
            'reason_code' => $reason,
        ]);
    };
    if (!verifyCSRFToken()) {
        $message = "Invalid security token. Please refresh the page and try again.";
        $authEvent('two_factor_configuration', 'failure', 'csrf_failed');
    } else {
        if (isset($_POST['enable']) && !$is_enabled && !$hasPending) {
            $message = 'Setup expired. Scan the new QR code and enter the new code.';
            $authEvent('two_factor_configuration', 'failure', 'setup_expired');
        } elseif (isset($_POST['enable']) && !$is_enabled) {
            $code = trim($_POST['code'] ?? '');
            if ($helper->verifyTOTP($new_secret, $code)) {
                if ($authService->enable2FA($userId, $new_secret, $institutionId)) {
                    unset($_SESSION['pending_totp_setup']);
                    $new_secret = '';
                    $is_enabled = 1;
                    $_SESSION['force_2fa_setup'] = false;
                    $message = "Two-Factor Authentication is now ENABLED.";
                    $helper->logActivity($userId, $email, '2FA Update', 'Enabled 2FA');
                    $authEvent('two_factor_enabled', 'success', 'configuration_updated');
                } else {
                    $message = 'Could not enable two-factor authentication. Refresh and try again.';
                }
            } else {
                $message = "Invalid Code. Please try again.";
                $authEvent('two_factor_configuration', 'failure', 'invalid_code');
            }
        } elseif (isset($_POST['disable'])) {
            if ($twoFactorRequired) {
                $message = "Two-factor authentication is required for this account and cannot be disabled.";
                $authEvent('two_factor_configuration', 'blocked', 'policy_required');
            } else {
                $currentPassword = (string)($_POST['current_password'] ?? '');
                $code = trim((string)($_POST['disable_code'] ?? ''));
                if (!$authService->verifyCurrentPassword($userId, $institutionId, $currentPassword)) {
                    $message = "Current password is incorrect.";
                    $authEvent('two_factor_configuration', 'failure', 'invalid_credentials');
                } elseif (!$helper->verifyTOTP($current_secret, $code)) {
                    $message = "Authenticator code is invalid.";
                    $authEvent('two_factor_configuration', 'failure', 'invalid_code');
                } elseif ($authService->toggle2FA($userId, false, $institutionId)) {
                    $is_enabled = 0;
                    $new_secret = '';
                    $message = "Two-Factor Authentication is now DISABLED.";
                    $helper->logActivity($userId, $email, '2FA Update', 'Disabled 2FA');
                    $authEvent('two_factor_disabled', 'success', 'configuration_updated');
                }
            }
        }
    }
}

if (!$is_enabled && $new_secret === '') {
    $new_secret = $helper->generate2FASecret();
    $_SESSION['pending_totp_setup'] = [
        'user' => $userId, 'institution' => $institutionId,
        'expires' => time() + 600, 'secret' => $new_secret,
    ];
}
$otpAuthUri = "otpauth://totp/" . rawurlencode("ScholarAIMS:" . $email) . "?secret=" . rawurlencode($new_secret) . "&issuer=" . rawurlencode("ScholarAIMS");

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/setup_2fa_layout.php');
