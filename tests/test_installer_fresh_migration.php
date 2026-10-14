<?php

$database = 'dev_test_installer_' . bin2hex(random_bytes(5));
$appKey = 'SA_' . bin2hex(random_bytes(16));
putenv('APP_KEY=' . $appKey);
$_ENV['APP_KEY'] = $appKey;
if (!defined('APP_ENCRYPTION_KEY')) define('APP_ENCRYPTION_KEY', $appKey);
require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';

$admin = new mysqli('localhost', 'root', '');
$escaped = str_replace('`', '``', $database);
$exitCode = 1;
try {
    if (!$admin->query("CREATE DATABASE `{$escaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException($admin->error);
    }
    $conn = new mysqli('localhost', 'root', '', $database);
    $schema = file_get_contents(__DIR__ . '/../install/schema.sql');
    if ($schema === false || !$conn->multi_query($schema)) {
        throw new RuntimeException('Schema import failed: ' . $conn->error);
    }
    do {
        if ($result = $conn->store_result()) $result->free();
        if (!$conn->more_results()) break;
    } while ($conn->next_result());
    if ($conn->errno) throw new RuntimeException('Schema import failed: ' . $conn->error);

    $ran = MigrationRunner::run($conn);
    $current = MigrationRunner::isUpToDate($conn);
    $tables = (int)$conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$database}'")->fetch_row()[0];
    $checks = [
        'All migrations run with early APP_KEY' => $ran,
        'Migration runner reports current schema' => $current,
        'Fresh schema contains application tables' => $tables > 100,
    ];
    $failed = 0;
    foreach ($checks as $label => $passed) {
        echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        if (!$passed) $failed++;
    }
    $exitCode = $failed === 0 ? 0 : 1;
} finally {
    $admin->query("DROP DATABASE IF EXISTS `{$escaped}`");
    $admin->close();
}
exit($exitCode);
