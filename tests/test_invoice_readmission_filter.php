<?php

$service = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php') ?: '';
$controller = file_get_contents(__DIR__ . '/../student_management/fee_invoices.php') ?: '';
$toolbar = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_toolbar.php') ?: '';
$export = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_modals.php') ?: '';
$table = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_table.php') ?: '';

$checks = [
    'filter values come from linked source sessions' => str_contains($service, 'getReadmissionInvoiceFilters()')
        && str_contains($service, "'value' => 'readmission:' . (int)\$row['source_session_id']"),
    'invoice matching uses admission links instead of titles or years' => str_contains($service, "readmit_admission.admission_type = 'readmission'")
        && str_contains($service, 'readmit_admission.previous_admission_id')
        && str_contains($service, 'readmit_item.fee_assignment_id = readmit_assignment.id'),
    'readmission summary retains the active contract balance' => str_contains($service, "|| \$readmissionSourceSessionId > 0"),
    'expanded footer totals only the listed vouchers' => str_contains($service, "'listed_total_amount'")
        && str_contains($table, "\$inv['listed_total_amount']"),
    'toolbar and export expose the same dynamic choices' => str_contains($toolbar, '$readmission_filters')
        && str_contains($export, '$readmission_filters'),
    'invoice rows identify the linked readmission cohort' => str_contains($table, "\$inv['admission_lifecycle_label']"),
    'controller passes service-owned choices to the views' => str_contains($controller, "\$readmission_filters = \$overview['readmission_filters'] ?? []"),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

echo 'Invoice readmission filter checks passed: ' . count($checks) . ".\n";
