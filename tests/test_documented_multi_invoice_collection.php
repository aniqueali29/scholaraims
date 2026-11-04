<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'override service accepts documented multi-invoice context' => [
        'includes/FeePaymentOverrideService.php',
        'bool $documentedMultiInvoice = false',
    ],
    'documented allocation is restricted to non-cash methods' => [
        'includes/FeePaymentOverrideService.php',
        '$documentedMultiInvoice && PaymentMethodService::isBankMethod($method)',
    ],
    'documented allocation requires a physical reference' => [
        'includes/FeePaymentOverrideService.php',
        'Enter the paper voucher, deposit slip, or bank reference',
    ],
    'controller passes the explicit documented-allocation choice' => [
        'student_management/fees.php',
        "!empty(\$_POST['documented_multi_invoice'])",
    ],
    'allocation audit records its authorization source' => [
        'includes/FeePaymentService.php',
        'Documented local/paper voucher payment',
    ],
    'payment modal requires an explicit staff choice' => [
        'student_management/views/fees/invoices_modals.php',
        'name="documented_multi_invoice"',
    ],
    'browser hides OTP only for a complete documented collection' => [
        'student_management/assets/js/fee_invoices.js',
        "method !== 'cash' && reference !== ''",
    ],
];

$failed = 0;
foreach ($checks as $label => [$relativePath, $needle]) {
    $source = file_get_contents($root . DIRECTORY_SEPARATOR . $relativePath);
    $passed = is_string($source) && str_contains($source, $needle);
    echo sprintf("[%s] %s\n", $passed ? 'PASS' : 'FAIL', $label);
    if (!$passed) $failed++;
}

exit($failed === 0 ? 0 : 1);
