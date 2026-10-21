<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/StudentFeePositionXlsxExportService.php';

$failures = [];
function xlsx_assert(bool $condition, string $message): void
{
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
}

$row = [
    'student_name' => 'DEV_TEST_STUDENT', 'father_name' => 'DEV_TEST_FATHER', 'roll_no' => 'DEV-001',
    'technology_name' => 'Software', 'class_name' => '1st Year', 'section' => 'A', 'shift' => 'Morning',
    'fee_category' => 'Full Fee', 'gross_billed' => 68000, 'discount_amount' => 8000,
    'net_billed' => 60000, 'paid_amount' => 25000, 'due_to_date' => 30000,
    'current_arrears' => 5000, 'future_amount' => 30000, 'outstanding_amount' => 35000,
    'credit_amount' => 0, 'invoice_count' => 1, 'receipt_count' => 2, 'collection_status' => 'outstanding',
    'receipts' => [
        ['id' => 101, 'invoice_id' => 201, 'payment_date' => '2026-07-01', 'payment_method' => 'cash', 'transaction_ref' => 'DEV-A', 'amount' => 20000],
        ['id' => 102, 'invoice_id' => 201, 'payment_date' => '2026-08-01', 'payment_method' => 'bank_transfer', 'transaction_ref' => 'DEV-B', 'amount' => 5000],
    ],
    'schedule' => [
        ['label' => 'Tuition 1/8', 'issue_date' => '2026-06-24', 'due_date' => '2026-07-01', 'received_date' => '2026-07-01', 'amount' => 20000, 'paid_amount' => 20000, 'balance_amount' => 0, 'payment_status' => 'paid'],
        ['label' => 'Tuition 2/8', 'issue_date' => '2026-07-25', 'due_date' => '2026-08-01', 'received_date' => '2026-08-01', 'amount' => 10000, 'paid_amount' => 5000, 'balance_amount' => 5000, 'payment_status' => 'due'],
    ],
];
$report = [
    'filters' => ['date_basis' => 'received', 'start_date' => '2026-07-01', 'end_date' => '2026-08-31', 'status' => 'outstanding'],
    'rows' => [$row],
    'totals' => [
        'gross_billed' => 68000, 'discount_amount' => 8000, 'net_billed' => 60000,
        'paid_amount' => 25000, 'due_to_date' => 30000, 'current_arrears' => 5000,
        'future_amount' => 30000, 'outstanding_amount' => 35000, 'credit_amount' => 0,
    ],
];

$path = tempnam(sys_get_temp_dir(), 'sa-xlsx-test-');
try {
    StudentFeePositionXlsxExportService::build($path, $report, 'DEV_TEST_INSTITUTE', '2026-2027');
    $zip = new ZipArchive();
    xlsx_assert($zip->open($path) === true, 'Generated export is a valid XLSX ZIP package');
    $workbook = (string)$zip->getFromName('xl/workbook.xml');
    $position = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
    $payments = (string)$zip->getFromName('xl/worksheets/sheet2.xml');
    $installments = (string)$zip->getFromName('xl/worksheets/sheet3.xml');
    $zip->close();

    xlsx_assert(str_contains($workbook, 'name="Fee Position"') && str_contains($workbook, 'name="Payments"') && str_contains($workbook, 'name="Installments"'), 'Workbook contains the three maintained report sheets');
    xlsx_assert(str_contains($position, 'state="frozen"') && str_contains($position, 'autoFilter ref="A5:U6"'), 'Annual register freezes headings and filters every column');
    xlsx_assert(strpos($position, '<autoFilter') < strpos($position, '<mergeCells'), 'Worksheet elements follow Excel schema order');
    xlsx_assert(str_contains($position, 'FILTERED TOTALS') && str_contains($position, '<v>68000</v>') && str_contains($position, '<v>35000</v>'), 'Annual register exports authoritative totals');
    xlsx_assert(str_contains($payments, '#101') && str_contains($payments, '#102') && str_contains($payments, 'DEV-B'), 'Payments sheet keeps every receipt without a fixed receipt limit');
    xlsx_assert(str_contains($installments, 'Tuition 1/8') && str_contains($installments, 'Tuition 2/8') && str_contains($installments, '2026-08-01'), 'Installment sheet exports issue, due, and received dates');
} finally {
    if (is_string($path)) @unlink($path);
}

$selectedPath = tempnam(sys_get_temp_dir(), 'sa-xlsx-selected-');
try {
    StudentFeePositionXlsxExportService::build(
        $selectedPath,
        $report,
        'DEV_TEST_INSTITUTE',
        '2026-2027',
        ['student', 'fee_category', 'annual_fee', 'discount', 'final_fee', 'paid', 'remaining']
    );
    $zip = new ZipArchive();
    xlsx_assert($zip->open($selectedPath) === true, 'Selected-column export is a valid XLSX ZIP package');
    $selectedPosition = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    xlsx_assert(str_contains($selectedPosition, 'autoFilter ref="A5:G6"'), 'Selected columns control the annual register width');
    xlsx_assert(str_contains($selectedPosition, 'Fee / Discount Type') && str_contains($selectedPosition, 'Fee After Discount') && str_contains($selectedPosition, 'Balance Left'), 'Selected export uses clear financial headings');
    xlsx_assert(!str_contains($selectedPosition, 'Father / Guardian') && !str_contains($selectedPosition, '>Shift<'), 'Unselected columns are omitted from the annual register');
} finally {
    if (is_string($selectedPath)) @unlink($selectedPath);
}

if ($failures) {
    fwrite(STDERR, count($failures) . " assertion(s) failed.\n");
    exit(1);
}
echo "Student fee position Excel checks passed.\n";
