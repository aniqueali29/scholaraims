<?php

define('SUPPRESS_ERROR_HANDLER', true);
require __DIR__ . '/../connection/db_config.php';

function payroll_migration_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "[PASS] {$message}\n";
}

$testDatabase = 'scholaraims_dev_test_m134_' . getmypid();
if (!preg_match('/^scholaraims_dev_test_m134_[0-9]+$/', $testDatabase)) {
    throw new RuntimeException('Unsafe temporary database name.');
}

$testConn = new mysqli($servername, $username, $password, null, $dbport);
if ($testConn->connect_error) {
    throw new RuntimeException('Could not connect for m134 migration test.');
}

if (!$testConn->query("CREATE DATABASE `{$testDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    throw new RuntimeException('Could not create the isolated payroll test database.');
}
try {
    if (!$testConn->select_db($testDatabase)) {
        throw new RuntimeException('Could not initialize the isolated payroll test database.');
    }
    $testConn->query('CREATE TABLE institutions (id INT PRIMARY KEY)');
    $testConn->query('CREATE TABLE roles (id INT AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, permissions TEXT NULL)');
    $testConn->query('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, permissions TEXT NULL)');
    $testConn->query('INSERT INTO institutions (id) VALUES (1)');
    $testConn->query("INSERT INTO roles (institution_id, permissions) VALUES (1, 'finance'), (1, 'staff_management'), (1, ''), (1, NULL), (1, 'attendance'), (1, 'all')");
    $testConn->query("INSERT INTO users (institution_id, permissions) VALUES (1, 'finance'), (1, 'staff_management'), (1, ''), (1, NULL), (1, 'attendance'), (1, 'all')");

    $migration = require __DIR__ . '/../includes/migrations/list/m134_explicit_payroll_permission.php';
    payroll_migration_assert($migration($testConn) === true, 'm134 executes successfully');
    payroll_migration_assert($migration($testConn) === true, 'm134 is idempotent');

    foreach (['roles', 'users'] as $table) {
        $rows = $testConn->query("SELECT permissions FROM {$table} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        payroll_migration_assert($rows[0]['permissions'] === 'finance,payroll', "{$table}: finance access preserves Payroll explicitly");
        payroll_migration_assert($rows[1]['permissions'] === 'staff_management,payroll', "{$table}: staff-management access preserves Payroll explicitly");
        payroll_migration_assert($rows[2]['permissions'] === '', "{$table}: explicit deny-all remains empty");
        payroll_migration_assert($rows[3]['permissions'] === null, "{$table}: inherited access remains NULL");
        payroll_migration_assert($rows[4]['permissions'] === 'attendance', "{$table}: unrelated access remains unchanged");
        payroll_migration_assert($rows[5]['permissions'] === 'all', "{$table}: all-access remains unchanged");
    }
} finally {
    $testConn->select_db('information_schema');
    $testConn->query("DROP DATABASE IF EXISTS `{$testDatabase}`");
    $testConn->close();
}

echo "Explicit payroll permission migration tests passed.\n";
