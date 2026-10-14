<?php
declare(strict_types=1);

/**
 * Backfill real FoxPro REM values into matched ScholarAIMS admission records.
 *
 * Dry-run:
 *   php tools/backfill_foxpro_admission_remarks.php --institution-id=1 --source=C:\path\addmition.dbf
 * Execute:
 *   php tools/backfill_foxpro_admission_remarks.php --institution-id=1 --source=C:\path\addmition.dbf --expected-count=N --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/StreamingDbfReader.php';

$options = getopt('', ['institution-id:', 'source:', 'expected-count::', 'execute']);
$institutionId = (int)($options['institution-id'] ?? 0);
$source = (string)($options['source'] ?? '');
$execute = isset($options['execute']);
$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : null;

if ($institutionId <= 0 || !is_file($source)) {
    fwrite(STDERR, "A positive --institution-id and valid --source addmition.dbf are required.\n");
    exit(1);
}

$sourceRemarks = [];
$reader = new StreamingDbfReader($source);
$stats = $reader->readRecords(function(array $record, int $recordNo, bool $deleted) use (&$sourceRemarks): void {
    if ($deleted) {
        return;
    }
    $rawRemark = str_replace("\0", '', trim((string)($record['REM'] ?? '')));
    $remark = mb_substr(mb_convert_encoding($rawRemark, 'UTF-8', 'Windows-1252'), 0, 2000);
    if ($remark !== '') {
        $sourceRemarks[$recordNo] = [
            'clean' => $remark,
            'lossy' => mb_substr(mb_convert_encoding($rawRemark, 'UTF-8', 'UTF-8'), 0, 2000),
        ];
    }
}, true);
$reader->close();

$stmt = $conn->prepare("SELECT id, student_id, legacy_record_no, remarks FROM student_admissions WHERE institution_id = ? AND legacy_source = 'addmition.dbf' AND legacy_record_no IS NOT NULL ORDER BY id");
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$updates = [];
$alreadyCurrent = 0;
$conflicts = [];
foreach ($rows as $row) {
    $recordNo = (int)$row['legacy_record_no'];
    if (!isset($sourceRemarks[$recordNo])) {
        continue;
    }
    $sourceRemark = $sourceRemarks[$recordNo]['clean'];
    $lossySourceRemark = $sourceRemarks[$recordNo]['lossy'];
    $currentRemark = trim((string)($row['remarks'] ?? ''));
    if ($currentRemark === $sourceRemark) {
        $alreadyCurrent++;
        continue;
    }
    $isMigrationNote = $currentRemark === ''
        || str_starts_with($currentRemark, 'AR-G2R restored from FoxPro source record ')
        || str_starts_with($currentRemark, 'Legacy FoxPro SNO:')
        || str_starts_with($currentRemark, 'Initial baseline admission backfill')
        || str_starts_with($currentRemark, 'Imported from FoxPro record ')
        || $currentRemark === $lossySourceRemark;
    if (!$isMigrationNote) {
        $conflicts[] = ['id' => (int)$row['id'], 'record' => $recordNo, 'remarks' => $currentRemark];
        continue;
    }
    $updates[] = [
        'id' => (int)$row['id'],
        'student_id' => (int)$row['student_id'],
        'record' => $recordNo,
        'before' => $currentRemark,
        'after' => $sourceRemark,
    ];
}

echo "FoxPro admission remarks backfill\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "DBF records read: {$stats['total']}\n";
echo "Non-empty source remarks: " . count($sourceRemarks) . "\n";
echo "Matched admission rows: " . (count($updates) + $alreadyCurrent + count($conflicts)) . "\n";
echo "Rows ready to update: " . count($updates) . "\n";
echo "Already current: {$alreadyCurrent}\n";
echo "Manual conflicts skipped: " . count($conflicts) . "\n";

foreach (array_slice($conflicts, 0, 10) as $conflict) {
    echo "  CONFLICT admission {$conflict['id']} / DBF {$conflict['record']}: {$conflict['remarks']}\n";
}

if (!$execute) {
    echo "Dry-run only. No database changes made.\n";
    exit(0);
}
if ($expectedCount === null || $expectedCount !== count($updates)) {
    fwrite(STDERR, "Expected-count guard failed. Re-run with --expected-count=" . count($updates) . ".\n");
    exit(1);
}

$backupFiles = glob(dirname(__DIR__) . '/backups/scholaraims_prod_backup_*.sql') ?: [];
usort($backupFiles, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
$backup = $backupFiles[0] ?? '';
if ($backup === '' || (time() - filemtime($backup)) > 86400 || filesize($backup) < 1048576) {
    fwrite(STDERR, "A production backup newer than 24 hours and larger than 1 MB is required.\n");
    exit(1);
}

$update = $conn->prepare("UPDATE student_admissions SET remarks = ?, updated_at = NOW() WHERE id = ? AND institution_id = ? AND remarks = ?");
$conn->begin_transaction();
try {
    $written = 0;
    foreach ($updates as $item) {
        $update->bind_param('siis', $item['after'], $item['id'], $institutionId, $item['before']);
        if (!$update->execute() || $update->affected_rows !== 1) {
            throw new RuntimeException("Concurrent change or update failure for admission {$item['id']}.");
        }
        $written++;
    }
    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_ADMISSION_REMARKS_BACKFILL', "Replaced migration placeholders with {$written} exact FoxPro REM values.");
    echo "Rows updated: {$written}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
} finally {
    $update->close();
}
