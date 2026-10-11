<?php

require_once __DIR__ . '/../includes/FeeInvoiceService.php';

$passed = 0;
function billingProjectionExpect(bool $condition, string $message): void {
    global $passed;
    if (!$condition) throw new RuntimeException('Assertion failed: ' . $message);
    $passed++;
    echo "  [PASS] {$message}\n";
}

$method = new ReflectionMethod(FeeInvoiceService::class, 'projectAssignmentCharge');
$project = static fn(array $row, float $billed, string $mode = 'scheduled', float $fixed = 0.0): array
    => $method->invoke(null, $row, $billed, $mode, $fixed);

$base = [
    'contract_net_amount' => 40000.00,
    'billing_mode' => 'installments',
    'installment_count' => 8,
    'first_installment_amount' => 5000.00,
    'recurring_amount' => 5000.00,
    'next_installment_no' => 2,
];

echo "=== Invoice Billing Projection Tests ===\n";
$monthly = $project($base, 5000.00);
billingProjectionExpect($monthly['status'] === 'ready', 'monthly installment is eligible');
billingProjectionExpect((float)$monthly['charge_amount'] === 5000.00, 'monthly installment uses the configured recurring amount');
billingProjectionExpect((float)$monthly['unbilled_amount'] === 35000.00, 'unbilled amount is contract net less issued charges');
billingProjectionExpect($monthly['status'] === 'ready' && (float)$monthly['charge_amount'] === 5000.00 && (float)$monthly['unbilled_amount'] === 35000.00, 'Rs. 60,000 pattern supports Rs. 20,000 admission plus the configured Rs. 5,000 tuition schedule');

$last = $base;
$last['next_installment_no'] = 8;
$lastCharge = $project($last, 35000.00);
billingProjectionExpect($lastCharge['status'] === 'ready' && (float)$lastCharge['charge_amount'] === 5000.00, 'final installment closes the remaining contract amount');

$smallerLast = $base;
$smallerLast['next_installment_no'] = 8;
$smallerLastCharge = $project($smallerLast, 37000.00);
billingProjectionExpect($smallerLastCharge['status'] === 'ready' && (float)$smallerLastCharge['charge_amount'] === 3000.00, 'final installment is reduced to the exact smaller contract balance');

$aiPackage = $base;
$aiPackage['contract_net_amount'] = 48000.00;
$aiPackage['first_installment_amount'] = 6000.00;
$aiPackage['recurring_amount'] = 6000.00;
$aiMonthly = $project($aiPackage, 6000.00);
billingProjectionExpect($aiMonthly['status'] === 'ready' && (float)$aiMonthly['charge_amount'] === 6000.00 && (float)$aiMonthly['unbilled_amount'] === 42000.00, 'Rs. 68,000 pattern supports Rs. 20,000 admission plus the configured Rs. 6,000 tuition schedule');

$brokenLast = $base;
$brokenLast['next_installment_no'] = 8;
$brokenLast['recurring_amount'] = 4000.00;
$broken = $project($brokenLast, 30000.00);
billingProjectionExpect($broken['reason_code'] === 'final_installment_incomplete', 'incomplete final installment is skipped instead of orphaning a balance');

$missingAmount = $base;
$missingAmount['recurring_amount'] = null;
billingProjectionExpect($project($missingAmount, 5000.00)['reason_code'] === 'missing_scheduled_amount', 'missing recurring amount fails closed');

$deferred = $base;
$deferred['billing_mode'] = 'deferred';
$deferred['installment_count'] = 1;
$deferred['next_installment_no'] = 1;
$promise = $project($deferred, 22500.00);
billingProjectionExpect($promise['status'] === 'ready' && (float)$promise['charge_amount'] === 17500.00, 'promised balance bills the full unbilled contract amount');

billingProjectionExpect($project($base, 40000.00)['reason_code'] === 'no_unbilled_balance', 'fully billed contract is skipped');
billingProjectionExpect($project($base, 5000.00, 'fixed', 36000.00)['reason_code'] === 'charge_exceeds_unbilled', 'fixed charge cannot exceed unbilled balance');

$settlement = $base;
$settlement['next_installment_no'] = null;
$settlementCharge = $project($settlement, 15000.00, 'remaining');
billingProjectionExpect($settlementCharge['status'] === 'ready' && (float)$settlementCharge['charge_amount'] === 25000.00, 'final settlement can close unbilled contract value after the schedule pointer is exhausted');

echo "\n=== Summary: {$passed} Passed, 0 Failed ===\n";
