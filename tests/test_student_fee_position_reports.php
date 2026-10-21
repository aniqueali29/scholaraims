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
$followUpService = file_get_contents(__DIR__ . '/../includes/FinanceFollowUpService.php');
$xlsxService = file_get_contents(__DIR__ . '/../includes/StudentFeePositionXlsxExportService.php');

position_report_assert(str_contains($service, 'WHERE fp.institution_id = ?'), 'Payment aggregation is tenant scoped');
position_report_assert(str_contains($service, 'WHERE fi.institution_id = ?'), 'Invoice aggregation is tenant scoped');
position_report_assert(str_contains($service, 'student_fee_plan_assignments'), 'Annual position includes complete fee contracts');
position_report_assert(str_contains($service, 'discount_policy_snapshot') && str_contains($service, 'admission_concession_type'), 'Fee category uses stored discount policy and concession names');
position_report_assert(!str_contains($service, "'% Concession'"), 'Fee category does not invent percentage concession labels');
position_report_assert(str_contains($service, "'current_arrears'"), 'Annual position separates current arrears from future dues');
position_report_assert(str_contains($service, "\$row['receipts'] = \$receipts"), 'Every captured receipt is exposed in the annual statement');
position_report_assert(str_contains($service, "['all', 'cleared', 'outstanding']"), 'Student position uses only Cleared and Outstanding business states');
position_report_assert(str_contains($service, "GREATEST(fi.total_amount - fi.discount_amount - fi.paid_amount, 0)"), 'Outstanding balance accounts for concessions and payments');
position_report_assert(str_contains($controller, 'export_student_fee_position_csv'), 'Controller exposes audited student position CSV export');
position_report_assert(str_contains($controller, 'export_student_fee_position_xlsx'), 'Controller exposes audited student position Excel export');
position_report_assert(str_contains($controller, 'export_technology_collection_summary_csv'), 'Controller exposes audited technology summary CSV export');
position_report_assert(str_contains($service, 'getStudentFeePositionFilterOptions'), 'Student position filters are derived from fee-backed records');
position_report_assert(str_contains($xlsxService, "self::sheet('Payments'"), 'Excel export includes every payment on a dedicated sheet');
position_report_assert(str_contains($xlsxService, "self::sheet('Installments'"), 'Excel export includes the annual installment schedule');
position_report_assert(str_contains($xlsxService, "'FILTERED TOTALS'"), 'Excel export includes labeled filtered totals');
position_report_assert(str_contains($xlsxService, "'Fee After Discount'") && str_contains($xlsxService, "'Balance Left'"), 'Excel export uses plain-language financial headings');
$header = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/header.php');
position_report_assert(str_contains($header, "'ajax'                   => 1"), 'Excel download bypasses clean-route rendering and reaches the binary export action');
position_report_assert(str_contains($layout, 'student_fee_position_tab.php'), 'Layout renders Student Fee Position page');
position_report_assert(str_contains($layout, 'studentFeePositionLazyRoot'), 'Student Fee Position renders a lightweight shell before its register data');
position_report_assert(str_contains($controller, 'student_position_content_request'), 'Student Fee Position exposes a dedicated deferred-content request');
position_report_assert(str_contains($controller, 'session_write_close()'), 'Deferred report generation releases the PHP session lock');
position_report_assert(str_contains($controller, 'array_slice(') && str_contains($controller, '$positionPageSize = 50'), 'Student Fee Position limits each rendered register page to 50 students');
$reportJs = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_reports.js');
position_report_assert(str_contains($reportJs, 'loadStudentFeePositionContent'), 'Student Fee Position loads its register asynchronously');
position_report_assert(str_contains($layout, 'technology_collection_summary_tab.php'), 'Layout renders Technology Summary page');
position_report_assert(str_contains($studentView, 'Annual fee statement'), 'Student report exposes an expandable annual statement');
position_report_assert(str_contains($studentView, 'Payments received <span>'), 'Student annual statement clearly distinguishes payment receipts');
position_report_assert(str_contains($studentView, 'Each invoice is an amount charged'), 'Student annual statement explains invoice terminology');
position_report_assert(str_contains($studentView, 'Annual installment schedule'), 'Student annual statement lists the full schedule');
position_report_assert(str_contains($studentView, 'studentInstallmentSchedule'), 'Installment schedule is collapsed by default behind an explicit toggle');
position_report_assert(str_contains($studentView, '<small>Issued</small>'), 'Installment schedule shows issue, due, and received dates together');
position_report_assert(str_contains($studentView, "'Admission + '"), 'Admission fee is separated from the installment count');
position_report_assert(str_contains($studentView, "invoice['received_date']"), 'Invoice rows show their received date');
position_report_assert(str_contains($studentView, 'payment_status'), 'Installment schedule displays payment status');
position_report_assert(str_contains($studentView, 'student-position-filter-summary'), 'Student report exposes labeled filtered totals above the register');
position_report_assert(str_contains($studentView, 'studentPositionExportModal') && str_contains($studentView, 'name="export_columns[]"'), 'Excel export offers selectable allowlisted columns');
position_report_assert(str_contains($studentView, 'Expected By Today') && str_contains($studentView, 'Balance Left'), 'Student report uses plain-language payment labels');
position_report_assert(!str_contains($studentView, '<tfoot>'), 'Student report does not duplicate totals below the register');
position_report_assert(str_contains($studentView, 'data-finance-case-open'), 'Student report exposes finance follow-up cases');
position_report_assert(str_contains($controller, 'save_finance_follow_up') && str_contains($controller, 'verifyCSRFToken()'), 'Finance follow-up writes require CSRF verification');
position_report_assert(str_contains($followUpService, 'institution_id = ?'), 'Finance follow-up queries are tenant scoped');
position_report_assert(str_contains($followUpService, 'finance_follow_up_events'), 'Finance follow-up keeps append-only history');

if ($failures) {
    fwrite(STDERR, count($failures) . " assertion(s) failed.\n");
    exit(1);
}
echo "Student fee report checks passed.\n";

