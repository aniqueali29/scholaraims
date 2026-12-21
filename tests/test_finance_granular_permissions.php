<?php

require_once __DIR__ . '/../includes/RolePermissionCatalog.php';

function finance_permission_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$catalog = RolePermissionCatalog::MODULES;
$required = [
    'fee_invoice_view',
    'fee_invoice_issue',
    'fee_payment_collect',
    'fee_payment_reverse',
    'fee_payment_date_adjust',
    'admission_form_payment_date_adjust',
    'fee_invoice_discount',
    'fee_invoice_adjust',
    'fee_invoice_delete',
    'fee_plan_configure',
    'fee_invoice_notify',
    'fee_invoice_export',
];
foreach ($required as $permission) {
    finance_permission_assert(isset($catalog[$permission]), "Catalog contains {$permission}");
}

$accountant = RolePermissionCatalog::permissionsForRole('accountant');
finance_permission_assert(in_array('fee_invoice_view', $accountant, true), 'Accountant can view invoices');
finance_permission_assert(in_array('fee_invoice_issue', $accountant, true), 'Accountant can issue invoices');
finance_permission_assert(in_array('fee_payment_collect', $accountant, true), 'Accountant can collect payments');
finance_permission_assert(!in_array('fee_payment_reverse', $accountant, true), 'Accountant cannot reverse payments by default');
finance_permission_assert(!in_array('fee_payment_date_adjust', $accountant, true), 'Accountant cannot correct historical received dates by default');
finance_permission_assert(!in_array('admission_form_payment_date_adjust', $accountant, true), 'Accountant cannot correct admission-form received dates unless explicitly granted');
finance_permission_assert(!in_array('fee_invoice_delete', $accountant, true), 'Accountant cannot delete invoices by default');
finance_permission_assert(!in_array('fee_invoice_discount', $accountant, true), 'Accountant cannot discount invoices by default');

$financeHod = RolePermissionCatalog::permissionsForRole('finance_hod');
foreach ($required as $permission) {
    finance_permission_assert(in_array($permission, $financeHod, true), "Finance HOD receives {$permission}");
}

$legacyOverride = RolePermissionCatalog::resolveEffectivePermissions(null, 1, 'accountant', 'fee_invoices');
finance_permission_assert(RolePermissionCatalog::hasPermission($legacyOverride, 'fee_invoices'), 'Legacy explicit override retains invoice view compatibility');
finance_permission_assert(!RolePermissionCatalog::hasPermission($legacyOverride, 'fee_invoice_delete'), 'Legacy invoice permission does not imply deletion');
finance_permission_assert(!RolePermissionCatalog::hasPermission($legacyOverride, 'fee_payment_reverse'), 'Legacy invoice permission does not imply payment reversal');
finance_permission_assert(!RolePermissionCatalog::hasPermission($legacyOverride, 'fee_payment_date_adjust'), 'Legacy invoice permission does not imply historical date correction');
finance_permission_assert(!RolePermissionCatalog::hasPermission($legacyOverride, 'admission_form_payment_date_adjust'), 'Legacy invoice permission does not imply admission-form date correction');

$feesController = file_get_contents(__DIR__ . '/../student_management/fees.php');
finance_permission_assert($feesController !== false, 'Finance controller is readable');
$financeSettingsController = file_get_contents(__DIR__ . '/../student_management/finance_settings.php');
$sidebarSource = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
finance_permission_assert($financeSettingsController !== false && $sidebarSource !== false, 'Finance settings permission boundaries are readable');
finance_permission_assert(
    str_contains($financeSettingsController, '$can_manage = checkPermission(\'finance_settings\');')
        && !str_contains($financeSettingsController, "checkPermission('finance_settings') || checkPermission('finance')")
        && str_contains($sidebarSource, '$can_see_finance_settings = $has_finance_module && checkPermission(\'finance_settings\');'),
    'Generic finance permission cannot expose or modify high-impact finance settings'
);
$actionContracts = [
    "'record_payment' => ['fee_payment_collect']",
    "'void_payment' => ['fee_payment_reverse']",
    "'adjust_payment_date' => ['fee_payment_date_adjust']",
    "'adjust_invoice_issue_date' => ['fee_invoice_adjust']",
    "'adjust_admission_form_payment_date' => ['admission_form_payment_date_adjust']",
    "'delete_invoice' => ['fee_invoice_delete']",
    "'apply_discount' => ['fee_invoice_discount']",
    "'split_invoice' => ['fee_invoice_adjust']",
    "'resend_invoice_email' => ['fee_invoice_notify']",
    "'export_invoices' => ['fee_invoice_export']",
];
foreach ($actionContracts as $contract) {
    finance_permission_assert(str_contains($feesController, $contract), "Endpoint map enforces {$contract}");
}

$previewController = file_get_contents(__DIR__ . '/../student_management/preview.php');
finance_permission_assert($previewController !== false, 'Preview controller is readable');
finance_permission_assert(
    str_contains($previewController, "'invoices' => ['permission' => 'fee_invoice_export']"),
    'Invoice preview and export require fee_invoice_export'
);
finance_permission_assert(
    !str_contains($previewController, "'invoices' => ['permission' => 'fee_invoices']"),
    'Legacy invoice-view permission cannot authorize invoice export'
);
finance_permission_assert(
    str_contains($previewController, "'action_code' => 'FEE_INVOICES_EXPORTED'")
        && str_contains($previewController, "'row_count' => (int)(\$previewData['total_records'] ?? 0)"),
    'Successful invoice PDF/CSV preparation records one actor-scoped export audit with row count'
);

$previewServiceSource = file_get_contents(__DIR__ . '/../includes/PreviewService.php');
$invoiceServiceSource = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
finance_permission_assert($previewServiceSource !== false && $invoiceServiceSource !== false, 'Invoice export services are readable');
finance_permission_assert(
    str_contains($previewServiceSource, "\$rowLimit = \$docType === 'csv' ? 50000 : 2000;")
        && str_contains($previewServiceSource, 'getInvoicesForExport($params, $rowLimit + 1)'),
    'CSV has a 50,000-row sentinel while PDF keeps its independent 2,000-row ceiling'
);
finance_permission_assert(
    str_contains($invoiceServiceSource, "!empty(\$filters['_export']) ? 50001 : 200")
        && str_contains($invoiceServiceSource, 'min(50001, $limit)'),
    'Export sentinel cannot be truncated by the former 10,000-group UI cap'
);
finance_permission_assert(
    str_contains($feesController, 'exportInvoicesCsv($_POST, static function(int $rowCount)')
        && !str_contains($feesController, "case 'export_invoices':\n            \$auditService"),
    'Legacy CSV logs success only after its dataset is prepared and does not pre-log exports'
);

$invoicePageController = file_get_contents(__DIR__ . '/../student_management/fee_invoices.php');
$invoiceTableView = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_table.php');
$invoiceModalView = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_modals.php');
$invoiceScript = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
finance_permission_assert($invoicePageController !== false && $invoiceTableView !== false && $invoiceModalView !== false && $invoiceScript !== false, 'Invoice page controller, views, and script are readable');
finance_permission_assert(
    str_contains($invoiceTableView, 'invoice-col-dates')
        && str_contains($invoiceTableView, 'invoice-cell-dates')
        && str_contains($invoiceTableView, "'label' => 'Issued'")
        && str_contains($invoiceTableView, "'label' => 'Due'")
        && str_contains($invoiceTableView, "'label' => 'Received'")
        && str_contains($invoiceTableView, 'Expand to view invoice dates')
        && substr_count($invoiceTableView, '$renderGroupedDatesCell();') === 2
        && str_contains($invoiceModalView, 'name="payment_date"'),
    'Invoice UI exposes consolidated issue/due/received dates and the collection field'
);
finance_permission_assert(
    str_contains($invoicePageController, "checkPermission('fee_payment_date_adjust')")
        && str_contains($invoiceModalView, 'adjust_payment_date')
        && str_contains($invoiceModalView, 'name="reason"'),
    'Historical received-date correction requires its dedicated permission and audit reason'
);
finance_permission_assert(
    str_contains($invoicePageController, 'window.CAN_ADJUST_FEE_INVOICE_DATES')
        && str_contains($invoiceScript, 'open-invoice-issue-date-correction')
        && str_contains($invoiceModalView, 'adjust_invoice_issue_date')
        && str_contains($invoiceModalView, 'invoiceIssueDateCorrectionReason'),
    'Invoice issue-date correction requires schedule-adjustment permission and an audit reason'
);
finance_permission_assert(
    str_contains($invoiceScript, "const btn = form.querySelector('button[type=\"submit\"]');")
        && !str_contains($invoiceScript, "document.getElementById('bulkStandaloneBtn') || form.querySelector"),
    'Fee Invoices disables only the submitted payment form button while recording a payment'
);
finance_permission_assert(
    str_contains($invoicePageController, "checkPermission('admission_form_payment_date_adjust')")
        && str_contains($invoiceTableView, 'open-admission-form-payment-date-correction')
        && str_contains($invoiceModalView, 'adjust_admission_form_payment_date'),
    'Admission-form received-date correction has its own assignable permission and UI action'
);
finance_permission_assert(
    str_contains($invoiceScript, "window.searchInvoices(null, window.currentPage || 1)"),
    'Admission-form received-date correction refreshes the current filtered invoice page'
);
finance_permission_assert(
    str_contains($invoicePageController, "\$can_manage_admissions = checkPermission('admission_lifecycle');"),
    'Admission-form lifecycle action is wired to admission_lifecycle permission'
);

$splitActionPosition = strpos($invoiceTableView, 'data-fee-action="split-invoice"');
$discountActionPosition = strpos($invoiceTableView, 'data-fee-action="open-discount-modal"');
$adjustGatePosition = strpos($invoiceTableView, "empty(\$inv['fee_assignment_id']) && \$can_adjust_invoices");
$discountGatePosition = strpos($invoiceTableView, "empty(\$inv['fee_assignment_id']) && \$can_discount_invoices");
finance_permission_assert(
    $adjustGatePosition !== false && $splitActionPosition !== false && $adjustGatePosition < $splitActionPosition
        && $discountGatePosition !== false && $splitActionPosition < $discountGatePosition,
    'Split action is gated by fee_invoice_adjust independently of discount permission'
);
finance_permission_assert(
    $discountGatePosition !== false && $discountActionPosition !== false && $discountGatePosition < $discountActionPosition,
    'Discount action remains gated by fee_invoice_discount'
);
finance_permission_assert(
    str_contains($invoicePageController, "['paid', 'unpaid', 'cancelled']")
        && str_contains($invoicePageController, "['all', '', 'paid', 'unpaid', 'cancelled']")
        && str_contains($invoiceServiceSource, "['paid', 'unpaid', 'cancelled']"),
    'Cancelled admission-form vouchers use the same supported status mapping on screen and export'
);

$payrollRoot = __DIR__ . '/../student_management/';
$payroll = file_get_contents($payrollRoot . 'payroll.php');
finance_permission_assert(
    str_contains($payroll, "\$canExportPayroll = checkPermission('payroll_export')")
        && str_contains($payroll, "str_starts_with(\$action, 'export_') && !\$canExportPayroll")
        && strpos($payroll, '!$canExportPayroll') < strpos($payroll, '->exportPayrollReportCsv('),
    'Payroll CSV actions check export rights before dispatch'
);
foreach (['print_payroll_sheet', 'print_loan_report', 'print_bank_letter', 'print_tax_certificate', 'export_payroll'] as $report) {
    finance_permission_assert(
        str_contains(file_get_contents($payrollRoot . $report . '.php'), "checkPermission('payroll') && checkPermission('payroll_export')"),
        $report . ' requires payroll and export access'
    );
}

$bankHandler = file_get_contents(__DIR__ . '/../student_management/bank_reconciliation.php');
$bankService = file_get_contents(__DIR__ . '/../includes/BankReconciliationService.php');
finance_permission_assert(
    str_contains($bankHandler, "checkPermission('fee_payment_date_adjust')")
        && str_contains($bankService, 'bool $canCorrectReceivedDates = false')
        && str_contains($bankService, "'allow_payment_before_issue_date' => \$canCorrectReceivedDates"),
    'Bank payments default to no date override and use the received-date permission.'
);

echo "Finance granular permission checks passed.\n";
