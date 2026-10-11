<?php

declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$execute = in_array('--execute', $argv, true);
$institutions = $conn->query("SELECT id FROM institutions ORDER BY id");
$candidates = [];

while ($institution = $institutions->fetch_assoc()) {
    $institutionId = (int)$institution['id'];
    $timezone = new DateTimeZone('Asia/Karachi');
    $today = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
    $stmt = $conn->prepare("SELECT id, institution_id, student_id, due_date, total_amount, paid_amount, status
        FROM fee_invoices
        WHERE institution_id = ? AND status = 'unpaid' AND paid_amount = 0 AND due_date < ?
        ORDER BY id");
    $stmt->bind_param('is', $institutionId, $today);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $candidates[] = $row;
    }
    $stmt->close();
}

$total = round(array_sum(array_map(static fn(array $row): float => (float)$row['total_amount'], $candidates)), 2);
echo "Invoice overdue status repair\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY RUN') . "\n";
echo 'Candidates: ' . count($candidates) . "\n";
echo 'Open amount represented: Rs. ' . number_format($total, 2) . "\n";
echo "Money changes: none\n";

if (!$execute || !$candidates) {
    exit(0);
}

$backupDir = __DIR__ . '/../backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "Unable to create backup directory.\n");
    exit(1);
}
$timestamp = date('Ymd_His');
$backupPath = $backupDir . '/invoice_overdue_statuses_' . $timestamp . '.json';
$payload = json_encode([
    'created_at' => date(DATE_ATOM),
    'repair' => 'unpaid_to_overdue_status_only',
    'rows' => $candidates,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($payload === false || file_put_contents($backupPath, $payload) === false) {
    fwrite(STDERR, "Unable to write repair backup.\n");
    exit(1);
}

$byInstitution = [];
foreach ($candidates as $row) {
    $byInstitution[(int)$row['institution_id']][] = (int)$row['id'];
}

$conn->begin_transaction();
try {
    $updated = 0;
    foreach ($byInstitution as $institutionId => $ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE fee_invoices SET status = 'overdue'
                WHERE institution_id = ? AND id IN ($placeholders)
                  AND status = 'unpaid' AND paid_amount = 0";
        $stmt = $conn->prepare($sql);
        $params = array_merge([$institutionId], $ids);
        $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $updated += $stmt->affected_rows;
        $stmt->close();
        logAdminAction($conn, $institutionId, 'system-cli', 'INVOICE_OVERDUE_STATUSES_REPAIRED', 'Marked ' . count($ids) . ' expired untouched invoices overdue; no monetary fields changed.');
    }
    if ($updated !== count($candidates)) {
        throw new RuntimeException("Expected to update " . count($candidates) . " rows; updated $updated.");
    }
    $conn->commit();
    echo "Updated: $updated\n";
    echo 'Backup: ' . $backupPath . "\n";
    echo 'SHA-256: ' . hash_file('sha256', $backupPath) . "\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, 'Repair failed: ' . $e->getMessage() . "\n");
    exit(1);
}
