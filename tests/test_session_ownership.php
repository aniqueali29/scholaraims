<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/SessionService.php';

function session_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$actorEmails = [];
$sessionIds = [];
$exitCode = 0;
$originalSmtpEnabled = getenv('SMTP_ENABLED');
$originalDebugOtp = getenv('ALLOW_DEBUG_OTP');
$smtpSetting = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'SMTP_ENABLED' LIMIT 1")->fetch_assoc();
$hadSmtpSetting = is_array($smtpSetting);
$originalDatabaseSmtp = $hadSmtpSetting ? (string)$smtpSetting['setting_value'] : null;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Session ' . $label . ' ' . $suffix;
        $email = 'e2e-session-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        session_assert($stmt->execute(), 'Could not create test institution.');
        $institutionId = (int)$stmt->insert_id;
        $institutionIds[] = $institutionId;
        $stmt->close();

        $actorEmail = 'e2e-session-admin-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $actorUsername = 'e2e_session_admin_' . $label . '_' . strtolower($suffix);
        $actorPassword = password_hash('E2E_TEST_session_actor', PASSWORD_BCRYPT);
        $actorStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, blocked) VALUES (?, 'E2E Session Admin', ?, ?, ?, 'admin', 1, 0)");
        $actorStmt->bind_param('isss', $institutionId, $actorEmail, $actorUsername, $actorPassword);
        session_assert($actorStmt->execute(), 'Could not create tenant-owned session actor.');
        $actorStmt->close();
        $actorEmails[$institutionId] = $actorEmail;
    }

    foreach ($institutionIds as $index => $institutionId) {
        $name = 'E2E Session ' . $index . ' ' . $suffix;
        $created = SessionService::createSession($conn, $institutionId, $name, $actorEmails[$institutionId], 'admin');
        session_assert(($created['success'] ?? false) === true, 'Could not create a local test session.');
        $stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?');
        $stmt->bind_param('is', $institutionId, $name);
        $stmt->execute();
        $sessionIds[] = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
        $stmt->close();
    }

    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;
    [$firstSessionId, $secondSessionId] = $sessionIds;
    session_assert($firstSessionId > 0 && $secondSessionId > 0, 'Test sessions could not be loaded.');

    $foreignSwitch = SessionService::switchSession($conn, $firstInstitutionId, $secondSessionId);
    session_assert(($foreignSwitch['success'] ?? true) === false, 'Foreign session was accepted as a browser override.');

    $foreignActivate = SessionService::activateSession($conn, $firstInstitutionId, $secondSessionId, $actorEmails[$firstInstitutionId], 'admin');
    session_assert(($foreignActivate['success'] ?? true) === false, 'Foreign session was activated.');

    $localActivate = SessionService::activateSession($conn, $firstInstitutionId, $firstSessionId, $actorEmails[$firstInstitutionId], 'admin');
    session_assert(($localActivate['success'] ?? false) === true, 'Local session activation failed.');
    $stmt = $conn->prepare('SELECT active_session_id FROM institutions WHERE id = ?');
    $stmt->bind_param('i', $firstInstitutionId);
    $stmt->execute();
    $activeSessionId = (int)($stmt->get_result()->fetch_assoc()['active_session_id'] ?? 0);
    $stmt->close();
    session_assert($activeSessionId === $firstSessionId, 'Institution active session was not updated.');

    $duplicate = SessionService::createSession($conn, $firstInstitutionId, 'E2E Session 0 ' . $suffix, $actorEmails[$firstInstitutionId], 'admin');
    session_assert(($duplicate['success'] ?? true) === false, 'Duplicate session name was accepted.');

    $_SESSION['delete_session_otp'] = [
        'code' => 654321,
        'target_session_id' => $firstSessionId,
        'expires' => time() + 300,
        'attempts' => 0,
    ];
    putenv('SMTP_ENABLED=false');
    $_ENV['SMTP_ENABLED'] = 'false';
    putenv('ALLOW_DEBUG_OTP=false');
    $_ENV['ALLOW_DEBUG_OTP'] = 'false';
    $conn->query("INSERT INTO app_settings (setting_key, setting_value) VALUES ('SMTP_ENABLED', 'false') ON DUPLICATE KEY UPDATE setting_value = 'false'");
    MailConfig::bootstrap($conn);
    $failedResend = SessionService::sendDeleteOtp(
        $conn,
        $firstInstitutionId,
        $firstSessionId,
        'e2e-session-admin-' . strtolower($suffix) . '@example.invalid',
        'admin'
    );
    session_assert(empty($failedResend['success']), 'Disabled SMTP must not report session-delete OTP delivery.');
    session_assert(
        (int)($_SESSION['delete_session_otp']['code'] ?? 0) === 654321,
        'Failed session-delete OTP resend invalidated the last usable code.'
    );

    echo "Session ownership checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($originalSmtpEnabled === false) {
        putenv('SMTP_ENABLED');
        unset($_ENV['SMTP_ENABLED']);
    } else {
        putenv('SMTP_ENABLED=' . $originalSmtpEnabled);
        $_ENV['SMTP_ENABLED'] = $originalSmtpEnabled;
    }
    if ($originalDebugOtp === false) {
        putenv('ALLOW_DEBUG_OTP');
        unset($_ENV['ALLOW_DEBUG_OTP']);
    } else {
        putenv('ALLOW_DEBUG_OTP=' . $originalDebugOtp);
        $_ENV['ALLOW_DEBUG_OTP'] = $originalDebugOtp;
    }
    if ($hadSmtpSetting) {
        $restoreSmtp = $conn->prepare("UPDATE app_settings SET setting_value = ? WHERE setting_key = 'SMTP_ENABLED'");
        $restoreSmtp->bind_param('s', $originalDatabaseSmtp);
        $restoreSmtp->execute();
        $restoreSmtp->close();
    } else {
        $conn->query("DELETE FROM app_settings WHERE setting_key = 'SMTP_ENABLED'");
    }
    MailConfig::bootstrap($conn);
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('UPDATE institutions SET active_session_id = NULL WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($sessionIds as $sessionId) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
