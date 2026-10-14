<?php

$database = 'dev_test_backup_' . bin2hex(random_bytes(5));
if (!preg_match('/^dev_test_backup_[a-f0-9]{10}$/', $database)) {
    throw new RuntimeException('Unsafe test database name.');
}
$testAppKey = 'SA_' . bin2hex(random_bytes(16));
$testRecoveryKey = 'SA-RK1-' . base64_encode(random_bytes(32));
foreach (['DB_HOST' => 'localhost', 'DB_USER' => 'root', 'DB_PASS' => '', 'DB_NAME' => $database, 'APP_KEY' => $testAppKey, 'BACKUP_RECOVERY_KEY' => $testRecoveryKey] as $name => $value) {
    putenv($name . '=' . $value);
    $_ENV[$name] = $value;
}

require_once __DIR__ . '/../includes/BackupEngine.php';

$admin = new mysqli('localhost', 'root', '');
if ($admin->connect_error) throw new RuntimeException($admin->connect_error);
$escaped = str_replace('`', '``', $database);
$archivePaths = [];
$exitCode = 1;
try {
    if (!$admin->query("CREATE DATABASE `{$escaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException($admin->error);
    }
    $conn = new mysqli('localhost', 'root', '', $database);
    $migration = require __DIR__ . '/../includes/migrations/list/m004_backup_tables.php';
    if (!$migration($conn)) throw new RuntimeException('Backup schema migration failed.');
    $conn->query("INSERT INTO backup_settings (id, enabled, preferred_time, retention_daily, gdrive_connected) VALUES (1, 1, '00:00', 7, 0)");
    $conn->query("CREATE TABLE sample_records (id INT PRIMARY KEY, label VARCHAR(50) NOT NULL) ENGINE=InnoDB");
    $conn->query("INSERT INTO sample_records VALUES (1, 'verified')");

    $token = bin2hex(random_bytes(16));
    $result = BackupEngine::executeJob($token, $conn, true, false, false);
    $archivePath = __DIR__ . '/../storage/backups/' . ($result['file'] ?? '');
    $archivePaths[] = $archivePath;
    $job = $conn->query("SELECT status, file_path, checksum_sha256 FROM backup_jobs WHERE job_token = '{$token}'")->fetch_assoc();
    $databaseDate = (string)$conn->query('SELECT CURDATE()')->fetch_row()[0];
    $todayLock = 'scholaraims-daily-lock-' . $databaseDate;
    $failedToken = bin2hex(random_bytes(16));
    $conn->query("INSERT INTO backup_jobs (job_token, backup_lock, type, status, current_stage) VALUES ('{$failedToken}', '{$todayLock}', 'daily', 'failed', 'failed')");
    $scheduledResult = BackupEngine::smartSchedulerTrigger($conn);
    $dailyJob = $conn->query("SELECT job_token, status, file_path FROM backup_jobs WHERE backup_lock = '{$todayLock}'")->fetch_assoc();
    if (!empty($dailyJob['file_path'])) $archivePaths[] = __DIR__ . '/../storage/backups/' . $dailyJob['file_path'];
    $checks = [
        'Job completed' => ($job['status'] ?? '') === 'completed',
        'Encrypted archive exists' => is_file($archivePath),
        'Stored checksum matches final archive' => is_file($archivePath) && hash_file('sha256', $archivePath) === ($job['checksum_sha256'] ?? ''),
        'Filename contains unique job prefix' => str_contains((string)($job['file_path'] ?? ''), substr($token, 0, 8)),
        'Failed daily lock is reclaimed' => is_array($scheduledResult) && ($dailyJob['status'] ?? '') === 'completed' && ($dailyJob['job_token'] ?? '') !== $failedToken,
    ];
    $failed = 0;
    foreach ($checks as $label => $passed) {
        echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        if (!$passed) $failed++;
    }
    $exitCode = $failed === 0 ? 0 : 1;
} finally {
    foreach ($archivePaths as $archivePath) {
        if (is_file($archivePath)) @unlink($archivePath);
    }
    $admin->query("DROP DATABASE IF EXISTS `{$escaped}`");
    $admin->close();
}
exit($exitCode);
