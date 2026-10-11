<?php

require_once __DIR__ . '/../includes/FeeArrangementReconciliationService.php';

$passed = 0;
function reconciliationExpect(bool $condition, string $message): void {
    global $passed;
    if (!$condition) throw new RuntimeException('Assertion failed: ' . $message);
    $passed++;
    echo "  [PASS] {$message}\n";
}

$reflection = new ReflectionClass(FeeArrangementReconciliationService::class);
$service = $reflection->newInstanceWithoutConstructor();
$build = new ReflectionMethod(FeeArrangementReconciliationService::class, 'buildStudentCandidate');

$student = [
    'student_id' => 900001,
    'roll_no' => 'DEV_TEST_RECONCILE_1',
    'student_name' => 'DEV_TEST Reconciliation',
    'assignments' => [
        [
            'id' => 101, 'plan_name' => 'Admission Package', 'plan_type' => 'admission',
            'plan_total' => 20000.0, 'billing_mode' => 'one_time', 'contract_net_amount' => null,
            'academic_year_no' => 1, 'fee_plan_item_id' => 1001,
        ],
        [
            'id' => 102, 'plan_name' => 'Tuition Package', 'plan_type' => 'tuition',
            'plan_total' => 40000.0, 'billing_mode' => 'installments', 'contract_net_amount' => null,
            'academic_year_no' => 1, 'fee_plan_item_id' => 1002,
        ],
    ],
];

$invoice = static function (int $id, float $net, float $discount): array {
    return [
        'id' => $id, 'student_id' => 900001, 'title' => '1st Year - Fee Package',
        'total_amount' => $net, 'paid_amount' => $net, 'discount_amount' => $discount,
        'status' => 'paid', 'captured_total' => $net, 'academic_year_no' => 1,
        'due_date' => '2026-07-15', 'created_at' => '2026-07-01 10:00:00',
        'items' => [[
            'fee_assignment_id' => null, 'fee_head_title' => 'Legacy package',
            'amount' => $net + $discount, 'discount_amount' => $discount, 'paid_amount' => $net,
        ]],
    ];
};

echo "=== Fee Arrangement Reconciliation Tests ===\n";

$split = $build->invoke($service, $student, [$invoice(201, 29000.0, 20000.0)]);
$candidate = $split['candidate'] ?? [];
$allocations = $candidate['allocations'] ?? [];
reconciliationExpect(count($allocations) === 2, 'package net is split across admission and tuition assignments');
reconciliationExpect((float)$allocations[0]['amount'] === 20000.0 && (float)$allocations[0]['discount_amount'] === 0.0, 'admission allocation remains undiscounted');
reconciliationExpect((float)$allocations[1]['amount'] === 29000.0 && (float)$allocations[1]['discount_amount'] === 20000.0, 'header concession is preserved on the tuition allocation');
reconciliationExpect(
    round(array_sum(array_column($allocations, 'amount')) - array_sum(array_column($allocations, 'discount_amount')), 2) === 29000.0,
    'split allocation net still equals the immutable invoice total'
);

$separate = $build->invoke($service, $student, [
    $invoice(202, 20000.0, 20000.0),
    $invoice(203, 9000.0, 0.0),
]);
$separateAllocations = $separate['candidate']['allocations'] ?? [];
$firstInvoice = array_values(array_filter($separateAllocations, static fn(array $row): bool => (int)$row['invoice_id'] === 202));
reconciliationExpect(count($firstInvoice) === 1, 'single-line legacy voucher remains a single linked allocation');
reconciliationExpect((float)$firstInvoice[0]['amount'] === 40000.0 && (float)$firstInvoice[0]['discount_amount'] === 20000.0, 'single-line voucher preserves its original gross and concession');
reconciliationExpect((float)$firstInvoice[0]['paid_amount'] === 20000.0, 'discount restoration never changes captured payment allocation');

echo "\n=== Summary: {$passed} Passed, 0 Failed ===\n";
