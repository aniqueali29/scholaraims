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

function xlsx_resolve_shared_strings(string $sheetXml, string $sharedStringsXml): string
{
    preg_match_all('/<si><t[^>]*>(.*?)<\/t><\/si>/s', $sharedStringsXml, $matches);
    $strings = array_map(
        static fn(string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8'),
        $matches[1] ?? []
    );
    return (string)preg_replace_callback(
        '/<c([^>]*)t="s"([^>]*)><v>(\d+)<\/v><\/c>/',
        static fn(array $match): string => '<c' . $match[1] . $match[2] . '>' . ($strings[(int)$match[3]] ?? '') . '</c>',
        $sheetXml
    );
}

$row = [
    'student_name' => 'DEV_TEST_STUDENT', 'father_name' => 'DEV_TEST_FATHER', 'roll_no' => 'DEV-001',
    'technology_name' => 'Software', 'class_name' => '1st Year', 'section' => 'A', 'shift' => 'Morning',
    'fee_category' => 'Full Fee', 'gross_billed' => 68000, 'discount_amount' => 8000,
    'net_billed' => 60000, 'paid_amount' => 25000, 'due_to_date' => 30000,
    'current_arrears' => 5000, 'future_amount' => 30000, 'outstanding_amount' => 35000,
    'credit_amount' => 0, 'invoice_count' => 1, 'receipt_count' => 2, 'collection_status' => 'outstanding',
    'account_context' => 'Change of Technology completed on 2026-08-01: Software -> C.I.T; roll DEV-AI-001 -> DEV-CIT-001; tuition net Rs. 48,000.00 -> Rs. 40,000.00.',
    'invoices' => [
        ['id' => 201, 'title' => 'Tuition 1/8', 'consumer_number' => 'DEV-V-201',
            'installment_no' => 1, 'installment_count' => 8, 'issue_date' => '2026-06-24 09:00:00',
            'due_date' => '2026-07-01', 'total_amount' => 30000, 'discount_amount' => 0,
            'paid_amount' => 25000, 'status' => 'partial'],
    ],
    'receipts' => [
        ['id' => 101, 'invoice_id' => 201, 'payment_date' => '2026-07-01', 'payment_method' => 'cash', 'transaction_ref' => 'DEV-A', 'amount' => 20000],
        ['id' => 102, 'invoice_id' => 201, 'payment_date' => '2026-08-01', 'payment_method' => 'bank_transfer', 'transaction_ref' => 'DEV-B', 'amount' => 5000],
    ],
    'schedule' => [
        ['label' => 'Tuition 1/8', 'source' => 'contract', 'installment_no' => 1, 'installment_count' => 8,
            'invoice_id' => 201, 'consumer_number' => 'DEV-V-201', 'issue_date' => '2026-06-24',
            'due_date' => '2026-07-01', 'received_date' => '2026-08-01', 'amount' => 30000,
            'paid_amount' => 25000, 'balance_amount' => 5000, 'payment_status' => 'partial'],
        ['label' => 'Tuition 2/8', 'source' => 'contract', 'installment_no' => 2, 'installment_count' => 8,
            'invoice_id' => 0, 'consumer_number' => '', 'issue_date' => '', 'due_date' => '2026-08-01',
            'received_date' => '', 'amount' => 10000, 'paid_amount' => 0, 'balance_amount' => 10000,
            'payment_status' => 'due'],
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

$splitReceipts = [
    ['id' => 301, 'student_id' => 11, 'invoice_id' => 401, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'transaction_ref' => 'OLD-CHALLAN-77', 'amount' => 20000],
    ['id' => 302, 'student_id' => 11, 'invoice_id' => 402, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'transaction_ref' => 'OLD-CHALLAN-77#2', 'amount' => 5000],
    ['id' => 303, 'student_id' => 11, 'invoice_id' => 403, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'transaction_ref' => 'OLD-CHALLAN-77#3', 'amount' => 5000],
];
$splitCollections = FeeReportService::consolidatePaymentCollections($splitReceipts);
xlsx_assert(count($splitCollections) === 1
    && (float)$splitCollections[0]['amount'] === 30000.0
    && $splitCollections[0]['invoice_ids'] === [401, 402, 403],
    'One cashier action is consolidated without losing its invoice allocations');
$unreferencedCollections = FeeReportService::consolidatePaymentCollections([
    ['id' => 311, 'student_id' => 11, 'invoice_id' => 411, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'amount' => 1000],
    ['id' => 312, 'student_id' => 11, 'invoice_id' => 412, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'amount' => 2000],
]);
xlsx_assert(count($unreferencedCollections) === 2,
    'Unrelated same-day payments are not merged without a shared reference');
$remarkCollections = FeeReportService::consolidatePaymentCollections([
    ['id' => 321, 'student_id' => 11, 'invoice_id' => 421, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'notes' => 'CHALLAN-8842', 'amount' => 20000],
    ['id' => 322, 'student_id' => 11, 'invoice_id' => 422, 'payment_date' => '2026-10-29', 'payment_method' => 'cash', 'notes' => 'CHALLAN-8842#2', 'amount' => 10000],
]);
xlsx_assert(count($remarkCollections) === 1 && (float)$remarkCollections[0]['amount'] === 30000.0,
    'A legacy challan number stored in remarks can safely identify one collection');
$groupedRow = $row;
$groupedRow['receipts'] = $splitReceipts;
$groupedRow['collections'] = $splitCollections;
$groupedReport = $report;
$groupedReport['rows'] = [$groupedRow];
$groupedPayments = StudentFeePositionXlsxExportService::previewSheets(
    'student_fee_position',
    $groupedReport,
    'DEV_TEST_INSTITUTE',
    '2026-2027'
)[1]['data'] ?? [];
xlsx_assert(count($groupedPayments) === 1
    && ($groupedPayments[0][1] ?? '') === 'COLL-000301'
    && ($groupedPayments[0][6] ?? '') === 'Student Fee'
    && ($groupedPayments[0][7] ?? '') === '#401 | #402 | #403'
    && ($groupedPayments[0][8] ?? '') === '10/29/2026'
    && (float)($groupedPayments[0][11] ?? 0) === 30000.0,
    'Payments preview consolidates one collection and displays its received date as MM/DD/YYYY');
$groupedReport['admission_form_collections'] = [[
    'id' => 501, 'student_id' => 0, 'voucher_no' => 'DEV-FORM-501', 'receipt_code' => 'DEV-FORM-501',
    'student_name' => 'DEV_TEST_CANDIDATE', 'father_name' => 'DEV_TEST_FATHER', 'roll_no' => '',
    'technology_name' => 'Software', 'payment_date' => '2026-10-29', 'payment_method' => 'cash',
    'amount' => 1000,
]];
$paymentsWithForm = StudentFeePositionXlsxExportService::previewSheets(
    'student_fee_position',
    $groupedReport,
    'DEV_TEST_INSTITUTE',
    '2026-2027'
)[1];
xlsx_assert(count($paymentsWithForm['data'] ?? []) === 2
    && ($paymentsWithForm['data'][1][6] ?? '') === 'Admission Form Fee'
    && ($paymentsWithForm['data'][1][7] ?? '') === 'DEV-FORM-501'
    && (float)($paymentsWithForm['total'][11] ?? 0) === 31000.0,
    'Payments preview includes paid admission forms once and reconciles its filtered total');

$previewSheets = StudentFeePositionXlsxExportService::previewSheets(
    'student_receivables_master',
    $report,
    'DEV_TEST_INSTITUTE',
    '2026-2027',
    ['student', 'invoice_no', 'net', 'received', 'balance']
);
xlsx_assert(
    array_column($previewSheets, 'name') === ['Student Summary', 'Invoice Details', 'Receipt Details', 'Installment Schedule'],
    'Portal preview reuses all receivables workbook sheets in Excel order'
);
xlsx_assert(
    ($previewSheets[1]['headers'] ?? []) === ['Student', 'Invoice No', 'Net Receivable', 'Amount Received', 'Invoice Balance']
        && (float)($previewSheets[1]['data'][0][4] ?? -1) === 5000.0,
    'Portal preview respects selected columns and the authoritative invoice balance'
);
$previewVariants = [
    'student_fee_position' => ['Fee Position', 'Payments', 'Installments'],
    'collections_reconciliation' => ['Collection Summary', 'Bank Matching', 'Receipt Detail'],
    'outstanding_aging' => ['Outstanding Summary', 'Outstanding Invoice Detail'],
];
foreach ($previewVariants as $type => $expectedSheets) {
    xlsx_assert(
        array_column(StudentFeePositionXlsxExportService::previewSheets($type, $report, 'DEV_TEST_INSTITUTE', '2026-2027'), 'name') === $expectedSheets,
        str_replace('_', ' ', ucfirst($type)) . ' portal preview keeps the Excel sheet order'
    );
}

$previewController = (string)file_get_contents(__DIR__ . '/../student_management/preview.php');
$previewLayout = (string)file_get_contents(__DIR__ . '/../student_management/views/preview/preview_layout.php');
$workbookGrid = (string)file_get_contents(__DIR__ . '/../student_management/views/preview/workbook_grid.php');
$previewScript = (string)file_get_contents(__DIR__ . '/../student_management/assets/js/document_preview.js');
$reportView = (string)file_get_contents(__DIR__ . '/../student_management/views/fee_reports/student_fee_position_tab.php');
xlsx_assert(str_contains($previewController, "['pdf', 'csv', 'workbook']")
    && str_contains($previewLayout, "workbook_grid.php")
    && str_contains($previewLayout, '$previewJsVersion'),
    'Standalone preview page accepts workbook mode and refreshes its optimized script');
xlsx_assert(substr_count($reportView, 'data-report-preview') === 4, 'All four fee workbooks offer Preview in Portal');
xlsx_assert(str_contains($workbookGrid, "if (\$group && !\$group['first']) continue")
    && str_contains($workbookGrid, 'data-installment-data')
    && str_contains($previewScript, 'data-installment-generated'),
    'Installment preview renders detail rows only when a student is expanded');
xlsx_assert(str_contains($workbookGrid, 'array_slice($displayRows, 0, 100)')
    && str_contains($workbookGrid, 'data-workbook-deferred')
    && str_contains($previewScript, 'appendDeferredWorkbookRows')
    && str_contains($previewScript, 'setTimeout(filterWorkbookRows, 150)'),
    'Workbook preview renders large sheets in 100-row batches and debounces search');
xlsx_assert(str_contains($previewScript, '--workbook-sticky-left-')
    && !str_contains($previewScript, "table.querySelectorAll(`tr > :nth-child"),
    'Sticky columns update table variables instead of rewriting every workbook cell');
if (!defined('CSP_NONCE')) define('CSP_NONCE', 'DEV_TEST_NONCE');
$workbook_sheets = [[
    'name' => 'Payments',
    'headers' => ['S No', 'Student', 'Amount'],
    'data' => array_map(static fn(int $index): array => [$index, 'DEV_TEST_STUDENT_' . $index, 1000], range(1, 250)),
    'moneyColumns' => [2],
    'scope' => 'DEV_TEST_SCOPE',
]];
$workbook_download = null;
ob_start();
include __DIR__ . '/../student_management/views/preview/workbook_grid.php';
$batchedGrid = (string)ob_get_clean();
xlsx_assert(substr_count($batchedGrid, '<tr data-workbook-state=') === 100
    && str_contains($batchedGrid, 'data-workbook-deferred="0"')
    && str_contains($batchedGrid, '100 / 250'),
    'Large workbook sheets send only the first 100 table rows to the browser DOM');
xlsx_assert(str_contains($workbookGrid, "\$sheetCount = count(array_filter("), 'Installment tab count uses student groups instead of detail lines');
xlsx_assert(str_contains($workbookGrid, "['Installment Schedule', 'Installments']"), 'Both receivables and consolidated installment sheets use grouped lazy rendering');
xlsx_assert(str_contains($workbookGrid, 'workbook-sticky-identity')
    && str_contains($workbookGrid, "'outstanding' => 'Outstanding'")
    && str_contains($previewScript, 'refreshStickyColumns')
    && str_contains($previewScript, 'activeFinanceFilter'),
    'Workbook preview provides sticky identity columns and active-sheet finance filters');

$path = tempnam(sys_get_temp_dir(), 'sa-xlsx-test-');
try {
    StudentFeePositionXlsxExportService::build($path, $report, 'DEV_TEST_INSTITUTE', '2026-2027');
    $zip = new ZipArchive();
    xlsx_assert($zip->open($path) === true, 'Generated export is a valid XLSX ZIP package');
    $workbook = (string)$zip->getFromName('xl/workbook.xml');
    $sharedStrings = (string)$zip->getFromName('xl/sharedStrings.xml');
    $contentTypes = (string)$zip->getFromName('[Content_Types].xml');
    $workbookRels = (string)$zip->getFromName('xl/_rels/workbook.xml.rels');
    $position = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet1.xml'), $sharedStrings);
    $payments = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet2.xml'), $sharedStrings);
    $installments = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet3.xml'), $sharedStrings);
    $zip->close();

    xlsx_assert(str_contains($workbook, 'name="Fee Position"') && str_contains($workbook, 'name="Payments"') && str_contains($workbook, 'name="Installments"'), 'Workbook contains the three maintained report sheets');
    xlsx_assert(str_contains($contentTypes, '/xl/sharedStrings.xml')
        && str_contains($workbookRels, '/relationships/sharedStrings'),
        'Workbook declares the shared-string package for Excel compatibility');
    xlsx_assert(str_contains($position, 'state="frozen"') && str_contains($position, 'autoFilter ref="A5:V6"'), 'Annual register freezes headings and filters every column');
    xlsx_assert(strpos($position, '<autoFilter') < strpos($position, '<mergeCells'), 'Worksheet elements follow Excel schema order');
    xlsx_assert(str_contains($position, 'FILTERED TOTALS') && str_contains($position, '<v>68000</v>') && str_contains($position, '<v>35000</v>'), 'Annual register exports authoritative totals');
    xlsx_assert(str_contains($payments, '>S No<') && str_contains($payments, '#101') && str_contains($payments, '#102') && str_contains($payments, 'DEV-B'), 'Payments sheet keeps every receipt with a serial number and no fixed receipt limit');
    xlsx_assert(str_contains($payments, 'FILTERED TOTALS') && str_contains($payments, '<v>25000</v>'), 'Payments sheet includes the filtered collection total used by portal preview and Excel');
    xlsx_assert(str_contains($installments, '>S No<') && str_contains($installments, 'Tuition 1/8') && str_contains($installments, 'Tuition 2/8') && str_contains($installments, '2026-08-01'), 'Installment sheet exports serial numbers and issue, due, and received dates');
    preg_match('/<row r="6".*?<\/row>/s', $installments, $firstConsolidatedScheduleRow);
    preg_match('/<row r="7".*?<\/row>/s', $installments, $continuationConsolidatedScheduleRow);
    xlsx_assert(str_contains($firstConsolidatedScheduleRow[0] ?? '', 'DEV_TEST_STUDENT')
        && str_contains($firstConsolidatedScheduleRow[0] ?? '', 'Tuition 1/8')
        && !str_contains($continuationConsolidatedScheduleRow[0] ?? '', 'DEV_TEST_STUDENT')
        && str_contains($continuationConsolidatedScheduleRow[0] ?? '', 'Tuition 2/8'),
        'Consolidated installments print student details once and keep following installments underneath');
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
    $selectedPosition = xlsx_resolve_shared_strings(
        (string)$zip->getFromName('xl/worksheets/sheet1.xml'),
        (string)$zip->getFromName('xl/sharedStrings.xml')
    );
    $zip->close();
    xlsx_assert(str_contains($selectedPosition, 'autoFilter ref="A5:G6"'), 'Selected columns control the annual register width');
    xlsx_assert(str_contains($selectedPosition, 'Fee / Discount Type') && str_contains($selectedPosition, 'Fee After Discount') && str_contains($selectedPosition, 'Balance Left'), 'Selected export uses clear financial headings');
    xlsx_assert(!str_contains($selectedPosition, 'Father / Guardian') && !str_contains($selectedPosition, '>Shift<'), 'Unselected columns are omitted from the annual register');
} finally {
    if (is_string($selectedPath)) @unlink($selectedPath);
}

$masterPath = tempnam(sys_get_temp_dir(), 'sa-receivables-test-');
try {
    StudentFeePositionXlsxExportService::buildReceivablesMaster(
        $masterPath,
        $report,
        'DEV_TEST_INSTITUTE',
        '2026-2027'
    );
    $zip = new ZipArchive();
    xlsx_assert($zip->open($masterPath) === true, 'Receivables master is a valid XLSX ZIP package');
    $workbook = (string)$zip->getFromName('xl/workbook.xml');
    $styles = (string)$zip->getFromName('xl/styles.xml');
    $sharedStrings = (string)$zip->getFromName('xl/sharedStrings.xml');
    $summary = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet1.xml'), $sharedStrings);
    $rawInvoices = (string)$zip->getFromName('xl/worksheets/sheet2.xml');
    $invoices = xlsx_resolve_shared_strings($rawInvoices, $sharedStrings);
    $receipts = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet3.xml'), $sharedStrings);
    $schedule = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet4.xml'), $sharedStrings);
    $zip->close();

    xlsx_assert(str_contains($workbook, 'name="Student Summary"')
        && str_contains($workbook, 'name="Invoice Details"')
        && str_contains($workbook, 'name="Receipt Details"')
        && str_contains($workbook, 'name="Installment Schedule"'),
        'Receivables master opens with a concise summary and keeps audit detail on separate sheets');
    xlsx_assert(str_contains($summary, 'autoFilter ref="A5:M6"')
        && str_contains($summary, 'Package Balance') && str_contains($summary, '<v>35000</v>'),
        'Receivables summary is limited to decision-useful student columns');
    xlsx_assert(str_contains($invoices, 'Student Receivables Master Register')
        && str_contains($invoices, 'DEV-V-201') && str_contains($invoices, 'Invoice Balance')
        && str_contains($invoices, 'Package Balance Remaining')
        && str_contains($invoices, '<v>5000</v>') && str_contains($invoices, '<v>35000</v>'),
        'Invoice sheet separates invoice balance from the remaining student package balance');
    xlsx_assert(str_contains($invoices, '<row r="5" ht="36" customHeight="1">')
        && str_contains($invoices, 'activeCell="D6"')
        && str_contains($invoices, 'xSplit="3"')
        && str_contains($invoices, 'showGridLines="0"')
        && str_contains($styles, 'horizontal="left" vertical="center" wrapText="1" indent="1"')
        && str_contains($styles, 'fgColor rgb="FFF4F8FD"')
        && str_contains($invoices, '>S No<') && str_contains($invoices, '>Student<')
        && str_contains($invoices, '>Father / Guardian<') && str_contains($invoices, '>Roll No<'),
        'Receivables headings, key identity columns, and alternating row bands remain visible');
    xlsx_assert(str_contains($sharedStrings, 'Gross Amount')
        && str_contains($sharedStrings, 'Invoice Status')
        && str_contains($rawInvoices, 't="s"')
        && !str_contains($rawInvoices, 'inlineStr'),
        'Excel text uses the compatible shared-string table without fragile inline headers');
    xlsx_assert(str_contains($receipts, '#101') && str_contains($receipts, '#102')
        && str_contains($receipts, 'DEV-B'),
        'Receipt allocation sheet preserves every captured receipt');
    xlsx_assert(substr_count($summary, '>S No<') === 1
        && substr_count($receipts, '>S No<') === 1
        && substr_count($schedule, '>S No<') === 1,
        'Student summary, receipt details, and installment schedule include serial numbers');
    xlsx_assert(str_contains($schedule, 'Invoice Generated') && str_contains($schedule, 'Tuition 1/8')
        && str_contains($schedule, 'Tuition 2/8') && str_contains($schedule, '>No<'),
        'Installment schedule distinguishes invoiced and scheduled-unbilled lines');
    preg_match('/<row r="6".*?<\/row>/s', $schedule, $firstScheduleRow);
    preg_match('/<row r="7".*?<\/row>/s', $schedule, $continuationScheduleRow);
    xlsx_assert(str_contains($firstScheduleRow[0] ?? '', 'DEV_TEST_STUDENT')
        && str_contains($firstScheduleRow[0] ?? '', 'Tuition 1/8')
        && !str_contains($continuationScheduleRow[0] ?? '', 'DEV_TEST_STUDENT')
        && !str_contains($continuationScheduleRow[0] ?? '', 'DEV_TEST_FATHER')
        && str_contains($continuationScheduleRow[0] ?? '', 'Tuition 2/8'),
        'Installment schedule prints student details once and keeps following installments underneath');
} finally {
    if (is_string($masterPath)) @unlink($masterPath);
}

$masterSelectedPath = tempnam(sys_get_temp_dir(), 'sa-receivables-selected-');
try {
    StudentFeePositionXlsxExportService::buildReceivablesMaster(
        $masterSelectedPath,
        $report,
        'DEV_TEST_INSTITUTE',
        '2026-2027',
        ['student', 'invoice_no', 'issue_date', 'due_date', 'net', 'received', 'balance']
    );
    $zip = new ZipArchive();
    xlsx_assert($zip->open($masterSelectedPath) === true, 'Selected receivables columns produce a valid XLSX package');
    $selectedInvoices = xlsx_resolve_shared_strings(
        (string)$zip->getFromName('xl/worksheets/sheet2.xml'),
        (string)$zip->getFromName('xl/sharedStrings.xml')
    );
    $zip->close();
    xlsx_assert(str_contains($selectedInvoices, 'autoFilter ref="A5:G6"')
        && str_contains($selectedInvoices, 'Net Receivable')
        && !str_contains($selectedInvoices, 'Father / Guardian'),
        'Receivables column selection controls the invoice sheet without changing detail sheets');
} finally {
    if (is_string($masterSelectedPath)) @unlink($masterSelectedPath);
}

$collectionsPath = tempnam(sys_get_temp_dir(), 'sa-collections-reconciliation-');
try {
    StudentFeePositionXlsxExportService::buildCollectionsReconciliation(
        $collectionsPath, $report, 'DEV_TEST_INSTITUTE', '2026-2027'
    );
    $zip = new ZipArchive();
    xlsx_assert($zip->open($collectionsPath) === true, 'Collections reconciliation export is a valid XLSX package');
    $workbook = (string)$zip->getFromName('xl/workbook.xml');
    $sharedStrings = (string)$zip->getFromName('xl/sharedStrings.xml');
    $collectionSummary = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet1.xml'), $sharedStrings);
    $bankMatching = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet2.xml'), $sharedStrings);
    $receiptDetail = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet3.xml'), $sharedStrings);
    $zip->close();
    xlsx_assert(str_contains($workbook, 'name="Collection Summary"')
        && str_contains($workbook, 'name="Bank Matching"')
        && str_contains($workbook, 'name="Receipt Detail"'),
        'Collections reconciliation opens with controls and separates matching from audit detail');
    xlsx_assert(str_contains($bankMatching, '#101') && str_contains($bankMatching, '#102')
        && str_contains($bankMatching, 'Bank Reference') && str_contains($bankMatching, 'Match Status')
        && str_contains($bankMatching, '<v>20000</v>') && str_contains($bankMatching, '<v>5000</v>')
        && str_contains($bankMatching, 'autoFilter ref="A5:K7"'),
        'Compact bank matching sheet preserves receipts and provides reconciliation-entry columns');
    xlsx_assert(str_contains($receiptDetail, 'Father / Guardian') && str_contains($receiptDetail, 'Reference Check'),
        'Receipt detail sheet preserves the audit trail without crowding bank matching');
    xlsx_assert(str_contains($collectionSummary, 'Bank Transfer')
        && str_contains($collectionSummary, 'Cash') && str_contains($collectionSummary, '<v>25000</v>'),
        'Collection summary reconciles receipt totals by payment method');
} finally {
    if (is_string($collectionsPath)) @unlink($collectionsPath);
}

$outstandingPath = tempnam(sys_get_temp_dir(), 'sa-outstanding-aging-');
try {
    StudentFeePositionXlsxExportService::buildOutstandingAging(
        $outstandingPath, $report, 'DEV_TEST_INSTITUTE', '2026-2027'
    );
    $zip = new ZipArchive();
    xlsx_assert($zip->open($outstandingPath) === true, 'Outstanding aging export is a valid XLSX package');
    $workbook = (string)$zip->getFromName('xl/workbook.xml');
    $sharedStrings = (string)$zip->getFromName('xl/sharedStrings.xml');
    $outstanding = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet1.xml'), $sharedStrings);
    $unpaidInvoices = xlsx_resolve_shared_strings((string)$zip->getFromName('xl/worksheets/sheet2.xml'), $sharedStrings);
    $zip->close();
    xlsx_assert(str_contains($workbook, 'name="Outstanding Summary"')
        && str_contains($workbook, 'name="Outstanding Invoice Detail"'),
        'Outstanding workbook separates student aging from unpaid invoice detail');
    xlsx_assert(str_contains($outstanding, 'Package Balance')
        && str_contains($outstanding, '>Overdue<') && str_contains($outstanding, 'Not Yet Due')
        && str_contains($outstanding, 'autoFilter ref="A5:L6"')
        && str_contains($outstanding, '<v>35000</v>') && str_contains($outstanding, '<v>5000</v>')
        && str_contains($outstanding, '<v>30000</v>'),
        'Outstanding summary counts each student package once and separates overdue from future amounts');
    xlsx_assert(str_contains($outstanding, 'Change of Technology completed')
        && str_contains($unpaidInvoices, 'DEV-AI-001 -> DEV-CIT-001'),
        'Outstanding workbook explains the completed technology transfer alongside current balances');
    xlsx_assert(str_contains($unpaidInvoices, 'DEV-V-201') && str_contains($unpaidInvoices, 'Invoice Balance')
        && str_contains($unpaidInvoices, '<v>5000</v>'),
        'Outstanding invoice detail includes only the unpaid invoice balance');
} finally {
    if (is_string($outstandingPath)) @unlink($outstandingPath);
}

if ($failures) {
    fwrite(STDERR, count($failures) . " assertion(s) failed.\n");
    exit(1);
}
echo "Student fee position Excel checks passed.\n";
