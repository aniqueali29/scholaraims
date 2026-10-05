<?php
/**
 * Fresh-install and m109 upgrade parity for provisional admissions.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$passed = 0;
$failed = 0;
function provisionalSchemaAssert(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$message}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$message}\n";
}

$database = 'dev_test_provisional_schema_' . strtolower(bin2hex(random_bytes(4)));
$testConn = new mysqli($servername, $username, $password);
if ($testConn->connect_error) {
    throw new RuntimeException('Unable to connect for schema parity test.');
}
$testConn->set_charset('utf8mb4');

$columnKeys = [
    'admission_form_vouchers.workflow_status',
    'admission_form_vouchers.waitlisted_at',
    'student_admissions.provisional_reference',
    'student_admissions.seat_reserved_at',
    'student_admissions.seat_reserved_until',
    'student_admissions.confirmed_at',
    'global_attendance_settings.provisional_admission_enabled',
    'global_attendance_settings.provisional_seat_hold_hours',
];
$indexKeys = [
    'admission_form_vouchers.idx_afv_workflow_queue',
    'student_admissions.uq_sa_inst_provisional_ref',
    'student_admissions.idx_sa_provisional_expiry',
];

$readColumns = static function(mysqli $db, array $keys): array {
    $result = [];
    $stmt = $db->prepare("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    foreach ($keys as $key) {
        [$table, $column] = explode('.', $key, 2);
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $result[$key] = $stmt->get_result()->fetch_assoc();
    }
    $stmt->close();
    return $result;
};

$readIndexes = static function(mysqli $db, array $keys): array {
    $result = [];
    $stmt = $db->prepare("SELECT NON_UNIQUE, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX");
    foreach ($keys as $key) {
        [$table, $index] = explode('.', $key, 2);
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $result[$key] = [
            'non_unique' => isset($rows[0]) ? (int)$rows[0]['NON_UNIQUE'] : null,
            'columns' => array_column($rows, 'COLUMN_NAME'),
        ];
    }
    $stmt->close();
    return $result;
};

try {
    if (!preg_match('/^dev_test_provisional_schema_[a-f0-9]{8}$/', $database)) {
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
        if ($result = $testConn->store_result()) {
            $result->free();
        }
    } while ($testConn->more_results() && $testConn->next_result());
    if ($testConn->errno) {
        throw new RuntimeException('Fresh schema import failed: ' . $testConn->error);
    }

    $freshColumns = $readColumns($testConn, $columnKeys);
    $freshIndexes = $readIndexes($testConn, $indexKeys);
    provisionalSchemaAssert(!in_array(null, $freshColumns, true), 'Fresh schema contains every provisional admission column');
    provisionalSchemaAssert(!array_filter($freshIndexes, static fn(array $index): bool => !$index['columns']), 'Fresh schema contains every provisional admission index');

    $testConn->query('ALTER TABLE admission_form_vouchers DROP INDEX idx_afv_workflow_queue, DROP COLUMN waitlisted_at, DROP COLUMN workflow_status');
    $testConn->query('ALTER TABLE student_admissions DROP INDEX idx_sa_provisional_expiry, DROP INDEX uq_sa_inst_provisional_ref, DROP COLUMN confirmed_at, DROP COLUMN seat_reserved_until, DROP COLUMN seat_reserved_at, DROP COLUMN provisional_reference');
    $testConn->query('ALTER TABLE global_attendance_settings DROP COLUMN provisional_seat_hold_hours, DROP COLUMN provisional_admission_enabled');

    $foundationMigration = require __DIR__ . '/../includes/migrations/list/m109_provisional_admission_foundation.php';
    $rolloutMigration = require __DIR__ . '/../includes/migrations/list/m110_provisional_admission_rollout.php';
    provisionalSchemaAssert(
        $foundationMigration($testConn) === true
        && $rolloutMigration($testConn) === true
        && $foundationMigration($testConn) === true
        && $rolloutMigration($testConn) === true,
        'm109 and m110 succeed twice on an upgrade-style schema'
    );

    provisionalSchemaAssert($readColumns($testConn, $columnKeys) === $freshColumns, 'm109 column definitions match the fresh-install schema');
    provisionalSchemaAssert($readIndexes($testConn, $indexKeys) === $freshIndexes, 'm109 index definitions match the fresh-install schema');
} finally {
    $testConn->select_db('information_schema');
    if (preg_match('/^dev_test_provisional_schema_[a-f0-9]{8}$/', $database)) {
        $testConn->query("DROP DATABASE IF EXISTS `{$database}`");
    }
    $testConn->close();
}

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
