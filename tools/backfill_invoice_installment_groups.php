<?php
/**
 * Backfills installment_group_id for imported installment invoices.
 *
 * Usage:
 *   php tools/backfill_invoice_installment_groups.php --dry-run --session-id=3
 *   php tools/backfill_invoice_installment_groups.php --execute --session-id=3
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$institutionId = 1;
$isExecute = in_array('--execute', $argv, true);
$sessionId = 0;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--session-id=')) {
        $sessionId = (int)substr($arg, strlen('--session-id='));
    }
}
if ($sessionId <= 0) {
    fwrite(STDERR, "FATAL: Pass --session-id=ID. Example: --session-id=3\n");
    exit(1);
}

function verifyInstallmentGroupBackupGuard(): array {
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

$backup = verifyInstallmentGroupBackupGuard();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

$groupsSql = "
    SELECT student_id, session_id, MIN(id) AS group_id, COUNT(*) AS invoice_count
    FROM fee_invoices
    WHERE institution_id = ?
      AND session_id = ?
      AND installment_no BETWEEN 1 AND 14
      AND COALESCE(installment_count, 0) > 1
      AND COALESCE(consumer_number, '') NOT REGEXP '^[0-9]{2}-[A-Z0-9-]+_[0-9]+$'
    GROUP BY student_id, session_id
    HAVING invoice_count > 1
";
$groupsStmt = $conn->prepare($groupsSql);
$groupsStmt->bind_param('ii', $institutionId, $sessionId);
$groupsStmt->execute();
$groups = $groupsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$groupsStmt->close();

$rowsToUpdate = 0;
$countStmt = $conn->prepare("
    SELECT COUNT(*) AS c
    FROM fee_invoices
    WHERE institution_id = ?
      AND session_id = ?
      AND student_id = ?
      AND installment_no BETWEEN 1 AND 14
      AND COALESCE(installment_count, 0) > 1
      AND COALESCE(consumer_number, '') NOT REGEXP '^[0-9]{2}-[A-Z0-9-]+_[0-9]+$'
      AND (installment_group_id IS NULL OR installment_group_id <> ?)
");
foreach ($groups as $group) {
    $studentId = (int)$group['student_id'];
    $groupId = (int)$group['group_id'];
    $countStmt->bind_param('iiii', $institutionId, $sessionId, $studentId, $groupId);
    $countStmt->execute();
    $rowsToUpdate += (int)$countStmt->get_result()->fetch_assoc()['c'];
}
$countStmt->close();

echo "Invoice installment group backfill\n";
echo "Mode: " . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Session ID: {$sessionId}\n";
echo "Groups found: " . count($groups) . "\n";
echo "Invoice rows to update: {$rowsToUpdate}\n";

if (!$isExecute || $rowsToUpdate === 0) {
    echo $isExecute ? "Nothing to update.\n" : "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$updateStmt = $conn->prepare("
    UPDATE fee_invoices
    SET installment_group_id = ?
    WHERE institution_id = ?
      AND session_id = ?
      AND student_id = ?
      AND installment_no BETWEEN 1 AND 14
      AND COALESCE(installment_count, 0) > 1
      AND COALESCE(consumer_number, '') NOT REGEXP '^[0-9]{2}-[A-Z0-9-]+_[0-9]+$'
");

$conn->begin_transaction();
try {
    $updated = 0;
    foreach ($groups as $group) {
        $studentId = (int)$group['student_id'];
        $groupId = (int)$group['group_id'];
        $updateStmt->bind_param('iiii', $groupId, $institutionId, $sessionId, $studentId);
        if (!$updateStmt->execute()) {
            throw new RuntimeException("Group update failed for student {$studentId}: " . $updateStmt->error);
        }
        $updated += $updateStmt->affected_rows;
    }

    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'INVOICE_INSTALLMENT_GROUP_BACKFILL', "Backfilled installment_group_id on {$updated} invoice rows for session {$sessionId}.");
    echo "Invoice rows updated: {$updated}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
