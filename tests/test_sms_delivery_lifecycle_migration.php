<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$testDb = 'scholaraims_m136_test_' . bin2hex(random_bytes(4));
$testConn = null;

function m136_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

try {
    if (!$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new RuntimeException('Could not create isolated test database: ' . $conn->error);
    }
    $testConn = new mysqli($servername, $username, $password, $testDb);
    if ($testConn->connect_error) throw new RuntimeException($testConn->connect_error);

    $testConn->query('CREATE TABLE institutions (id INT PRIMARY KEY) ENGINE=InnoDB');
    $testConn->query("CREATE TABLE sms_queue (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        student_id INT NULL,
        source VARCHAR(50) DEFAULT 'general',
        phone_number VARCHAR(25) NOT NULL,
        message TEXT NOT NULL,
        messaging_mode ENUM('sms','whatsapp','email') DEFAULT 'sms',
        email_to VARCHAR(255) NULL,
        email_subject VARCHAR(500) NULL,
        status ENUM('pending','sent','failed') DEFAULT 'pending',
        attempts TINYINT DEFAULT 0,
        error_message TEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        processed_at TIMESTAMP NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $testConn->query('INSERT INTO institutions (id) VALUES (1)');
    $testConn->query("INSERT INTO sms_queue (institution_id, phone_number, message, status) VALUES (1, '+923001234567', 'Legacy record', 'sent')");

    $migration = require __DIR__ . '/../includes/migrations/list/m136_sms_delivery_lifecycle.php';
    m136_assert(is_callable($migration), 'm136 is callable');
    m136_assert($migration($testConn) === true, 'm136 applies to the legacy SMS queue');
    m136_assert($migration($testConn) === true, 'm136 is idempotent');

    foreach (['message_uuid', 'idempotency_key', 'claim_token', 'lease_expires_at', 'provider_message_id', 'scheduled_at', 'delivered_at'] as $column) {
        $result = $testConn->query("SHOW COLUMNS FROM sms_queue LIKE '{$column}'");
        m136_assert($result && $result->num_rows === 1, "sms_queue.{$column} exists");
    }
    foreach (['uq_sms_queue_message_uuid', 'uq_sms_queue_idempotency', 'idx_sms_queue_claim_due', 'idx_sms_queue_lease'] as $index) {
        $result = $testConn->query("SHOW INDEX FROM sms_queue WHERE Key_name = '{$index}'");
        m136_assert($result && $result->num_rows > 0, "{$index} exists");
    }

    $legacy = $testConn->query('SELECT message_uuid, scheduled_at, safe_error_code, status FROM sms_queue WHERE id = 1')->fetch_assoc();
    m136_assert(strlen((string)$legacy['message_uuid']) === 36, 'legacy row receives a message UUID');
    m136_assert(!empty($legacy['scheduled_at']), 'legacy row receives a schedule time');
    m136_assert($legacy['safe_error_code'] === 'LEGACY_DELIVERY_UNVERIFIED', 'legacy sent state is labeled unverified');
    m136_assert($legacy['status'] === 'sent', 'legacy status remains compatible');

    m136_assert((bool)$testConn->query("SHOW TABLES LIKE 'sms_delivery_events'")->fetch_row(), 'delivery event table exists');
    m136_assert((bool)$testConn->query("SHOW TABLES LIKE 'sms_worker_heartbeats'")->fetch_row(), 'worker heartbeat table exists');
} finally {
    if ($testConn instanceof mysqli) $testConn->close();
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

echo "SMS delivery lifecycle migration checks passed.\n";
