<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$testDb = 'scholaraims_m135_test_' . bin2hex(random_bytes(4));
$testConn = null;

function m135_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

try {
    if (!$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new RuntimeException('Could not create isolated test database: ' . $conn->error);
    }
    $testConn = new mysqli($servername, $username, $password, $testDb);
    if ($testConn->connect_error) throw new RuntimeException($testConn->connect_error);

    $tables = [
        'CREATE TABLE students (id INT PRIMARY KEY, institution_id INT, class_name VARCHAR(100), status VARCHAR(30))',
        'CREATE TABLE fee_invoices (id INT PRIMARY KEY, institution_id INT, student_id INT, status VARCHAR(30))',
        'CREATE TABLE reg_submissions (id INT PRIMARY KEY, session_id INT, status VARCHAR(30))',
        'CREATE TABLE quizzes (id INT PRIMARY KEY, institution_id INT, class_name VARCHAR(100), session_id INT)',
        'CREATE TABLE fee_payments (id INT PRIMARY KEY, institution_id INT, transaction_ref VARCHAR(100) NULL)',
    ];
    foreach ($tables as $sql) {
        if (!$testConn->query($sql)) throw new RuntimeException($testConn->error);
    }
    $testConn->query("INSERT INTO fee_payments VALUES (1, 1, '')");

    $migration = require __DIR__ . '/../includes/migrations/list/m135_consolidate_legacy_sql_migrations.php';
    m135_assert(is_callable($migration), 'm135 is callable');
    m135_assert($migration($testConn) === true, 'm135 applies to a pre-consolidation schema');
    m135_assert($migration($testConn) === true, 'm135 is idempotent');

    foreach ([
        'students' => 'idx_inst_class_status',
        'fee_invoices' => 'idx_inst_student_status',
        'reg_submissions' => 'idx_sub_session_status',
        'quizzes' => 'idx_quiz_inst_class',
        'fee_payments' => 'uq_inst_txref',
    ] as $table => $index) {
        $result = $testConn->query("SHOW INDEX FROM `{$table}` WHERE Key_name = '{$index}'");
        m135_assert($result && $result->num_rows > 0, "{$index} exists");
    }
    $normalized = $testConn->query('SELECT transaction_ref FROM fee_payments WHERE id = 1')->fetch_assoc();
    m135_assert($normalized['transaction_ref'] === null, 'empty transaction references are normalized to NULL');

    $runner = file_get_contents(__DIR__ . '/../tools/run_database_migrations.php');
    m135_assert(strpos($runner, "../migrations") === false, 'runner no longer uses the legacy raw SQL directory');
    m135_assert(!is_dir(__DIR__ . '/../migrations'), 'legacy root migrations directory is removed');
} finally {
    if ($testConn instanceof mysqli) $testConn->close();
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

echo "Migration pipeline consolidation checks passed.\n";
