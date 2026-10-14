<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/FoxProFeeArrangementEvidenceService.php';

$service = new FoxProFeeArrangementEvidenceService();
$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) throw new RuntimeException($message);
};
$payment = static fn(float $amount, int $year): array => [[
    'amount' => $amount,
    'status' => 'captured',
    'academic_year_no' => $year,
]];

$oneTime = $service->analyze([
    'AMOUNTA1' => '60000', 'AMOUNT1' => '60000', 'AM1' => 'T', 'V_NO1' => '1',
    'CONCESSION' => 'None',
], 1, [1 => $payment(60000, 1)]);
$assert($oneTime['classification'] === 'verified_closed_one_time', 'One paid annual slot must be one-time.');
$assert($oneTime['proposed_decision'] === 'one_time', 'One-time decision missing.');
$assert($oneTime['outstanding_amount'] === 0.0, 'One-time balance must be zero.');

$installments = $service->analyze([
    'AMOUNTA3' => '20000',
    'AMOUNT7' => '10000', 'AM7' => 'T', 'V_NO7' => '7',
    'AMOUNT8' => '10000', 'AM8' => 'T', 'V_NO8' => '8',
    'CONCESSION' => 'None',
], 3, [7 => $payment(10000, 3), 8 => $payment(10000, 3)]);
$assert($installments['classification'] === 'verified_closed_installments', 'Two paid slots must prove installments.');
$assert($installments['proposed_decision'] === 'installments', 'Installment decision missing.');

$open = $service->analyze([
    'AMOUNTA1' => '40000',
    'AMOUNT1' => '10000', 'AM1' => 'T', 'V_NO1' => '1',
    'AMOUNT2' => '10000', 'AM2' => 'T', 'V_NO2' => '2',
], 1, [1 => $payment(10000, 1), 2 => $payment(10000, 1)]);
$assert($open['classification'] === 'verified_open_installment_pattern', 'Repeated split payments must prove an installment pattern.');
$assert($open['recurring_amount'] === 10000.0, 'Recurring amount must come from repeated source amounts.');
$assert($open['outstanding_amount'] === 20000.0, 'Open contract balance is wrong.');

$unknown = $service->analyze([
    'AMOUNTA1' => '40000', 'AMOUNT1' => '20000', 'AM1' => 'T', 'V_NO1' => '1',
], 1, [1 => $payment(20000, 1)]);
$assert($unknown['classification'] === 'verified_contract_arrangement_unknown', 'One partial payment must not be guessed as an installment.');
$assert($unknown['proposed_decision'] === null, 'Ambiguous partial payment must have no automatic decision.');

$mismatch = $service->analyze([
    'AMOUNTA2' => '30000', 'AMOUNT4' => '15000', 'AM4' => 'T', 'V_NO4' => '4',
], 2, [4 => $payment(14000, 2)]);
$assert(!$mismatch['valid'], 'Mismatched imported payment must fail closed.');
$assert($mismatch['classification'] === 'import_mismatch', 'Mismatch classification is wrong.');

$wrongYear = $service->analyze([
    'AMOUNTA2' => '15000', 'AMOUNT4' => '15000', 'AM4' => 'T', 'V_NO4' => '4',
], 2, [4 => $payment(15000, 1)]);
$assert(!$wrongYear['valid'], 'Wrong academic-year import must fail closed.');

$refunded = $service->analyze([
    'AMOUNTA1' => '17000', 'AMOUNT1' => '20000', 'AM1' => 'T', 'V_NO1' => '1',
    'RET_AMOUN1' => '-3000', 'CONCESSION' => 'None',
], 1, [1 => $payment(20000, 1)]);
$assert($refunded['valid'], 'A reconciled FoxPro refund remains valid evidence.');
$assert($refunded['classification'] === 'verified_closed_with_refund', 'Refunded contracts must be separated from automatic closed-contract conversion.');
$assert($refunded['proposed_decision'] === null, 'Refunded contracts must not receive an automatic billing decision.');
$assert(!$refunded['schedule_proven'], 'Refunded contracts require lifecycle review even when their balance closes.');

echo "FoxPro fee-arrangement evidence tests: {$assertions}/{$assertions} passed\n";
