<?php
require_once __DIR__ . '/../license_server/config.php';

function twoFactorAssert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$email = 'DEV_TEST_2FA_' . bin2hex(random_bytes(6)) . '@example.com';
$adminId = 0;

try {
    $secret = license_server_generate_totp_secret();
    twoFactorAssert((bool)preg_match('/^[A-Z2-7]{32}$/', $secret), 'TOTP secret format is invalid.');

    $timestamp = 1700000000;
    $code = license_server_totp_code($secret, intdiv($timestamp, 30));
    twoFactorAssert(license_server_verify_totp($secret, $code, $timestamp), 'Current TOTP code was rejected.');
    twoFactorAssert(!license_server_verify_totp($secret, '000000', $timestamp), 'Invalid TOTP code was accepted.');
    twoFactorAssert(license_server_verify_totp($secret, $code, $timestamp + 30), 'One-step TOTP clock drift was rejected.');

    $encrypted = license_server_encrypt_totp_secret($secret);
    twoFactorAssert(license_server_decrypt_totp_secret($encrypted) === $secret, 'Encrypted TOTP secret did not round-trip.');
    twoFactorAssert(license_server_decrypt_totp_secret($encrypted . 'x') === '', 'Tampered encrypted secret was accepted.');

    $codes = license_server_generate_recovery_codes();
    $hashes = license_server_decode_recovery_codes(license_server_hash_recovery_codes($codes));
    twoFactorAssert(count($codes) === 10 && count($hashes) === 10, 'Recovery-code generation failed.');
    $index = license_server_find_recovery_code($hashes, $codes[0]);
    twoFactorAssert($index === 0, 'Valid recovery code was rejected.');
    twoFactorAssert(license_server_find_recovery_code($hashes, 'ABCDE-12345') === null, 'Invalid recovery code was accepted.');

    $passwordHash = password_hash('DEV_TEST_password_2FA', PASSWORD_BCRYPT);
    $recoveryJson = json_encode($hashes, JSON_THROW_ON_ERROR);
    $stmt = $l_conn->prepare('INSERT INTO admins (email, password_hash, role, two_factor_secret, two_factor_recovery_codes, two_factor_enabled, two_factor_confirmed_at, is_active) VALUES (?, ?, \'support\', ?, ?, 1, NOW(), 1)');
    $stmt->bind_param('ssss', $email, $passwordHash, $encrypted, $recoveryJson);
    $stmt->execute();
    $adminId = (int)$l_conn->insert_id;
    $stmt->close();

    license_server_consume_recovery_code($l_conn, $adminId, $hashes, $index);
    $stmt = $l_conn->prepare('SELECT two_factor_recovery_codes FROM admins WHERE id = ?');
    $stmt->bind_param('i', $adminId);
    $stmt->execute();
    $remaining = license_server_decode_recovery_codes($stmt->get_result()->fetch_assoc()['two_factor_recovery_codes'] ?? null);
    $stmt->close();
    twoFactorAssert(count($remaining) === 9, 'Recovery code was not consumed exactly once.');
    twoFactorAssert(license_server_find_recovery_code($remaining, $codes[0]) === null, 'Consumed recovery code still works.');

    $policyRow = $l_conn->query("SELECT setting_value FROM license_server_settings WHERE setting_key = 'require_two_factor'")->fetch_assoc();
    $previousPolicy = $policyRow['setting_value'] ?? null;
    license_server_set_two_factor_required($l_conn, true);
    $enabledPolicy = $l_conn->query("SELECT setting_value FROM license_server_settings WHERE setting_key = 'require_two_factor'")->fetch_assoc()['setting_value'] ?? '';
    twoFactorAssert($enabledPolicy === '1', 'Mandatory two-factor policy was not saved.');
    if ($previousPolicy === null) {
        $l_conn->query("DELETE FROM license_server_settings WHERE setting_key = 'require_two_factor'");
    } else {
        license_server_set_two_factor_required($l_conn, $previousPolicy === '1');
    }

    echo "PASS: License-server two-factor helpers, recovery codes, and policy persistence are verified.\n";
} finally {
    if ($adminId > 0) {
        $stmt = $l_conn->prepare('DELETE FROM admins WHERE id = ?');
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $stmt->close();
    }
}
