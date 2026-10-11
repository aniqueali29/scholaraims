<?php

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/InvoiceIntegrityAuditService.php';

$options = getopt('', ['institution-id::', 'limit::', 'json', 'help']);
if (isset($options['help'])) {
    echo "ScholarAIMS Invoice Reconciliation Review (read-only)\n\n";
    echo "Usage:\n";
    echo "  php tools/review_invoice_reconciliation.php [--institution-id=ID] [--limit=500] [--json]\n\n";
    echo "This command proposes corrections but never writes them.\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : null;
$limit = isset($options['limit']) ? (int)$options['limit'] : 500;
if (($institutionId !== null && $institutionId <= 0) || $limit < 1 || $limit > 5000) {
    fwrite(STDERR, "Invalid option. Institution ID must be positive and limit must be 1-5000.\n");
    exit(2);
}

try {
    $report = (new InvoiceIntegrityAuditService($conn, $institutionId))
        ->paymentReconciliationReview($limit);
} catch (Throwable $e) {
    fwrite(STDERR, "Invoice reconciliation review failed: {$e->getMessage()}\n");
    exit(2);
}

if (isset($options['json'])) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

$scope = $institutionId === null ? 'all institutions' : "institution {$institutionId}";
echo "============================================================\n";
echo " SCHOLARAIMS INVOICE RECONCILIATION REVIEW — READ ONLY\n";
echo "============================================================\n";
echo "Scope: {$scope}\n";
echo "No invoice, item, or payment is changed by this command.\n\n";

$summary = $report['summary'];
echo "SUMMARY\n";
echo "  Mismatched invoices: " . number_format($summary['mismatched_invoices']) . "\n";
echo "  High-confidence proposals: " . number_format($summary['high_confidence_proposals']) . "\n";
echo "  Manual review required: " . number_format($summary['manual_review']) . "\n";
echo "  Current header paid: Rs. " . number_format($summary['current_header_paid'], 2) . "\n";
echo "  Captured payments: Rs. " . number_format($summary['captured_payment_total'], 2) . "\n";
echo "  Net difference: Rs. " . number_format($summary['net_difference'], 2) . "\n\n";
echo "HIGH-CONFIDENCE PROPOSAL TOTALS\n";
echo "  Current invoice total: Rs. " . number_format($summary['proposed_current_total'], 2) . "\n";
echo "  Corrected invoice total: Rs. " . number_format($summary['proposed_corrected_total'], 2) . "\n";
echo "  Invoice total increase: Rs. " . number_format($summary['proposed_total_change'], 2) . "\n";
echo "  Header paid increase: Rs. " . number_format($summary['proposed_paid_change'], 2) . "\n\n";

foreach ($report['rows'] as $row) {
    $tag = $row['confidence'] === 'high' ? 'PROPOSE' : 'REVIEW';
    echo "[{$tag}] invoice={$row['invoice_id']} institution={$row['institution_id']} student={$row['student_id']}\n";
    echo "  {$row['title']} | header total " . number_format($row['total_amount'], 2)
        . " | header paid " . number_format($row['header_paid'], 2)
        . " | captured " . number_format($row['captured_paid'], 2) . "\n";
    echo "  {$row['classification']}: {$row['reason']}\n";
    if ($row['confidence'] === 'high') {
        echo "  Proposed header/item total and paid: Rs. " . number_format($row['proposed_total'], 2)
            . "; status: {$row['proposed_status']}\n";
    }
}

echo "\nReview complete. Nothing was changed.\n";
