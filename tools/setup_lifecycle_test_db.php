<?php
/**
 * Create a fresh, guarded lifecycle test database from the checked-in schema.
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';

$envPath = EnvLoader::getEnvPath(__DIR__ . '/../.env');
if ($envPath) {
    EnvLoader::load($envPath);
}
$dbHost = (string)($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1');
$dbPort = (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
$dbUser = (string)($_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root');
$dbPass = (string)($_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '');

$testDb = 'scholaraims_lifecycle_test';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--database=')) {
        $testDb = trim(explode('=', $arg, 2)[1]);
    }
}

if (!preg_match('/^scholaraims_lifecycle_test(?:_[a-zA-Z0-9_]+)?$/', $testDb)) {
    fwrite(STDERR, "FATAL: Refusing unsafe lifecycle database name '{$testDb}'.\n");
    exit(1);
}

$server = @new mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);
if ($server->connect_error) {
    fwrite(STDERR, "Failed to connect to MySQL: {$server->connect_error}\n");
    exit(1);
}

$schemaFile = realpath(__DIR__ . '/../install/schema.sql');
$mysqlCandidates = [
    'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysql.exe',
    'C:\\xampp\\mysql\\bin\\mysql.exe',
];
$mysqlPath = current(array_values(array_filter($mysqlCandidates, 'is_file'))) ?: '';
if ($schemaFile === false || !is_file($mysqlPath)) {
    fwrite(STDERR, "FATAL: Installer schema or MySQL client is unavailable.\n");
    exit(1);
}

echo "Creating isolated lifecycle database {$testDb}...\n";
$server->query("DROP DATABASE IF EXISTS `{$testDb}`");
if (!$server->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    fwrite(STDERR, "FATAL: Could not create {$testDb}: {$server->error}\n");
    exit(1);
}
$server->close();

$command = escapeshellarg($mysqlPath)
    . ' --host=' . escapeshellarg($dbHost)
    . ' --port=' . $dbPort
    . ' --user=' . escapeshellarg($dbUser)
    . ' ' . escapeshellarg($testDb)
    . ' < ' . escapeshellarg($schemaFile) . ' 2>&1';
$previousMysqlPassword = getenv('MYSQL_PWD');
putenv('MYSQL_PWD=' . $dbPass);
exec($command, $output, $code);
if ($previousMysqlPassword === false) {
    putenv('MYSQL_PWD');
} else {
    putenv('MYSQL_PWD=' . $previousMysqlPassword);
}
if ($code !== 0) {
    fwrite(STDERR, "FATAL: Schema import failed:\n" . implode("\n", $output) . "\n");
    exit(1);
}

$check = @new mysqli($dbHost, $dbUser, $dbPass, $testDb, $dbPort);
if ($check->connect_error) {
    fwrite(STDERR, "FATAL: Could not verify {$testDb}: {$check->connect_error}\n");
    exit(1);
}
$escapedDb = $check->real_escape_string($testDb);
$tableCount = (int)($check->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$escapedDb}'"
)->fetch_row()[0] ?? 0);
$check->close();

if ($tableCount < 50) {
    fwrite(STDERR, "FATAL: Fresh schema is incomplete ({$tableCount} tables).\n");
    exit(1);
}

echo "Fresh schema created with {$tableCount} tables.\n";
