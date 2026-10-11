<?php

/**
 * Repairs only the verified FoxPro OF1 auxiliary-invoice collision shape.
 *
 * Dry-run is the default. Execute requires the institution and the exact
 * expected candidate count so a changed dataset fails closed.
 *
 * Usage:
 *   php tools/repair_invoice_reconciliation.php --institution-id=1
 *   php tools/repair_invoice_reconciliation.php --institution-id=1 --expected-count=102 --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/InvoiceIntegrityAuditService.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'expected-count::', 'execute', 'help']);
if (isset($options['help'])) {
    echo "ScholarAIMS Verified Invoice Reconciliation Repair\n\n";
    echo "Dry-run:\n  php tools/repair_invoice_reconciliation.php --institution-id=1\n\n";
    echo "Execute:\n  php tools/repair_invoice_reconciliation.php --institution-id=1 --expected-count=102 --execute\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 0;
$execute = isset($options['execute']);
$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : null;
if ($institutionId <= 0) {
    fwrite(STDERR, "--institution-id is required and must be positive.\n");
    exit(2);
}
if ($execute && ($expectedCount === null || $expectedCount <= 0)) {
    fwrite(STDERR, "--execute requires a positive --expected-count.\n");
    exit(2);
}

$service = new InvoiceIntegrityAuditService($conn, $institutionId);
$review = $service->paymentReconciliationReview(5000);
$candidates = array_values(array_filter(
    $review['rows'],
    static fn(array $row): bool => $row['confidence'] === 'high'
        && $row['classification'] === 'foxpro_auxiliary_invoice_collision'
));
$manualReview = (int)$review['summary']['manual_review'];

echo "Verified invoice reconciliation repair\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}\n";
echo "Verified candidates: " . count($candidates) . "\n";
echo "Manual-review invoices excluded: {$manualReview}\n";
echo "Proposed invoice total change: Rs. " . number_format((float)$review['summary']['proposed_total_change'], 2) . "\n";
echo "Proposed paid-header change: Rs. " . number_format((float)$review['summary']['proposed_paid_change'], 2) . "\n";

if (!$execute) {
    echo "\nDry-run complete. No data changed.\n";
    exit(0);
}

if (count($candidates) !== $expectedCount) {
    fwrite(STDERR, "Candidate count changed: expected {$expectedCount}, found " . count($candidates) . ". Nothing changed.\n");
    exit(1);
}

$candidateIds = array_column($candidates, 'invoice_id');
$snapshot = [
    'created_at' => date(DATE_ATOM),
    'institution_id' => $institutionId,
    'candidate_count' => count($candidateIds),
    'manual_review_count' => $manualReview,
    'invoices' => [],
];

$invoiceSelect = $conn->prepare('SELECT * FROM fee_invoices WHERE institution_id = ? AND id = ?');
$itemSelect = $conn->prepare('SELECT * FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? ORDER BY id');
$paymentSelect = $conn->prepare('SELECT * FROM fee_payments WHERE institution_id = ? AND invoice_id = ? ORDER BY id');
foreach ($candidateIds as $invoiceId) {
    $invoiceSelect->bind_param('ii', $institutionId, $invoiceId);
    $invoiceSelect->execute();
    $invoice = $invoiceSelect->get_result()->fetch_assoc();
    $itemSelect->bind_param('ii', $institutionId, $invoiceId);
    $itemSelect->execute();
    $items = $itemSelect->get_result()->fetch_all(MYSQLI_ASSOC);
    $paymentSelect->bind_param('ii', $institutionId, $invoiceId);
    $paymentSelect->execute();
    $payments = $paymentSelect->get_result()->fetch_all(MYSQLI_ASSOC);
    $snapshot['invoices'][] = ['invoice' => $invoice, 'items' => $items, 'payments' => $payments];
}
$invoiceSelect->close();
$itemSelect->close();
$paymentSelect->close();

$backupDir = dirname(__DIR__) . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true)) {
    throw new RuntimeException('Could not create the backup directory.');
}
$snapshotJson = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($snapshotJson === false) {
    throw new RuntimeException('Could not encode the pre-repair snapshot.');
}
$snapshotPath = $backupDir . '/invoice_reconciliation_' . date('Ymd_His') . '.json';
if (file_put_contents($snapshotPath, $snapshotJson) === false) {
    throw new RuntimeException('Could not write the pre-repair snapshot.');
}
$snapshotHash = hash_file('sha256', $snapshotPath);

$lockInvoice = $conn->prepare('SELECT total_amount, paid_amount, discount_amount, status FROM fee_invoices WHERE institution_id = ? AND id = ? FOR UPDATE');
$lockItems = $conn->prepare('SELECT id, amount, paid_amount, discount_amount FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? ORDER BY id FOR UPDATE');
$lockPayments = $conn->prepare("SELECT id, amount, transaction_ref, status FROM fee_payments WHERE institution_id = ? AND invoice_id = ? ORDER BY id FOR UPDATE");
$updateInvoice = $conn->prepare("UPDATE fee_invoices SET total_amount = ?, paid_amount = ?, status = 'paid' WHERE institution_id = ? AND id = ?");
$updateItem = $conn->prepare('UPDATE fee_invoice_items SET amount = ?, paid_amount = ? WHERE institution_id = ? AND id = ?');

$updated = 0;
$conn->begin_transaction();
try {
    foreach ($candidates as $candidate) {
        $invoiceId = (int)$candidate['invoice_id'];
        $lockInvoice->bind_param('ii', $institutionId, $invoiceId);
        $lockInvoice->execute();
        $invoice = $lockInvoice->get_result()->fetch_assoc();
        if (!$invoice
            || abs((float)$invoice['total_amount'] - (float)$candidate['total_amount']) > 0.009
            || abs((float)$invoice['paid_amount'] - (float)$candidate['header_paid']) > 0.009
            || abs((float)$invoice['discount_amount']) > 0.009) {
            throw new RuntimeException("Invoice {$invoiceId} changed after review.");
        }

        $lockItems->bind_param('ii', $institutionId, $invoiceId);
        $lockItems->execute();
        $items = $lockItems->get_result()->fetch_all(MYSQLI_ASSOC);
        if (count($items) !== 1 || abs((float)$items[0]['discount_amount']) > 0.009) {
            throw new RuntimeException("Invoice {$invoiceId} no longer has one undiscounted item.");
        }

        $lockPayments->bind_param('ii', $institutionId, $invoiceId);
        $lockPayments->execute();
        $payments = $lockPayments->get_result()->fetch_all(MYSQLI_ASSOC);
        $captured = 0.0;
        $capturedCount = 0;
        foreach ($payments as $payment) {
            if ($payment['status'] !== 'captured') {
                continue;
            }
            if (!str_starts_with((string)$payment['transaction_ref'], 'OF1-P-')) {
                throw new RuntimeException("Invoice {$invoiceId} contains a non-OF1 captured payment.");
            }
            $captured += (float)$payment['amount'];
            $capturedCount++;
        }
        $captured = round($captured, 2);
        if ($capturedCount < 2 || abs($captured - (float)$candidate['proposed_total']) > 0.009) {
            throw new RuntimeException("Invoice {$invoiceId} payment evidence changed after review.");
        }

        $updateInvoice->bind_param('ddii', $captured, $captured, $institutionId, $invoiceId);
        if (!$updateInvoice->execute() || $updateInvoice->affected_rows !== 1) {
            throw new RuntimeException("Invoice {$invoiceId} header update failed.");
        }
        $itemId = (int)$items[0]['id'];
        $updateItem->bind_param('ddii', $captured, $captured, $institutionId, $itemId);
        if (!$updateItem->execute() || $updateItem->affected_rows !== 1) {
            throw new RuntimeException("Invoice {$invoiceId} item update failed.");
        }
        $updated++;
    }

    $postReview = $service->paymentReconciliationReview(5000);
    if ((int)$postReview['summary']['high_confidence_proposals'] !== 0
        || (int)$postReview['summary']['manual_review'] !== $manualReview) {
        throw new RuntimeException('Post-repair reconciliation did not reach the expected state.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Repair rolled back: {$e->getMessage()}\n");
    exit(1);
} finally {
    $lockInvoice->close();
    $lockItems->close();
    $lockPayments->close();
    $updateInvoice->close();
    $updateItem->close();
}

logAdminAction($conn, $institutionId, 'system-cli', 'INVOICE_RECONCILIATION_REPAIR', json_encode([
    'updated_invoices' => $updated,
    'excluded_manual_review' => $manualReview,
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));

echo "\nRepair committed: {$updated} invoice headers and line items reconciled.\n";
echo "Payments changed: 0\n";
echo "Manual-review invoices changed: 0\n";
echo "Snapshot: {$snapshotPath}\n";
echo "Snapshot SHA-256: {$snapshotHash}\n";
