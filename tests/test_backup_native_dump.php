<?php

$port = (int)getenv('DB_PORT');
$user = (string)getenv('DB_USER');
$pass = (string)getenv('DB_PASS');
$dir = realpath((string)getenv('DEV_TEST_DATADIR'));
if (PHP_SAPI !== 'cli' || getenv('DB_HOST') !== '127.0.0.1' || $port < 1024 || $port > 65535
    || in_array($port, [3306, 3307], true) || !preg_match('/^DEV_TEST_[a-f0-9]{10}$/D', $user)
    || !$pass || !$dir || !str_starts_with(basename($dir), 'DEV_TEST_portal_')) {
    throw new RuntimeException('Requires the disposable portal test database.');
}
$database = strtolower($user) . '_native';
putenv('BACKUP_FORCE_PHP_DUMP=true');
$_ENV['BACKUP_FORCE_PHP_DUMP'] = 'true';
require_once __DIR__ . '/../includes/BackupEngine.php';

$admin = new mysqli('127.0.0.1', $user, $pass, null, $port);
if (realpath($admin->query('SELECT @@datadir')->fetch_row()[0]) !== $dir) {
    throw new RuntimeException('Unexpected database directory.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$escaped = str_replace('`', '``', $database);
$dump = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $database . '.sql';
$exitCode = 1;
$admin->query("CREATE DATABASE `{$escaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    $conn = new mysqli('127.0.0.1', $user, $pass, $database, $port);
    $conn->multi_query("CREATE TABLE source_rows (id INT PRIMARY KEY, label VARCHAR(30)); INSERT INTO source_rows VALUES (1, 'alpha'), (2, 'beta'); CREATE VIEW source_view AS SELECT id FROM source_rows; CREATE TRIGGER source_rows_before_insert BEFORE INSERT ON source_rows FOR EACH ROW SET NEW.label = TRIM(NEW.label)");
    while ($conn->more_results() && $conn->next_result()) {
        if ($result = $conn->store_result()) $result->free();
    }

    $conn->query("CREATE TABLE totals (amount INT, doubled INT AS (amount*2) STORED, tripled INT AS (amount*3) VIRTUAL, memo INT INVISIBLE)");
    $conn->query("INSERT INTO totals (amount, memo) VALUES (7, 42)");
    $method = new ReflectionMethod(BackupEngine::class, 'dumpDatabase');
    $method->setAccessible(true);
    $created = $method->invoke(null, '127.0.0.1', $port, $user, $pass, $database, $dump, $conn);
    $sql = is_file($dump) ? (string)file_get_contents($dump) : '';
    $checks = [
        'Native dump succeeds' => $created === true,
        'Native dump includes drop-and-create table' => str_contains($sql, 'DROP TABLE IF EXISTS `source_rows`') && str_contains($sql, 'CREATE TABLE `source_rows`'),
        'Native dump includes row data' => str_contains($sql, "INSERT INTO `source_rows` (`id`,`label`) VALUES('1', 'alpha')"),
        'Native dump omits generated values' => str_contains($sql, "INSERT INTO `totals` (`amount`,`memo`) VALUES('7', '42')"),
        'Native dump includes view' => str_contains($sql, 'DROP VIEW IF EXISTS `source_view`'),
        'Native dump includes trigger' => str_contains($sql, 'DROP TRIGGER IF EXISTS `source_rows_before_insert`'),
    ];
    $failed = 0;
    foreach ($checks as $label => $passed) {
        echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        if (!$passed) $failed++;
    }
    $exitCode = $failed === 0 ? 0 : 1;
} finally {
    if (is_file($dump)) @unlink($dump);
    $admin->query("DROP DATABASE IF EXISTS `{$escaped}`");
    $admin->close();
}
exit($exitCode);
