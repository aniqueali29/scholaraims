<?php
require_once __DIR__ . '/../includes/date_helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(formatDisplayDate('2026-10-13') === '13-Oct-2026', 'full dates use DD-MMM-YYYY');
$assert(formatDisplayDate('2026-10-13 14:25:00') === '13-Oct-2026', 'date-time values keep the canonical date portion');
$assert(formatDisplayDate(strtotime('2026-10-13')) === '13-Oct-2026', 'Unix timestamps use the same display format');
$assert(formatDisplayDateTime('2026-10-13 14:25:00') === '13-Oct-2026, 02:25 PM', 'date-time displays use the canonical date and 12-hour time');
$assert(formatDisplayMonth('2026-10') === 'Oct-2026', 'billing months use MMM-YYYY');
$assert(formatDisplayMonth('2026-10-13') === 'Oct-2026', 'full dates can produce a billing-month label');
$assert(formatDisplayPeriodText('Final Settlement 2026-10') === 'Final Settlement Oct-2026', 'invoice titles replace ISO billing periods without changing storage');
$assert(formatDisplayDate('0000-00-00') === '—', 'zero dates fail closed to the display fallback');
$assert(formatDisplayDate('not-a-date', 'N/A') === 'N/A', 'invalid dates use the caller fallback');

$challanTemplate = file_get_contents(__DIR__ . '/../student_management/views/fees/print_challan_template.php');
$invoiceTable = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_table.php');
$invoiceScript = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
$assert(str_contains($challanTemplate, 'formatDisplayDate($data[\'issue_date\']'), 'printed vouchers use the shared formatter for issue dates');
$assert(str_contains($challanTemplate, 'formatDisplayDate($data[\'due_date\']'), 'printed vouchers use the shared formatter for due dates');
$assert(str_contains($invoiceTable, 'formatDisplayDate('), 'invoice tables use the shared formatter');
$assert(str_contains($invoiceScript, 'function formatDisplayDate('), 'dynamic invoice UI has the matching safe formatter');
$assert(str_contains($invoiceScript, 'function formatDisplayMonth('), 'dynamic billing-period UI uses MMM-YYYY');

exit($failures === 0 ? 0 : 1);
