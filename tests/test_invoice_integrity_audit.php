<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/InvoiceIntegrityAuditService.php';

function invoiceAuditExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

/** @return array<string, string> */
function invoiceAuditFingerprint(mysqli $conn): array
{
    $queries = [
        'invoices' => "SELECT COUNT(*) AS row_count,
                              COALESCE(SUM(total_amount), 0) AS amount_total,
                              COALESCE(SUM(paid_amount), 0) AS paid_total,
                              COALESCE(MAX(updated_at), '1970-01-01') AS latest_update
                       FROM fee_invoices",
        'items' => "SELECT COUNT(*) AS row_count,
                           COALESCE(SUM(amount), 0) AS amount_total,
                           COALESCE(SUM(discount_amount), 0) AS discount_total,
                           COALESCE(SUM(paid_amount), 0) AS paid_total,
                           COALESCE(MAX(updated_at), '1970-01-01') AS latest_update
                    FROM fee_invoice_items",
        'payments' => "SELECT COUNT(*) AS row_count,
                              COALESCE(SUM(amount), 0) AS amount_total,
                              COALESCE(MAX(updated_at), '1970-01-01') AS latest_update
                       FROM fee_payments",
    ];

    $fingerprint = [];
    foreach ($queries as $name => $sql) {
        $stmt = $conn->prepare($sql);
        if (!$stmt || !$stmt->execute()) {
            throw new RuntimeException("Could not fingerprint {$name}");
        }
        $fingerprint[$name] = hash('sha256', json_encode($stmt->get_result()->fetch_assoc()));
        $stmt->close();
    }
    return $fingerprint;
}

echo "=== Invoice Integrity Audit Safety Test ===\n";

$before = invoiceAuditFingerprint($conn);
$service = new InvoiceIntegrityAuditService($conn);
$report = $service->run(1);
$review = $service->paymentReconciliationReview(500);
$after = invoiceAuditFingerprint($conn);

invoiceAuditExpect(($report['scope']['mode'] ?? '') === 'read_only', 'report declares read-only mode');
invoiceAuditExpect(isset($report['snapshot']['invoice_count']), 'report contains an invoice snapshot');
invoiceAuditExpect(count($report['checks'] ?? []) >= 10, 'report contains the expected integrity checks');
$checkCodes = array_column($report['checks'] ?? [], 'code');
invoiceAuditExpect(in_array('package_assignment_billing_mismatch', $checkCodes, true), 'audit reconciles active package assignments against invoiced package composition');
invoiceAuditExpect(in_array('standalone_package_item_leakage', $checkCodes, true), 'audit detects package line items leaking into standalone charges');
invoiceAuditExpect(($review['scope']['mode'] ?? '') === 'read_only_proposal', 'reconciliation review declares proposal-only mode');
invoiceAuditExpect(
    ($review['summary']['mismatched_invoices'] ?? -1)
        === (($review['summary']['high_confidence_proposals'] ?? 0) + ($review['summary']['manual_review'] ?? 0)),
    'every payment mismatch is classified exactly once'
);
invoiceAuditExpect($before === $after, 'invoice, item, and payment tables are unchanged after the audit');

$source = file_get_contents(__DIR__ . '/../includes/InvoiceIntegrityAuditService.php');
$cancelledAssignmentFilter = str_contains($source, "fi.status NOT IN ('cancelled', 'exempted')");
invoiceAuditExpect($cancelledAssignmentFilter, 'cancelled package invoices are excluded from assignment warnings');
invoiceAuditExpect(
    str_contains($source, 'AND fii.fee_assignment_id IS NULL'),
    'mixed legacy vouchers with contract-owned line items are not misclassified as standalone leakage'
);
$mutationSql = preg_match('/\b(?:INSERT\s+INTO|UPDATE\s+[`a-z_]|DELETE\s+FROM|REPLACE\s+INTO|TRUNCATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE)\b/i', $source);
invoiceAuditExpect($mutationSql === 0, 'audit service contains no SQL mutation statement');

echo "Invoice integrity audit safety test passed.\n";
