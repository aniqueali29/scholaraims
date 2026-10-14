<?php

/**
 * Retires the verified duplicate first-year package liability for 25-SWT-25.
 *
 * FoxPro addmition.dbf record 8269 defines a Rs. 29,000 first-year payable
 * (Rs. 49,000 gross less Rs. 20,000 Half-Freeship) and receipt 004837 pays it
 * in full. Invoice 3636 is a later, unpaid Rs. 40,000 duplicate liability.
 *
 * Usage:
 *   php tools/repair_foxpro_package_overlap.php --dry-run
 *   php tools/repair_foxpro_package_overlap.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$execute = in_array('--execute', $argv, true);
$institutionId = 1;
$studentId = 774;
$duplicateInvoiceId = 3636;
$canonicalInvoiceId = 131028;
$sourceRecord = 8269;
$sourcePath = 'C:/Users/hp/Desktop/jinnah/addmition.dbf';

$fetch = static function (mysqli $conn, string $sql, array $params): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException($conn->error);
    }
    $types = str_repeat('i', count($params));
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$student = $fetch($conn, 'SELECT id, roll_no, name, session_id, fee_plan_id FROM students WHERE institution_id = ? AND id = ?', [$institutionId, $studentId])[0] ?? null;
$invoices = $fetch($conn, 'SELECT * FROM fee_invoices WHERE institution_id = ? AND id IN (?, ?) ORDER BY id', [$institutionId, $duplicateInvoiceId, $canonicalInvoiceId]);
$assignments = $fetch($conn, "SELECT * FROM student_fee_plan_assignments WHERE institution_id = ? AND student_id = ? AND academic_year_no = 1 AND status = 'active' ORDER BY id", [$institutionId, $studentId]);
$payments = $fetch($conn, 'SELECT * FROM fee_payments WHERE institution_id = ? AND invoice_id IN (?, ?) ORDER BY id', [$institutionId, $duplicateInvoiceId, $canonicalInvoiceId]);

$byInvoice = [];
foreach ($invoices as $invoice) {
    $byInvoice[(int)$invoice['id']] = $invoice;
}
$duplicate = $byInvoice[$duplicateInvoiceId] ?? null;
$canonical = $byInvoice[$canonicalInvoiceId] ?? null;
$duplicateCaptured = array_sum(array_map(
    static fn(array $payment): float => (int)$payment['invoice_id'] === $duplicateInvoiceId && $payment['status'] === 'captured' ? (float)$payment['amount'] : 0.0,
    $payments
));
$canonicalCaptured = array_sum(array_map(
    static fn(array $payment): float => (int)$payment['invoice_id'] === $canonicalInvoiceId && $payment['status'] === 'captured' ? (float)$payment['amount'] : 0.0,
    $payments
));

if (!$student || $student['roll_no'] !== '25-SWT-25') {
    throw new RuntimeException('Target student identity changed after review.');
}
if (!$duplicate || (float)$duplicate['total_amount'] !== 40000.0 || (float)$duplicate['paid_amount'] !== 0.0 || !in_array($duplicate['status'], ['unpaid', 'overdue'], true)) {
    throw new RuntimeException('Duplicate invoice changed after review.');
}
if (!$canonical || (float)$canonical['total_amount'] !== 29000.0 || (float)$canonical['discount_amount'] !== 20000.0 || (float)$canonical['paid_amount'] !== 29000.0 || $canonical['status'] !== 'paid' || $canonicalCaptured !== 29000.0) {
    throw new RuntimeException('Canonical FoxPro invoice or payment changed after review.');
}
if ($duplicateCaptured !== 0.0) {
    throw new RuntimeException('Duplicate invoice now has a captured payment and cannot be retired automatically.');
}
if (count($assignments) !== 2 || array_map(static fn(array $row): int => (int)$row['fee_plan_id'], $assignments) !== [1, 2]) {
    throw new RuntimeException('First-year package assignments changed after review.');
}

$references = $fetch($conn, "SELECT
    (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND fee_invoice_id = ?) AS library_refs,
    (SELECT COUNT(*) FROM student_transfer_requests WHERE institution_id = ? AND invoice_id = ?) AS transfer_refs", [$institutionId, $duplicateInvoiceId, $institutionId, $duplicateInvoiceId])[0];
if ((int)$references['library_refs'] !== 0 || (int)$references['transfer_refs'] !== 0) {
    throw new RuntimeException('Duplicate invoice has dependent records.');
}

echo "FoxPro package-overlap repair\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Student: {$student['roll_no']} — {$student['name']}\n";
echo "Canonical liability: invoice {$canonicalInvoiceId}, Rs. 29,000.00, paid in full\n";
echo "Duplicate liability: invoice {$duplicateInvoiceId}, Rs. 40,000.00, unpaid; will be cancelled\n";
echo "First-year assignments: 1, 2; will be marked replaced\n";

if (!$execute) {
    echo "Dry-run complete; no data changed.\n";
    exit(0);
}

$backupDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true)) {
    throw new RuntimeException('Could not create backup directory.');
}
$snapshot = [
    'created_at' => date(DATE_ATOM),
    'reason' => 'Verified FoxPro first-year package overlap; financial rows preserved.',
    'foxpro' => [
        'source' => realpath($sourcePath),
        'sha256' => is_file($sourcePath) ? hash_file('sha256', $sourcePath) : null,
        'record' => $sourceRecord,
        'annual_target_1' => 29000.0,
        'concession' => 'Half',
        'receipt' => '004837',
        'paid_amount' => 29000.0,
    ],
    'student' => $student,
    'invoices' => $invoices,
    'payments' => $payments,
    'assignments' => $assignments,
];
$snapshotPath = $backupDir . '/foxpro_package_overlap_' . date('Ymd_His') . '.json';
$json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($json === false || file_put_contents($snapshotPath, $json) === false) {
    throw new RuntimeException('Could not write targeted backup.');
}

$conn->begin_transaction();
try {
    $cancel = $conn->prepare("UPDATE fee_invoices SET status = 'cancelled' WHERE institution_id = ? AND id = ? AND student_id = ? AND paid_amount = 0 AND status IN ('unpaid', 'overdue')");
    $cancel->bind_param('iii', $institutionId, $duplicateInvoiceId, $studentId);
    $cancel->execute();
    if ($cancel->affected_rows !== 1) {
        throw new RuntimeException('Duplicate invoice changed during repair.');
    }
    $cancel->close();

    $replace = $conn->prepare("UPDATE student_fee_plan_assignments SET status = 'replaced', active_unique_key = NULL WHERE institution_id = ? AND student_id = ? AND academic_year_no = 1 AND fee_plan_id IN (1, 2) AND status = 'active'");
    $replace->bind_param('ii', $institutionId, $studentId);
    $replace->execute();
    if ($replace->affected_rows !== 2) {
        throw new RuntimeException('First-year assignments changed during repair.');
    }
    $replace->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
}

$snapshotHash = hash_file('sha256', $snapshotPath);
logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_PACKAGE_OVERLAP_RECONCILIATION', json_encode([
    'student_id' => $studentId,
    'roll_no' => $student['roll_no'],
    'canonical_invoice_id' => $canonicalInvoiceId,
    'cancelled_invoice_id' => $duplicateInvoiceId,
    'replaced_assignment_ids' => array_map(static fn(array $row): int => (int)$row['id'], $assignments),
    'foxpro_record' => $sourceRecord,
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));

echo "Repair committed. No financial row was deleted and the paid FoxPro invoice was unchanged.\n";
echo "Snapshot: {$snapshotPath}\n";
echo "Snapshot SHA-256: {$snapshotHash}\n";
