<?php
declare(strict_types=1);

/**
 * Backfill blank fee invoice consumer numbers with a stable internal reference.
 *
 * The generated value, INV-{invoice_id}, is the same fallback already shown by
 * ScholarAIMS when an imported invoice has no original voucher reference.
 *
 * Usage:
 *   php tools/backfill_fee_invoice_consumer_numbers.php --institution-id=1
 *   php tools/backfill_fee_invoice_consumer_numbers.php --institution-id=1 --execute
 *   php tools/backfill_fee_invoice_consumer_numbers.php --institution-id=1 --session-id=3
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'session-id::', 'execute', 'dry-run', 'help']);
if (isset($options['help'])) {
    echo "Usage: php tools/backfill_fee_invoice_consumer_numbers.php --institution-id=ID [--session-id=ID] [--execute]\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 0;
$sessionId = isset($options['session-id']) ? (int)$options['session-id'] : null;
$isExecute = isset($options['execute']);

if ($institutionId <= 0) {
    fwrite(STDERR, "FATAL: Pass a valid --institution-id=ID.\n");
    exit(1);
}
if ($sessionId !== null && $sessionId <= 0) {
    fwrite(STDERR, "FATAL: --session-id must be a positive integer.\n");
    exit(1);
}

function latestConsumerBackfillDatabaseBackup(): array
{
    $backupDir = dirname(__DIR__) . '/backups';
    $files = glob($backupDir . '/scholaraims_*.sql') ?: [];
    $best = null;
    $bestTime = 0;

    foreach ($files as $file) {
        if (!preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))) {
            continue;
        }
        $mtime = (int)filemtime($file);
        if ($mtime > $bestTime) {
            $best = $file;
            $bestTime = $mtime;
        }
    }

    if ($best === null) {
        return ['ok' => false, 'error' => 'No canonical/prod database backup found in backups/.'];
    }

    $ageHours = (time() - $bestTime) / 3600;
    $sizeMb = filesize($best) / 1024 / 1024;
    if ($ageHours > 24) {
        return ['ok' => false, 'error' => 'Newest database backup is older than 24 hours: ' . basename($best)];
    }
    if ($sizeMb < 1) {
        return ['ok' => false, 'error' => 'Newest database backup is smaller than 1 MB: ' . basename($best)];
    }

    return [
        'ok' => true,
        'path' => $best,
        'file' => basename($best),
        'age_hours' => round($ageHours, 2),
        'size_mb' => round($sizeMb, 2),
    ];
}

function invoiceMoneySnapshot(mysqli $conn, int $institutionId): array
{
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS invoice_count,
               COALESCE(SUM(total_amount), 0) AS total_amount,
               COALESCE(SUM(paid_amount), 0) AS paid_amount,
               COALESCE(SUM(discount_amount), 0) AS discount_amount
        FROM fee_invoices
        WHERE institution_id = ?
    ");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $snapshot = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $snapshot ?: [];
}

$institutionStmt = $conn->prepare('SELECT id FROM institutions WHERE id = ? LIMIT 1');
$institutionStmt->bind_param('i', $institutionId);
$institutionStmt->execute();
$institutionExists = $institutionStmt->get_result()->fetch_assoc() !== null;
$institutionStmt->close();
if (!$institutionExists) {
    fwrite(STDERR, "FATAL: Institution {$institutionId} does not exist.\n");
    exit(1);
}

$sessionFilter = $sessionId !== null ? ' AND i.session_id = ?' : '';
$rowsStmt = $conn->prepare("
    SELECT i.id, i.student_id, i.session_id, i.status, i.consumer_number,
           CONCAT('INV-', i.id) AS proposed_consumer_number
    FROM fee_invoices i
    WHERE i.institution_id = ?
      AND (i.consumer_number IS NULL OR i.consumer_number = '')
      {$sessionFilter}
    ORDER BY i.id
");
if ($sessionId !== null) {
    $rowsStmt->bind_param('ii', $institutionId, $sessionId);
} else {
    $rowsStmt->bind_param('i', $institutionId);
}
$rowsStmt->execute();
$rows = $rowsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$rowsStmt->close();

$collisionSessionFilter = $sessionId !== null ? ' AND missing.session_id = ?' : '';
$collisionStmt = $conn->prepare("
    SELECT COUNT(*) AS collision_count
    FROM fee_invoices missing
    JOIN fee_invoices existing
      ON existing.institution_id = missing.institution_id
     AND existing.consumer_number = CONCAT('INV-', missing.id)
     AND existing.id <> missing.id
    WHERE missing.institution_id = ?
      AND (missing.consumer_number IS NULL OR missing.consumer_number = '')
      {$collisionSessionFilter}
");
if ($sessionId !== null) {
    $collisionStmt->bind_param('ii', $institutionId, $sessionId);
} else {
    $collisionStmt->bind_param('i', $institutionId);
}
$collisionStmt->execute();
$collisionCount = (int)($collisionStmt->get_result()->fetch_assoc()['collision_count'] ?? 0);
$collisionStmt->close();

$statusCounts = [];
foreach ($rows as $row) {
    $status = (string)$row['status'];
    $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
}
ksort($statusCounts);

echo "Fee invoice consumer number backfill\n";
echo 'Mode: ' . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution ID: {$institutionId}\n";
echo 'Session: ' . ($sessionId !== null ? (string)$sessionId : 'all') . "\n";
echo 'Invoices missing consumer number: ' . count($rows) . "\n";
echo "Proposed-reference collisions: {$collisionCount}\n";
foreach ($statusCounts as $status => $count) {
    echo "  {$status}: {$count}\n";
}
foreach (array_slice($rows, 0, 10) as $row) {
    echo "  #{$row['id']} -> {$row['proposed_consumer_number']}\n";
}

if ($collisionCount !== 0) {
    fwrite(STDERR, "FATAL: Proposed consumer numbers collide with existing invoice references. Nothing changed.\n");
    exit(1);
}
if (empty($rows)) {
    echo "Nothing to update.\n";
    exit(0);
}
if (!$isExecute) {
    echo "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$databaseBackup = latestConsumerBackfillDatabaseBackup();
if (!$databaseBackup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$databaseBackup['error']}\n");
    exit(1);
}

$backupDir = dirname(__DIR__) . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "FATAL: Could not create backups directory.\n");
    exit(1);
}
$backupPath = $backupDir . '/invoice_consumer_numbers_' . date('Ymd_His') . '.json';
$backupPayload = [
    'created_at' => date(DATE_ATOM),
    'institution_id' => $institutionId,
    'session_id' => $sessionId,
    'database_backup' => [
        'file' => $databaseBackup['file'],
        'size_mb' => $databaseBackup['size_mb'],
        'age_hours' => $databaseBackup['age_hours'],
    ],
    'rows' => $rows,
];
$encodedBackup = json_encode($backupPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($encodedBackup === false || file_put_contents($backupPath, $encodedBackup) === false) {
    fwrite(STDERR, "FATAL: Could not write targeted backup.\n");
    exit(1);
}

$moneyBefore = invoiceMoneySnapshot($conn, $institutionId);
$updateSessionFilter = $sessionId !== null ? ' AND i.session_id = ?' : '';
$updateStmt = $conn->prepare("
    UPDATE fee_invoices i
    SET i.consumer_number = CONCAT('INV-', i.id)
    WHERE i.institution_id = ?
      AND (i.consumer_number IS NULL OR i.consumer_number = '')
      {$updateSessionFilter}
");

$conn->begin_transaction();
try {
    if ($sessionId !== null) {
        $updateStmt->bind_param('ii', $institutionId, $sessionId);
    } else {
        $updateStmt->bind_param('i', $institutionId);
    }
    if (!$updateStmt->execute()) {
        throw new RuntimeException('Consumer-number update failed: ' . $updateStmt->error);
    }
    $updated = $updateStmt->affected_rows;
    $updateStmt->close();

    if ($updated !== count($rows)) {
        throw new RuntimeException("Expected to update " . count($rows) . " invoices, but updated {$updated}.");
    }

    $moneyAfter = invoiceMoneySnapshot($conn, $institutionId);
    if ($moneyBefore !== $moneyAfter) {
        throw new RuntimeException('Invoice monetary snapshot changed; transaction rolled back.');
    }

    $conn->commit();
    $scope = $sessionId !== null ? "session {$sessionId}" : 'all sessions';
    logAdminAction(
        $conn,
        $institutionId,
        'system-cli',
        'FEE_INVOICE_CONSUMER_BACKFILL',
        "Backfilled {$updated} blank invoice consumer numbers as INV-{invoice_id} for {$scope}."
    );

    echo "Database backup: {$databaseBackup['file']} ({$databaseBackup['size_mb']} MB, {$databaseBackup['age_hours']}h old)\n";
    echo 'Targeted backup: ' . basename($backupPath) . "\n";
    echo 'Targeted backup SHA-256: ' . hash_file('sha256', $backupPath) . "\n";
    echo "Invoices updated: {$updated}\n";
    echo "Monetary fields unchanged: yes\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
