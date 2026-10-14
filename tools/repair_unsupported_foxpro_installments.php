<?php

/**
 * Removes imported paid-installment rows that have no payment record and whose
 * referenced FoxPro installment slot is completely empty. Dry-run is default.
 * A separate paid Uniform invoice must exist for the same amount, preventing
 * an unsupported auxiliary charge from remaining mislabeled as tuition.
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once __DIR__ . '/StreamingDbfReader.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'source:', 'expected-count::', 'execute', 'help']);
if (isset($options['help'])) {
    echo "ScholarAIMS Unsupported FoxPro Installment Repair\n\n";
    echo "Dry-run:\n  php tools/repair_unsupported_foxpro_installments.php --institution-id=1 --source=C:\\path\\addmition.dbf\n\n";
    echo "Execute:\n  php tools/repair_unsupported_foxpro_installments.php --institution-id=1 --source=C:\\path\\addmition.dbf --expected-count=N --execute\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 0;
$source = isset($options['source']) ? (string)$options['source'] : '';
$execute = isset($options['execute']);
$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : null;
if ($institutionId <= 0 || $source === '' || !is_file($source)) {
    fwrite(STDERR, "A positive --institution-id and valid --source addmition.dbf are required.\n");
    exit(2);
}
if ($execute && ($expectedCount === null || $expectedCount < 1)) {
    fwrite(STDERR, "--execute requires a positive --expected-count.\n");
    exit(2);
}

$stmt = $conn->prepare(
    "SELECT fi.*, s.roll_no
     FROM fee_invoices fi
     JOIN students s ON s.id = fi.student_id AND s.institution_id = fi.institution_id
     LEFT JOIN (
         SELECT institution_id, invoice_id,
                SUM(CASE WHEN status = 'captured' THEN amount ELSE 0 END) AS captured,
                COUNT(*) AS payment_rows
         FROM fee_payments GROUP BY institution_id, invoice_id
     ) p ON p.institution_id = fi.institution_id AND p.invoice_id = fi.id
     WHERE fi.institution_id = ?
       AND fi.paid_amount > 0
       AND COALESCE(p.captured, 0) = 0
       AND COALESCE(p.payment_rows, 0) = 0
       AND fi.consumer_number REGEXP '_[0-9]+$'
     ORDER BY fi.id"
);
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$sourceByRoll = [];
$reader = new StreamingDbfReader($source);
$reader->readRecords(static function(array $record, int $recordNo) use (&$sourceByRoll): void {
    foreach (['ROLL_NO', 'OLD_ROLL_N'] as $field) {
        $roll = strtoupper(trim((string)($record[$field] ?? '')));
        if ($roll !== '') $sourceByRoll[$roll] = ['record_no' => $recordNo, 'record' => $record];
    }
});
$reader->close();

$itemStmt = $conn->prepare('SELECT * FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? ORDER BY id');
$uniformStmt = $conn->prepare(
    "SELECT id FROM fee_invoices
     WHERE institution_id = ? AND student_id = ? AND title = 'Auxiliary: Uniform'
       AND status = 'paid' AND ABS(total_amount - ?) < 0.01 AND ABS(paid_amount - ?) < 0.01
     LIMIT 1"
);
$candidates = [];
foreach ($rows as $row) {
    if (!preg_match('/_(\d+)$/', (string)$row['consumer_number'], $match)) continue;
    $slot = (int)$match[1];
    if ($slot < 1 || $slot > 14) continue;
    $sourceRow = $sourceByRoll[strtoupper(trim((string)$row['roll_no']))] ?? null;
    if (!$sourceRow) continue;
    $legacy = $sourceRow['record'];
    $amount = trim((string)($legacy['AMOUNT' . $slot] ?? ''));
    $challan = trim((string)($legacy['V_NO' . $slot] ?? ''));
    $paidFlag = strtoupper(trim((string)($legacy['AM' . $slot] ?? '')));
    if (($amount !== '' && abs((float)$amount) > 0.009) || $challan !== '' || in_array($paidFlag, ['T', '1', 'Y', '.T.', 'TRUE'], true)) continue;

    $invoiceId = (int)$row['id'];
    $itemStmt->bind_param('ii', $institutionId, $invoiceId);
    $itemStmt->execute();
    $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    if (count($items) !== 1
        || abs((float)$items[0]['amount'] - (float)$row['total_amount']) > 0.009
        || abs((float)$items[0]['paid_amount'] - (float)$row['paid_amount']) > 0.009) continue;

    $studentId = (int)$row['student_id'];
    $invoiceAmount = (float)$row['total_amount'];
    $invoicePaid = (float)$row['paid_amount'];
    $uniformStmt->bind_param('iidd', $institutionId, $studentId, $invoiceAmount, $invoicePaid);
    $uniformStmt->execute();
    $uniform = $uniformStmt->get_result()->fetch_assoc();
    if (!$uniform) continue;

    $candidates[] = [
        'invoice' => $row,
        'items' => $items,
        'source_record_no' => (int)$sourceRow['record_no'],
        'source_slot' => $slot,
        'matching_uniform_invoice_id' => (int)$uniform['id'],
    ];
}
$itemStmt->close();
$uniformStmt->close();

echo "Unsupported FoxPro installment repair\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\n";
echo 'Source SHA-256: ' . hash_file('sha256', $source) . "\n";
echo 'Verified candidates: ' . count($candidates) . "\n";
foreach ($candidates as $candidate) {
    $invoice = $candidate['invoice'];
    echo "  invoice={$invoice['id']} roll={$invoice['roll_no']} amount={$invoice['total_amount']} source_record={$candidate['source_record_no']} empty_slot={$candidate['source_slot']} uniform_invoice={$candidate['matching_uniform_invoice_id']}\n";
}

if (!$execute) {
    echo "\nDry-run complete. No data changed.\n";
    exit(0);
}
if (count($candidates) !== $expectedCount) {
    fwrite(STDERR, "Candidate count changed. Nothing changed.\n");
    exit(1);
}

$backupDir = dirname(__DIR__) . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true)) throw new RuntimeException('Could not create backup directory.');
$snapshot = [
    'created_at' => date(DATE_ATOM),
    'institution_id' => $institutionId,
    'source_path' => realpath($source),
    'source_sha256' => hash_file('sha256', $source),
    'candidates' => $candidates,
];
$json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($json === false) throw new RuntimeException('Could not encode repair snapshot.');
$snapshotPath = $backupDir . '/unsupported_foxpro_installments_' . date('Ymd_His') . '.json';
if (file_put_contents($snapshotPath, $json) === false) throw new RuntimeException('Could not write repair snapshot.');
$snapshotHash = hash_file('sha256', $snapshotPath);

$lock = $conn->prepare('SELECT id, total_amount, paid_amount, status FROM fee_invoices WHERE institution_id = ? AND id = ? FOR UPDATE');
$delete = $conn->prepare('DELETE FROM fee_invoices WHERE institution_id = ? AND id = ?');
$deleted = 0;
$conn->begin_transaction();
try {
    foreach ($candidates as $candidate) {
        $invoice = $candidate['invoice'];
        $invoiceId = (int)$invoice['id'];
        $lock->bind_param('ii', $institutionId, $invoiceId);
        $lock->execute();
        $current = $lock->get_result()->fetch_assoc();
        if (!$current
            || abs((float)$current['total_amount'] - (float)$invoice['total_amount']) > 0.009
            || abs((float)$current['paid_amount'] - (float)$invoice['paid_amount']) > 0.009
            || (string)$current['status'] !== (string)$invoice['status']) {
            throw new RuntimeException("Invoice {$invoiceId} changed after review.");
        }
        $delete->bind_param('ii', $institutionId, $invoiceId);
        if (!$delete->execute() || $delete->affected_rows !== 1) throw new RuntimeException("Invoice {$invoiceId} deletion failed.");
        $deleted++;
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    $lock->close();
    $delete->close();
}

logAdminAction($conn, $institutionId, 'system-cli', 'UNSUPPORTED_FOXPRO_INSTALLMENT_REPAIR', json_encode([
    'deleted_invoices' => $deleted,
    'deleted_payments' => 0,
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));

echo "\nRepair committed: {$deleted} unsupported invoices removed.\n";
echo "Payment rows deleted: 0\n";
echo "Snapshot: {$snapshotPath}\nSnapshot SHA-256: {$snapshotHash}\n";
