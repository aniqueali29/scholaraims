<?php
declare(strict_types=1);

/** Move verified duplicate-shell activity to the canonical FoxPro-backed student. */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'expected-count::', 'execute', 'help']);
if (isset($options['help'])) {
    echo "Usage: php tools/reassign_duplicate_student_activity.php --institution-id=ID [--expected-count=N --execute]\n";
    exit(0);
}
$institutionId = (int)($options['institution-id'] ?? 0);
$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : null;
$execute = isset($options['execute']);
if ($institutionId <= 0 || ($execute && ($expectedCount === null || $expectedCount < 1))) {
    fwrite(STDERR, "A valid institution is required; execute also requires --expected-count.\n");
    exit(2);
}

$pairs = [
    344 => 20360,
    696 => 20376,
    697 => 20377,
    699 => 20408,
    700 => 20420,
    701 => 20421,
    702 => 20422,
    751 => 20338,
    754 => 20345,
    758 => 20358,
    759 => 20361,
];
$tables = [
    'attendance' => true,
    'global_attendance' => true,
    'global_attendance_sms_logs' => true,
    'homework_submissions' => false,
    'quiz_attempts' => false,
    'sms_queue' => true,
];

function activityText(?string $value): string
{
    return strtoupper(trim(preg_replace('/\s+/', ' ', (string)$value) ?? ''));
}

function activityRoll(string $roll): string
{
    return preg_replace('/-0+(\d+)$/', '-$1', strtoupper(trim($roll))) ?? strtoupper(trim($roll));
}

function activityPhone(?string $value): string
{
    $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
    return str_starts_with($digits, '92') ? '0' . substr($digits, 2) : $digits;
}

$studentStmt = $conn->prepare('SELECT * FROM students WHERE institution_id = ? AND id IN (?, ?)');
$canonicalAdmissionStmt = $conn->prepare("SELECT COUNT(*) count FROM student_admissions WHERE institution_id = ? AND student_id = ? AND legacy_source = 'addmition.dbf'");
$activeInvoiceStmt = $conn->prepare("SELECT COUNT(*) count FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND status <> 'cancelled'");
$countScoped = [];
$countUnscoped = [];
foreach ($tables as $table => $scoped) {
    if ($scoped) {
        $countScoped[$table] = $conn->prepare("SELECT COUNT(*) count FROM `{$table}` WHERE institution_id = ? AND student_id = ?");
    } else {
        $countUnscoped[$table] = $conn->prepare("SELECT COUNT(*) count FROM `{$table}` t JOIN students s ON s.id=t.student_id WHERE s.institution_id = ? AND t.student_id = ?");
    }
}

$rowsByPair = [];
$totalRows = 0;
foreach ($pairs as $obsoleteId => $canonicalId) {
    $studentStmt->bind_param('iii', $institutionId, $obsoleteId, $canonicalId);
    $studentStmt->execute();
    $studentRows = $studentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $byId = [];
    foreach ($studentRows as $row) $byId[(int)$row['id']] = $row;
    $old = $byId[$obsoleteId] ?? null;
    $new = $byId[$canonicalId] ?? null;
    if (!$old || !$new || $old['status'] !== 'active' || $new['status'] !== 'active') {
        throw new RuntimeException("Student pair {$obsoleteId} -> {$canonicalId} is missing or inactive.");
    }

    $canonicalAdmissionStmt->bind_param('ii', $institutionId, $canonicalId);
    $canonicalAdmissionStmt->execute();
    if ((int)$canonicalAdmissionStmt->get_result()->fetch_assoc()['count'] !== 1) {
        throw new RuntimeException("Canonical FoxPro admission check failed for {$canonicalId}.");
    }
    $activeInvoiceStmt->bind_param('ii', $institutionId, $obsoleteId);
    $activeInvoiceStmt->execute();
    if ((int)$activeInvoiceStmt->get_result()->fetch_assoc()['count'] !== 0) {
        throw new RuntimeException("Obsolete student {$obsoleteId} still has an active financial record.");
    }
    $cnic = preg_replace('/\D+/', '', (string)$old['cnic']) ?? '';
    $sameIdentity = activityRoll((string)$old['roll_no']) === activityRoll((string)$new['roll_no'])
        && activityText($old['name']) === activityText($new['name'])
        && activityText($old['father_name']) === activityText($new['father_name'])
        && (int)$old['session_id'] === (int)$new['session_id']
        && (int)$old['technology_id'] === (int)$new['technology_id']
        && ((strlen($cnic) === 13 && trim((string)$old['cnic']) === trim((string)$new['cnic']))
            || (strlen(activityPhone($old['phone'])) >= 10 && activityPhone($old['phone']) === activityPhone($new['phone'])));
    if (!$sameIdentity) throw new RuntimeException("Identity check failed for {$obsoleteId} -> {$canonicalId}.");

    $counts = [];
    foreach ($tables as $table => $scoped) {
        $stmt = $scoped ? $countScoped[$table] : $countUnscoped[$table];
        $stmt->bind_param('ii', $institutionId, $obsoleteId);
        $stmt->execute();
        $counts[$table] = (int)$stmt->get_result()->fetch_assoc()['count'];
        $totalRows += $counts[$table];
    }
    $rowsByPair[] = ['roll' => activityRoll((string)$new['roll_no']), 'obsolete_id' => $obsoleteId, 'canonical_id' => $canonicalId, 'name' => $new['name'], 'rows' => array_filter($counts)];
}
$studentStmt->close();
$canonicalAdmissionStmt->close();
$activeInvoiceStmt->close();
foreach (array_merge($countScoped, $countUnscoped) as $stmt) $stmt->close();

$attendanceCollision = $conn->prepare('SELECT COUNT(*) count FROM attendance old_row JOIN attendance new_row ON new_row.institution_id=old_row.institution_id AND new_row.session_id<=>old_row.session_id AND new_row.student_id=? AND new_row.subject_id=old_row.subject_id AND new_row.date=old_row.date WHERE old_row.institution_id=? AND old_row.student_id=?');
$globalCollision = $conn->prepare('SELECT COUNT(*) count FROM global_attendance old_row JOIN global_attendance new_row ON new_row.student_id=? AND new_row.att_date=old_row.att_date WHERE old_row.institution_id=? AND old_row.student_id=?');
$homeworkCollision = $conn->prepare('SELECT COUNT(*) count FROM homework_submissions old_row JOIN homework_submissions new_row ON new_row.student_id=? AND new_row.homework_id=old_row.homework_id JOIN students s ON s.id=old_row.student_id WHERE s.institution_id=? AND old_row.student_id=?');
$quizCollision = $conn->prepare('SELECT COUNT(*) count FROM quiz_attempts old_row JOIN quiz_attempts new_row ON new_row.student_id=? AND new_row.quiz_id=old_row.quiz_id JOIN students s ON s.id=old_row.student_id WHERE s.institution_id=? AND old_row.student_id=?');
$collisions = 0;
foreach ($pairs as $obsoleteId => $canonicalId) {
    foreach ([$attendanceCollision, $globalCollision, $homeworkCollision, $quizCollision] as $stmt) {
        $stmt->bind_param('iii', $canonicalId, $institutionId, $obsoleteId);
        $stmt->execute();
        $collisions += (int)$stmt->get_result()->fetch_assoc()['count'];
    }
}
foreach ([$attendanceCollision, $globalCollision, $homeworkCollision, $quizCollision] as $stmt) $stmt->close();

echo "Duplicate-student activity reassignment\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\nInstitution: {$institutionId}\n";
echo 'Verified pairs: ' . count($rowsByPair) . "\nActivity rows: {$totalRows}\nUnique-key collisions: {$collisions}\n";
foreach ($rowsByPair as $pair) echo '  ' . json_encode($pair, JSON_UNESCAPED_SLASHES) . "\n";
if (!$execute) {
    echo "Dry-run complete. No data changed.\n";
    exit($collisions === 0 ? 0 : 1);
}
if ($totalRows !== $expectedCount || $collisions !== 0) {
    fwrite(STDERR, "Preconditions changed. Expected {$expectedCount} rows, found {$totalRows}; collisions {$collisions}. Nothing changed.\n");
    exit(1);
}

$backupFiles = glob(dirname(__DIR__) . '/backups/scholaraims_prod_backup_*.sql') ?: [];
usort($backupFiles, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
$databaseBackup = $backupFiles[0] ?? null;
if (!$databaseBackup || time() - filemtime($databaseBackup) > 86400 || filesize($databaseBackup) < 1048576) {
    fwrite(STDERR, "A production database backup newer than 24 hours is required.\n");
    exit(1);
}

$allIds = array_merge(array_keys($pairs), array_values($pairs));
$idList = implode(',', array_map('intval', $allIds));
$snapshot = ['created_at' => date(DATE_ATOM), 'database_backup' => basename($databaseBackup), 'pairs' => $rowsByPair, 'tables' => []];
$studentResult = $conn->query("SELECT * FROM students WHERE institution_id={$institutionId} AND id IN ({$idList}) ORDER BY id");
$snapshot['tables']['students'] = $studentResult->fetch_all(MYSQLI_ASSOC);
foreach ($tables as $table => $scoped) {
    $where = $scoped ? "institution_id={$institutionId} AND " : '';
    $result = $conn->query("SELECT * FROM `{$table}` WHERE {$where}student_id IN ({$idList}) ORDER BY id");
    if (!$result) throw new RuntimeException("Snapshot query failed for {$table}.");
    $snapshot['tables'][$table] = $result->fetch_all(MYSQLI_ASSOC);
}
$snapshotPath = dirname(__DIR__) . '/backups/duplicate_student_activity_' . date('Ymd_His') . '.json';
$snapshotJson = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($snapshotJson === false || file_put_contents($snapshotPath, $snapshotJson) === false) {
    fwrite(STDERR, "Could not write targeted backup.\n");
    exit(1);
}

$updates = [];
foreach ($tables as $table => $scoped) {
    $updates[$table] = $scoped
        ? $conn->prepare("UPDATE `{$table}` SET student_id=?, updated_at=updated_at WHERE institution_id=? AND student_id=?")
        : $conn->prepare("UPDATE `{$table}` row_to_move JOIN students old_student ON old_student.id=row_to_move.student_id AND old_student.institution_id=? JOIN students canonical_student ON canonical_student.id=? AND canonical_student.institution_id=? SET row_to_move.student_id=?, row_to_move.updated_at=row_to_move.updated_at WHERE row_to_move.student_id=?");
}

$financialFingerprint = static function(mysqli $db, int $tenantId): array {
    $invoice = $db->prepare('SELECT COUNT(*) row_count, COALESCE(SUM(total_amount), 0) total_amount, COALESCE(SUM(paid_amount), 0) paid_amount FROM fee_invoices WHERE institution_id = ?');
    $invoice->bind_param('i', $tenantId);
    $invoice->execute();
    $invoiceTotals = $invoice->get_result()->fetch_assoc();
    $invoice->close();

    $payment = $db->prepare("SELECT COUNT(*) row_count, COALESCE(SUM(amount), 0) total_amount FROM fee_payments WHERE institution_id = ? AND status = 'captured'");
    $payment->bind_param('i', $tenantId);
    $payment->execute();
    $paymentTotals = $payment->get_result()->fetch_assoc();
    $payment->close();

    return ['invoices' => $invoiceTotals, 'captured_payments' => $paymentTotals];
};
$financialBefore = $financialFingerprint($conn, $institutionId);

$moved = 0;
$conn->begin_transaction();
try {
    foreach ($rowsByPair as $pair) {
        $obsoleteId = (int)$pair['obsolete_id'];
        $canonicalId = (int)$pair['canonical_id'];
        foreach ($pair['rows'] as $table => $expectedRows) {
            if ($tables[$table]) {
                $updates[$table]->bind_param('iii', $canonicalId, $institutionId, $obsoleteId);
            } else {
                $updates[$table]->bind_param('iiiii', $institutionId, $canonicalId, $institutionId, $canonicalId, $obsoleteId);
            }
            $updates[$table]->execute();
            if ($updates[$table]->affected_rows !== $expectedRows) {
                throw new RuntimeException("{$table} moved {$updates[$table]->affected_rows}/{$expectedRows} rows for student {$obsoleteId}.");
            }
            $moved += $expectedRows;
        }
    }
    if ($moved !== $expectedCount) throw new RuntimeException("Moved {$moved}/{$expectedCount} activity rows.");
    $financialAfter = $financialFingerprint($conn, $institutionId);
    if ($financialAfter !== $financialBefore) {
        throw new RuntimeException('Financial fingerprint changed during non-financial activity reassignment.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    foreach ($updates as $stmt) $stmt->close();
}

$snapshotHash = hash_file('sha256', $snapshotPath);
logAdminAction($conn, $institutionId, 'system-cli', 'DUPLICATE_STUDENT_ACTIVITY_REASSIGNMENT', json_encode([
    'pairs' => count($pairs), 'moved_rows' => $moved,
    'snapshot_file' => basename($snapshotPath), 'snapshot_sha256' => $snapshotHash,
]));
echo "Moved activity rows: {$moved}\nSnapshot: {$snapshotPath}\nSnapshot SHA-256: {$snapshotHash}\n";
