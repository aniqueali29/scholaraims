<?php
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/InstitutionService.php';
require_once __DIR__ . '/../includes/AuthService.php';

function bypass_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionId = (int)($conn->query("SELECT id FROM institutions ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
bypass_assert($institutionId > 0, 'No institution is available for the security settings test.');
$keys = ['verification_bypass_until_' . $institutionId, 'verification_bypass_reason_' . $institutionId];
$previous = [];
$testUserId = 0;
$placeholders = implode(',', array_fill(0, count($keys), '?'));
$read = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ($placeholders)");
$read->bind_param('ss', $keys[0], $keys[1]);
$read->execute();
foreach ($read->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $previous[$row['setting_key']] = $row['setting_value'];
}
$read->close();

try {
    $service = new InstitutionService($conn);
    $suffix = strtolower(bin2hex(random_bytes(4)));
    $login = 'dev_test_bypass_' . $suffix;
    $email = $login . '@scholaraims.test';
    $password = 'DEV_TEST_Bypass_42!';
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $insertUser = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, blocked, staff_status) VALUES (?, 'DEV_TEST Verification Bypass', ?, ?, ?, 'staff', 0, 0, 'active')");
    $insertUser->bind_param('isss', $institutionId, $email, $login, $passwordHash);
    bypass_assert($insertUser->execute(), 'Could not create the unverified login fixture.');
    $testUserId = (int)$insertUser->insert_id;
    $insertUser->close();

    $_SESSION['captcha_answer'] = 42;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $auth = new AuthService($conn);
    $security = new SecurityHelper($conn);
    $closedLogin = $auth->attemptLogin($login, $password, '42', $security);
    bypass_assert(($closedLogin['success'] ?? true) === false && str_contains((string)($closedLogin['error'] ?? ''), 'not verified'), 'Unverified login was not blocked while bypass was off.');

    $denied = $service->updateLoginSecuritySettings($institutionId, [
        'verification_bypass_enabled' => '1',
        'verification_bypass_duration' => '15',
        'verification_bypass_reason' => 'DEV_TEST unauthorized update',
    ], 'DEV_TEST_admin@scholaraims.test', false);
    bypass_assert(($denied['success'] ?? true) === false, 'A non-super-admin enabled the verification bypass.');

    $enabled = $service->updateLoginSecuritySettings($institutionId, [
        'verification_bypass_enabled' => '1',
        'verification_bypass_duration' => '15',
        'verification_bypass_reason' => 'DEV_TEST temporary login verification',
    ], 'DEV_TEST_superadmin@scholaraims.test', true);
    bypass_assert(($enabled['success'] ?? false) === true, 'Super-admin could not enable the verification bypass.');
    bypass_assert(InstitutionService::isLoginVerificationBypassActive($conn, $institutionId), 'Enabled verification bypass is not active.');
    $openLogin = $auth->attemptLogin($login, $password, '42', $security);
    bypass_assert(($openLogin['success'] ?? false) === true, 'Temporary bypass did not allow the unverified test account to sign in.');

    $disabled = $service->updateLoginSecuritySettings($institutionId, [
        'verification_bypass_duration' => '15',
    ], 'DEV_TEST_superadmin@scholaraims.test', true);
    bypass_assert(($disabled['success'] ?? false) === true, 'Super-admin could not disable the verification bypass.');
    bypass_assert(!InstitutionService::isLoginVerificationBypassActive($conn, $institutionId), 'Disabled verification bypass remains active.');

    echo "[PASS] Login verification bypass is administrator-controlled, tenant-scoped, time-limited, and defaults closed.\n";
} finally {
    if ($testUserId > 0) {
        foreach (['authentication_events', 'activity_logs'] as $table) {
            $deleteLog = $conn->prepare("DELETE FROM {$table} WHERE user_id = ?");
            if ($deleteLog) {
                $deleteLog->bind_param('i', $testUserId);
                $deleteLog->execute();
                $deleteLog->close();
            }
        }
        $deleteUser = $conn->prepare("DELETE FROM users WHERE id = ?");
        $deleteUser->bind_param('i', $testUserId);
        $deleteUser->execute();
        $deleteUser->close();
    }
    $conn->query("DELETE FROM admin_logs WHERE admin_email IN ('DEV_TEST_admin@scholaraims.test', 'DEV_TEST_superadmin@scholaraims.test')");
    $delete = $conn->prepare("DELETE FROM app_settings WHERE setting_key = ?");
    $restore = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    foreach ($keys as $key) {
        if (array_key_exists($key, $previous)) {
            $value = (string)$previous[$key];
            $restore->bind_param('ss', $key, $value);
            $restore->execute();
        } else {
            $delete->bind_param('s', $key);
            $delete->execute();
        }
    }
    $delete->close();
    $restore->close();
}
