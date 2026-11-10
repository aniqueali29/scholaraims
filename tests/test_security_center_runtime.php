<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';
require_once __DIR__ . '/../includes/AuthSessionService.php';
require_once __DIR__ . '/../includes/SecurityAlertService.php';

function security_runtime_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$suffix = strtolower(bin2hex(random_bytes(5)));
$institutionId = 0;
$otherInstitutionId = 0;
$userId = 0;
$superAdminIds = [];
$superAdminEmails = [];
$sessionIds = [];
$testIp = '198.51.100.77';
$email = "dev_test_security_{$suffix}@example.invalid";
$securitySettingKeys = [
    'SECURITY_ALERT_EMAILS_ENABLED',
    'SECURITY_ALERT_NEW_DEVICE',
    'SECURITY_ALERT_NEW_NETWORK',
    'SECURITY_ALERT_REPEATED_LOGIN_FAILURE',
    'SECURITY_ALERT_MASS_EXPORT',
    'SECURITY_ALERT_PERMISSION_CHANGE',
];
$securitySettingSnapshot = [];
$settingPlaceholders = implode(',', array_fill(0, count($securitySettingKeys), '?'));
$settingTypes = str_repeat('s', count($securitySettingKeys));
$settingsQuery = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ({$settingPlaceholders})");
$settingsQuery->bind_param($settingTypes, ...$securitySettingKeys);
$settingsQuery->execute();
foreach ($settingsQuery->get_result()->fetch_all(MYSQLI_ASSOC) as $settingRow) {
    $securitySettingSnapshot[(string)$settingRow['setting_key']] = (string)$settingRow['setting_value'];
}
$settingsQuery->close();
$enableSetting = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, 'true') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
foreach ($securitySettingKeys as $settingKey) {
    $enableSetting->bind_param('s', $settingKey);
    $enableSetting->execute();
}
$enableSetting->close();
MailConfig::bootstrap($conn);

try {
    $primaryCode = strtoupper('PS' . substr($suffix, 0, 8));
    $primaryEmail = "dev_test_security_primary_{$suffix}@example.invalid";
    $primary = $conn->prepare("INSERT INTO institutions (institution_name, institution_code, email, approval_status)
        VALUES ('DEV_TEST Security Primary', ?, ?, 'approved')");
    $primary->bind_param('ss', $primaryCode, $primaryEmail);
    security_runtime_assert($primary->execute(), 'A dedicated tenant was created for Security Center runtime checks.');
    $institutionId = (int)$primary->insert_id;
    $primary->close();

    $alertsBeforeUnknown = (int)($conn->query('SELECT COUNT(*) AS total FROM security_alerts')->fetch_assoc()['total'] ?? 0);
    (new SecurityAlertService($conn))->observeAuthenticationEvent([
        'institution_id' => 0,
        'identifier' => 'dev_test_unknown@example.invalid',
        'event_type' => 'login_attempt',
        'outcome' => 'failure',
        'ip_address' => $testIp,
    ]);
    $alertsAfterUnknown = (int)($conn->query('SELECT COUNT(*) AS total FROM security_alerts')->fetch_assoc()['total'] ?? 0);
    security_runtime_assert($alertsAfterUnknown === $alertsBeforeUnknown, 'An unknown identifier cannot create an alert in an arbitrary tenant.');

    $otherCode = strtoupper('DS' . substr($suffix, 0, 8));
    $otherEmail = "dev_test_security_tenant_{$suffix}@example.invalid";
    $other = $conn->prepare("INSERT INTO institutions (institution_name, institution_code, email, approval_status)
        VALUES ('DEV_TEST Security Isolation', ?, ?, 'approved')");
    $other->bind_param('ss', $otherCode, $otherEmail);
    security_runtime_assert($other->execute(), 'Isolation tenant fixture was created.');
    $otherInstitutionId = (int)$other->insert_id;
    $other->close();

    $username = "dev_test_security_{$suffix}";
    $password = password_hash('DEV_TEST_Security_42!', PASSWORD_DEFAULT);
    $insert = $conn->prepare("INSERT INTO users
        (institution_id, name, email, username, password, role, is_verified, blocked, staff_status)
        VALUES (?, 'DEV_TEST Security User', ?, ?, ?, 'staff', 1, 0, 'active')");
    $insert->bind_param('isss', $institutionId, $email, $username, $password);
    security_runtime_assert($insert->execute(), 'Security session account fixture was created.');
    $userId = (int)$insert->insert_id;
    $insert->close();

    $_SERVER['REMOTE_ADDR'] = $testIp;
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 DEV_TEST Chrome/120 Windows';
    $_COOKIE['scholaraims_device'] = str_repeat('a', 64);
    $payload = [
        'user_id' => $userId,
        'institution_id' => $institutionId,
        'name' => 'DEV_TEST Security User',
        'email' => $email,
        'username' => $username,
        'role' => 'staff',
        'permissions' => [],
        'is_student' => false,
    ];
    $security = new SecurityHelper($conn);
    $sessions = new AuthSessionService($conn);
    $activeSessionsBefore = $sessions->countActiveSessions($institutionId);
    $first = $sessions->establish($payload, $security);
    security_runtime_assert(!empty($first['success']), 'First active login session was established.');
    $sessionIds[] = (int)$first['session_id'];

    $_SERVER['REMOTE_ADDR'] = '198.51.100.78';
    $_COOKIE['scholaraims_device'] = str_repeat('b', 64);
    $second = $sessions->establish($payload, $security);
    security_runtime_assert(!empty($second['success']) && !empty($second['new_device']), 'A second device is recognized without exposing its token.');
    $sessionIds[] = (int)$second['session_id'];

    $tenantRows = $sessions->listSessions($institutionId);
    $otherRows = $sessions->listSessions($otherInstitutionId);
    $fixtureRows = array_values(array_filter(
        $tenantRows,
        static fn(array $row): bool => (int)($row['owner_user_id'] ?? 0) === $userId
    ));
    security_runtime_assert(
        count($fixtureRows) === 2
            && $sessions->countActiveSessions($institutionId) === $activeSessionsBefore + 2
            && $otherRows === [],
        'Session listing and totals are strictly tenant scoped.'
    );
    security_runtime_assert(($sessions->revokeSession($otherInstitutionId, $sessionIds[0], $userId)['success'] ?? true) === false, 'Cross-tenant revocation fails closed.');
    security_runtime_assert(($sessions->revokeSession($institutionId, $sessionIds[1], $userId)['success'] ?? true) === false, 'The current session cannot be remotely revoked by itself.');
    security_runtime_assert(!empty($sessions->revokeSession($institutionId, $sessionIds[0], $userId)['success']), 'A non-current session is revoked.');
    security_runtime_assert($sessions->countActiveSessions($institutionId) === 1, 'Revocation immediately updates the active-session total.');

    $twoFactorPayload = $payload + [
        'require_2fa' => true,
        '_auth_event_type' => 'login_success',
        '_auth_stage' => 'two_factor',
        '_auth_reason' => 'two_factor_verified',
    ];
    $_COOKIE['scholaraims_device'] = str_repeat('c', 64);
    $third = $sessions->establish($twoFactorPayload, $security);
    security_runtime_assert(!empty($third['success']), 'A 2FA-finalized login establishes one active session.');
    $sessionIds[] = (int)$third['session_id'];
    $twoFactorEvidence = $conn->prepare("SELECT COUNT(*) AS total FROM authentication_events
        WHERE institution_id = ? AND user_id = ? AND authentication_stage = 'two_factor'
          AND outcome = 'success' AND reason_code = 'two_factor_verified'");
    $twoFactorEvidence->bind_param('ii', $institutionId, $userId);
    $twoFactorEvidence->execute();
    security_runtime_assert((int)($twoFactorEvidence->get_result()->fetch_assoc()['total'] ?? 0) === 1, 'The 2FA login records one truthful success event.');
    $twoFactorEvidence->close();
    security_runtime_assert($sessions->hasRecentTwoFactorTrust($institutionId, $userId), 'A verified browser and network are trusted for later logins.');
    $_SERVER['REMOTE_ADDR'] = '198.51.100.79';
    security_runtime_assert(!$sessions->hasRecentTwoFactorTrust($institutionId, $userId), 'A changed network requires 2FA again.');
    $_SERVER['REMOTE_ADDR'] = '198.51.100.78';
    $_COOKIE['scholaraims_device'] = str_repeat('d', 64);
    security_runtime_assert(!$sessions->hasRecentTwoFactorTrust($institutionId, $userId), 'A changed browser device requires 2FA again.');

    $fourth = $sessions->establish($payload, $security);
    security_runtime_assert(!empty($fourth['success']), 'Another independent account session was established.');
    $sessionIds[] = (int)$fourth['session_id'];
    $revokeAll = $sessions->revokeAccountSessions($institutionId, $userId, $userId);
    security_runtime_assert(!empty($revokeAll['success']) && (int)($revokeAll['count'] ?? 0) === 2, 'Log out all devices revokes every other active session but preserves the current one.');
    security_runtime_assert($sessions->countActiveSessions($institutionId) === 1 && $sessions->enforceCurrent(), 'The current session remains valid after all-device revocation.');

    $sessions->endCurrent('logout');
    security_runtime_assert($sessions->countActiveSessions($institutionId) === 0 && !$sessions->enforceCurrent(), 'Normal logout closes the current session and enforcement denies reuse.');

    unset($_SESSION['auth_session_key'], $_SESSION['auth_session_id'], $_SESSION['auth_session_owner_id']);
    $_SESSION['user_id'] = $userId;
    $_SESSION['institution_id'] = $institutionId;
    $_SESSION['permissions'] = [];
    $_COOKIE['scholaraims_device'] = str_repeat('e', 64);
    security_runtime_assert($sessions->enforceCurrent(), 'A pre-deployment authenticated session is lazily registered once.');
    security_runtime_assert($sessions->countActiveSessions($institutionId) === 1, 'Lazy registration creates one canonical active record.');
    $conn->query("UPDATE users SET blocked = 1 WHERE id = {$userId}");
    security_runtime_assert(!$sessions->enforceCurrent(), 'A blocked account is denied even when its login session record is active.');
    $conn->query("UPDATE users SET blocked = 0 WHERE id = {$userId}");
    $conn->query("UPDATE users SET staff_status = 'inactive' WHERE id = {$userId}");
    security_runtime_assert(!$sessions->enforceCurrent(), 'An inactive staff account is denied during live-session enforcement.');
    $conn->query("UPDATE users SET staff_status = 'active' WHERE id = {$userId}");
    $sessions->endCurrent('test_cleanup');

    $_COOKIE['scholaraims_device'] = str_repeat('f', 64);
    $stale = $sessions->establish($payload, $security);
    security_runtime_assert(!empty($stale['success']), 'A session was established for inactivity-expiry verification.');
    $staleId = (int)$stale['session_id'];
    $sessionIds[] = $staleId;
    $conn->query("UPDATE active_login_sessions SET last_seen_at = UTC_TIMESTAMP() - INTERVAL 5 HOUR WHERE id = {$staleId}");
    $sessions->listSessions($institutionId);
    $staleRow = $conn->query("SELECT end_reason FROM active_login_sessions WHERE id = {$staleId}")->fetch_assoc();
    security_runtime_assert(($staleRow['end_reason'] ?? '') === 'inactivity_timeout', 'Stale sessions expire and retain an explicit reason.');

    $sessionAlertTypes = $conn->prepare("SELECT COUNT(DISTINCT alert_type) AS total FROM security_alerts
        WHERE institution_id = ? AND subject_user_id = ? AND alert_type IN ('new_device','new_network')");
    $sessionAlertTypes->bind_param('ii', $institutionId, $userId);
    $sessionAlertTypes->execute();
    security_runtime_assert((int)($sessionAlertTypes->get_result()->fetch_assoc()['total'] ?? 0) === 2, 'Successful unfamiliar sessions create both new-device and new-network alerts.');
    $sessionAlertTypes->close();

    $_SERVER['REMOTE_ADDR'] = $testIp;
    $events = new AuthenticationEventService($conn);
    for ($i = 0; $i < 6; $i++) {
        security_runtime_assert($events->record([
            'institution_id' => $institutionId,
            'actor_category' => 'user_admin',
            'user_id' => $userId,
            'identifier' => $email,
            'ip_address' => $testIp,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'],
            'event_type' => 'login_attempt',
            'authentication_stage' => 'password',
            'outcome' => 'failure',
            'reason_code' => 'invalid_credentials',
        ]), 'Failed-login evidence was recorded.');
    }
    $alertStmt = $conn->prepare("SELECT id, identifier_masked, occurrence_count FROM security_alerts
        WHERE institution_id = ? AND subject_user_id = ? AND alert_type = 'repeated_login_failure'");
    $alertStmt->bind_param('ii', $institutionId, $userId);
    $alertStmt->execute();
    $alerts = $alertStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $alertStmt->close();
    security_runtime_assert(count($alerts) === 1 && (int)$alerts[0]['occurrence_count'] === 6, 'Repeated failures create one deduplicated alert with a truthful count.');
    security_runtime_assert($alerts[0]['identifier_masked'] !== $email, 'The alert stores a masked account identifier.');

    $auditService = new AuditEventService($conn);
    for ($i = 1; $i <= 3; $i++) {
        security_runtime_assert($auditService->record([
            'institution_id' => $institutionId,
            'actor_user_id' => $userId,
            'actor_category' => 'staff',
            'action_code' => 'AUDIT_LOGS_EXPORTED',
            'module' => 'security',
            'target_type' => 'export',
            'target_id' => 'DEV_TEST_EXPORT_' . $i,
            'summary' => 'DEV_TEST audit export',
            'metadata' => ['row_count' => 10],
        ]), 'Canonical export evidence was recorded.');
    }
    security_runtime_assert($auditService->record([
        'institution_id' => $institutionId,
        'actor_user_id' => $userId,
        'actor_category' => 'staff',
        'action_code' => 'ROLE_PERM_UPDATE',
        'module' => 'security',
        'target_type' => 'role',
        'target_id' => 'DEV_TEST_ROLE',
        'summary' => 'DEV_TEST role permissions updated',
    ]), 'Canonical permission-change evidence was recorded.');
    $ruleTypes = $conn->prepare("SELECT COUNT(DISTINCT alert_type) AS total FROM security_alerts
        WHERE institution_id = ? AND subject_user_id = ? AND alert_type IN ('mass_export','permission_change')");
    $ruleTypes->bind_param('ii', $institutionId, $userId);
    $ruleTypes->execute();
    security_runtime_assert((int)($ruleTypes->get_result()->fetch_assoc()['total'] ?? 0) === 2, 'Canonical audit events trigger mass-export and permission-change alerts.');
    $ruleTypes->close();

    $adminPassword = password_hash('DEV_TEST_Security_Admin_42!', PASSWORD_DEFAULT);
    for ($i = 1; $i <= 2; $i++) {
        $adminEmail = "dev_test_security_admin_{$i}_{$suffix}@example.invalid";
        $adminUsername = "dev_test_sec_admin_{$i}_{$suffix}";
        $insertAdmin = $conn->prepare("INSERT INTO users
            (institution_id, name, email, username, password, role, is_verified, blocked, staff_status)
            VALUES (?, 'DEV_TEST Security Admin', ?, ?, ?, 'super_admin', 1, 0, 'active')");
        $insertAdmin->bind_param('isss', $institutionId, $adminEmail, $adminUsername, $adminPassword);
        security_runtime_assert($insertAdmin->execute(), 'Verified Super Admin recipient fixture was created.');
        $superAdminIds[] = (int)$insertAdmin->insert_id;
        $superAdminEmails[] = $adminEmail;
        $insertAdmin->close();
    }

    $alertService = new SecurityAlertService($conn);
    $dispatch = $alertService->dispatchPending(20, $institutionId);
    security_runtime_assert((int)$dispatch['processed'] >= 1, 'Pending security alerts are handed to the centralized email policy.');
    $accountAlertStmt = $conn->prepare("SELECT id FROM security_alerts
        WHERE institution_id = ? AND subject_user_id = ? AND alert_type = 'new_device'
        ORDER BY id ASC LIMIT 1");
    $accountAlertStmt->bind_param('ii', $institutionId, $userId);
    $accountAlertStmt->execute();
    $accountAlertId = (int)($accountAlertStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $accountAlertStmt->close();
    security_runtime_assert($accountAlertId > 0, 'A new-device alert is available for recipient verification.');

    $deliveryStmt = $conn->prepare('SELECT recipient_hash, delivery_state FROM security_alert_deliveries WHERE institution_id = ? AND security_alert_id = ?');
    $deliveryStmt->bind_param('ii', $institutionId, $accountAlertId);
    $deliveryStmt->execute();
    $accountDeliveryRows = $deliveryStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $accountDeliveryHashes = array_column($accountDeliveryRows, 'recipient_hash');
    $expectedAccountHash = hash_hmac('sha256', strtolower($email), AuditEventService::getIntegrityKey());
    security_runtime_assert(
        $accountDeliveryHashes === [$expectedAccountHash],
        'A personal new-device alert is delivered only to the affected account owner.'
    );

    $repeatedAlertId = (int)$alerts[0]['id'];
    $deliveryStmt->bind_param('ii', $institutionId, $repeatedAlertId);
    $deliveryStmt->execute();
    $deliveryRows = $deliveryStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $deliveryStmt->close();
    $deliveryHashes = array_column($deliveryRows, 'recipient_hash');
    $expectedHashes = array_map(
        static fn(string $recipient): string => hash_hmac('sha256', strtolower($recipient), AuditEventService::getIntegrityKey()),
        $superAdminEmails
    );
    security_runtime_assert(
        count(array_intersect($expectedHashes, $deliveryHashes)) === count($expectedHashes),
        'Each verified tenant Super Admin receives an independent delivery lifecycle row.'
    );
    security_runtime_assert(
        count(array_filter($deliveryHashes, static fn(string $hash): bool => strlen($hash) === 64 && !str_contains($hash, '@'))) === count($deliveryRows),
        'Recipient identity is stored only as a non-reversible hash in security delivery state.'
    );

    $alertCounts = $alertService->countOpenAlerts($institutionId);
    security_runtime_assert($alertCounts['open'] >= 1, 'Alert totals are calculated independently of the paginated list.');
    security_runtime_assert($alertService->transition($institutionId, (int)$alerts[0]['id'], $userId, 'acknowledged'), 'Alert acknowledgement is tenant scoped and persisted.');
    security_runtime_assert(!$alertService->transition($otherInstitutionId, (int)$alerts[0]['id'], $userId, 'resolved'), 'Cross-tenant alert management fails closed.');
} finally {
    $restoreSetting = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $deleteSetting = $conn->prepare('DELETE FROM app_settings WHERE setting_key = ?');
    foreach ($securitySettingKeys as $settingKey) {
        if (array_key_exists($settingKey, $securitySettingSnapshot)) {
            $settingValue = $securitySettingSnapshot[$settingKey];
            $restoreSetting->bind_param('ss', $settingKey, $settingValue);
            $restoreSetting->execute();
        } else {
            $deleteSetting->bind_param('s', $settingKey);
            $deleteSetting->execute();
        }
    }
    $restoreSetting->close();
    $deleteSetting->close();
    MailConfig::bootstrap($conn);

    if ($userId > 0) {
        foreach (['security_alerts', 'authentication_events', 'audit_events', 'active_login_sessions'] as $table) {
            $column = $table === 'audit_events' ? 'actor_user_id' : ($table === 'active_login_sessions' ? 'owner_user_id' : 'subject_user_id');
            if ($table === 'authentication_events') $column = 'user_id';
            $delete = $conn->prepare("DELETE FROM {$table} WHERE {$column} = ?");
            $delete->bind_param('i', $userId);
            $delete->execute();
            $delete->close();
        }
        $deleteUser = $conn->prepare('DELETE FROM users WHERE id = ?');
        $deleteUser->bind_param('i', $userId);
        $deleteUser->execute();
        $deleteUser->close();
    }
    foreach ($superAdminIds as $superAdminId) {
        $deleteAdmin = $conn->prepare('DELETE FROM users WHERE id = ?');
        $deleteAdmin->bind_param('i', $superAdminId);
        $deleteAdmin->execute();
        $deleteAdmin->close();
    }
    $conn->query("DELETE FROM email_logs WHERE recipient LIKE 'dev_test_security_admin_%@example.invalid'");
    if ($otherInstitutionId > 0) {
        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $otherInstitutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
    if ($institutionId > 0) {
        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
}

echo "Security Center runtime checks passed.\n";
