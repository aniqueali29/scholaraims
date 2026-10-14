<?php
declare(strict_types=1);

/**
 * Retire a verified duplicate student without moving or deleting financial history.
 * Dry-run is the default; execute is fail-closed and requires exact record IDs.
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once __DIR__ . '/StreamingDbfReader.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', [
    'institution-id:', 'obsolete-id:', 'canonical-id:', 'invoice-id:',
    'source:', 'source-record:', 'execute', 'help',
]);
if (isset($options['help'])) {
    echo "Usage: php tools/repair_duplicate_student_conflict.php --institution-id=ID --obsolete-id=ID --canonical-id=ID --invoice-id=ID --source=addmition.dbf --source-record=N [--execute]\n";
    exit(0);
}

$institutionId = (int)($options['institution-id'] ?? 0);
$obsoleteId = (int)($options['obsolete-id'] ?? 0);
$canonicalId = (int)($options['canonical-id'] ?? 0);
$invoiceId = (int)($options['invoice-id'] ?? 0);
$source = (string)($options['source'] ?? '');
$sourceRecord = (int)($options['source-record'] ?? 0);
$execute = isset($options['execute']);
if (min($institutionId, $obsoleteId, $canonicalId, $invoiceId, $sourceRecord) <= 0 || !is_file($source)) {
    fwrite(STDERR, "All IDs and a valid --source file are required.\n");
    exit(2);
}
if ($obsoleteId === $canonicalId) {
    fwrite(STDERR, "Obsolete and canonical IDs must differ.\n");
    exit(2);
}

function normalizedDuplicateRoll(string $roll): string
{
    $roll = strtoupper(trim($roll));
    return preg_replace('/-0+(\d+)$/', '-$1', $roll) ?? $roll;
}

function normalizedDuplicateText(?string $value): string
{
    return strtoupper(trim(preg_replace('/\s+/', ' ', (string)$value) ?? ''));
}

function fetchDuplicateRow(mysqli $conn, string $table, int $institutionId, int $id): ?array
{
    $stmt = $conn->prepare("SELECT * FROM `{$table}` WHERE institution_id = ? AND id = ?");
    $stmt->bind_param('ii', $institutionId, $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
}

function fetchDuplicateRows(mysqli $conn, string $table, string $column, int $institutionId, array $ids): array
{
    $stmt = $conn->prepare("SELECT * FROM `{$table}` WHERE institution_id = ? AND `{$column}` IN (?, ?) ORDER BY id");
    $stmt->bind_param('iii', $institutionId, $ids[0], $ids[1]);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

$obsolete = fetchDuplicateRow($conn, 'students', $institutionId, $obsoleteId);
$canonical = fetchDuplicateRow($conn, 'students', $institutionId, $canonicalId);
$invoice = fetchDuplicateRow($conn, 'fee_invoices', $institutionId, $invoiceId);
if (!$obsolete || !$canonical || !$invoice) {
    fwrite(STDERR, "A requested student or invoice was not found in the institution.\n");
    exit(1);
}

$identityMatches = normalizedDuplicateText($obsolete['name']) === normalizedDuplicateText($canonical['name'])
    && normalizedDuplicateText($obsolete['father_name']) === normalizedDuplicateText($canonical['father_name'])
    && trim((string)$obsolete['cnic']) !== ''
    && trim((string)$obsolete['cnic']) === trim((string)$canonical['cnic'])
    && normalizedDuplicateRoll((string)$obsolete['roll_no']) === normalizedDuplicateRoll((string)$canonical['roll_no'])
    && (int)$obsolete['session_id'] === (int)$canonical['session_id']
    && (int)$obsolete['technology_id'] === (int)$canonical['technology_id'];
if (!$identityMatches) {
    fwrite(STDERR, "Identity evidence does not match exactly. Nothing changed.\n");
    exit(1);
}

$canonicalAdmissionStmt = $conn->prepare(
    "SELECT * FROM student_admissions
     WHERE institution_id = ? AND student_id = ? AND legacy_source = 'addmition.dbf' AND legacy_record_no = ?
     ORDER BY id DESC LIMIT 1"
);
$canonicalAdmissionStmt->bind_param('iii', $institutionId, $canonicalId, $sourceRecord);
$canonicalAdmissionStmt->execute();
$canonicalAdmission = $canonicalAdmissionStmt->get_result()->fetch_assoc() ?: null;
$canonicalAdmissionStmt->close();
if (!$canonicalAdmission) {
    fwrite(STDERR, "Canonical student is not linked to the expected FoxPro admission.\n");
    exit(1);
}

$sourceRow = null;
$reader = new StreamingDbfReader($source);
$reader->readRecords(static function(array $row, int $recordNo, bool $deleted) use (&$sourceRow, $sourceRecord): void {
    if ($recordNo === $sourceRecord) {
        $sourceRow = ['record' => $row, 'deleted' => $deleted];
    }
}, true);
$reader->close();
if (!$sourceRow || $sourceRow['deleted']) {
    fwrite(STDERR, "Expected active FoxPro source record was not found.\n");
    exit(1);
}
$legacy = $sourceRow['record'];
if (normalizedDuplicateText($legacy['NAME'] ?? '') !== normalizedDuplicateText($canonical['name'])
    || normalizedDuplicateText($legacy['F_NAME'] ?? '') !== normalizedDuplicateText($canonical['father_name'])
    || trim((string)($legacy['CNIC'] ?? '')) !== trim((string)$canonical['cnic'])
    || normalizedDuplicateRoll((string)($legacy['OLD_ROLL_N'] ?? '')) !== normalizedDuplicateRoll((string)$canonical['roll_no'])) {
    fwrite(STDERR, "FoxPro identity does not match the canonical student. Nothing changed.\n");
    exit(1);
}

$paymentStmt = $conn->prepare('SELECT COUNT(*) count, COALESCE(SUM(amount), 0) amount FROM fee_payments WHERE institution_id = ? AND student_id = ? AND status = \'captured\'');
$paymentStmt->bind_param('ii', $institutionId, $obsoleteId);
$paymentStmt->execute();
$obsoletePayments = $paymentStmt->get_result()->fetch_assoc();
$paymentStmt->close();

$invoicePaymentStmt = $conn->prepare('SELECT COUNT(*) count FROM fee_payments WHERE institution_id = ? AND invoice_id = ?');
$invoicePaymentStmt->bind_param('ii', $institutionId, $invoiceId);
$invoicePaymentStmt->execute();
$invoicePaymentCount = (int)($invoicePaymentStmt->get_result()->fetch_assoc()['count'] ?? 0);
$invoicePaymentStmt->close();

$invoiceSafe = (int)$invoice['student_id'] === $obsoleteId
    && (float)$invoice['paid_amount'] === 0.0
    && in_array((string)$invoice['status'], ['unpaid', 'overdue'], true)
    && $invoicePaymentCount === 0;
if ((int)$obsoletePayments['count'] !== 0 || !$invoiceSafe) {
    fwrite(STDERR, "The obsolete student or target invoice has payment history. Nothing changed.\n");
    exit(1);
}

$allowedDependencies = [
    'fee_invoices', 'student_admissions', 'student_admission_roll_history',
    'student_admission_status_history', 'student_fee_plan_assignments',
    'student_promotion_history',
];
$dependencyStmt = $conn->prepare(
    "SELECT TABLE_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'student_id'
       AND TABLE_NAME NOT LIKE '\\_backup%' ORDER BY TABLE_NAME"
);
$dependencyStmt->execute();
$dependencyTables = $dependencyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$dependencyStmt->close();
$unexpected = [];
foreach ($dependencyTables as $dependencyTable) {
    $table = (string)$dependencyTable['TABLE_NAME'];
    if (in_array($table, $allowedDependencies, true)) continue;
    $stmt = $conn->prepare("SELECT COUNT(*) count FROM `{$table}` WHERE student_id = ?");
    $stmt->bind_param('i', $obsoleteId);
    $stmt->execute();
    $count = (int)($stmt->get_result()->fetch_assoc()['count'] ?? 0);
    $stmt->close();
    if ($count > 0) $unexpected[$table] = $count;
}
if ($unexpected) {
    fwrite(STDERR, 'Unexpected dependent records found: ' . json_encode($unexpected) . "\nNothing changed.\n");
    exit(1);
}

$obsoleteAdmissionStmt = $conn->prepare("SELECT * FROM student_admissions WHERE institution_id = ? AND student_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
$obsoleteAdmissionStmt->bind_param('ii', $institutionId, $obsoleteId);
$obsoleteAdmissionStmt->execute();
$obsoleteAdmission = $obsoleteAdmissionStmt->get_result()->fetch_assoc() ?: null;
$obsoleteAdmissionStmt->close();
if (!$obsoleteAdmission) {
    fwrite(STDERR, "No active obsolete admission was found. Nothing changed.\n");
    exit(1);
}

echo "Verified duplicate-student conflict repair\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Obsolete: {$obsoleteId} / {$obsolete['roll_no']} / {$obsolete['name']}\n";
echo "Canonical: {$canonicalId} / {$canonical['roll_no']} / {$canonical['name']}\n";
echo "FoxPro record: {$sourceRecord}; concession={$legacy['CONCESSION']}; first-year amount={$legacy['AMOUNTA1']}\n";
echo "Target invoice: {$invoiceId}; amount={$invoice['total_amount']}; paid={$invoice['paid_amount']}; status={$invoice['status']}\n";
echo "Action: cancel untouched invoice, retire obsolete assignments/admission/student; preserve every row.\n";
if (!$execute) {
    echo "Dry-run complete. No data changed.\n";
    exit(0);
}

$backupFiles = glob(dirname(__DIR__) . '/backups/scholaraims_prod_backup_*.sql') ?: [];
usort($backupFiles, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
$databaseBackup = $backupFiles[0] ?? null;
if (!$databaseBackup || (time() - filemtime($databaseBackup)) > 86400 || filesize($databaseBackup) < 1048576) {
    fwrite(STDERR, "A production database backup newer than 24 hours is required.\n");
    exit(1);
}

$snapshot = [
    'created_at' => date(DATE_ATOM),
    'source' => ['path' => realpath($source), 'sha256' => hash_file('sha256', $source), 'record' => $sourceRecord, 'data' => $legacy],
    'database_backup' => basename($databaseBackup),
    'students' => [$obsolete, $canonical],
    'admissions' => fetchDuplicateRows($conn, 'student_admissions', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
    'assignments' => fetchDuplicateRows($conn, 'student_fee_plan_assignments', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
    'invoices' => fetchDuplicateRows($conn, 'fee_invoices', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
    'invoice_items' => fetchDuplicateRows($conn, 'fee_invoice_items', 'invoice_id', $institutionId, [$invoiceId, $invoiceId]),
    'payments' => fetchDuplicateRows($conn, 'fee_payments', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
    'roll_history' => fetchDuplicateRows($conn, 'student_admission_roll_history', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
    'status_history' => fetchDuplicateRows($conn, 'student_admission_status_history', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
    'promotion_history' => fetchDuplicateRows($conn, 'student_promotion_history', 'student_id', $institutionId, [$obsoleteId, $canonicalId]),
];
$backupDir = dirname(__DIR__) . '/backups';
$snapshotPath = $backupDir . '/duplicate_student_conflict_' . date('Ymd_His') . '.json';
$json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($json === false || file_put_contents($snapshotPath, $json) === false) {
    fwrite(STDERR, "Could not write the targeted backup.\n");
    exit(1);
}

$reason = "Duplicate identity superseded by canonical student {$canonicalId} / FoxPro record {$sourceRecord}";
$conn->begin_transaction();
try {
    $cancelInvoice = $conn->prepare("UPDATE fee_invoices SET status = 'cancelled' WHERE institution_id = ? AND id = ? AND student_id = ? AND paid_amount = 0 AND status IN ('unpaid','overdue')");
    $cancelInvoice->bind_param('iii', $institutionId, $invoiceId, $obsoleteId);
    $cancelInvoice->execute();
    if ($cancelInvoice->affected_rows !== 1) throw new RuntimeException('Invoice changed after review.');
    $cancelInvoice->close();

    $retireAssignments = $conn->prepare("UPDATE student_fee_plan_assignments SET status = 'replaced', active_unique_key = NULL WHERE institution_id = ? AND student_id = ? AND status = 'active'");
    $retireAssignments->bind_param('ii', $institutionId, $obsoleteId);
    $retireAssignments->execute();
    $retireAssignments->close();

    $cancelAdmission = $conn->prepare("UPDATE student_admissions SET status = 'cancelled', cancellation_date = CURDATE(), cancellation_reason = ?, active_roll_unique = NULL WHERE institution_id = ? AND id = ? AND student_id = ? AND status = 'active'");
    $obsoleteAdmissionId = (int)$obsoleteAdmission['id'];
    $cancelAdmission->bind_param('siii', $reason, $institutionId, $obsoleteAdmissionId, $obsoleteId);
    $cancelAdmission->execute();
    if ($cancelAdmission->affected_rows !== 1) throw new RuntimeException('Admission changed after review.');
    $cancelAdmission->close();

    $history = $conn->prepare("INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, old_roll_number, new_roll_number, old_session_id, new_session_id, old_department_id, new_department_id, old_technology_id, new_technology_id, old_shift, new_shift, old_admission_type, new_admission_type, legacy_source, legacy_record_no) VALUES (?, ?, ?, 'cancel', 'active', 'cancelled', CURDATE(), ?, 'Verified duplicate-student reconciliation; financial rows preserved.', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?)");
    $roll = (string)$obsoleteAdmission['roll_number'];
    $session = (int)$obsoleteAdmission['academic_session_id'];
    $department = (int)$obsoleteAdmission['department_id'];
    $technology = (int)$obsoleteAdmission['technology_id'];
    $shift = (string)$obsoleteAdmission['shift'];
    $admissionType = (string)$obsoleteAdmission['admission_type'];
    $history->bind_param('iiisssiiiiiissssi', $institutionId, $obsoleteId, $obsoleteAdmissionId, $reason, $roll, $roll, $session, $session, $department, $department, $technology, $technology, $shift, $shift, $admissionType, $admissionType, $sourceRecord);
    $history->execute();
    if ($history->affected_rows !== 1) throw new RuntimeException('Status-history insert failed.');
    $history->close();

    $retireStudent = $conn->prepare("UPDATE students SET status = 'inactive' WHERE institution_id = ? AND id = ? AND status = 'active'");
    $retireStudent->bind_param('ii', $institutionId, $obsoleteId);
    $retireStudent->execute();
    if ($retireStudent->affected_rows !== 1) throw new RuntimeException('Student changed after review.');
    $retireStudent->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
}

$snapshotHash = hash_file('sha256', $snapshotPath);
logAdminAction($conn, $institutionId, 'system-cli', 'DUPLICATE_STUDENT_RECONCILIATION', json_encode([
    'obsolete_student_id' => $obsoleteId,
    'canonical_student_id' => $canonicalId,
    'cancelled_invoice_id' => $invoiceId,
    'source_record' => $sourceRecord,
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));

echo "Repair committed. No financial row was deleted or reassigned.\n";
echo 'Snapshot: ' . $snapshotPath . "\n";
echo 'Snapshot SHA-256: ' . $snapshotHash . "\n";
