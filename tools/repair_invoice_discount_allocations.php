<?php

/**
 * Restores explicit invoice-header concessions to the linked tuition line,
 * or to the sole linked package line when the legacy invoice carried only one.
 * Header totals, payments, balances, statuses, and voucher identities never change.
 * Dry-run is the default; execute is gated by an exact count and preview hash.
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'expected-count::', 'expected-hash::', 'execute', 'help']);
if (isset($options['help'])) {
    echo "Invoice discount-allocation repair\n\n";
    echo "Dry-run:\n  php tools/repair_invoice_discount_allocations.php --institution-id=1\n\n";
    echo "Execute:\n  php tools/repair_invoice_discount_allocations.php --institution-id=1 --expected-count=N --expected-hash=SHA256 --execute\n";
    exit(0);
}

$institutionId = (int)($options['institution-id'] ?? 0);
$execute = isset($options['execute']);
if ($institutionId <= 0) {
    fwrite(STDERR, "--institution-id is required and must be positive.\n");
    exit(2);
}

$loadCandidates = static function () use ($conn, $institutionId): array {
    $sql = "SELECT fi.id AS invoice_id, fi.student_id, fi.total_amount, fi.paid_amount,
                   fi.discount_amount AS header_discount, fi.discount_reason, fi.status,
                   totals.item_count, totals.item_amount, totals.item_discount, totals.item_paid,
                   target.id AS item_id, target.amount AS target_amount,
                   target.discount_amount AS target_discount, target.paid_amount AS target_paid,
                   target.fee_assignment_id AS assignment_id,
                   a.contract_gross_amount, a.contract_discount_amount, a.contract_net_amount,
                   (SELECT COUNT(DISTINCT linked.invoice_id)
                      FROM fee_invoice_items linked
                      JOIN fee_invoices linked_invoice
                        ON linked_invoice.id = linked.invoice_id
                       AND linked_invoice.institution_id = linked.institution_id
                     WHERE linked.institution_id = target.institution_id
                       AND linked.fee_assignment_id = target.fee_assignment_id
                       AND linked_invoice.status NOT IN ('cancelled','exempted')) AS assignment_invoice_count
              FROM fee_invoices fi
              JOIN (
                    SELECT institution_id, invoice_id, COUNT(*) AS item_count,
                           SUM(amount) AS item_amount,
                           SUM(discount_amount) AS item_discount,
                           SUM(paid_amount) AS item_paid
                      FROM fee_invoice_items
                     GROUP BY institution_id, invoice_id
              ) totals ON totals.institution_id = fi.institution_id AND totals.invoice_id = fi.id
              JOIN fee_invoice_items target
                ON target.institution_id = fi.institution_id AND target.invoice_id = fi.id
               AND target.id = COALESCE(
                    (SELECT tuition_item.id
                       FROM fee_invoice_items tuition_item
                       JOIN student_fee_plan_assignments tuition_assignment
                         ON tuition_assignment.id = tuition_item.fee_assignment_id
                        AND tuition_assignment.institution_id = tuition_item.institution_id
                        AND tuition_assignment.student_id = fi.student_id
                        AND tuition_assignment.session_id <=> fi.session_id
                        AND tuition_assignment.status = 'active'
                        AND tuition_assignment.financial_purpose = 'tuition'
                      WHERE tuition_item.institution_id = fi.institution_id
                        AND tuition_item.invoice_id = fi.id
                      ORDER BY tuition_item.id LIMIT 1),
                    (SELECT sole_item.id
                       FROM fee_invoice_items sole_item
                      WHERE sole_item.institution_id = fi.institution_id
                        AND sole_item.invoice_id = fi.id
                      ORDER BY sole_item.id LIMIT 1)
               )
              JOIN student_fee_plan_assignments a
                ON a.id = target.fee_assignment_id AND a.institution_id = target.institution_id
               AND a.student_id = fi.student_id AND a.session_id <=> fi.session_id
               AND a.status = 'active'
             WHERE fi.institution_id = ?
               AND fi.discount_amount > 0.009
               AND ABS(totals.item_discount) < 0.009
               AND ABS(totals.item_amount - fi.total_amount) < 0.009
               AND ABS(totals.item_paid - fi.paid_amount) < 0.009
             ORDER BY fi.id";
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new RuntimeException('Could not prepare discount-allocation preview: ' . $conn->error);
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$row) {
        $row['repair_contract'] = abs((float)$row['contract_discount_amount']) < 0.009
            && abs((float)$row['contract_gross_amount'] - (float)$row['contract_net_amount']) < 0.009
            && abs((float)$row['target_amount'] - (float)$row['contract_net_amount']) < 0.009
            && (int)$row['assignment_invoice_count'] === 1
            && str_contains(strtolower((string)$row['discount_reason']), 'foxpro concession');
    }
    unset($row);
    return $rows;
};

$candidates = $loadCandidates();
$fingerprint = array_map(static fn(array $row): array => [
    (int)$row['invoice_id'], (int)$row['item_id'], (int)$row['assignment_id'],
    (float)$row['target_amount'], (float)$row['header_discount'],
    (bool)$row['repair_contract'],
], $candidates);
$previewHash = hash('sha256', json_encode($fingerprint, JSON_PRESERVE_ZERO_FRACTION));
$contractRepairs = count(array_filter($candidates, static fn(array $row): bool => $row['repair_contract']));

echo "Invoice discount-allocation repair\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\n";
echo 'Safe invoice/item candidates: ' . count($candidates) . "\n";
echo "Contract snapshot corrections: {$contractRepairs}\n";
echo "Invoice headers/payments/statuses changed: 0\n";
echo "Preview hash: {$previewHash}\n";
if (!$execute) {
    echo "Dry-run complete. No data changed.\n";
    exit(0);
}

$expectedCount = (int)($options['expected-count'] ?? -1);
$expectedHash = strtolower(trim((string)($options['expected-hash'] ?? '')));
if ($expectedCount !== count($candidates) || !preg_match('/^[a-f0-9]{64}$/', $expectedHash)
    || !hash_equals($previewHash, $expectedHash)) {
    fwrite(STDERR, "Preview gate changed. Nothing changed.\n");
    exit(1);
}

$backupDir = dirname(__DIR__) . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
    throw new RuntimeException('Could not create backup directory.');
}
$snapshotPath = $backupDir . '/invoice_discount_allocations_' . date('Ymd_His') . '.json';
$snapshot = json_encode([
    'created_at' => date(DATE_ATOM),
    'institution_id' => $institutionId,
    'preview_hash' => $previewHash,
    'candidates' => $candidates,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($snapshot === false || file_put_contents($snapshotPath, $snapshot, LOCK_EX) === false) {
    throw new RuntimeException('Could not write repair snapshot.');
}
$snapshotHash = hash_file('sha256', $snapshotPath);

$updateItem = $conn->prepare('UPDATE fee_invoice_items
    SET amount = amount + ?, discount_amount = ?
    WHERE institution_id = ? AND id = ? AND ABS(amount - ?) < 0.009 AND ABS(discount_amount) < 0.009');
$updateContract = $conn->prepare("UPDATE student_fee_plan_assignments
    SET contract_gross_amount = contract_gross_amount + ?, contract_discount_amount = ?,
        discount_policy_snapshot = ?
    WHERE institution_id = ? AND id = ?
      AND ABS(contract_gross_amount - ?) < 0.009
      AND ABS(contract_net_amount - ?) < 0.009
      AND ABS(contract_discount_amount) < 0.009");
if (!$updateItem || !$updateContract) throw new RuntimeException('Could not prepare repair writes.');

$conn->begin_transaction();
try {
    $lockedCandidates = $loadCandidates();
    $lockedFingerprint = array_map(static fn(array $row): array => [
        (int)$row['invoice_id'], (int)$row['item_id'], (int)$row['assignment_id'],
        (float)$row['target_amount'], (float)$row['header_discount'],
        (bool)$row['repair_contract'],
    ], $lockedCandidates);
    if (!hash_equals($previewHash, hash('sha256', json_encode($lockedFingerprint, JSON_PRESERVE_ZERO_FRACTION)))) {
        throw new RuntimeException('Candidate data changed after preview.');
    }
    foreach ($lockedCandidates as $row) {
        $discount = round((float)$row['header_discount'], 2);
        $oldAmount = round((float)$row['target_amount'], 2);
        $itemId = (int)$row['item_id'];
        $updateItem->bind_param('ddiid', $discount, $discount, $institutionId, $itemId, $oldAmount);
        $updateItem->execute();
        if ($updateItem->affected_rows !== 1) throw new RuntimeException("Item {$itemId} changed during repair.");

        if ($row['repair_contract']) {
            $assignmentId = (int)$row['assignment_id'];
            $oldGross = round((float)$row['contract_gross_amount'], 2);
            $net = round((float)$row['contract_net_amount'], 2);
            $policy = json_encode([
                'source' => 'legacy_foxpro_invoice',
                'reason' => (string)$row['discount_reason'],
                'amount' => $discount,
            ], JSON_UNESCAPED_SLASHES);
            $updateContract->bind_param('ddsiidd', $discount, $discount, $policy, $institutionId, $assignmentId, $oldGross, $net);
            $updateContract->execute();
            if ($updateContract->affected_rows !== 1) throw new RuntimeException("Assignment {$assignmentId} changed during repair.");
        }
    }
    if ($loadCandidates()) throw new RuntimeException('Post-repair verification still finds safe candidates.');
    if (!logAdminAction($conn, $institutionId, 'system-cli', 'INVOICE_DISCOUNT_ALLOCATION_REPAIR', json_encode([
        'invoice_items_updated' => count($candidates),
        'contract_snapshots_updated' => $contractRepairs,
        'invoice_headers_changed' => 0,
        'payments_changed' => 0,
        'snapshot_file' => basename($snapshotPath),
        'snapshot_sha256' => $snapshotHash,
    ], JSON_UNESCAPED_SLASHES))) {
        throw new RuntimeException('Repair audit event could not be recorded.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    $updateItem->close();
    $updateContract->close();
}

echo 'Repair committed: ' . count($candidates) . " item allocations and {$contractRepairs} contract snapshots corrected.\n";
echo "Invoice headers changed: 0\nPayments changed: 0\n";
echo "Snapshot: {$snapshotPath}\nSnapshot SHA-256: {$snapshotHash}\n";
