<?php
declare(strict_types=1);

/**
 * Imports immutable FoxPro annual/installment evidence into audit-only tables.
 * Live invoices, payments, assignments, balances, and ledgers are never edited.
 *
 * Dry run:
 *   php tools/sync_foxpro_fee_evidence_snapshots.php --institution-id=1
 * Execute:
 *   php tools/sync_foxpro_fee_evidence_snapshots.php --institution-id=1 \
 *     --expected-count=N --expected-hash=SHA256 \
 *     --backup-file=C:\path\backup.sql --backup-sha256=SHA256 --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/StreamingDbfReader.php';

$options = getopt('', [
    'institution-id:', 'source::', 'expected-count::', 'expected-hash::',
    'backup-file::', 'backup-sha256::', 'execute',
]);
$institutionId = (int)($options['institution-id'] ?? 0);
$execute = array_key_exists('execute', $options);
$config = require __DIR__ . '/migration_config.php';
$source = (string)($options['source'] ?? (rtrim((string)$config['source_directory'], '\\/') . DIRECTORY_SEPARATOR . 'addmition.dbf'));
if ($institutionId <= 0 || !is_file($source)) {
    fwrite(STDERR, "Pass a positive --institution-id and a valid addmition.dbf --source.\n");
    exit(1);
}

$slotYears = [
    1 => 1, 2 => 1, 3 => 1, 10 => 1, 13 => 1, 14 => 1,
    4 => 2, 5 => 2, 6 => 2, 11 => 2,
    7 => 3, 8 => 3, 9 => 3, 12 => 3,
];
$sourceHash = hash_file('sha256', $source);
$normal = static fn(string $value): string => preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)));
$dateValue = static function (mixed $value): ?string {
    $value = preg_replace('/\D/', '', trim((string)$value));
    if (strlen($value) !== 8 || $value === '00000000') return null;
    return substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2);
};
$truthy = static fn(mixed $value): bool => in_array(strtoupper(trim((string)$value)), ['T', 'Y', '1', '.T.'], true);

$linkStmt = $conn->prepare("SELECT sa.legacy_record_no, s.id AS student_id, s.name
    FROM student_admissions sa
    JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
    WHERE sa.institution_id = ? AND sa.legacy_source = 'addmition.dbf'
      AND sa.legacy_record_no IS NOT NULL
    ORDER BY sa.legacy_record_no, s.id");
$linkStmt->bind_param('i', $institutionId);
$linkStmt->execute();
$links = [];
foreach ($linkStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $recordNo = (int)$row['legacy_record_no'];
    $links[$recordNo][(int)$row['student_id']] = (string)$row['name'];
}
$linkStmt->close();

$yearRows = [];
$installmentRows = [];
$stats = ['linked_records' => 0, 'unlinked_records' => 0, 'conflicting_links' => 0, 'identity_mismatches' => 0];
$reader = new StreamingDbfReader($source);
$readerStats = $reader->readRecords(function(array $record, int $recordNo, bool $deleted) use (
    &$yearRows, &$installmentRows, &$stats, $links, $slotYears, $sourceHash, $normal, $dateValue, $truthy, $institutionId
): void {
    if ($deleted) return;
    $studentLinks = $links[$recordNo] ?? [];
    if (!$studentLinks) {
        $stats['unlinked_records']++;
        return;
    }
    if (count($studentLinks) !== 1) {
        $stats['conflicting_links']++;
        return;
    }
    $studentId = (int)array_key_first($studentLinks);
    if ($normal((string)($record['NAME'] ?? '')) !== $normal((string)$studentLinks[$studentId])) {
        $stats['identity_mismatches']++;
        return;
    }
    $stats['linked_records']++;
    $roll = trim((string)($record['ROLL_NO'] ?? ''));
    $paidByYear = [1 => 0.0, 2 => 0.0, 3 => 0.0];
    foreach ($slotYears as $slot => $year) {
        $amount = round((float)($record["AMOUNT{$slot}"] ?? 0), 2);
        $voucher = trim((string)($record["V_NO{$slot}"] ?? ''));
        $paid = $amount > 0 && ($truthy($record["AM{$slot}"] ?? '') || $voucher !== '');
        if ($paid) $paidByYear[$year] += $amount;
        $installmentRows[] = [
            $institutionId, $studentId, $sourceHash, $recordNo, $roll, $slot, $year,
            $dateValue($record["DATE{$slot}"] ?? ''), $voucher !== '' ? $voucher : null,
            $paid ? 1 : 0, $paid ? $amount : 0.0,
            $dateValue($record["DA{$slot}"] ?? ''),
            trim((string)($record["TM{$slot}"] ?? '')) ?: null,
            trim((string)($record["NAM{$slot}"] ?? '')) ?: null,
        ];
    }
    for ($year = 1; $year <= 3; $year++) {
        $ceiling = round((float)($record["AMOUNTA{$year}"] ?? 0), 2);
        $paid = round($paidByYear[$year], 2);
        $retained = round((float)($record["RET_AMOUN{$year}"] ?? 0), 2);
        $balance = round(max(0, $ceiling - $paid - $retained), 2);
        $yearRows[] = [
            $institutionId, $studentId, $sourceHash, $recordNo, $roll,
            $year, $ceiling, $paid, $retained, $balance,
        ];
    }
}, true);
$reader->close();

$fingerprint = [
    'source_hash' => $sourceHash,
    'year_rows' => $yearRows,
    'installment_rows' => $installmentRows,
];
$rowCount = count($yearRows) + count($installmentRows);
$previewHash = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));

echo "FoxPro fee evidence snapshot sync\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY RUN') . "\n";
echo "Source SHA-256: {$sourceHash}\n";
echo "Linked source records: {$stats['linked_records']}\n";
echo "Annual rows: " . count($yearRows) . "\n";
echo "Installment rows: " . count($installmentRows) . "\n";
echo "Total rows: {$rowCount}\n";
echo "Skipped unlinked: {$stats['unlinked_records']}\n";
echo "Skipped conflicting links: {$stats['conflicting_links']}\n";
echo "Skipped identity mismatches: {$stats['identity_mismatches']}\n";
echo "Preview hash: {$previewHash}\n";

if (!$execute) {
    echo "Dry run complete; no data changed.\n";
    exit(0);
}

$expectedCount = (int)($options['expected-count'] ?? -1);
$expectedHash = strtolower(trim((string)($options['expected-hash'] ?? '')));
$backupFile = (string)($options['backup-file'] ?? '');
$backupHash = strtolower(trim((string)($options['backup-sha256'] ?? '')));
if ($expectedCount !== $rowCount || !preg_match('/^[a-f0-9]{64}$/', $expectedHash) || !hash_equals($previewHash, $expectedHash)) {
    fwrite(STDERR, "Preview count/hash mismatch. Nothing was written.\n");
    exit(1);
}
if (!is_file($backupFile) || filesize($backupFile) < 1024 * 1024
    || !preg_match('/^[a-f0-9]{64}$/', $backupHash)
    || !hash_equals($backupHash, hash_file('sha256', $backupFile))) {
    fwrite(STDERR, "Verified SQL backup file/hash required. Nothing was written.\n");
    exit(1);
}

$yearUpsert = $conn->prepare("INSERT INTO fee_legacy_year_balances
    (institution_id, student_id, source_hash, source_record_index, legacy_roll_no,
     academic_year_no, annual_ceiling, recorded_paid, retained_credit, balance_amount)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), legacy_roll_no = VALUES(legacy_roll_no),
      annual_ceiling = VALUES(annual_ceiling), recorded_paid = VALUES(recorded_paid),
      retained_credit = VALUES(retained_credit), balance_amount = VALUES(balance_amount)");
$slotUpsert = $conn->prepare("INSERT INTO fee_legacy_installments
    (institution_id, student_id, source_hash, source_record_index, legacy_roll_no,
     installment_no, academic_year_no, legacy_date, challan_number, paid_flag,
     paid_amount, payment_date, payment_time, cashier_code)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), legacy_roll_no = VALUES(legacy_roll_no),
      academic_year_no = VALUES(academic_year_no), legacy_date = VALUES(legacy_date),
      challan_number = VALUES(challan_number), paid_flag = VALUES(paid_flag),
      paid_amount = VALUES(paid_amount), payment_date = VALUES(payment_date),
      payment_time = VALUES(payment_time), cashier_code = VALUES(cashier_code)");
if (!$yearUpsert || !$slotUpsert) throw new RuntimeException('Could not prepare snapshot writes.');

$conn->begin_transaction();
try {
    foreach ($yearRows as $row) {
        $yearUpsert->bind_param('iisisidddd', ...$row);
        $yearUpsert->execute();
    }
    foreach ($installmentRows as $row) {
        $slotUpsert->bind_param('iisisiissidsss', ...$row);
        $slotUpsert->execute();
    }
    if (!logAdminAction(
        $conn,
        $institutionId,
        'system-cli',
        'FOXPRO_FEE_EVIDENCE_SNAPSHOT_SYNC',
        "Imported {$rowCount} audit-only FoxPro fee evidence rows from {$sourceHash}; preview {$previewHash}"
    )) {
        throw new RuntimeException('Audit event could not be written.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Snapshot sync failed: {$e->getMessage()}\n");
    exit(1);
}

echo "Snapshot sync committed. Live invoices, payments, assignments, and ledgers were unchanged.\n";
