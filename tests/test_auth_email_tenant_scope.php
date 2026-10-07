<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/AuthService.php';

function assertAuthMailScope(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = bin2hex(random_bytes(6));
$institutionEmail = "e2e_auth_scope_inst_{$suffix}@example.invalid";
$userEmail = "e2e_auth_scope_user_{$suffix}@example.invalid";
$decoyEmail = "e2e_auth_scope_decoy_{$suffix}@example.invalid";
$oldPassword = 'E2E_Old_Password_2026';
$newPassword = 'E2E_New_Password_2026';
$institutionId = 0;
$userId = 0;
$decoyId = 0;
$originalSmtp = getenv('SMTP_ENABLED');
$originalConfigLocked = getenv('MAIL_CONFIG_LOCKED');
putenv('MAIL_CONFIG_LOCKED=true');
putenv('SMTP_ENABLED=false');
$_ENV['MAIL_CONFIG_LOCKED'] = 'true';
$_ENV['SMTP_ENABLED'] = 'false';
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(10, 240);
$_SESSION = [];

try {
    $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email, institution_code, approval_status) VALUES (?, ?, ?, ?)');
    $name = 'E2E Auth Scope';
    $code = 'E2EAS' . strtoupper(substr($suffix, 0, 8));
    $approval = 'approved';
    $stmt->bind_param('ssss', $name, $institutionEmail, $code, $approval);
    assertAuthMailScope($stmt->execute(), 'Test institution must be created.');
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $insertUser = $conn->prepare(
        "INSERT INTO users (name, email, username, password, role, institution_id, is_verified, verification_token)
         VALUES (?, ?, ?, ?, 'staff', ?, ?, ?)"
    );
    $passwordHash = password_hash($oldPassword, PASSWORD_DEFAULT);
    $verified = 1;
    $token = null;
    $userName = 'E2E Auth User';
    $username = 'e2e_auth_' . substr($suffix, 0, 8);
    $insertUser->bind_param('ssssiis', $userName, $userEmail, $username, $passwordHash, $institutionId, $verified, $token);
    assertAuthMailScope($insertUser->execute(), 'Test reset user must be created.');
    $userId = (int)$conn->insert_id;

    $decoyName = 'E2E Auth Decoy';
    $decoyUsername = 'e2e_decoy_' . substr($suffix, 0, 8);
    $insertUser->bind_param('ssssiis', $decoyName, $decoyEmail, $decoyUsername, $passwordHash, $institutionId, $verified, $token);
    assertAuthMailScope($insertUser->execute(), 'Test decoy user must be created.');
    $decoyId = (int)$conn->insert_id;
    $insertUser->close();

    $service = new AuthService($conn);
    $_SESSION['reset_otp'] = '654321';
    $_SESSION['reset_otp_time'] = time();
    $_SESSION['reset_email'] = $userEmail;
    $_SESSION['reset_otp_attempts'] = 0;
    $_SESSION['reset_user_id'] = $userId;
    $_SESSION['reset_institution_id'] = $institutionId;
    assertAuthMailScope(!$service->requestPasswordResetOTP($userEmail), 'Disabled SMTP must not report reset OTP delivery.');
    assertAuthMailScope((string)($_SESSION['reset_otp'] ?? '') === '654321', 'Failed OTP resend invalidated the last usable code.');
    assertAuthMailScope((int)($_SESSION['reset_user_id'] ?? 0) === $userId, 'Failed OTP resend changed the bound reset user.');
    assertAuthMailScope((int)($_SESSION['reset_institution_id'] ?? 0) === $institutionId, 'Failed OTP resend changed the bound reset institution.');

    $_SESSION['reset_user_id'] = $decoyId;
    assertAuthMailScope(!$service->resetPassword($userEmail, $newPassword), 'Tampered reset user ID must fail closed.');

    $_SESSION['reset_user_id'] = $userId;
    $_SESSION['reset_institution_id'] = $institutionId + 999999;
    assertAuthMailScope(!$service->resetPassword($userEmail, $newPassword), 'Tampered institution ID must fail closed.');

    $_SESSION['reset_institution_id'] = $institutionId;
    assertAuthMailScope($service->resetPassword($userEmail, $newPassword), 'Correctly bound reset must update one account.');

    $check = $conn->prepare('SELECT id, password FROM users WHERE id IN (?, ?) ORDER BY id');
    $check->bind_param('ii', $userId, $decoyId);
    $check->execute();
    $rows = [];
    foreach ($check->get_result() as $row) {
        $rows[(int)$row['id']] = (string)$row['password'];
    }
    $check->close();
    assertAuthMailScope(password_verify($newPassword, $rows[$userId] ?? ''), 'Target account must receive the new password.');
    assertAuthMailScope(password_verify($oldPassword, $rows[$decoyId] ?? ''), 'Another account must remain unchanged.');
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM authentication_events
                            WHERE institution_id = ? AND user_id = ? AND event_type = 'password_reset_completed'
                              AND outcome = 'success' AND reason_code = 'password_updated'");
    $stmt->bind_param('ii', $institutionId, $userId);
    $stmt->execute();
    $resetEvent = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertAuthMailScope((int)($resetEvent['total'] ?? 0) === 1, 'Successful password reset must create one canonical authentication event.');

    $service->clearPasswordResetState();
    $service->requestPasswordResetOTP('missing_' . $userEmail);
    assertAuthMailScope(empty($_SESSION['reset_user_id']) && empty($_SESSION['reset_institution_id']), 'Unknown email must not create a reset target.');

    $oldVerificationToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare('UPDATE users SET is_verified = 0, verification_token = ? WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('sii', $oldVerificationToken, $userId, $institutionId);
    $stmt->execute();
    $stmt->close();

    $invalid = $service->resendVerificationLink('not-an-email');
    $missing = $service->resendVerificationLink('missing_' . $userEmail);
    $existing = $service->resendVerificationLink($userEmail);
    assertAuthMailScope($invalid === $missing && $missing === $existing, 'Verification resend responses must not reveal account state.');

    $stmt = $conn->prepare('SELECT verification_token FROM users WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $userId, $institutionId);
    $stmt->execute();
    $storedToken = (string)($stmt->get_result()->fetch_assoc()['verification_token'] ?? '');
    $stmt->close();
    assertAuthMailScope($storedToken === $oldVerificationToken, 'A failed resend must not invalidate the last usable verification token.');

    $verifyToken = bin2hex(random_bytes(32));
    $stmt = $conn->prepare('UPDATE users SET is_verified = 0, verification_token = ? WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('sii', $verifyToken, $decoyId, $institutionId);
    $stmt->execute();
    $stmt->close();
    assertAuthMailScope($service->verifyEmailToken($verifyToken), 'A unique verification token must verify its owning account.');
    $stmt = $conn->prepare('SELECT is_verified, verification_token FROM users WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $decoyId, $institutionId);
    $stmt->execute();
    $verifiedRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertAuthMailScope((int)($verifiedRow['is_verified'] ?? 0) === 1 && $verifiedRow['verification_token'] === null, 'Verification must clear only the scoped account token.');

    $secureVerifyToken = bin2hex(random_bytes(32));
    $secureVerifyHash = hash('sha256', $secureVerifyToken);
    $stmt = $conn->prepare('UPDATE users SET is_verified = 0, verification_token = ? WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('sii', $oldVerificationToken, $userId, $institutionId);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare(
        "INSERT INTO staff_password_tokens (institution_id, user_id, token_hash, purpose, expires_at)
         VALUES (?, ?, ?, 'verify', DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    );
    $stmt->bind_param('iis', $institutionId, $userId, $secureVerifyHash);
    assertAuthMailScope($stmt->execute(), 'Secure verification token must be stored hashed.');
    $secureVerifyTokenId = (int)$conn->insert_id;
    $stmt->close();
    assertAuthMailScope($service->verifyEmailToken($secureVerifyToken), 'A current hashed verification token must verify its owning account.');
    assertAuthMailScope(!$service->verifyEmailToken($secureVerifyToken), 'A hashed verification token must be single use.');
    $stmt = $conn->prepare('SELECT used_at FROM staff_password_tokens WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $secureVerifyTokenId, $institutionId);
    $stmt->execute();
    $secureTokenRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertAuthMailScope(!empty($secureTokenRow['used_at']), 'Successful verification must consume the hashed token atomically.');
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM authentication_events
                            WHERE institution_id = ? AND user_id IN (?, ?) AND event_type = 'email_verification'
                              AND outcome = 'success' AND reason_code = 'email_verified'");
    $stmt->bind_param('iii', $institutionId, $userId, $decoyId);
    $stmt->execute();
    $verificationEvents = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertAuthMailScope((int)($verificationEvents['total'] ?? 0) === 2, 'Legacy and secure email verification paths must create canonical success events.');

    $expiredVerifyToken = bin2hex(random_bytes(32));
    $expiredVerifyHash = hash('sha256', $expiredVerifyToken);
    $conn->query("UPDATE users SET is_verified = 0 WHERE id = {$userId} AND institution_id = {$institutionId}");
    $stmt = $conn->prepare(
        "INSERT INTO staff_password_tokens (institution_id, user_id, token_hash, purpose, expires_at)
         VALUES (?, ?, ?, 'verify', DATE_SUB(NOW(), INTERVAL 1 MINUTE))"
    );
    $stmt->bind_param('iis', $institutionId, $userId, $expiredVerifyHash);
    assertAuthMailScope($stmt->execute(), 'Expired verification token fixture must be stored.');
    $stmt->close();
    assertAuthMailScope(!$service->verifyEmailToken($expiredVerifyToken), 'Expired hashed verification token was accepted.');

    assertAuthMailScope(!EmailService::sendPasswordChanged($userEmail), 'Tenant mail wrappers must reject missing institution ownership.');

    $log = $conn->prepare("SELECT institution_id FROM email_logs WHERE recipient = ? AND template_key IN ('password_reset_otp', 'password_changed') ORDER BY id DESC LIMIT 1");
    $log->bind_param('s', $userEmail);
    $log->execute();
    $logRow = $log->get_result()->fetch_assoc();
    $log->close();
    assertAuthMailScope((int)($logRow['institution_id'] ?? 0) === $institutionId, 'Authentication mail logs must retain tenant ownership.');

    echo "Authentication email tenant-scope checks passed.\n";
} finally {
    $stmt = $conn->prepare('DELETE FROM authentication_events WHERE institution_id IS NULL AND ip_address = ?');
    $stmt->bind_param('s', $_SERVER['REMOTE_ADDR']);
    $stmt->execute();
    $stmt->close();
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM authentication_events WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM email_logs WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM users WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    $prefix = 'e2e_auth_scope_';
    $stmt = $conn->prepare("DELETE FROM rate_limits WHERE identifier LIKE CONCAT('%', ?, '%') OR identifier = ?");
    $stmt->bind_param('ss', $prefix, $_SERVER['REMOTE_ADDR']);
    $stmt->execute();
    $stmt->close();
    $_SESSION = [];
    if ($originalSmtp === false) {
        putenv('SMTP_ENABLED');
        unset($_ENV['SMTP_ENABLED']);
    } else {
        putenv('SMTP_ENABLED=' . $originalSmtp);
        $_ENV['SMTP_ENABLED'] = $originalSmtp;
    }
    if ($originalConfigLocked === false) {
        putenv('MAIL_CONFIG_LOCKED');
        unset($_ENV['MAIL_CONFIG_LOCKED']);
    } else {
        putenv('MAIL_CONFIG_LOCKED=' . $originalConfigLocked);
        $_ENV['MAIL_CONFIG_LOCKED'] = $originalConfigLocked;
    }
}
