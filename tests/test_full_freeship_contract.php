<?php

require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$invoiceReflection = new ReflectionClass(FeeInvoiceService::class);
$invoiceService = $invoiceReflection->newInstanceWithoutConstructor();
$planDiscount = $invoiceReflection->getMethod('resolvePlanDiscount')->invoke($invoiceService, 123, 40000.0);
$assert($planDiscount === [0.0, null], 'A package policy must remain selectable and must not become a global automatic discount.');

$invoiceSource = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
$contractSource = file_get_contents(__DIR__ . '/../includes/StudentFeePlanService.php');
$approvalSource = file_get_contents(__DIR__ . '/../includes/FeeExemptionService.php');
$createSource = file_get_contents(__DIR__ . '/../student_management/assets/js/student_create.js');
$provisionalSource = file_get_contents(__DIR__ . '/../student_management/assets/js/provisional_admission.js');

foreach ([$invoiceSource, $contractSource, $approvalSource] as $source) {
    $assert(preg_match("/'Full'\\s*=>\\s*0\\.75/", $source) === 1, 'Runtime finance services must calculate Full concession as 75%.');
}
$assert(str_contains($createSource, "'Full') return 0.75;"), 'Create Student must preview Full concession at 75%.');
$assert(str_contains($provisionalSource, "'Full') return 0.75;"), 'Provisional admission must preview Full concession at 75%.');
$scheduleReflection = new ReflectionClass(StudentFeePlanService::class);
$scheduleService = $scheduleReflection->newInstanceWithoutConstructor();
$fullSchedule = $scheduleService->buildInstallmentAmounts(10000.0, 8, 1250.0, 1250.0);
$assert(count($fullSchedule) === 8
    && count(array_filter($fullSchedule, static fn(float $amount): bool => abs($amount - 1250.0) < 0.01)) === 8,
    'A 75% Full concession reduces all eight Rs. 5,000 tuition installments to Rs. 1,250.');

echo "Full concession contract checks passed.\n";
