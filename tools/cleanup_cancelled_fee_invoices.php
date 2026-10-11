<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', [
    'institution-id:', 'expected-count::', 'expected-hash::',
    'backup-file::', 'backup-sha256::', 'execute',
]);
$institutionId = (int)($options['institution-id'] ?? 0);
$execute = isset($options['execute']);
if ($institutionId <= 0) {
    fwrite(STDERR, "Positive --institution-id is required.\n");
    exit(2);
}

function cancelledInvoicePreview(mysqli $conn, int $institutionId, bool $lock = false): array
{
    $sql = "SELECT i.id, i.session_id, s.session_name, i.student_id, st.roll_no,
                   st.name AS student_name, i.title, i.total_amount, i.paid_amount,
                   i.discount_amount, i.due_date, i.status, i.consumer_number, i.updated_at
            FROM fee_invoices i
            LEFT JOIN academic_sessions s
              ON s.id = i.session_id AND s.institution_id = i.institution_id
            LEFT JOIN students st
              ON st.id = i.student_id AND st.institution_id = i.institution_id
            WHERE i.institution_id = ? AND i.status = 'cancelled'
            ORDER BY i.id" . ($lock ? ' FOR UPDATE' : '');
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $fingerprint = array_map(static fn(array $row): array => [
        (int)$row['id'], (int)$row['session_id'], (int)$row['student_id'],
        (float)$row['total_amount'], (float)$row['paid_amount'],
        (float)$row['discount_amount'], (string)$row['updated_at'],
    ], $rows);

    return [
        'count' => count($rows),
        'hash' => hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)),
        'rows' => $rows,
    ];
}

function referenceCount(mysqli $conn, int $institutionId, string $table, string $column): int
{
    $allowed = [
        'fee_payments' => 'invoice_id',
        'library_transactions' => 'fee_invoice_id',
        'student_transfer_requests' => 'invoice_id',
    ];
    if (($allowed[$table] ?? null) !== $column) {
        throw new InvalidArgumentException('Unsupported reference lookup.');
    }
    $stmt = $conn->prepare("SELECT COUNT(*) AS c
        FROM `{$table}` r
        JOIN fee_invoices i ON i.id = r.`{$column}`
        WHERE i.institution_id = ? AND i.status = 'cancelled'");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $count = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $count;
}

$preview = cancelledInvoicePreview($conn, $institutionId);
$references = [
    'payments' => referenceCount($conn, $institutionId, 'fee_payments', 'invoice_id'),
    'library_transactions' => referenceCount($conn, $institutionId, 'library_transactions', 'fee_invoice_id'),
    'transfer_requests' => referenceCount($conn, $institutionId, 'student_transfer_requests', 'invoice_id'),
];
$sessionCounts = [];
foreach ($preview['rows'] as $row) {
    $label = (string)($row['session_name'] ?: 'Session #' . $row['session_id']);
    $sessionCounts[$label] = ($sessionCounts[$label] ?? 0) + 1;
}

echo "Cancelled fee invoice cleanup\nMode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\nCandidates: {$preview['count']}\nPreview hash: {$preview['hash']}\n";
foreach ($sessionCounts as $session => $count) echo "{$session}: {$count}\n";
foreach ($references as $name => $count) echo "Referenced {$name}: {$count}\n";
if (!$execute) {
    echo "Dry-run only. No records changed.\n";
    exit(0);
}

$expectedCount = (int)($options['expected-count'] ?? -1);
$expectedHash = strtolower(trim((string)($options['expected-hash'] ?? '')));
$backupFile = trim((string)($options['backup-file'] ?? ''));
$backupHash = strtolower(trim((string)($options['backup-sha256'] ?? '')));
if ($expectedCount !== $preview['count'] || !preg_match('/^[a-f0-9]{64}$/', $expectedHash)
    || !hash_equals($preview['hash'], $expectedHash)) {
    fwrite(STDERR, "Preview count/hash mismatch. Nothing was deleted.\n");
    exit(1);
}
if (!is_file($backupFile) || filesize($backupFile) < 1024 * 1024
    || !preg_match('/^[a-f0-9]{64}$/', $backupHash)
    || !hash_equals($backupHash, hash_file('sha256', $backupFile))) {
    fwrite(STDERR, "A verified full SQL backup file/hash is required. Nothing was deleted.\n");
    exit(1);
}
if (array_sum($references) !== 0) {
    fwrite(STDERR, "Cancelled invoices still have payment or operational references. Nothing was deleted.\n");
    exit(1);
}

$snapshotDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0750, true) && !is_dir($snapshotDir)) {
    throw new RuntimeException('Unable to create the snapshot directory.');
}
$itemStmt = $conn->prepare("SELECT ii.* FROM fee_invoice_items ii
    JOIN fee_invoices i ON i.id = ii.invoice_id AND i.institution_id = ii.institution_id
    WHERE i.institution_id = ? AND i.status = 'cancelled' ORDER BY ii.invoice_id, ii.id");
$itemStmt->bind_param('i', $institutionId);
$itemStmt->execute();
$items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$itemStmt->close();
$snapshotPath = $snapshotDir . '/cancelled_fee_invoices_' . date('Ymd_His') . '.json';
$snapshot = [
    'created_at' => date(DATE_ATOM),
    'backup_file' => realpath($backupFile),
    'backup_sha256' => $backupHash,
    'preview' => $preview,
    'items' => $items,
];
if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
    throw new RuntimeException('Unable to write the cancelled-invoice snapshot.');
}

$conn->begin_transaction();
try {
    $locked = cancelledInvoicePreview($conn, $institutionId, true);
    if ($locked['count'] !== $expectedCount || !hash_equals($expectedHash, $locked['hash'])) {
        throw new RuntimeException('Cancelled invoices changed after preview.');
    }

    $deleteItems = $conn->prepare("DELETE ii FROM fee_invoice_items ii
        JOIN fee_invoices i ON i.id = ii.invoice_id AND i.institution_id = ii.institution_id
        WHERE i.institution_id = ? AND i.status = 'cancelled'");
    $deleteItems->bind_param('i', $institutionId);
    $deleteItems->execute();
    $deletedItems = $deleteItems->affected_rows;
    $deleteItems->close();

    $deleteInvoices = $conn->prepare("DELETE FROM fee_invoices
        WHERE institution_id = ? AND status = 'cancelled'
          AND paid_amount = 0
          AND NOT EXISTS (
              SELECT 1 FROM fee_payments p
              WHERE p.institution_id = fee_invoices.institution_id
                AND p.invoice_id = fee_invoices.id
          )");
    $deleteInvoices->bind_param('i', $institutionId);
    $deleteInvoices->execute();
    $deletedInvoices = $deleteInvoices->affected_rows;
    $deleteInvoices->close();
    if ($deletedInvoices !== $expectedCount) {
        throw new RuntimeException("Expected {$expectedCount} deletions; deleted {$deletedInvoices}.");
    }
    if (!logAdminAction($conn, $institutionId, 'system-cli', 'BULK_INVOICES_DELETED', json_encode([
        'count' => $deletedInvoices,
        'item_count' => $deletedItems,
        'preview_hash' => $expectedHash,
        'snapshot' => basename($snapshotPath),
        'backup_sha256' => $backupHash,
    ], JSON_UNESCAPED_SLASHES))) {
        throw new RuntimeException('Unable to record the cleanup audit event.');
    }
    $conn->commit();
    echo "Deleted invoices: {$deletedInvoices}\nDeleted invoice items: {$deletedItems}\nSnapshot: {$snapshotPath}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Cleanup rolled back: {$e->getMessage()}\n");
    exit(1);
}
