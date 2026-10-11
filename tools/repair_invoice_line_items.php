<?php

/**
 * Restores invoice line-item metadata without changing invoice headers,
 * payments, balances, or statuses. Dry-run is the default.
 *
 * Usage:
 *   php tools/repair_invoice_line_items.php --institution-id=1
 *   php tools/repair_invoice_line_items.php --institution-id=1 --expected-missing=3978 --expected-discounts=589 --expected-gross=4 --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'expected-missing::', 'expected-discounts::', 'expected-gross::', 'execute', 'help']);
if (isset($options['help'])) {
    echo "ScholarAIMS Invoice Line-Item Repair\n\n";
    echo "Dry-run:\n  php tools/repair_invoice_line_items.php --institution-id=1\n\n";
    echo "Execute:\n  php tools/repair_invoice_line_items.php --institution-id=1 --expected-missing=N --expected-discounts=N --expected-gross=N --execute\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 0;
$execute = isset($options['execute']);
$expectedMissing = isset($options['expected-missing']) ? (int)$options['expected-missing'] : null;
$expectedDiscounts = isset($options['expected-discounts']) ? (int)$options['expected-discounts'] : null;
$expectedGross = isset($options['expected-gross']) ? (int)$options['expected-gross'] : null;
if ($institutionId <= 0) {
    fwrite(STDERR, "--institution-id is required and must be positive.\n");
    exit(2);
}
if ($execute && ($expectedMissing === null || $expectedMissing < 0 || $expectedDiscounts === null || $expectedDiscounts < 0 || $expectedGross === null || $expectedGross < 0)) {
    fwrite(STDERR, "--execute requires non-negative --expected-missing, --expected-discounts, and --expected-gross.\n");
    exit(2);
}

$missingStmt = $conn->prepare(
    "SELECT fi.id, fi.title, fi.total_amount, fi.paid_amount, fi.discount_amount, fi.fee_plan_id
     FROM fee_invoices fi
     LEFT JOIN fee_invoice_items fii
       ON fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id
     WHERE fi.institution_id = ? AND fii.id IS NULL
     ORDER BY fi.id"
);
$missingStmt->bind_param('i', $institutionId);
$missingStmt->execute();
$missingRows = $missingStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$missingStmt->close();

$discountStmt = $conn->prepare(
    "SELECT fi.id, fi.title, fi.total_amount, fi.paid_amount, fi.discount_amount,
            fii.id AS item_id, fii.amount AS item_amount,
            fii.discount_amount AS item_discount, fii.paid_amount AS item_paid
     FROM fee_invoices fi
     JOIN fee_invoice_items fii
       ON fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id
     JOIN (
         SELECT institution_id, invoice_id
         FROM fee_invoice_items
         GROUP BY institution_id, invoice_id
         HAVING COUNT(*) = 1
     ) one_item ON one_item.institution_id = fi.institution_id AND one_item.invoice_id = fi.id
     WHERE fi.institution_id = ?
       AND ABS(fi.discount_amount - fii.discount_amount) > 0.009
       AND ABS(fi.total_amount - (fii.amount - fii.discount_amount)) < 0.01
       AND ABS(fi.paid_amount - fii.paid_amount) < 0.01
     ORDER BY fi.id"
);
$discountStmt->bind_param('i', $institutionId);
$discountStmt->execute();
$discountRows = $discountStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$discountStmt->close();

$grossStmt = $conn->prepare(
    "SELECT fi.id, fi.title, fi.total_amount, fi.paid_amount, fi.discount_amount,
            fii.id AS item_id, fii.amount AS item_amount,
            fii.discount_amount AS item_discount, fii.paid_amount AS item_paid
     FROM fee_invoices fi
     JOIN fee_invoice_items fii
       ON fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id
     JOIN (
         SELECT institution_id, invoice_id
         FROM fee_invoice_items
         GROUP BY institution_id, invoice_id
         HAVING COUNT(*) = 1
     ) one_item ON one_item.institution_id = fi.institution_id AND one_item.invoice_id = fi.id
     WHERE fi.institution_id = ?
       AND fi.discount_amount > 0
       AND ABS(fii.amount - fi.total_amount) < 0.01
       AND ABS(fii.discount_amount - fi.discount_amount) < 0.01
       AND ABS(fii.paid_amount - fi.paid_amount) < 0.01
       AND ABS(fi.total_amount - (fii.amount - fii.discount_amount)) > 0.009
     ORDER BY fi.id"
);
$grossStmt->bind_param('i', $institutionId);
$grossStmt->execute();
$grossRows = $grossStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$grossStmt->close();

echo "Invoice line-item repair\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\n";
echo 'Missing line items: ' . count($missingRows) . "\n";
echo 'Single-item discount metadata repairs: ' . count($discountRows) . "\n";
echo 'Single-item gross amount repairs: ' . count($grossRows) . "\n";
echo "Header totals/payments/statuses changed: 0\n";

if (!$execute) {
    echo "\nDry-run complete. No data changed.\n";
    exit(0);
}
if (count($missingRows) !== $expectedMissing || count($discountRows) !== $expectedDiscounts || count($grossRows) !== $expectedGross) {
    fwrite(STDERR, "Candidate counts changed. Nothing changed.\n");
    exit(1);
}

$backupDir = dirname(__DIR__) . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true)) {
    throw new RuntimeException('Could not create backup directory.');
}
$snapshot = [
    'created_at' => date(DATE_ATOM),
    'institution_id' => $institutionId,
    'missing_items' => $missingRows,
    'discount_items' => $discountRows,
    'gross_items' => $grossRows,
];
$snapshotJson = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($snapshotJson === false) throw new RuntimeException('Could not encode repair snapshot.');
$snapshotPath = $backupDir . '/invoice_line_items_' . date('Ymd_His') . '.json';
if (file_put_contents($snapshotPath, $snapshotJson) === false) throw new RuntimeException('Could not write repair snapshot.');
$snapshotHash = hash_file('sha256', $snapshotPath);

$lockMissing = $conn->prepare(
    'SELECT fi.id FROM fee_invoices fi LEFT JOIN fee_invoice_items fii ON fii.institution_id = fi.institution_id AND fii.invoice_id = fi.id WHERE fi.institution_id = ? AND fi.id = ? AND fii.id IS NULL FOR UPDATE'
);
$insertItem = $conn->prepare(
    'INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
);
$lockItem = $conn->prepare(
    'SELECT amount, discount_amount, paid_amount FROM fee_invoice_items WHERE institution_id = ? AND id = ? FOR UPDATE'
);
$updateItem = $conn->prepare(
    'UPDATE fee_invoice_items SET amount = ?, discount_amount = ? WHERE institution_id = ? AND id = ?'
);

$inserted = 0;
$updated = 0;
$conn->begin_transaction();
try {
    foreach ($missingRows as $row) {
        $invoiceId = (int)$row['id'];
        $lockMissing->bind_param('ii', $institutionId, $invoiceId);
        $lockMissing->execute();
        if (!$lockMissing->get_result()->fetch_assoc()) throw new RuntimeException("Invoice {$invoiceId} changed after review.");

        $title = trim((string)$row['title']) ?: 'Legacy Fee';
        $lowerTitle = strtolower($title);
        $category = str_contains($lowerTitle, 'sbte') || str_contains($lowerTitle, 'board')
            ? 'sbte_board'
            : ((!empty($row['fee_plan_id']) || preg_match('/^\d+(?:st|nd|rd|th)\s+Year\s*-/i', $title)) ? 'tuition_academic' : 'other_auxiliary');
        $headCode = $category === 'tuition_academic' ? 'LEGACY-PACKAGE' : ($category === 'sbte_board' ? 'LEGACY-SBTE' : 'LEGACY-AUX');
        $gross = round((float)$row['total_amount'] + (float)$row['discount_amount'], 2);
        $discount = round((float)$row['discount_amount'], 2);
        $paid = round((float)$row['paid_amount'], 2);
        $insertItem->bind_param('iisssddd', $institutionId, $invoiceId, $headCode, $title, $category, $gross, $discount, $paid);
        if (!$insertItem->execute() || $insertItem->affected_rows !== 1) throw new RuntimeException("Invoice {$invoiceId} item insert failed.");
        $inserted++;
    }

    foreach ($discountRows as $row) {
        $itemId = (int)$row['item_id'];
        $lockItem->bind_param('ii', $institutionId, $itemId);
        $lockItem->execute();
        $current = $lockItem->get_result()->fetch_assoc();
        if (!$current
            || abs((float)$current['amount'] - (float)$row['item_amount']) > 0.009
            || abs((float)$current['discount_amount'] - (float)$row['item_discount']) > 0.009
            || abs((float)$current['paid_amount'] - (float)$row['item_paid']) > 0.009) {
            throw new RuntimeException("Item {$itemId} changed after review.");
        }
        $gross = round((float)$row['total_amount'] + (float)$row['discount_amount'], 2);
        $discount = round((float)$row['discount_amount'], 2);
        $updateItem->bind_param('ddii', $gross, $discount, $institutionId, $itemId);
        if (!$updateItem->execute() || $updateItem->affected_rows !== 1) throw new RuntimeException("Item {$itemId} update failed.");
        $updated++;
    }

    foreach ($grossRows as $row) {
        $itemId = (int)$row['item_id'];
        $lockItem->bind_param('ii', $institutionId, $itemId);
        $lockItem->execute();
        $current = $lockItem->get_result()->fetch_assoc();
        if (!$current
            || abs((float)$current['amount'] - (float)$row['item_amount']) > 0.009
            || abs((float)$current['discount_amount'] - (float)$row['item_discount']) > 0.009
            || abs((float)$current['paid_amount'] - (float)$row['item_paid']) > 0.009) {
            throw new RuntimeException("Item {$itemId} changed after review.");
        }
        $gross = round((float)$row['total_amount'] + (float)$row['discount_amount'], 2);
        $discount = round((float)$row['discount_amount'], 2);
        $updateItem->bind_param('ddii', $gross, $discount, $institutionId, $itemId);
        if (!$updateItem->execute() || $updateItem->affected_rows !== 1) throw new RuntimeException("Item {$itemId} gross update failed.");
        $updated++;
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    $lockMissing->close();
    $insertItem->close();
    $lockItem->close();
    $updateItem->close();
}

logAdminAction($conn, $institutionId, 'system-cli', 'INVOICE_LINE_ITEM_REPAIR', json_encode([
    'inserted_items' => $inserted,
    'updated_items' => $updated,
    'invoice_headers_changed' => 0,
    'payments_changed' => 0,
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));

echo "\nRepair committed: {$inserted} items inserted, {$updated} items normalized.\n";
echo "Invoice headers changed: 0\nPayments changed: 0\n";
echo "Snapshot: {$snapshotPath}\nSnapshot SHA-256: {$snapshotHash}\n";
