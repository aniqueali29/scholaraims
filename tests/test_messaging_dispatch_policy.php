<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';

function mdp_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

mdp_assert(
    MessagingQueueService::normalizePhone('020 7946 0958', '44') === '+442079460958',
    'local numbers use the configured country calling code'
);
mdp_assert(
    MessagingQueueService::normalizePhone('+1 (859) 681-7023', '44') === '+18596817023',
    'explicit international numbers are preserved independently of tenant defaults'
);
$quietSettings = [
    'sms_quiet_hours_enabled' => 1,
    'sms_timezone' => 'UTC',
    'sms_quiet_start' => '21:00:00',
    'sms_quiet_end' => '07:00:00',
];
mdp_assert(MessagingQueueService::isQuietHours($quietSettings, new DateTimeImmutable('2026-01-01 22:00:00', new DateTimeZone('UTC'))), 'overnight quiet window includes late evening');
mdp_assert(MessagingQueueService::isQuietHours($quietSettings, new DateTimeImmutable('2026-01-02 06:59:00', new DateTimeZone('UTC'))), 'overnight quiet window includes early morning');
mdp_assert(!MessagingQueueService::isQuietHours($quietSettings, new DateTimeImmutable('2026-01-02 12:00:00', new DateTimeZone('UTC'))), 'quiet window releases daytime messages');

$testDb = 'scholaraims_m140_test_' . bin2hex(random_bytes(4));
$testConn = null;
try {
    if (!$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new RuntimeException('Could not create isolated test database: ' . $conn->error);
    }
    $testConn = new mysqli($servername, $username, $password, $testDb);
    if ($testConn->connect_error) throw new RuntimeException($testConn->connect_error);
    $testConn->query('CREATE TABLE global_attendance_settings (id INT AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, sms_max_segments_per_message SMALLINT UNSIGNED NOT NULL DEFAULT 6) ENGINE=InnoDB');
    $testConn->query("CREATE TABLE sms_queue (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        status ENUM('pending','retry') NOT NULL DEFAULT 'pending',
        next_attempt_at DATETIME NULL,
        scheduled_at DATETIME NULL
    ) ENGINE=InnoDB");

    $migration = require __DIR__ . '/../includes/migrations/list/m140_messaging_dispatch_policy.php';
    mdp_assert(is_callable($migration), 'm140 is callable');
    mdp_assert($migration($testConn) === true, 'm140 applies to a pre-dispatch-policy schema');
    mdp_assert($migration($testConn) === true, 'm140 is idempotent');
    foreach (['sms_default_country_calling_code', 'sms_timezone', 'sms_quiet_hours_enabled', 'sms_quiet_start', 'sms_quiet_end'] as $column) {
        mdp_assert($testConn->query("SHOW COLUMNS FROM global_attendance_settings LIKE '{$column}'")->num_rows === 1, "settings.{$column} exists");
    }
    mdp_assert($testConn->query("SHOW COLUMNS FROM sms_queue LIKE 'priority'")->num_rows === 1, 'sms_queue.priority exists');
    mdp_assert($testConn->query("SHOW INDEX FROM sms_queue WHERE Key_name = 'idx_sms_queue_priority_due'")->num_rows > 0, 'priority-aware due-work index exists');
} finally {
    if ($testConn instanceof mysqli) $testConn->close();
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

echo "Messaging dispatch policy checks passed.\n";
