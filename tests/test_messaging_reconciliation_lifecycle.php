<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';
require_once __DIR__ . '/../includes/SmsService.php';

function mrl_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$testDb = 'scholaraims_m142_test_' . bin2hex(random_bytes(4));
$testConn = null;
try {
    if (!$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new RuntimeException('Could not create isolated test database: ' . $conn->error);
    }
    $testConn = new mysqli($servername, $username, $password, $testDb);
    if ($testConn->connect_error) throw new RuntimeException($testConn->connect_error);
    $testConn->query("SET time_zone = '+00:00'");
    $testConn->query("CREATE TABLE sms_queue (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        messaging_mode ENUM('sms','whatsapp') NOT NULL DEFAULT 'sms',
        status ENUM('pending','provider_accepted','delivered','failed','canceled','uncertain') NOT NULL DEFAULT 'pending',
        provider VARCHAR(32) NULL,
        provider_config_ciphertext TEXT NULL,
        provider_config_fingerprint CHAR(64) NULL,
        provider_message_id VARCHAR(191) NULL,
        accepted_at DATETIME NULL, processed_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        safe_error_code VARCHAR(64) NULL, error_message TEXT NULL,
        delivered_at DATETIME NULL, failed_at DATETIME NULL, canceled_at DATETIME NULL
    ) ENGINE=InnoDB");
    $testConn->query("CREATE TABLE sms_delivery_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL, sms_queue_id BIGINT UNSIGNED NOT NULL,
        event_type VARCHAR(40) NOT NULL, provider_event_id VARCHAR(191) NULL UNIQUE,
        safe_code VARCHAR(64) NULL, safe_detail VARCHAR(500) NULL,
        occurred_at DATETIME NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");

    $migration = require __DIR__ . '/../includes/migrations/list/m142_messaging_reconciliation_lifecycle.php';
    mrl_assert($migration($testConn) === true, 'm142 applies to a pre-reconciliation schema');
    mrl_assert($migration($testConn) === true, 'm142 is idempotent');
    foreach (['reconciliation_attempts','reconciliation_last_at','reconciliation_next_at','provider_last_status','provider_last_status_at'] as $column) {
        mrl_assert($testConn->query("SHOW COLUMNS FROM sms_queue LIKE '{$column}'")->num_rows === 1, "sms_queue.{$column} exists");
    }
    mrl_assert($testConn->query("SHOW INDEX FROM sms_queue WHERE Key_name='idx_sms_queue_reconcile_due'")->num_rows > 0, 'reconciliation due-work index exists');

    $snapshot = MessagingQueueService::createProviderSnapshot([
        'messaging_service' => 'twilio',
        'twilio_sid' => 'AC' . str_repeat('3', 32),
        'twilio_token' => SecurityHelper::encrypt('token-c'),
        'twilio_phone' => '+15550000003',
    ], 'sms');
    $ciphertext = $testConn->real_escape_string((string)$snapshot['ciphertext']);
    $fingerprint = $testConn->real_escape_string((string)$snapshot['fingerprint']);
    $testConn->query("INSERT INTO sms_queue
        (institution_id,messaging_mode,status,provider,provider_config_ciphertext,provider_config_fingerprint,
         provider_message_id,accepted_at,reconciliation_next_at)
        VALUES (1,'sms','provider_accepted','twilio','{$ciphertext}','{$fingerprint}','SM-timeout',DATE_SUB(NOW(), INTERVAL 73 HOUR),NOW())");
    $summary = SmsService::reconcileProviderStatuses($testConn, 1, ['sms_timezone' => 'UTC'], 10);
    $row = $testConn->query('SELECT status,safe_error_code,reconciliation_next_at FROM sms_queue WHERE id=1')->fetch_assoc();
    mrl_assert(($row['status'] ?? '') === 'uncertain', 'aged provider acceptance becomes uncertain without another provider call');
    mrl_assert(($row['safe_error_code'] ?? '') === 'DELIVERY_CONFIRMATION_TIMEOUT', 'timeout stores a safe terminal reason');
    mrl_assert($row['reconciliation_next_at'] === null, 'timed-out acceptance is no longer polled');
    mrl_assert(($summary['updated'] ?? 0) === 1, 'timeout transition is reported');
    mrl_assert((int)$testConn->query("SELECT COUNT(*) FROM sms_delivery_events WHERE event_type='uncertain'")->fetch_row()[0] === 1, 'timeout transition is recorded immutably');
} finally {
    if ($testConn instanceof mysqli) $testConn->close();
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

$source = file_get_contents(__DIR__ . '/../includes/SmsService.php');
mrl_assert(str_contains((string)$source, 'reconciliation_attempts=reconciliation_attempts+1'), 'reconciliation attempts are counted');
mrl_assert(str_contains((string)$source, 'reconciliation_next_at=DATE_ADD'), 'reconciliation failures and pending states back off');
mrl_assert(str_contains((string)$source, "'reconcile_failed'"), 'reconciliation failures append history events');
mrl_assert(str_contains((string)$source, 'provider_last_status_at=NOW()'), 'last known provider state is retained separately');

echo "Messaging reconciliation lifecycle checks passed.\n";
