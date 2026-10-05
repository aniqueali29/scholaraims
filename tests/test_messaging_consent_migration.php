<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$testDb = 'scholaraims_m137_test_' . bin2hex(random_bytes(4));
$testConn = null;

function m137_assert(bool $condition, string $message): void {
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
    $testConn->query('CREATE TABLE global_attendance_settings (id INT AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, sms_batch_delay INT NOT NULL DEFAULT 1500) ENGINE=InnoDB');
    $testConn->query("CREATE TABLE sms_queue (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, message TEXT NOT NULL, canceled_at DATETIME NULL) ENGINE=InnoDB");
    $testConn->query('INSERT INTO institutions (id) VALUES (1)');

    $migration = require __DIR__ . '/../includes/migrations/list/m137_messaging_consent_and_cost_controls.php';
    m137_assert(is_callable($migration), 'm137 is callable');
    m137_assert($migration($testConn) === true, 'm137 applies to a pre-policy schema');
    m137_assert($migration($testConn) === true, 'm137 is idempotent');

    foreach (['sms_require_consent', 'sms_daily_segment_limit', 'sms_max_segments_per_message'] as $column) {
        m137_assert($testConn->query("SHOW COLUMNS FROM global_attendance_settings LIKE '{$column}'")->num_rows === 1, "settings.{$column} exists");
    }
    foreach (['segment_count', 'consent_basis', 'content_redacted_at'] as $column) {
        m137_assert($testConn->query("SHOW COLUMNS FROM sms_queue LIKE '{$column}'")->num_rows === 1, "sms_queue.{$column} exists");
    }
    foreach (['messaging_consents', 'messaging_suppressions', 'messaging_daily_usage'] as $table) {
        m137_assert((bool)$testConn->query("SHOW TABLES LIKE '{$table}'")->fetch_row(), "{$table} exists");
    }
} finally {
    if ($testConn instanceof mysqli) $testConn->close();
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

echo "Messaging consent migration checks passed.\n";
