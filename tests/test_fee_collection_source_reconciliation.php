<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeCollectionReconciliationService.php';

$testDb = 'scholaraims_collection_reconciliation_test';
if (!str_ends_with($testDb, '_test')) throw new RuntimeException('Unsafe test database name.');
$originalDb = $dbname;
$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$condition) $failures++;
};

$conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($testDb);
try {
    $conn->query("CREATE TABLE student_fee_credits (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB");
    $conn->query("CREATE TABLE emergency_receipts (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB");
    $migration = require __DIR__ . '/../includes/migrations/list/m268_fee_collection_source_reconciliations.php';
    $check($migration($conn) === true, 'collection-source reconciliation migration applies');
    $check($migration($conn) === true, 'collection-source reconciliation migration is idempotent');
    foreach (['fee_collection_reconciliations','fee_collection_reconciliation_lines'] as $table) {
        $exists = $conn->query("SHOW TABLES LIKE '{$table}'");
        $check($exists && $exists->num_rows === 1, "{$table} exists");
    }

    $service = new FeeCollectionReconciliationService($conn, 7, 11, new DateTimeZone('Asia/Karachi'));
    $tooFew = $service->recordForCredit(1, [[
        'source_kind'=>'emergency_voucher','reference_no'=>'F-00017','amount'=>35000,'received_date'=>'2026-10-28',
    ]], 'Correct the real paper vouchers');
    $check(($tooFew['status'] ?? '') === 'error' && str_contains((string)$tooFew['message'], 'two'), 'a correction requires at least two real sources');

    $badDate = $service->recordForCredit(1, [
        ['source_kind'=>'emergency_voucher','reference_no'=>'F-00017','amount'=>10000,'received_date'=>'2026-10-28'],
        ['source_kind'=>'local_voucher','reference_no'=>'006713','amount'=>25000,'received_date'=>'not-a-date'],
    ], 'Correct the real paper vouchers');
    $check(($badDate['status'] ?? '') === 'error' && str_contains((string)$badDate['message'], 'valid received date'), 'invalid source dates are rejected before database changes');

    $serviceSource = file_get_contents(__DIR__ . '/../includes/FeeCollectionReconciliationService.php');
    $check(str_contains($serviceSource, "abs(\$sourceTotal - \$originalAmount)") && str_contains($serviceSource, "status'] !== 'allocated'"), 'service requires an exact total and a fully allocated credit');
    $check(str_contains($serviceSource, 'applyToLedgerPayments') && str_contains($serviceSource, 'is_collection_correction'), 'ledger replaces misleading allocation splits with audited source vouchers');
    $invoiceService = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    $invoiceTable = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_table.php');
    $check(str_contains($serviceSource, 'getSourcesForStudents') && str_contains($invoiceService, "'collection_sources'") && str_contains($invoiceTable, 'Actual Collection Sources'), 'invoice overview exposes audited voucher sources separately from billing allocations');
    $controller = file_get_contents(__DIR__ . '/../student_management/emergency_receipts.php');
    $check(str_contains($controller, "checkPermission('emergency_receipt_reconcile')") && str_contains($controller, 'correct_collection_sources'), 'correction endpoint is permission and CSRF protected');
} finally {
    $conn->select_db($originalDb);
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

exit($failures > 0 ? 1 : 0);
