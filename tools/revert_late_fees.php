<?php
/**
 * ScholarAIMS - Late Fee Revert Tool
 *
 * Reverses previously applied late fee penalties by subtracting late_fee_amount,
 * clearing late fee flags, and removing the printed title suffix.
 *
 * Usage:
 *   php tools/revert_late_fees.php [--dry-run] [--apply] [--institution-id=1]
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$options = getopt('', ['dry-run', 'apply', 'institution-id::', 'help']);
if (isset($options['help'])) {
    echo "Usage: php tools/revert_late_fees.php [--dry-run] [--apply] [--institution-id=1]\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$isApply = isset($options['apply']);

global $conn;

$stmt = $conn->prepare("
    SELECT id, title, total_amount, paid_amount, late_fee_amount, status
    FROM fee_invoices
    WHERE institution_id = ?
      AND late_fee_applied = 1
      AND late_fee_amount > 0
    ORDER BY id ASC
");
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$safe = [];
$manual = [];
foreach ($rows as $row) {
    $newTotal = round(max(0.0, (float)$row['total_amount'] - (float)$row['late_fee_amount']), 2);
    if ((float)$row['paid_amount'] > $newTotal + 0.001) {
        $manual[] = $row + ['new_total' => $newTotal, 'reason' => 'paid_amount exceeds corrected total'];
        continue;
    }
    $safe[] = $row + ['new_total' => $newTotal];
}

echo "Late fee revert audit for institution #{$institutionId}\n";
echo "Safe to revert: " . count($safe) . "\n";
echo "Manual review:  " . count($manual) . "\n";
foreach ($safe as $row) {
    echo sprintf("#%-7d %-45s late_fee=%10.2f total %.2f -> %.2f\n",
        $row['id'],
        substr($row['title'], 0, 45),
        (float)$row['late_fee_amount'],
        (float)$row['total_amount'],
        (float)$row['new_total']
    );
}
if (!empty($manual)) {
    echo "\nManual review rows were NOT modified:\n";
    foreach ($manual as $row) {
        echo sprintf("#%-7d paid %.2f corrected total %.2f (%s)\n",
            $row['id'],
            (float)$row['paid_amount'],
            (float)$row['new_total'],
            $row['reason']
        );
    }
}

if (!$isApply) {
    echo "\nDRY-RUN ONLY. Re-run with --apply to revert safe rows.\n";
    exit(0);
}

if (empty($safe)) {
    echo "\nNo safe rows to revert.\n";
    exit(0);
}

$conn->begin_transaction();
try {
    $upd = $conn->prepare("
        UPDATE fee_invoices
        SET total_amount = GREATEST(0, total_amount - late_fee_amount),
            title = REPLACE(title, ' + Late Fee', ''),
            late_fee_amount = 0,
            late_fee_applied = 0,
            status = CASE
                WHEN paid_amount >= GREATEST(0, total_amount - late_fee_amount) THEN 'paid'
                WHEN paid_amount > 0 THEN 'partial'
                ELSE 'unpaid'
            END
        WHERE id = ?
          AND institution_id = ?
          AND late_fee_applied = 1
          AND late_fee_amount > 0
    ");
    foreach ($safe as $row) {
        $id = (int)$row['id'];
        $upd->bind_param('ii', $id, $institutionId);
        $upd->execute();
    }
    $upd->close();

    logAdminAction(
        $conn,
        $institutionId,
        'cli-tool',
        'LATE_FEES_REVERTED',
        'Reverted late fees on ' . count($safe) . ' invoices. Manual review skipped: ' . count($manual) . '.'
    );

    $conn->commit();
    echo "\nSUCCESS: Reverted " . count($safe) . " invoice late fee penalties.\n";
} catch (Throwable $e) {
    $conn->rollback();
    echo "\nERROR: Revert rolled back: " . $e->getMessage() . "\n";
    exit(1);
}
