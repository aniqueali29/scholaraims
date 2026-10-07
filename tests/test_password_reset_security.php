<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/AuthService.php';

function assertResetSecurity(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$email = 'E2E_TEST_reset_' . bin2hex(random_bytes(6)) . '@example.invalid';
$throttleEmail = 'E2E_TEST_reset_limit_' . bin2hex(random_bytes(6)) . '@example.invalid';
$ip = '203.0.113.' . random_int(10, 240);
$_SERVER['REMOTE_ADDR'] = $ip;
$_SESSION = [];
$service = new AuthService($conn);

try {
    $authSource = file_get_contents(__DIR__ . '/../includes/AuthService.php');
    $resetStart = strpos($authSource, 'public function requestPasswordResetOTP');
    $resetEnd = strpos($authSource, 'public function verifyPasswordResetOTP', $resetStart);
    $resetBody = substr($authSource, $resetStart, $resetEnd - $resetStart);
    assertResetSecurity(str_contains($resetBody, 'EmailService::sendPasswordResetOTP'), 'Password reset OTP must use immediate high-priority delivery.');
    assertResetSecurity(!str_contains($resetBody, 'EmailService::queuePasswordResetOTP'), 'Password reset OTP must not wait for the background queue worker.');

    assertResetSecurity($service->requestPasswordResetOTP($email), 'Generic reset request should complete.');
    assertResetSecurity(empty($_SESSION['reset_otp']), 'Unknown account must not receive a usable reset state.');
    $otp = '654321';
    $_SESSION['reset_otp'] = $otp;
    $_SESSION['reset_otp_time'] = time();
    $_SESSION['reset_otp_attempts'] = 0;
    assertResetSecurity($service->verifyPasswordResetOTP('000000') === 'invalid', 'Incorrect OTP must fail.');
    assertResetSecurity($service->verifyPasswordResetOTP($otp) === 'valid', 'Correct OTP must verify.');
    assertResetSecurity(empty($_SESSION['reset_otp']), 'Verified OTP must be removed from the session.');

    $service->clearPasswordResetState();
    $_SESSION['reset_otp'] = '654321';
    $_SESSION['reset_otp_time'] = time();
    $_SESSION['reset_otp_attempts'] = 0;
    for ($attempt = 0; $attempt < 4; $attempt++) {
        assertResetSecurity($service->verifyPasswordResetOTP('111111') === 'invalid', 'OTP attempt should remain invalid before the limit.');
    }
    assertResetSecurity($service->verifyPasswordResetOTP('111111') === 'attempts_exceeded', 'Fifth invalid OTP must lock the reset flow.');
    assertResetSecurity($service->verifyPasswordResetOTP('111111') === 'missing', 'Locked reset flow must clear the OTP.');

    $service->clearPasswordResetState();
    $_SESSION['reset_otp'] = '654321';
    $service->requestPasswordResetOTP($throttleEmail);
    $service->requestPasswordResetOTP($throttleEmail);
    $service->requestPasswordResetOTP($throttleEmail);
    $thirdOtp = (string)$_SESSION['reset_otp'];
    $service->requestPasswordResetOTP($throttleEmail);
    assertResetSecurity($thirdOtp !== '' && (string)$_SESSION['reset_otp'] === $thirdOtp, 'Reset requests above the limit must not replace the active OTP.');

    assertResetSecurity(!AuthService::isValidPassword('short'), 'Short passwords must be rejected server-side.');
    assertResetSecurity(AuthService::isValidPassword('E2E_Test_Reset_2026'), 'Eight-character-or-longer passwords must be accepted.');
    echo "Password reset security checks passed.\n";
} finally {
    $cleanup = $conn->prepare("DELETE FROM rate_limits WHERE action_type IN ('password_reset_email', 'password_reset_ip') AND (identifier = ? OR identifier = ?)");
    if ($cleanup) {
        $cleanup->bind_param('ss', $email, $ip);
        $cleanup->execute();
        $cleanup->bind_param('ss', $throttleEmail, $ip);
        $cleanup->execute();
        $cleanup->close();
    }
    $cleanup = $conn->prepare('DELETE FROM authentication_events WHERE identifier_snapshot IN (?, ?) OR ip_address = ?');
    if ($cleanup) {
        $cleanup->bind_param('sss', $email, $throttleEmail, $ip);
        $cleanup->execute();
        $cleanup->close();
    }
    $_SESSION = [];
}
