<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/BackupService.php';

$filename = 'DEV_TEST_backup_delete_lock.slbackup';
$lockDir = __DIR__ . '/../storage/locks';
if (!is_dir($lockDir) && !mkdir($lockDir, 0755, true) && !is_dir($lockDir)) {
    throw new RuntimeException('Could not create the backup lock directory.');
}

$lockPath = $lockDir . '/delete-' . hash('sha256', $filename) . '.lock';
$lock = fopen($lockPath, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('Could not hold the test backup deletion lock.');
}

try {
    $result = BackupService::deleteBackupArchive($conn, $filename);
    if (!empty($result['success']) || empty($result['in_progress'])) {
        throw new RuntimeException('Duplicate backup deletion was not rejected.');
    }
    echo "Backup delete lock check passed.\n";
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
    @unlink($lockPath);
}
