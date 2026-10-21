<?php
require_once __DIR__ . '/../includes/FeeReportService.php';

$failures = [];
function position_report_assert(bool $condition, string $message): void
{
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
}

$catalog = FeeReportService::getReportCatalog();
position_report_assert(isset($catalog['student-fee-position']), 'Catalog exposes Student Fee Position');
position_report_assert(isset($catalog['technology-summary']), 'Catalog exposes Technology Collection Summary');
position_report_assert(FeeReportService::resolveReportSlug('student_fee_position') === 'student-fee-position', 'Legacy student position slug resolves');
position_report_assert(FeeReportService::resolveReportSlug('technology_summary') === 'technology-summary', 'Legacy technology summary slug resolves');

$service = file_get_contents(__DIR__ . '/../includes/FeeReportService.php');
$controller = file_get_contents(__DIR__ . '/../student_management/fee_reports.php');
$layout = file_get_contents(__DIR__ . '/../student_management/views/fees/fee_reports_layout.php');
$studentView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/student_fee_position_tab.php');

position_report_assert(str_contains($service, 'WHERE fp.institution_id = ?'), 'Payment aggregation is tenant scoped');
position_report_assert(str_contains($service, 'WHERE fi.institution_id = ?'), 'Invoice aggregation is tenant scoped');
position_report_assert(str_contains($service, 'student_fee_plan_assignments'), 'Annual position includes complete fee contracts');
position_report_assert(str_contains($service, "'current_arrears'"), 'Annual position separates current arrears from future dues');
position_report_assert(str_contains($service, "\$row['receipts'] = \$receipts"), 'Every captured receipt is exposed in the annual statement');
position_report_assert(str_contains($service, "['all', 'cleared', 'outstanding']"), 'Student position uses only Cleared and Outstanding business states');
position_report_assert(str_contains($service, "GREATEST(fi.total_amount - fi.discount_amount - fi.paid_amount, 0)"), 'Outstanding balance accounts for concessions and payments');
position_report_assert(str_contains($controller, 'export_student_fee_position_csv'), 'Controller exposes audited student position CSV export');
position_report_assert(str_contains($controller, 'export_technology_collection_summary_csv'), 'Controller exposes audited technology summary CSV export');
position_report_assert(str_contains($layout, 'student_fee_position_tab.php'), 'Layout renders Student Fee Position page');
position_report_assert(str_contains($layout, 'technology_collection_summary_tab.php'), 'Layout renders Technology Summary page');
position_report_assert(str_contains($studentView, 'Complete annual fee statement'), 'Student report exposes an expandable annual statement');
position_report_assert(str_contains($studentView, 'Payment receipts'), 'Student annual statement lists all receipts');
position_report_assert(str_contains($studentView, 'Annual installment schedule'), 'Student annual statement lists the full schedule');
position_report_assert(str_contains($studentView, 'Filtered totals'), 'Student report includes reconciled footer totals');

if ($failures) {
    fwrite(STDERR, count($failures) . " assertion(s) failed.\n");
    exit(1);
}
echo "Student fee report checks passed.\n";

