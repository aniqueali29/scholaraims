<?php
/**
 * Backfills missing fee_invoices.consumer_number using the app's roll-based format.
 *
 * Usage:
 *   php tools/backfill_fee_invoice_consumer_numbers.php --dry-run --session-id=3
 *   php tools/backfill_fee_invoice_consumer_numbers.php --execute --session-id=3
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

function verifyConsumerBackfillBackupGuard(): array {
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

function consumerBase(int $studentId, string $rollNo): string {
    $base = preg_replace('/[^A-Za-z0-9_-]/', '', preg_replace('/\s+/', '', trim($rollNo)));
    return $base !== '' ? $base : 'STD' . $studentId;
}

$backup = verifyConsumerBackfillBackupGuard();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

$rowsStmt = $conn->prepare("
    SELECT i.id, i.student_id, i.session_id, s.roll_no
    FROM fee_invoices i
    JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
    WHERE i.institution_id = ?
      AND i.session_id = ?
      AND (i.consumer_number IS NULL OR i.consumer_number = '')
    ORDER BY i.student_id, i.id
");
$rowsStmt->bind_param('ii', $institutionId, $sessionId);
$rowsStmt->execute();
$rows = $rowsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$rowsStmt->close();

echo "Fee invoice consumer number backfill\n";
echo "Mode: " . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Session ID: {$sessionId}\n";
echo "Invoices missing consumer number: " . count($rows) . "\n";

if (!$isExecute || empty($rows)) {
    foreach (array_slice($rows, 0, 10) as $row) {
        echo "  #{$row['id']} -> " . consumerBase((int)$row['student_id'], (string)$row['roll_no']) . "_?\n";
    }
    echo $isExecute ? "Nothing to update.\n" : "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$existing = [];
$existingRes = $conn->prepare("SELECT consumer_number FROM fee_invoices WHERE institution_id = ? AND consumer_number IS NOT NULL AND consumer_number <> ''");
$existingRes->bind_param('i', $institutionId);
$existingRes->execute();
$res = $existingRes->get_result();
while ($row = $res->fetch_assoc()) {
    $existing[(string)$row['consumer_number']] = true;
}
$existingRes->close();

$nextByBase = [];
$update = $conn->prepare("UPDATE fee_invoices SET consumer_number = ? WHERE id = ? AND institution_id = ?");

$conn->begin_transaction();
try {
    $updated = 0;
    foreach ($rows as $row) {
        $studentId = (int)$row['student_id'];
        $base = consumerBase($studentId, (string)$row['roll_no']);
        if (!isset($nextByBase[$base])) {
            $max = 0;
            $pattern = '/^' . preg_quote($base, '/') . '_(\d+)$/';
            foreach ($existing as $consumer => $_) {
                if (preg_match($pattern, $consumer, $m)) {
                    $max = max($max, (int)$m[1]);
                }
            }
            $nextByBase[$base] = $max + 1;
        }

        do {
            $consumer = $base . '_' . $nextByBase[$base]++;
        } while (isset($existing[$consumer]));
        $existing[$consumer] = true;

        $invoiceId = (int)$row['id'];
        $update->bind_param('sii', $consumer, $invoiceId, $institutionId);
        if (!$update->execute()) {
            throw new RuntimeException("Consumer update failed for invoice {$invoiceId}: " . $update->error);
        }
        $updated += $update->affected_rows;
    }

    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'FEE_INVOICE_CONSUMER_BACKFILL', "Backfilled {$updated} consumer numbers for session {$sessionId}.");
    echo "Invoices updated: {$updated}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
