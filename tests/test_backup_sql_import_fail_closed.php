<?php

$database = 'dev_test_restore_' . bin2hex(random_bytes(5));
$sqlFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $database . '.sql';
foreach (['DB_HOST' => 'localhost', 'DB_USER' => 'root', 'DB_PASS' => '', 'DB_NAME' => $database, 'APP_KEY' => 'SA_' . bin2hex(random_bytes(16)), 'BACKUP_RECOVERY_KEY' => 'SA-RK1-' . base64_encode(random_bytes(32))] as $name => $value) {
    putenv($name . '=' . $value);
    $_ENV[$name] = $value;
}
require_once __DIR__ . '/../includes/BackupEngine.php';

$admin = new mysqli('localhost', 'root', '');
$escaped = str_replace('`', '``', $database);
$exitCode = 1;
try {
    if (!$admin->query("CREATE DATABASE `{$escaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException($admin->error);
    }
    $conn = new mysqli('localhost', 'root', '', $database);
    file_put_contents($sqlFile, "CREATE TABLE valid_before_error (id INT PRIMARY KEY);\nTHIS IS INVALID SQL;\n", LOCK_EX);
    $method = new ReflectionMethod(BackupEngine::class, 'importSqlFile');
    $method->setAccessible(true);
    $result = $method->invoke(null, $sqlFile, $conn, $database);
    $foreignKeys = (int)$conn->query('SELECT @@FOREIGN_KEY_CHECKS')->fetch_row()[0];
    $validationFailed = false;
    try {
        $validate = new ReflectionMethod(BackupEngine::class, 'validateSqlFilesInTemporaryDatabase');
        $validate->setAccessible(true);
        $validate->invoke(null, [$sqlFile]);
    } catch (Throwable $e) {
        $validationFailed = true;
    }
    $stageCount = (int)$admin->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'scholaraims_restore_stage_%'")->fetch_row()[0];
    $checks = [
        'Import reports failure' => $result === false,
        'Foreign-key checks are restored' => $foreignKeys === 1,
        'Isolated validation rejects malformed SQL' => $validationFailed,
        'Validation database is always removed' => $stageCount === 0,
    ];
    $failed = 0;
    foreach ($checks as $label => $passed) {
        echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        if (!$passed) $failed++;
    }
    $exitCode = $failed === 0 ? 0 : 1;
} finally {
    if (is_file($sqlFile)) @unlink($sqlFile);
    $admin->query("DROP DATABASE IF EXISTS `{$escaped}`");
    $admin->close();
}
exit($exitCode);
