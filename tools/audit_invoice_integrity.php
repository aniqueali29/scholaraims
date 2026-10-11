<?php

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/InvoiceIntegrityAuditService.php';

$options = getopt('', ['institution-id::', 'limit::', 'json', 'help']);
if (isset($options['help'])) {
    echo "ScholarAIMS Invoice Integrity Audit (read-only)\n\n";
    echo "Usage:\n";
    echo "  php tools/audit_invoice_integrity.php [--institution-id=ID] [--limit=10] [--json]\n\n";
    echo "No records are inserted, updated, deleted, reconciled, or regenerated.\n";
    exit(0);
}

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : null;
if ($institutionId !== null && $institutionId <= 0) {
    fwrite(STDERR, "--institution-id must be a positive integer.\n");
    exit(2);
}
$sampleLimit = isset($options['limit']) ? (int)$options['limit'] : 10;
if ($sampleLimit < 1 || $sampleLimit > 100) {
    fwrite(STDERR, "--limit must be between 1 and 100.\n");
    exit(2);
}

try {
    $report = (new InvoiceIntegrityAuditService($conn, $institutionId))->run($sampleLimit);
} catch (Throwable $e) {
    fwrite(STDERR, "Invoice integrity audit failed: {$e->getMessage()}\n");
    exit(2);
}

if (isset($options['json'])) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    $scope = $institutionId === null ? 'all institutions' : "institution {$institutionId}";
    echo "============================================================\n";
    echo " SCHOLARAIMS INVOICE INTEGRITY AUDIT — READ ONLY\n";
    echo "============================================================\n";
    echo "Scope: {$scope}\n";
    echo "Safety: no financial record is changed by this command.\n\n";

    $snapshot = $report['snapshot'];
    echo "LEDGER SNAPSHOT\n";
    echo "  Invoices: " . number_format($snapshot['invoice_count']) . "\n";
    echo "  Students with invoices: " . number_format($snapshot['students_with_invoices']) . "\n";
    echo "  Invoice total: Rs. " . number_format($snapshot['invoice_total'], 2) . "\n";
    echo "  Header paid total: Rs. " . number_format($snapshot['header_paid_total'], 2) . "\n";
    echo "  Captured payment total: Rs. " . number_format($snapshot['captured_payment_total'], 2) . "\n";
    echo "  Open balance: Rs. " . number_format($snapshot['open_balance'], 2) . "\n\n";

    echo "INTEGRITY CHECKS\n";
    foreach ($report['checks'] as $check) {
        $tag = strtoupper($check['result']);
        echo "  [{$tag}] {$check['label']}: " . number_format($check['count']);
        if ($check['count'] > 0 && $check['amount_delta'] > 0) {
            echo " (amount/difference Rs. " . number_format($check['amount_delta'], 2) . ')';
        }
        echo "\n";
        foreach ($check['samples'] as $sample) {
            echo "      institution={$sample['institution_id']} record={$sample['record_id']} {$sample['detail']}\n";
        }
    }

    $summary = $report['summary'];
    echo "\nSUMMARY: {$summary['pass']} passed, {$summary['warn']} warnings, {$summary['fail']} failures.\n";
    echo $summary['fail'] > 0
        ? "RESULT: ACTION REQUIRED. Review exceptions before invoice centralization.\n"
        : "RESULT: No blocking ledger-integrity exceptions found.\n";
}

exit($report['summary']['fail'] > 0 ? 1 : 0);
