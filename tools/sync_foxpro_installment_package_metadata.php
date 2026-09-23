<?php
/**
 * Retired: FoxPro paid slots are separate legacy vouchers, not modern installment schedules.
 *
 * Usage:
 *   php tools/sync_foxpro_installment_package_metadata.php --dry-run
 *   php tools/sync_foxpro_installment_package_metadata.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/StreamingDbfReader.php';

$config = require __DIR__ . '/migration_config.php';
$institutionId = 1;
$isExecute = in_array('--execute', $argv, true);
$dbfPath = rtrim($config['source_directory'], "\\/") . DIRECTORY_SEPARATOR . 'addmition.dbf';

function verifyFoxproInstallmentSyncBackupGuard(): array {
    $backupDir = dirname(__DIR__) . '/backups';
    $files = glob($backupDir . '/scholaraims_*.sql') ?: [];
    $best = null;
    $bestTime = 0;
    foreach ($files as $file) {
        if (!preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))) continue;
        $mtime = filemtime($file);
        if ($mtime > $bestTime) {
            $best = $file;
            $bestTime = $mtime;
        }
    }
    if (!$best) return ['ok' => false, 'error' => 'No canonical/prod backup found in backups/.'];
    $ageHours = (time() - $bestTime) / 3600;
    $sizeMb = filesize($best) / 1024 / 1024;
    if ($ageHours > 24) return ['ok' => false, 'error' => 'Newest backup is older than 24h: ' . basename($best)];
    if ($sizeMb < 1) return ['ok' => false, 'error' => 'Newest backup is smaller than 1MB: ' . basename($best)];
    return ['ok' => true, 'file' => basename($best), 'age_hours' => round($ageHours, 2), 'size_mb' => round($sizeMb, 2)];
}

if (!is_file($dbfPath)) {
    fwrite(STDERR, "FATAL: addmition.dbf not found at {$dbfPath}\n");
    exit(1);
}

$backup = verifyFoxproInstallmentSyncBackupGuard();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

fwrite(STDERR, "FATAL: This tool is retired. FoxPro paid slots must remain separate vouchers, not modern installment schedules.\n");
exit(1);

$paidSlotCounts = [];
$reader = new StreamingDbfReader($dbfPath);
$reader->readRecords(function(array $row, int $idx, bool $isDeleted) use (&$paidSlotCounts) {
    if ($isDeleted) return;
    $count = 0;
    for ($slot = 1; $slot <= 14; $slot++) {
        $amt = (float)($row["AMOUNT{$slot}"] ?? 0);
        $vno = trim((string)($row["V_NO{$slot}"] ?? ''));
        $flag = strtoupper(trim((string)($row["AM{$slot}"] ?? '')));
        if ($amt > 0 && ($flag === 'T' || $flag === '1' || $vno !== '')) {
            $count++;
        }
    }
    $paidSlotCounts[$idx] = $count;
});
$reader->close();

$students = $conn->query("
    SELECT s.id AS student_id, MIN(sa.legacy_record_no) AS legacy_record_no
    FROM students s
    JOIN student_admissions sa
      ON sa.student_id = s.id
     AND sa.institution_id = s.institution_id
     AND sa.legacy_source = 'addmition.dbf'
    WHERE s.institution_id = {$institutionId}
    GROUP BY s.id, sa.legacy_record_no
")->fetch_all(MYSQLI_ASSOC);

$invoiceSlotCounts = [];
$slotRes = $conn->query("
    SELECT student_id, COUNT(DISTINCT installment_no) AS slot_count
    FROM fee_invoices
    WHERE institution_id = {$institutionId}
      AND installment_no BETWEEN 1 AND 14
    GROUP BY student_id
");
while ($row = $slotRes->fetch_assoc()) {
    $invoiceSlotCounts[(int)$row['student_id']] = (int)$row['slot_count'];
}

$invoiceUpdates = 0;
$assignmentUpdates = 0;
$distribution = [];
$targets = [];

foreach ($students as $student) {
    $studentId = (int)$student['student_id'];
    $recordNo = (int)$student['legacy_record_no'];
    $count = (int)($invoiceSlotCounts[$studentId] ?? ($paidSlotCounts[$recordNo] ?? 0));
    $distribution[$count] = ($distribution[$count] ?? 0) + 1;
    $targets[] = [$studentId, $count];
}
ksort($distribution);

$invoiceCheck = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM fee_invoices
    WHERE institution_id = ?
      AND student_id = ?
      AND installment_no BETWEEN 1 AND 14
      AND NOT (installment_count <=> ?)
");
$assignmentCheck = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM student_fee_plan_assignments a
    JOIN fee_plans fp
      ON fp.id = a.fee_plan_id
     AND fp.institution_id = a.institution_id
     AND fp.plan_type = 'tuition'
    WHERE a.institution_id = ?
      AND a.student_id = ?
      AND a.status = 'active'
      AND (a.billing_mode <> ? OR NOT (a.installment_count <=> ?))
");

foreach ($targets as [$studentId, $count]) {
    $dbCount = $count > 1 ? $count : null;
    $mode = $count > 1 ? 'installments' : 'annual';

    $invoiceCheck->bind_param('iii', $institutionId, $studentId, $dbCount);
    $invoiceCheck->execute();
    $invoiceUpdates += (int)$invoiceCheck->get_result()->fetch_assoc()['cnt'];

    $assignmentCheck->bind_param('iisi', $institutionId, $studentId, $mode, $dbCount);
    $assignmentCheck->execute();
    $assignmentUpdates += (int)$assignmentCheck->get_result()->fetch_assoc()['cnt'];
}
$invoiceCheck->close();
$assignmentCheck->close();

echo "FoxPro installment metadata sync\n";
echo "Mode: " . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Students matched to addmition.dbf: " . count($targets) . "\n";
echo "FoxPro paid-slot distribution:\n";
foreach ($distribution as $count => $studentsInBucket) {
    echo "  {$count}: {$studentsInBucket}\n";
}
echo "Invoice rows to update: {$invoiceUpdates}\n";
echo "Tuition assignment rows to update: {$assignmentUpdates}\n";

if (!$isExecute || ($invoiceUpdates === 0 && $assignmentUpdates === 0)) {
    echo $isExecute ? "Nothing to update.\n" : "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$invoiceUpdate = $conn->prepare("
    UPDATE fee_invoices
    SET installment_count = ?
    WHERE institution_id = ?
      AND student_id = ?
      AND installment_no BETWEEN 1 AND 14
");
$assignmentUpdate = $conn->prepare("
    UPDATE student_fee_plan_assignments a
    JOIN fee_plans fp
      ON fp.id = a.fee_plan_id
     AND fp.institution_id = a.institution_id
     AND fp.plan_type = 'tuition'
    SET a.billing_mode = ?,
        a.installment_count = ?
    WHERE a.institution_id = ?
      AND a.student_id = ?
      AND a.status = 'active'
");

$conn->begin_transaction();
try {
    $invoiceRows = 0;
    $assignmentRows = 0;
    foreach ($targets as [$studentId, $count]) {
        $dbCount = $count > 1 ? $count : null;
        $mode = $count > 1 ? 'installments' : 'annual';

        $invoiceUpdate->bind_param('iii', $dbCount, $institutionId, $studentId);
        if (!$invoiceUpdate->execute()) {
            throw new RuntimeException("Invoice update failed for student {$studentId}: " . $invoiceUpdate->error);
        }
        $invoiceRows += $invoiceUpdate->affected_rows;

        $assignmentUpdate->bind_param('siii', $mode, $dbCount, $institutionId, $studentId);
        if (!$assignmentUpdate->execute()) {
            throw new RuntimeException("Assignment update failed for student {$studentId}: " . $assignmentUpdate->error);
        }
        $assignmentRows += $assignmentUpdate->affected_rows;
    }

    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_INSTALLMENT_METADATA_SYNC', "Synced FoxPro paid-slot counts into {$invoiceRows} invoice rows and {$assignmentRows} tuition assignments.");
    echo "Invoice rows updated: {$invoiceRows}\n";
    echo "Tuition assignment rows updated: {$assignmentRows}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
