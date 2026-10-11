<?php
/** Fresh-install and m198 upgrade parity for incremental invoice billing. */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$passed = 0;
$failed = 0;
function invoiceBillingSchemaAssert(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$message}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$message}\n";
}

$database = 'dev_test_invoice_billing_schema_' . strtolower(bin2hex(random_bytes(4)));
$testConn = new mysqli($servername, $username, $password);
if ($testConn->connect_error) {
    throw new RuntimeException('Unable to connect for invoice billing schema parity test.');
}
$testConn->set_charset('utf8mb4');

$columns = [
    'billing_cycle_start_month',
    'billing_final_settlement_month',
    'billing_default_due_days',
    'billing_final_settlement_enabled',
    'billing_catch_up_policy',
];
$readColumns = static function(mysqli $db, array $names): array {
    $rows = [];
    $stmt = $db->prepare("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_attendance_settings' AND COLUMN_NAME = ?");
    foreach ($names as $name) {
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $rows[$name] = $stmt->get_result()->fetch_assoc();
    }
    $stmt->close();
    return $rows;
};

try {
    if (!preg_match('/^dev_test_invoice_billing_schema_[a-f0-9]{8}$/', $database)) {
        throw new RuntimeException('Unsafe temporary database name.');
    }
    if (!$testConn->query("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException('Unable to create temporary database: ' . $testConn->error);
    }
    $testConn->select_db($database);

    $schema = file_get_contents(__DIR__ . '/../install/schema.sql');
    if ($schema === false || !$testConn->multi_query($schema)) {
        throw new RuntimeException('Fresh schema import failed: ' . $testConn->error);
    }
    do {
        if ($result = $testConn->store_result()) $result->free();
    } while ($testConn->more_results() && $testConn->next_result());
    if ($testConn->errno) throw new RuntimeException('Fresh schema import failed: ' . $testConn->error);

    $fresh = $readColumns($testConn, $columns);
    invoiceBillingSchemaAssert(!in_array(null, $fresh, true), 'Fresh schema contains every incremental billing policy column');

    foreach (array_reverse($columns) as $column) {
        if (!$testConn->query("ALTER TABLE global_attendance_settings DROP COLUMN `{$column}`")) {
            throw new RuntimeException("Unable to prepare upgrade-style schema: {$column}");
        }
    }
    $migration = require __DIR__ . '/../includes/migrations/list/m198_invoice_billing_cycle_settings.php';
    invoiceBillingSchemaAssert($migration($testConn) === true && $migration($testConn) === true, 'm198 succeeds twice on an upgrade-style schema');
    invoiceBillingSchemaAssert($readColumns($testConn, $columns) === $fresh, 'm198 column definitions match the fresh-install schema');
} finally {
    $testConn->select_db('information_schema');
    if (preg_match('/^dev_test_invoice_billing_schema_[a-f0-9]{8}$/', $database)) {
        $testConn->query("DROP DATABASE IF EXISTS `{$database}`");
    }
    $testConn->close();
}

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
