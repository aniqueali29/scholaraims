<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PreviewService.php';

function previewGroupingAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$method = new ReflectionMethod(PreviewService::class, 'groupInvoiceRowsByStudent');
$rows = [
    ['id' => 10, 'student_id' => 7, 'consumer_number' => 'R-1', 'title' => 'Tuition', 'total_amount' => 25000, 'paid_amount' => 25000, 'balance_amount' => 0, 'discount_amount' => 0, 'contract_gross_amount' => 60000, 'contract_discount_amount' => 0, 'status' => 'paid', 'account_status' => 'paid', 'due_date' => '2026-07-01', 'created_at' => '2026-07-01 10:00:00'],
    ['id' => 11, 'student_id' => 7, 'consumer_number' => 'R-2', 'title' => 'Uniform', 'total_amount' => 1500, 'paid_amount' => 1500, 'balance_amount' => 0, 'discount_amount' => 0, 'contract_gross_amount' => 60000, 'contract_discount_amount' => 0, 'status' => 'paid', 'account_status' => 'paid', 'due_date' => '2026-07-02', 'created_at' => '2026-07-02 10:00:00'],
    ['id' => 12, 'student_id' => 8, 'consumer_number' => 'R-3', 'title' => 'Tuition', 'total_amount' => 56000, 'paid_amount' => 56000, 'balance_amount' => 0, 'discount_amount' => 0, 'contract_gross_amount' => 56000, 'contract_discount_amount' => 0, 'status' => 'paid', 'account_status' => 'paid', 'due_date' => '2026-07-01', 'created_at' => '2026-07-01 10:00:00'],
];

$grouped = $method->invoke(null, $rows);
previewGroupingAssert(count($grouped) === 2, 'Three invoices for two students produce two export rows');
previewGroupingAssert((int)$grouped[0]['invoice_count'] === 2, 'Multiple invoices remain counted in the combined student row');
previewGroupingAssert(abs((float)$grouped[0]['total_amount'] - 26500.0) < 0.01, 'Combined row preserves total billed amount');
previewGroupingAssert(abs((float)$grouped[0]['paid_amount'] - 26500.0) < 0.01, 'Combined row preserves total collected amount');
previewGroupingAssert(abs((float)$grouped[0]['contract_gross_amount'] - 60000.0) < 0.01, 'Package gross is not multiplied by invoice count');
previewGroupingAssert(str_contains((string)$grouped[0]['title'], 'Tuition (Rs. 25,000.00)') && str_contains((string)$grouped[0]['title'], 'Uniform (Rs. 1,500.00)'), 'Combined row retains each invoice title and amount');

$sortMethod = new ReflectionMethod(PreviewService::class, 'sortInvoiceRowsChronologically');
$sorted = $sortMethod->invoke(null, [
    ['id' => 19, 'created_at' => '2026-10-19 09:00:00'],
    ['id' => 2, 'created_at' => '2026-06-01 09:00:00'],
    ['id' => 10, 'created_at' => '2026-06-01 09:00:00'],
]);
previewGroupingAssert(array_column($sorted, 'id') === [2, 10, 19], 'Invoice export is ordered oldest to newest with a stable ID tie-breaker');
