<?php

require_once __DIR__ . '/../includes/AdmissionPaymentGateService.php';

$buildEligibility = new ReflectionMethod(AdmissionPaymentGateService::class, 'buildEligibility');
$gate = (new ReflectionClass(AdmissionPaymentGateService::class))->newInstanceWithoutConstructor();

$admission = [
    'assignment_id' => 1, 'financial_purpose' => 'admission', 'billing_mode' => 'installments',
    'contract_gross_amount' => 20000, 'contract_discount_amount' => 0, 'contract_net_amount' => 20000,
    'invoice_id' => 10, 'installment_no' => 1, 'invoice_status' => 'paid',
    'total_amount' => 5000, 'paid_amount' => 5000,
];
$tuition = [
    'assignment_id' => 2, 'financial_purpose' => 'tuition', 'billing_mode' => 'installments',
    'contract_gross_amount' => 40000, 'contract_discount_amount' => 0, 'contract_net_amount' => 40000,
    'invoice_id' => null,
];

$deferred = $buildEligibility->invoke($gate, [$admission, $tuition]);
if (empty($deferred['eligible']) || (float)$deferred['fee_summary']['tuition_total'] !== 40000.0
    || (float)$deferred['fee_summary']['due_now'] !== 0.0
    || (float)$deferred['fee_summary']['total_outstanding'] !== 55000.0) {
    fwrite(STDERR, "FAIL: Deferred tuition remains in the contract while only the admission deposit is required now.\n");
    exit(1);
}

$waivedTuition = $tuition;
$waivedTuition['contract_discount_amount'] = 40000;
$waivedTuition['contract_net_amount'] = 0;
$waived = $buildEligibility->invoke($gate, [$admission, $waivedTuition]);
if (empty($waived['eligible']) || (float)$waived['fee_summary']['tuition_gross'] !== 40000.0
    || (float)$waived['fee_summary']['tuition_discount'] !== 40000.0
    || (float)$waived['fee_summary']['tuition_total'] !== 0.0) {
    fwrite(STDERR, "FAIL: Fully discounted tuition is identified separately from deferred payable tuition.\n");
    exit(1);
}

$unpricedTuition = $tuition;
$unpricedTuition['contract_gross_amount'] = 0;
$unpricedTuition['contract_net_amount'] = 0;
$unpriced = $buildEligibility->invoke($gate, [$admission, $unpricedTuition]);
if (!empty($unpriced['eligible']) || !empty($unpriced['requirements_configured'])) {
    fwrite(STDERR, "FAIL: Unpriced tuition must block admission confirmation.\n");
    exit(1);
}

$unpricedTuition['contract_gross_amount'] = 40000;
$unpriced = $buildEligibility->invoke($gate, [$admission, $unpricedTuition]);
if (!empty($unpriced['eligible'])) {
    fwrite(STDERR, "FAIL: Zero tuition net without a matching discount must block confirmation.\n");
    exit(1);
}

$entry = array_replace($admission, ['billing_mode' => 'annual', 'total_amount' => 20000]);
$firstTuition = array_replace($tuition, ['invoice_id' => 11, 'installment_no' => 1, 'total_amount' => 20000]);
foreach ([0, 20000, 40000] as $posted) {
    $entry['paid_amount'] = min($posted, 20000);
    $entry['invoice_status'] = $posted >= 20000 ? 'paid' : 'unpaid';
    $firstTuition['paid_amount'] = max(0, $posted - 20000);
    $firstTuition['invoice_status'] = $posted === 40000 ? 'paid' : 'unpaid';
    $result = $buildEligibility->invoke($gate, [$entry, $firstTuition]);
    $summary = $result['fee_summary'];
    if ($result['eligible'] !== ($posted === 40000)
        || (float)$summary['total_paid'] !== (float)$posted
        || (float)$summary['due_now'] !== 40000.0 - $posted
        || (float)$summary['total_outstanding'] !== 60000.0 - $posted) {
        fwrite(STDERR, "FAIL: Incorrect admission eligibility or balances with {$posted} posted.\n");
        exit(1);
    }
}

echo "Admission payment gate summary checks passed.\n";
