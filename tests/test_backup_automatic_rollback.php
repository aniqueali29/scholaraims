<?php

$database = 'dev_test_rollback_' . bin2hex(random_bytes(4));
$appKey = 'SA_' . bin2hex(random_bytes(16));
$recoveryKey = 'SA-RK1-' . base64_encode(random_bytes(32));
foreach (['DB_HOST' => 'localhost', 'DB_USER' => 'root', 'DB_PASS' => '', 'DB_NAME' => $database, 'APP_KEY' => $appKey, 'BACKUP_RECOVERY_KEY' => $recoveryKey] as $name => $value) {
    putenv($name . '=' . $value);
    $_ENV[$name] = $value;
}
require_once __DIR__ . '/../includes/BackupEngine.php';

$admin = new mysqli('localhost', 'root', '');
$escaped = str_replace('`', '``', $database);
$temp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $database;
$archive = $temp . '.slbackup';
$zipPath = $temp . '.zip';
$exitCode = 1;
try {
    $admin->query("CREATE DATABASE `{$escaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $conn = new mysqli('localhost', 'root', '', $database);
    $conn->query("CREATE TABLE sample_records (id INT PRIMARY KEY, label VARCHAR(30));");
    $conn->query("INSERT INTO sample_records VALUES (1, 'corrupted')");

    $sql = "SET FOREIGN_KEY_CHECKS=0; DROP TABLE IF EXISTS `sample_records`; CREATE TABLE `sample_records` (id INT PRIMARY KEY, label VARCHAR(30)); INSERT INTO `sample_records` VALUES (1, 'original'); SET FOREIGN_KEY_CHECKS=1;";
    $sqlGz = gzencode($sql, 9);
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('manifest.json', json_encode(['product' => 'ScholarAIMS', 'format' => 'SA_BACKUP_V2', 'database' => ['file' => 'scholaraims.sql.gz']]));
    $zip->addFromString('scholaraims.sql.gz', $sqlGz);
    $zip->close();
    $encrypt = new ReflectionMethod(BackupEngine::class, 'encryptArchive');
    $encrypt->setAccessible(true);
    $encrypt->invoke(null, $zipPath, $archive);

    $rollback = new ReflectionMethod(BackupEngine::class, 'rollbackFromRecoveryArchive');
    $rollback->setAccessible(true);
    $rollback->invoke(null, $archive, $conn);
    $row = $conn->query('SELECT label FROM sample_records WHERE id = 1')->fetch_assoc();
    $passed = ($row['label'] ?? '') === 'original';
    echo ($passed ? '[PASS] ' : '[FAIL] ') . 'Encrypted recovery archive restores the pre-restore database state' . PHP_EOL;
    $exitCode = $passed ? 0 : 1;
} finally {
    foreach ([$archive, $zipPath] as $file) if (is_file($file)) @unlink($file);
    $admin->query("DROP DATABASE IF EXISTS `{$escaped}`");
    $admin->close();
}
exit($exitCode);
