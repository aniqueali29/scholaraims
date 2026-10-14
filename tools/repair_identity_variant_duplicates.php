<?php
declare(strict_types=1);

/** Retire manually verified pre-lifecycle duplicates whose identity text differs from FoxPro. */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once __DIR__ . '/StreamingDbfReader.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'source:', 'expected-count::', 'expected-activity::', 'execute', 'help']);
if (isset($options['help'])) {
    echo "Usage: php tools/repair_identity_variant_duplicates.php --institution-id=ID --source=addmition.dbf [--expected-count=N --expected-activity=N --execute]\n";
    exit(0);
}
$institutionId = (int)($options['institution-id'] ?? 0);
$source = (string)($options['source'] ?? '');
$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : null;
$expectedActivity = isset($options['expected-activity']) ? (int)$options['expected-activity'] : null;
$execute = isset($options['execute']);
if ($institutionId <= 0 || !is_file($source) || ($execute && ($expectedCount === null || $expectedActivity === null))) {
    fwrite(STDERR, "A valid institution/source is required; execute also requires both expected counts.\n");
    exit(2);
}

// Explicit forensic allowlist. The unrelated 26-SWT-1 pair is intentionally absent.
$pairs = [
    349 => [20394, 8276], 424 => [20477, 8557], 425 => [20484, 8585],
    426 => [20343, 8207], 427 => [20362, 8228], 434 => [20387, 8265],
    552 => [20425, 8342], 560 => [20382, 8257], 561 => [20418, 8329],
    566 => [20461, 8462], 595 => [20385, 8262], 631 => [20348, 8212],
    695 => [20365, 8233], 698 => [20386, 8264], 752 => [20339, 8203],
    753 => [20342, 8206], 755 => [20346, 8210], 756 => [20347, 8211],
    757 => [20350, 8214], 895 => [20450, 8432], 896 => [20463, 8472],
    897 => [20464, 8473],
];

function identityVariantRoll(string $roll): string
{
    return preg_replace('/-0+(\d+)$/', '-$1', strtoupper(trim($roll))) ?? strtoupper(trim($roll));
}

function identityVariantText(?string $value): string
{
    return strtoupper(trim(preg_replace('/\s+/', ' ', (string)$value) ?? ''));
}

$wantedRecords = [];
foreach ($pairs as [$canonicalId, $recordNo]) $wantedRecords[$recordNo] = true;
$sourceRows = [];
$reader = new StreamingDbfReader($source);
$reader->readRecords(static function(array $row, int $recordNo, bool $deleted) use (&$sourceRows, $wantedRecords): void {
    if (!$deleted && isset($wantedRecords[$recordNo])) $sourceRows[$recordNo] = $row;
}, true);
$reader->close();

$studentStmt = $conn->prepare('SELECT * FROM students WHERE institution_id = ? AND id IN (?, ?)');
$admissionStmt = $conn->prepare("SELECT * FROM student_admissions WHERE institution_id = ? AND student_id = ? AND status = 'active'");
$invoiceStmt = $conn->prepare("SELECT COUNT(*) count FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND status <> 'cancelled'");
$attendanceStmt = $conn->prepare('SELECT COUNT(*) count FROM attendance WHERE institution_id = ? AND student_id = ?');
$collisionStmt = $conn->prepare('SELECT COUNT(*) count FROM attendance old_row JOIN attendance new_row ON new_row.institution_id=old_row.institution_id AND new_row.session_id<=>old_row.session_id AND new_row.student_id=? AND new_row.subject_id=old_row.subject_id AND new_row.date=old_row.date WHERE old_row.institution_id=? AND old_row.student_id=?');
$dependencyTables = [];
$dependencyResult = $conn->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='student_id' AND TABLE_NAME NOT LIKE '\\\\_backup%' ORDER BY TABLE_NAME");
while ($row = $dependencyResult->fetch_assoc()) $dependencyTables[] = $row['TABLE_NAME'];
$allowedTables = ['attendance', 'fee_invoices', 'student_admissions', 'student_admission_roll_history', 'student_admission_status_history', 'student_fee_plan_assignments', 'student_promotion_history'];
$unscopedTables = ['homework_submissions', 'quiz_attempts', 'reg_submissions'];
$dependencyStatements = [];
foreach ($dependencyTables as $table) {
    if (in_array($table, $allowedTables, true)) continue;
    $dependencyStatements[$table] = in_array($table, $unscopedTables, true)
        ? $conn->prepare("SELECT COUNT(*) count FROM `{$table}` WHERE student_id = ?")
        : $conn->prepare("SELECT COUNT(*) count FROM `{$table}` WHERE institution_id = ? AND student_id = ?");
}

$verified = [];
$activityRows = 0;
foreach ($pairs as $obsoleteId => [$canonicalId, $recordNo]) {
    $studentStmt->bind_param('iii', $institutionId, $obsoleteId, $canonicalId);
    $studentStmt->execute();
    $students = [];
    foreach ($studentStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $student) $students[(int)$student['id']] = $student;
    $old = $students[$obsoleteId] ?? null;
    $canonical = $students[$canonicalId] ?? null;
    if (!$old || !$canonical || $old['status'] !== 'active' || $canonical['status'] !== 'active') {
        throw new RuntimeException("Student pair {$obsoleteId} -> {$canonicalId} is missing or inactive.");
    }
    if (identityVariantRoll((string)$old['roll_no']) !== identityVariantRoll((string)$canonical['roll_no'])
        || (int)$old['session_id'] !== (int)$canonical['session_id']
        || (int)$old['technology_id'] !== (int)$canonical['technology_id']) {
        throw new RuntimeException("Cohort identity changed for {$obsoleteId} -> {$canonicalId}.");
    }

    $admissions = [];
    foreach ([$obsoleteId, $canonicalId] as $studentId) {
        $admissionStmt->bind_param('ii', $institutionId, $studentId);
        $admissionStmt->execute();
        $admissions[$studentId] = $admissionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    if (count($admissions[$obsoleteId]) !== 1 || (string)$admissions[$obsoleteId][0]['legacy_source'] !== 'scholaraims_pre_lifecycle'
        || count($admissions[$canonicalId]) !== 1 || (string)$admissions[$canonicalId][0]['legacy_source'] !== 'addmition.dbf'
        || (int)$admissions[$canonicalId][0]['legacy_record_no'] !== $recordNo) {
        throw new RuntimeException("Admission provenance changed for {$obsoleteId} -> {$canonicalId}.");
    }
    $legacy = $sourceRows[$recordNo] ?? null;
    if (!$legacy
        || identityVariantRoll((string)($legacy['OLD_ROLL_N'] ?? '')) !== identityVariantRoll((string)$canonical['roll_no'])
        || identityVariantText($legacy['NAME'] ?? '') !== identityVariantText($canonical['name'])
        || identityVariantText($legacy['F_NAME'] ?? '') !== identityVariantText($canonical['father_name'])) {
        throw new RuntimeException("FoxPro source check failed for canonical student {$canonicalId}.");
    }

    foreach ([$obsoleteId, $canonicalId] as $studentId) {
        $image = strtolower(basename(trim((string)$students[$studentId]['student_image'])));
        if (!in_array($image, ['', 'placeholder.png', 'student_default.png', 'user-placeholder.png'], true)) {
            throw new RuntimeException("A real photo prevents automatic merge for student {$studentId}.");
        }
    }
    $invoiceStmt->bind_param('ii', $institutionId, $obsoleteId);
    $invoiceStmt->execute();
    if ((int)$invoiceStmt->get_result()->fetch_assoc()['count'] !== 0) {
        throw new RuntimeException("Obsolete student {$obsoleteId} has an active invoice.");
    }
    foreach ($dependencyStatements as $table => $stmt) {
        if (in_array($table, $unscopedTables, true)) $stmt->bind_param('i', $obsoleteId);
        else $stmt->bind_param('ii', $institutionId, $obsoleteId);
        $stmt->execute();
        if ((int)$stmt->get_result()->fetch_assoc()['count'] !== 0) {
            throw new RuntimeException("Unexpected {$table} dependency for obsolete student {$obsoleteId}.");
        }
    }
    $attendanceStmt->bind_param('ii', $institutionId, $obsoleteId);
    $attendanceStmt->execute();
    $attendanceRows = (int)$attendanceStmt->get_result()->fetch_assoc()['count'];
    $collisionStmt->bind_param('iii', $canonicalId, $institutionId, $obsoleteId);
    $collisionStmt->execute();
    if ((int)$collisionStmt->get_result()->fetch_assoc()['count'] !== 0) {
        throw new RuntimeException("Attendance collision for {$obsoleteId} -> {$canonicalId}.");
    }
    $activityRows += $attendanceRows;
    $verified[] = [
        'roll' => identityVariantRoll((string)$canonical['roll_no']),
        'obsolete_id' => $obsoleteId, 'canonical_id' => $canonicalId,
        'source_record' => $recordNo, 'attendance_rows' => $attendanceRows,
    ];
}

$studentStmt->close();
$admissionStmt->close();
$invoiceStmt->close();
$attendanceStmt->close();
$collisionStmt->close();
foreach ($dependencyStatements as $stmt) $stmt->close();

echo "Identity-variant duplicate repair\nMode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\nVerified pairs: " . count($verified) . "\nAttendance rows to move: {$activityRows}\n";
foreach ($verified as $pair) echo '  ' . json_encode($pair, JSON_UNESCAPED_SLASHES) . "\n";
if (!$execute) {
    echo "Dry-run complete. No data changed.\n";
    exit(0);
}
if (count($verified) !== $expectedCount || $activityRows !== $expectedActivity) {
    fwrite(STDERR, "Preconditions changed. Nothing changed.\n");
    exit(1);
}

$backupFiles = glob(dirname(__DIR__) . '/backups/scholaraims_prod_backup_*.sql') ?: [];
usort($backupFiles, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
$databaseBackup = $backupFiles[0] ?? null;
if (!$databaseBackup || time() - filemtime($databaseBackup) > 86400 || filesize($databaseBackup) < 1048576) {
    fwrite(STDERR, "A production database backup newer than 24 hours is required.\n");
    exit(1);
}

$allIds = array_merge(array_keys($pairs), array_map(static fn(array $pair): int => $pair[0], array_values($pairs)));
$idList = implode(',', array_map('intval', $allIds));
$snapshot = [
    'created_at' => date(DATE_ATOM), 'database_backup' => basename($databaseBackup),
    'source_sha256' => hash_file('sha256', $source), 'pairs' => $verified, 'tables' => [],
];
foreach (['students', 'student_admissions', 'student_fee_plan_assignments', 'student_admission_roll_history', 'student_admission_status_history', 'student_promotion_history', 'fee_invoices', 'attendance'] as $table) {
    $column = $table === 'students' ? 'id' : 'student_id';
    $result = $conn->query("SELECT * FROM `{$table}` WHERE institution_id={$institutionId} AND `{$column}` IN ({$idList}) ORDER BY id");
    if (!$result) throw new RuntimeException("Snapshot query failed for {$table}.");
    $snapshot['tables'][$table] = $result->fetch_all(MYSQLI_ASSOC);
}
$snapshotPath = dirname(__DIR__) . '/backups/identity_variant_duplicates_' . date('Ymd_His') . '.json';
$snapshotJson = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($snapshotJson === false || file_put_contents($snapshotPath, $snapshotJson) === false) {
    fwrite(STDERR, "Could not write targeted backup.\n");
    exit(1);
}

$financialFingerprint = static function(mysqli $db, int $tenantId): array {
    $invoice = $db->prepare('SELECT COUNT(*) row_count, COALESCE(SUM(total_amount),0) total_amount, COALESCE(SUM(paid_amount),0) paid_amount FROM fee_invoices WHERE institution_id=?');
    $invoice->bind_param('i', $tenantId);
    $invoice->execute();
    $invoiceTotals = $invoice->get_result()->fetch_assoc();
    $invoice->close();
    $payment = $db->prepare("SELECT COUNT(*) row_count, COALESCE(SUM(amount),0) total_amount FROM fee_payments WHERE institution_id=? AND status='captured'");
    $payment->bind_param('i', $tenantId);
    $payment->execute();
    $paymentTotals = $payment->get_result()->fetch_assoc();
    $payment->close();
    return ['invoices' => $invoiceTotals, 'captured_payments' => $paymentTotals];
};
$financialBefore = $financialFingerprint($conn, $institutionId);
$moveAttendance = $conn->prepare('UPDATE attendance SET student_id=? WHERE institution_id=? AND student_id=?');
$selectAdmissions = $conn->prepare("SELECT * FROM student_admissions WHERE institution_id=? AND student_id=? AND status='active' FOR UPDATE");
$insertHistory = $conn->prepare("INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, old_roll_number, new_roll_number, old_session_id, new_session_id, old_department_id, new_department_id, old_technology_id, new_technology_id, old_shift, new_shift, old_admission_type, new_admission_type, legacy_source, legacy_record_no) VALUES (?, ?, ?, 'cancel', 'active', 'cancelled', CURDATE(), ?, 'Verified identity-variant duplicate retirement; canonical FoxPro profile retained.', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?)");
$cancelAdmissions = $conn->prepare("UPDATE student_admissions SET status='cancelled', cancellation_date=CURDATE(), cancellation_reason=?, active_roll_unique=NULL WHERE institution_id=? AND student_id=? AND status='active'");
$retireAssignments = $conn->prepare("UPDATE student_fee_plan_assignments SET status='replaced', active_unique_key=NULL WHERE institution_id=? AND student_id=? AND status='active'");
$retireStudent = $conn->prepare("UPDATE students SET status='inactive' WHERE institution_id=? AND id=? AND status='active'");

$moved = 0;
$conn->begin_transaction();
try {
    foreach ($verified as $pair) {
        $obsoleteId = (int)$pair['obsolete_id'];
        $canonicalId = (int)$pair['canonical_id'];
        $recordNo = (int)$pair['source_record'];
        $expectedRows = (int)$pair['attendance_rows'];
        if ($expectedRows > 0) {
            $moveAttendance->bind_param('iii', $canonicalId, $institutionId, $obsoleteId);
            $moveAttendance->execute();
            if ($moveAttendance->affected_rows !== $expectedRows) throw new RuntimeException("Attendance move failed for {$obsoleteId}.");
            $moved += $expectedRows;
        }

        $selectAdmissions->bind_param('ii', $institutionId, $obsoleteId);
        $selectAdmissions->execute();
        $admissions = $selectAdmissions->get_result()->fetch_all(MYSQLI_ASSOC);
        if (count($admissions) !== 1) throw new RuntimeException("Active admission changed for {$obsoleteId}.");
        $admission = $admissions[0];
        $reason = "Duplicate identity variant superseded by canonical student {$canonicalId} / FoxPro record {$recordNo}";
        $admissionId = (int)$admission['id'];
        $roll = (string)$admission['roll_number'];
        $session = (int)$admission['academic_session_id'];
        $department = (int)$admission['department_id'];
        $technology = (int)$admission['technology_id'];
        $shift = (string)$admission['shift'];
        $type = (string)$admission['admission_type'];
        $insertHistory->bind_param('iiisssiiiiiissssi', $institutionId, $obsoleteId, $admissionId, $reason, $roll, $roll, $session, $session, $department, $department, $technology, $technology, $shift, $shift, $type, $type, $recordNo);
        $insertHistory->execute();
        if ($insertHistory->affected_rows !== 1) throw new RuntimeException("History insert failed for {$obsoleteId}.");
        $cancelAdmissions->bind_param('sii', $reason, $institutionId, $obsoleteId);
        $cancelAdmissions->execute();
        if ($cancelAdmissions->affected_rows !== 1) throw new RuntimeException("Admission retirement failed for {$obsoleteId}.");
        $retireAssignments->bind_param('ii', $institutionId, $obsoleteId);
        $retireAssignments->execute();
        $retireStudent->bind_param('ii', $institutionId, $obsoleteId);
        $retireStudent->execute();
        if ($retireStudent->affected_rows !== 1) throw new RuntimeException("Student retirement failed for {$obsoleteId}.");
    }
    if ($moved !== $expectedActivity) throw new RuntimeException("Moved {$moved}/{$expectedActivity} attendance rows.");
    if ($financialFingerprint($conn, $institutionId) !== $financialBefore) throw new RuntimeException('Financial fingerprint changed.');
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    foreach ([$moveAttendance, $selectAdmissions, $insertHistory, $cancelAdmissions, $retireAssignments, $retireStudent] as $stmt) $stmt->close();
}

$snapshotHash = hash_file('sha256', $snapshotPath);
logAdminAction($conn, $institutionId, 'system-cli', 'IDENTITY_VARIANT_DUPLICATE_RETIREMENT', json_encode([
    'retired_students' => count($verified), 'moved_attendance_rows' => $moved,
    'snapshot_file' => basename($snapshotPath), 'snapshot_sha256' => $snapshotHash,
]));
echo "Retired duplicate students: " . count($verified) . "\nMoved attendance rows: {$moved}\nFinancial rows changed: 0\n";
echo "Snapshot: {$snapshotPath}\nSnapshot SHA-256: {$snapshotHash}\n";
