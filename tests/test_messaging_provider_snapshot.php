<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';

function mps_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$tokenA = SecurityHelper::encrypt('token-a');
$tokenB = SecurityHelper::encrypt('token-b');
$settingsA = [
    'messaging_service' => 'twilio',
    'twilio_sid' => 'AC' . str_repeat('1', 32),
    'twilio_token' => $tokenA,
    'twilio_phone' => '+15550000001',
];
$settingsB = [
    'messaging_service' => 'twilio',
    'twilio_sid' => 'AC' . str_repeat('2', 32),
    'twilio_token' => $tokenB,
    'twilio_phone' => '+15550000002',
];
$snapshotA = MessagingQueueService::createProviderSnapshot($settingsA, 'sms');
$snapshotB = MessagingQueueService::createProviderSnapshot($settingsB, 'sms');
mps_assert(!empty($snapshotA['success']), 'provider snapshot is created');
mps_assert($snapshotA['fingerprint'] !== $snapshotB['fingerprint'], 'credential rotation creates a new immutable fingerprint');
$decodedA = MessagingQueueService::decodeProviderSnapshot($snapshotA['ciphertext'], $snapshotA['fingerprint']);
mps_assert(($decodedA['account_sid'] ?? '') === $settingsA['twilio_sid'], 'snapshot retains the original provider account');
mps_assert(SecurityHelper::decrypt((string)($decodedA['token_ciphertext'] ?? '')) === 'token-a', 'snapshot retains the original encrypted credential');
mps_assert(MessagingQueueService::decodeProviderSnapshot($snapshotA['ciphertext'], str_repeat('0', 64)) === null, 'fingerprint tampering fails closed');

$testDb = 'scholaraims_m141_test_' . bin2hex(random_bytes(4));
$testConn = null;
try {
    if (!$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new RuntimeException('Could not create isolated test database: ' . $conn->error);
    }
    $testConn = new mysqli($servername, $username, $password, $testDb);
    if ($testConn->connect_error) throw new RuntimeException($testConn->connect_error);
    $testConn->query("CREATE TABLE global_attendance_settings (
        institution_id INT NOT NULL PRIMARY KEY,
        messaging_service VARCHAR(32) NOT NULL,
        smsgate_cloud_url VARCHAR(255) NULL, smsgate_local_ip VARCHAR(255) NULL,
        smsgate_local_port VARCHAR(10) NULL, smsgate_username VARCHAR(255) NULL,
        smsgate_password TEXT NULL, smsgate_device_id VARCHAR(255) NULL,
        smsgate_allow_insecure_lan TINYINT(1) NOT NULL DEFAULT 0,
        twilio_sid VARCHAR(255) NULL, twilio_token TEXT NULL, twilio_phone VARCHAR(50) NULL,
        twilio_whatsapp_sid VARCHAR(255) NULL, twilio_whatsapp_token TEXT NULL,
        twilio_whatsapp_phone VARCHAR(50) NULL, twilio_whatsapp_content_sid VARCHAR(100) NULL
    ) ENGINE=InnoDB");
    $testConn->query("CREATE TABLE sms_queue (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        messaging_mode ENUM('sms','whatsapp') NOT NULL DEFAULT 'sms',
        status ENUM('pending','retry','processing','provider_accepted','uncertain','delivered') NOT NULL DEFAULT 'pending',
        provider VARCHAR(32) NULL
    ) ENGINE=InnoDB");
    $safeToken = $testConn->real_escape_string($tokenA);
    $testConn->query("INSERT INTO global_attendance_settings
        (institution_id,messaging_service,twilio_sid,twilio_token,twilio_phone)
        VALUES (1,'twilio','{$settingsA['twilio_sid']}','{$safeToken}','+15550000001')");
    $testConn->query("INSERT INTO sms_queue (institution_id,messaging_mode,status) VALUES (1,'sms','pending')");

    $migration = require __DIR__ . '/../includes/migrations/list/m141_messaging_provider_snapshots.php';
    mps_assert($migration($testConn) === true, 'm141 applies to an active legacy queue');
    mps_assert($migration($testConn) === true, 'm141 is idempotent');
    $row = $testConn->query('SELECT provider,provider_config_ciphertext,provider_config_fingerprint FROM sms_queue WHERE id=1')->fetch_assoc();
    mps_assert(($row['provider'] ?? '') === 'twilio', 'migration freezes the active provider');
    $backfilled = MessagingQueueService::decodeProviderSnapshot($row['provider_config_ciphertext'] ?? null, $row['provider_config_fingerprint'] ?? null);
    mps_assert(($backfilled['account_sid'] ?? '') === $settingsA['twilio_sid'], 'migration freezes active-row account identity');
} finally {
    if ($testConn instanceof mysqli) $testConn->close();
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

$schema = file_get_contents(__DIR__ . '/../install/schema.sql');
mps_assert(str_contains((string)$schema, '`provider_config_ciphertext` text'), 'fresh installs include encrypted provider snapshots');
mps_assert(str_contains((string)$schema, '`provider_config_fingerprint` char(64)'), 'fresh installs include provider snapshot fingerprints');

echo "Messaging provider snapshot checks passed.\n";
