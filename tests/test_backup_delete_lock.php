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
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
    @unlink($lockPath);
}

$result = BackupService::deleteBackupArchive($conn, $filename);
if (empty($result['success']) || file_exists($lockPath)) {
    throw new RuntimeException('Completed backup deletion left a stale lock file.');
}

$backupDir = __DIR__ . '/../storage/backups';
$oldTemp = $backupDir . '/temp_' . str_repeat('a', 32);
$recentTemp = $backupDir . '/temp_' . str_repeat('b', 32);
$oldPartial = $backupDir . '/scholaraims-backup-20000101-000000.zip.deadbeef';
@mkdir($oldTemp, 0755, true);
@mkdir($recentTemp, 0755, true);
file_put_contents($oldPartial, 'test');
touch($oldTemp, time() - 25200);
touch($oldPartial, time() - 25200);

try {
    $cleanup = new ReflectionMethod(BackupEngine::class, 'cleanupStaleArtifacts');
    $cleanup->invoke(null, $backupDir);
    if (is_dir($oldTemp) || file_exists($oldPartial) || !is_dir($recentTemp)) {
        throw new RuntimeException('Backup storage cleanup did not preserve the correct artifact set.');
    }
} finally {
    @unlink($oldPartial);
    @rmdir($oldTemp);
    @rmdir($recentTemp);
}

echo "Backup storage cleanup checks passed.\n";
