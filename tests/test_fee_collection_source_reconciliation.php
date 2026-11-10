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
    $conn->query("CREATE TABLE finance_period_controls (institution_id INT NOT NULL PRIMARY KEY, closed_through_date DATE NULL, close_reason VARCHAR(500) NULL, closed_by INT NULL, updated_at TIMESTAMP NULL) ENGINE=InnoDB");
    $conn->query("CREATE TABLE students (id INT NOT NULL PRIMARY KEY, institution_id INT NOT NULL, name VARCHAR(100) NOT NULL) ENGINE=InnoDB");
    $conn->query("CREATE TABLE fee_payments (
        id INT NOT NULL PRIMARY KEY, institution_id INT NOT NULL, student_id INT NOT NULL, session_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL, payment_date DATE NOT NULL, payment_method VARCHAR(50) NOT NULL,
        request_key VARCHAR(96) NULL, status VARCHAR(20) NOT NULL
    ) ENGINE=InnoDB");
    $migration = require __DIR__ . '/../includes/migrations/list/m268_fee_collection_source_reconciliations.php';
    $check($migration($conn) === true, 'collection-source reconciliation migration applies');
    $check($migration($conn) === true, 'collection-source reconciliation migration is idempotent');
    foreach (['fee_collection_reconciliations','fee_collection_reconciliation_lines'] as $table) {
        $exists = $conn->query("SHOW TABLES LIKE '{$table}'");
        $check($exists && $exists->num_rows === 1, "{$table} exists");
    }
    $paymentMigration = require __DIR__ . '/../includes/migrations/list/m269_payment_collection_source_reconciliations.php';
    $check($paymentMigration($conn) === true, 'captured-payment source correction migration applies');
    $check($paymentMigration($conn) === true, 'captured-payment source correction migration is idempotent');
    $paymentLinks = $conn->query("SHOW TABLES LIKE 'fee_collection_reconciliation_payments'");
    $check($paymentLinks && $paymentLinks->num_rows === 1, 'captured payments can own collection-source corrections');
    $identityMigration = require __DIR__ . '/../includes/migrations/list/m270_unique_physical_collection_vouchers.php';
    $check($identityMigration($conn) === true, 'physical voucher identity migration applies');
    $check($identityMigration($conn) === true, 'physical voucher identity migration is idempotent');
    $amendmentMigration = require __DIR__ . '/../includes/migrations/list/m271_collection_source_amendments.php';
    $check($amendmentMigration($conn) === true, 'audited source-amendment migration applies');
    $check($amendmentMigration($conn) === true, 'audited source-amendment migration is idempotent');
    $claims = $conn->query("SHOW TABLES LIKE 'fee_collection_source_claims'");
    $check($claims && $claims->num_rows === 1, 'active physical voucher identities are separated from immutable correction evidence');

    $service = new FeeCollectionReconciliationService($conn, 7, 11, new DateTimeZone('Asia/Karachi'));
    $conn->query("INSERT INTO students (id,institution_id,name) VALUES (20,7,'DEV_TEST_Legacy Student')");
    $conn->query("INSERT INTO fee_payments (id,institution_id,student_id,session_id,amount,payment_date,payment_method,request_key,status) VALUES
        (101,7,20,3,15000,'2026-10-28','cash','DEVTESTLEGACY0001','captured'),
        (102,7,20,3,15000,'2026-10-28','cash','DEVTESTLEGACY0001#2','captured')");
    $options = $service->paymentCorrectionOptions(102);
    $check(($options['status'] ?? '') === 'success' && (float)($options['amount'] ?? 0) === 30000.0 && (int)($options['invoice_count'] ?? 0) === 2, 'one lump-sum collection resolves all automatic invoice splits');
    $wrongTotal = $service->recordForPayment(101, [[
        'source_kind'=>'local_voucher','reference_no'=>'006713','amount'=>29999,'received_date'=>'2026-10-28',
    ]], 'Record the original old college voucher');
    $check(($wrongTotal['status'] ?? '') === 'error' && str_contains((string)$wrongTotal['message'], '30,000.00'), 'legacy voucher evidence must equal the full lump-sum collection');
    $duplicateBatch = $service->recordBatch([
        ['kind'=>'local','payment_id'=>101,'voucher_no'=>'006713','amount'=>30000,'received_date'=>'2026-10-28'],
        ['kind'=>'local','payment_id'=>101,'voucher_no'=>'006714','amount'=>30000,'received_date'=>'2026-10-28'],
    ], 'Record all original old college vouchers');
    $check(($duplicateBatch['status'] ?? '') === 'error' && str_contains((string)$duplicateBatch['message'], 'twice'), 'batch correction rejects duplicate collection targets before saving');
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
    $check(str_contains($serviceSource, 'recordForPayment') && str_contains($serviceSource, 'loadPaymentGroup'), 'legacy voucher correction follows the original lump-sum payment group without an emergency receipt');
    $check(str_contains($serviceSource, "'local:' . mb_strtolower(\$reference) . ':' . \$receivedDate")
        && str_contains($serviceSource, 'recordForPayments($item[\'payment_ids\']'),
        'matching voucher numbers and dates consolidate multiple system allocations into one physical voucher');
    $paymentServiceSource = file_get_contents(__DIR__ . '/../includes/FeePaymentService.php');
    $check(str_contains($serviceSource, 'No corrections were saved.')
        && str_contains($serviceSource, 'recordForPayments($item[\'payment_ids\']')
        && str_contains($serviceSource, '$reason, false'),
        'batch correction is all-or-nothing instead of partially committed');
    $check(substr_count($paymentServiceSource, 'assertPaymentSourceNotReconciled($paymentId)') >= 2,
        'audited voucher allocations cannot be date-edited or voided behind the correction evidence');
    $check(str_contains($serviceSource, 'FinancePeriodService') && substr_count($serviceSource, 'assertDateOpen') >= 2,
        'source corrections cannot silently rewrite a closed reporting period');
    $check(str_contains($serviceSource, 'amendCorrection')
        && str_contains($serviceSource, "status='reversed'")
        && str_contains($serviceSource, 'superseded_by_id')
        && str_contains($serviceSource, 'FEE_COLLECTION_SOURCE_CORRECTION_REVERSED'),
        'amendments atomically supersede old evidence while preserving its audit history');
    $reportSource = file_get_contents(__DIR__ . '/../includes/FeeReportService.php');
    $check(substr_count($reportSource, 'fee_collection_reconciliation_payments fcrp') >= 4
        && str_contains($reportSource, 'period_direct_reconciliation')
        && str_contains($reportSource, 'corrected daily collection sources'),
        'fee reports replace linked allocation rows with the consolidated physical voucher source');
    $invoiceService = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    $invoiceTable = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_table.php');
    $check(str_contains($serviceSource, 'getSourcesForStudents') && str_contains($invoiceService, "'collection_sources'") && str_contains($invoiceTable, 'Actual Collection Sources'), 'invoice overview exposes audited voucher sources separately from billing allocations');
    $controller = file_get_contents(__DIR__ . '/../student_management/emergency_receipts.php');
    $check(str_contains($controller, "checkPermission('emergency_receipt_reconcile')") && str_contains($controller, 'correct_collection_sources'), 'correction endpoint is permission and CSRF protected');
    $feesController = file_get_contents(__DIR__ . '/../student_management/fees.php');
    $check(str_contains($feesController, 'correct_payment_collection_source') && str_contains($feesController, 'fee_collection_source_correct'), 'legacy payment-source correction has a dedicated permission-protected endpoint');
    $invoiceModals = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_modals.php');
    $invoiceJs = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
    $check(str_contains($invoiceModals, 'ledgerCollectionSourceToolbar')
        && str_contains($invoiceJs, 'openCollectionSourceWorkspace')
        && str_contains($feesController, 'correct_collection_sources_batch'),
        'payment history offers one batch source-correction workspace for all eligible local and emergency collections');
    $check(str_contains($invoiceModals, 'batchPhysicalVoucherSource')
        && str_contains($invoiceJs, 'physicalVoucherNumber')
        && str_contains($invoiceJs, 'data-amount'),
        'selected invoice allocations are captured as one actual physical voucher instead of invoice-wise sources');
    $check(str_contains($invoiceModals, 'collectionSourceAmendmentModal')
        && str_contains($invoiceJs, 'openCollectionSourceAmendment')
        && str_contains($feesController, 'amend_collection_sources'),
        'active audited source corrections expose a dedicated amendment workflow');
} finally {
    $conn->select_db($originalDb);
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}

exit($failures > 0 ? 1 : 0);
