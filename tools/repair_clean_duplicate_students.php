<?php
declare(strict_types=1);

/** Retire high-confidence duplicate student shells with no financial or operational activity. */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once __DIR__ . '/StreamingDbfReader.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'source:', 'expected-count::', 'execute', 'details', 'help']);
if (isset($options['help'])) {
    echo "Usage: php tools/repair_clean_duplicate_students.php --institution-id=ID --source=addmition.dbf [--expected-count=N --execute]\n";
    exit(0);
}
$institutionId = (int)($options['institution-id'] ?? 0);
$source = (string)($options['source'] ?? '');
$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : null;
$execute = isset($options['execute']);
$showDetails = isset($options['details']);
if ($institutionId <= 0 || !is_file($source) || ($execute && ($expectedCount === null || $expectedCount < 1))) {
    fwrite(STDERR, "A valid institution/source is required; execute also requires --expected-count.\n");
    exit(2);
}

function cleanDuplicateRoll(string $roll): string
{
    $roll = strtoupper(trim($roll));
    return preg_replace('/-0+(\d+)$/', '-$1', $roll) ?? $roll;
}

function cleanDuplicateText(?string $value): string
{
    return strtoupper(trim(preg_replace('/\s+/', ' ', (string)$value) ?? ''));
}

function cleanDuplicatePhone(?string $value): string
{
    $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
    return str_starts_with($digits, '92') ? '0' . substr($digits, 2) : $digits;
}

$studentStmt = $conn->prepare(
    "SELECT s.*,
            a.id AS foxpro_admission_id, a.legacy_record_no, a.roll_number AS foxpro_roll
     FROM students s
     LEFT JOIN student_admissions a
       ON a.institution_id = s.institution_id AND a.student_id = s.id
      AND a.legacy_source = 'addmition.dbf'
     WHERE s.institution_id = ? ORDER BY s.id"
);
$studentStmt->bind_param('i', $institutionId);
$studentStmt->execute();
$students = $studentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$studentStmt->close();

$groups = [];
foreach ($students as $student) {
    $key = cleanDuplicateRoll((string)$student['roll_no']);
    if ($key !== '') $groups[$key][] = $student;
}

$sourceRows = [];
$reader = new StreamingDbfReader($source);
$reader->readRecords(static function(array $row, int $recordNo, bool $deleted) use (&$sourceRows): void {
    if (!$deleted) $sourceRows[$recordNo] = $row;
}, true);
$reader->close();

$dependencyStmt = $conn->prepare(
    "SELECT TABLE_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'student_id'
       AND TABLE_NAME NOT LIKE '\\_backup%' ORDER BY TABLE_NAME"
);
$dependencyStmt->execute();
$allDependencyTables = array_column($dependencyStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'TABLE_NAME');
$dependencyStmt->close();
$allowedTables = [
    'fee_invoices', 'student_admissions', 'student_admission_roll_history',
    'student_admission_status_history', 'student_fee_plan_assignments',
    'student_promotion_history',
];

$countActiveInvoices = $conn->prepare("SELECT COUNT(*) count FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND status <> 'cancelled'");
$countDependency = [];
$unscopedStudentTables = ['homework_submissions', 'quiz_attempts', 'reg_submissions'];
foreach ($allDependencyTables as $table) {
    if (!in_array($table, $allowedTables, true)) {
        $sql = in_array($table, $unscopedStudentTables, true)
            ? "SELECT COUNT(*) count FROM `{$table}` WHERE student_id = ?"
            : "SELECT COUNT(*) count FROM `{$table}` WHERE institution_id = ? AND student_id = ?";
        $countDependency[$table] = $conn->prepare($sql);
    }
}

$candidates = [];
$excluded = ['identity' => 0, 'source' => 0, 'finance' => 0, 'dependency' => 0, 'photo' => 0];
$excludedDetails = ['identity' => [], 'dependency' => [], 'photo' => []];
foreach ($groups as $rollKey => $rows) {
    if (count($rows) !== 2) continue;
    $canonicalRows = array_values(array_filter($rows, static fn(array $row): bool => !empty($row['foxpro_admission_id'])));
    $obsoleteRows = array_values(array_filter($rows, static fn(array $row): bool => empty($row['foxpro_admission_id'])));
    if (count($canonicalRows) !== 1 || count($obsoleteRows) !== 1) continue;
    $canonical = $canonicalRows[0];
    $obsolete = $obsoleteRows[0];
    if ($obsolete['status'] !== 'active' || $canonical['status'] !== 'active') continue;

    $cnicDigits = preg_replace('/\D+/', '', (string)$obsolete['cnic']) ?? '';
    $sameStrongIdentity = cleanDuplicateText($obsolete['name']) === cleanDuplicateText($canonical['name'])
        && cleanDuplicateText($obsolete['father_name']) === cleanDuplicateText($canonical['father_name'])
        && (int)$obsolete['session_id'] === (int)$canonical['session_id']
        && (int)$obsolete['technology_id'] === (int)$canonical['technology_id']
        && ((strlen($cnicDigits) === 13 && trim((string)$obsolete['cnic']) === trim((string)$canonical['cnic']))
            || (strlen(cleanDuplicatePhone($obsolete['phone'])) >= 10
                && cleanDuplicatePhone($obsolete['phone']) === cleanDuplicatePhone($canonical['phone'])));
    if (!$sameStrongIdentity) {
        $excluded['identity']++;
        $obsoleteId = (int)$obsolete['id'];
        $countActiveInvoices->bind_param('ii', $institutionId, $obsoleteId);
        $countActiveInvoices->execute();
        $identityActiveInvoices = (int)$countActiveInvoices->get_result()->fetch_assoc()['count'];
        $identityDependencies = [];
        foreach ($countDependency as $table => $stmt) {
            if (in_array($table, $unscopedStudentTables, true)) {
                $stmt->bind_param('i', $obsoleteId);
            } else {
                $stmt->bind_param('ii', $institutionId, $obsoleteId);
            }
            $stmt->execute();
            $count = (int)$stmt->get_result()->fetch_assoc()['count'];
            if ($count > 0) $identityDependencies[$table] = $count;
        }
        $excludedDetails['identity'][] = [
            'roll' => $rollKey,
            'obsolete_id' => $obsoleteId,
            'canonical_id' => (int)$canonical['id'],
            'active_invoices' => $identityActiveInvoices,
            'dependencies' => $identityDependencies,
            'images' => ['obsolete' => $obsolete['student_image'], 'canonical' => $canonical['student_image']],
            'obsolete' => [
                'name' => $obsolete['name'], 'father_name' => $obsolete['father_name'],
                'cnic' => $obsolete['cnic'], 'phone' => $obsolete['phone'],
                'session_id' => (int)$obsolete['session_id'], 'technology_id' => (int)$obsolete['technology_id'],
            ],
            'canonical' => [
                'name' => $canonical['name'], 'father_name' => $canonical['father_name'],
                'cnic' => $canonical['cnic'], 'phone' => $canonical['phone'],
                'session_id' => (int)$canonical['session_id'], 'technology_id' => (int)$canonical['technology_id'],
            ],
        ];
        continue;
    }

    $recordNo = (int)$canonical['legacy_record_no'];
    $legacy = $sourceRows[$recordNo] ?? null;
    if (!$legacy
        || cleanDuplicateText($legacy['NAME'] ?? '') !== cleanDuplicateText($canonical['name'])
        || cleanDuplicateText($legacy['F_NAME'] ?? '') !== cleanDuplicateText($canonical['father_name'])
        || cleanDuplicateRoll((string)($legacy['OLD_ROLL_N'] ?? '')) !== $rollKey) {
        $excluded['source']++;
        continue;
    }

    $obsoleteId = (int)$obsolete['id'];
    $countActiveInvoices->bind_param('ii', $institutionId, $obsoleteId);
    $countActiveInvoices->execute();
    if ((int)$countActiveInvoices->get_result()->fetch_assoc()['count'] > 0) {
        $excluded['finance']++;
        continue;
    }

    $dependencies = [];
    foreach ($countDependency as $table => $stmt) {
        if (in_array($table, $unscopedStudentTables, true)) {
            $stmt->bind_param('i', $obsoleteId);
        } else {
            $stmt->bind_param('ii', $institutionId, $obsoleteId);
        }
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_assoc()['count'];
        if ($count > 0) $dependencies[$table] = $count;
    }
    if ($dependencies) {
        $excluded['dependency']++;
        $excludedDetails['dependency'][] = [
            'roll' => $rollKey,
            'obsolete_id' => $obsoleteId,
            'canonical_id' => (int)$canonical['id'],
            'name' => $canonical['name'],
            'dependencies' => $dependencies,
        ];
        continue;
    }

    $oldImage = trim((string)$obsolete['student_image']);
    $newImage = trim((string)$canonical['student_image']);
    $placeholderImages = ['', 'placeholder.png', 'student_default.png', 'user-placeholder.png'];
    if (!in_array(strtolower(basename($oldImage)), $placeholderImages, true)
        && in_array(strtolower(basename($newImage)), $placeholderImages, true)) {
        $excluded['photo']++;
        $excludedDetails['photo'][] = [
            'roll' => $rollKey,
            'obsolete_id' => $obsoleteId,
            'canonical_id' => (int)$canonical['id'],
            'name' => $canonical['name'],
            'photo' => $oldImage,
        ];
        continue;
    }

    $candidates[] = [
        'roll' => $rollKey,
        'obsolete_id' => $obsoleteId,
        'canonical_id' => (int)$canonical['id'],
        'source_record' => $recordNo,
        'name' => $canonical['name'],
    ];
}
$countActiveInvoices->close();
foreach ($countDependency as $stmt) $stmt->close();

echo "Clean duplicate-student retirement\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\n";
echo 'Verified clean candidates: ' . count($candidates) . "\n";
echo 'Excluded: ' . json_encode($excluded) . "\n";
foreach (array_slice($candidates, 0, 15) as $candidate) {
    echo "  {$candidate['roll']}: {$candidate['obsolete_id']} -> {$candidate['canonical_id']} ({$candidate['name']})\n";
}
if ($showDetails) {
    foreach ($excludedDetails as $reason => $details) {
        foreach ($details as $detail) {
            echo '  ' . strtoupper($reason) . ': ' . json_encode($detail, JSON_UNESCAPED_SLASHES) . "\n";
        }
    }
}
if (!$execute) {
    echo "Dry-run complete. No data changed.\n";
    exit(0);
}
if (count($candidates) !== $expectedCount) {
    fwrite(STDERR, "Candidate count changed. Expected {$expectedCount}, found " . count($candidates) . ". Nothing changed.\n");
    exit(1);
}

$backupFiles = glob(dirname(__DIR__) . '/backups/scholaraims_prod_backup_*.sql') ?: [];
usort($backupFiles, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
$databaseBackup = $backupFiles[0] ?? null;
if (!$databaseBackup || time() - filemtime($databaseBackup) > 86400 || filesize($databaseBackup) < 1048576) {
    fwrite(STDERR, "A production database backup newer than 24 hours is required.\n");
    exit(1);
}

$obsoleteIds = array_column($candidates, 'obsolete_id');
$canonicalIds = array_column($candidates, 'canonical_id');
$allIds = array_merge($obsoleteIds, $canonicalIds);
$idList = implode(',', array_map('intval', $allIds));
$snapshot = [
    'created_at' => date(DATE_ATOM),
    'database_backup' => basename($databaseBackup),
    'source_sha256' => hash_file('sha256', $source),
    'candidates' => $candidates,
    'tables' => [],
];
foreach (['students', 'student_admissions', 'student_fee_plan_assignments', 'student_admission_roll_history', 'student_admission_status_history', 'student_promotion_history', 'fee_invoices'] as $table) {
    $column = $table === 'students' ? 'id' : 'student_id';
    $result = $conn->query("SELECT * FROM `{$table}` WHERE institution_id = {$institutionId} AND `{$column}` IN ({$idList}) ORDER BY id");
    if (!$result) throw new RuntimeException("Snapshot query failed for {$table}.");
    $snapshot['tables'][$table] = $result->fetch_all(MYSQLI_ASSOC);
}
$snapshotPath = dirname(__DIR__) . '/backups/clean_duplicate_students_' . date('Ymd_His') . '.json';
$snapshotJson = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($snapshotJson === false || file_put_contents($snapshotPath, $snapshotJson) === false) {
    fwrite(STDERR, "Could not write targeted backup.\n");
    exit(1);
}

$selectAdmissions = $conn->prepare("SELECT * FROM student_admissions WHERE institution_id = ? AND student_id = ? AND status = 'active' FOR UPDATE");
$insertHistory = $conn->prepare("INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, old_roll_number, new_roll_number, old_session_id, new_session_id, old_department_id, new_department_id, old_technology_id, new_technology_id, old_shift, new_shift, old_admission_type, new_admission_type, legacy_source, legacy_record_no) VALUES (?, ?, ?, 'cancel', 'active', 'cancelled', CURDATE(), ?, 'Verified clean duplicate retirement; all historical rows preserved.', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?)");
$cancelAdmissions = $conn->prepare("UPDATE student_admissions SET status='cancelled', cancellation_date=CURDATE(), cancellation_reason=?, active_roll_unique=NULL WHERE institution_id=? AND student_id=? AND status='active'");
$retireAssignments = $conn->prepare("UPDATE student_fee_plan_assignments SET status='replaced', active_unique_key=NULL WHERE institution_id=? AND student_id=? AND status='active'");
$retireStudent = $conn->prepare("UPDATE students SET status='inactive' WHERE institution_id=? AND id=? AND status='active'");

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

$conn->begin_transaction();
try {
    foreach ($candidates as $candidate) {
        $obsoleteId = (int)$candidate['obsolete_id'];
        $canonicalId = (int)$candidate['canonical_id'];
        $recordNo = (int)$candidate['source_record'];
        $reason = "Duplicate identity superseded by canonical student {$canonicalId} / FoxPro record {$recordNo}";

        $selectAdmissions->bind_param('ii', $institutionId, $obsoleteId);
        $selectAdmissions->execute();
        $admissions = $selectAdmissions->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$admissions) throw new RuntimeException("No active admission for obsolete student {$obsoleteId}.");
        foreach ($admissions as $admission) {
            $admissionId = (int)$admission['id'];
            $roll = (string)$admission['roll_number'];
            $session = (int)$admission['academic_session_id'];
            $department = (int)$admission['department_id'];
            $technology = (int)$admission['technology_id'];
            $shift = (string)$admission['shift'];
            $type = (string)$admission['admission_type'];
            $insertHistory->bind_param('iiisssiiiiiissssi', $institutionId, $obsoleteId, $admissionId, $reason, $roll, $roll, $session, $session, $department, $department, $technology, $technology, $shift, $shift, $type, $type, $recordNo);
            $insertHistory->execute();
            if ($insertHistory->affected_rows !== 1) throw new RuntimeException("History insert failed for student {$obsoleteId}.");
        }
        $cancelAdmissions->bind_param('sii', $reason, $institutionId, $obsoleteId);
        $cancelAdmissions->execute();
        if ($cancelAdmissions->affected_rows !== count($admissions)) throw new RuntimeException("Admission retirement failed for student {$obsoleteId}.");
        $retireAssignments->bind_param('ii', $institutionId, $obsoleteId);
        $retireAssignments->execute();
        $retireStudent->bind_param('ii', $institutionId, $obsoleteId);
        $retireStudent->execute();
        if ($retireStudent->affected_rows !== 1) throw new RuntimeException("Student retirement failed for {$obsoleteId}.");
    }
    $financialAfter = $financialFingerprint($conn, $institutionId);
    if ($financialAfter !== $financialBefore) {
        throw new RuntimeException('Financial fingerprint changed during duplicate-student retirement.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    $selectAdmissions->close();
    $insertHistory->close();
    $cancelAdmissions->close();
    $retireAssignments->close();
    $retireStudent->close();
}

$snapshotHash = hash_file('sha256', $snapshotPath);
logAdminAction($conn, $institutionId, 'system-cli', 'CLEAN_DUPLICATE_STUDENT_RETIREMENT', json_encode([
    'retired_students' => count($candidates),
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));
echo 'Retired duplicate shells: ' . count($candidates) . "\n";
echo "Financial rows changed: 0\n";
echo "Snapshot: {$snapshotPath}\nSnapshot SHA-256: {$snapshotHash}\n";
