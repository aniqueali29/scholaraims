<?php
/**
 * views/fee_reports/header.php
 * Fee Reports page header section.
 * Requires: no additional variables beyond those set in fee_reports.php controller.
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
$feeReportsExportController = getAppBaseUrl() . 'student_management/fee_reports.php';
$showGeneralExport = in_array($active_report ?? 'overview', [
    'overview',
    'payments',
    'defaulters',
    'fee-heads',
    'student-ledger',
], true);
?>
<?php if ($showGeneralExport): ?>
<div class="dropdown">
    <button type="button" class="btn btn-outline-primary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap dropdown-toggle sa-btn-export" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="true" aria-expanded="false" data-tour="reports-btn-export">
        <i class="fas fa-file-export me-1.5"></i> Export
    </button>
    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu">
        <li>
            <button type="button" class="dropdown-item py-2" data-fee-reports-action="export-pdf">
                <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
            </button>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <button type="button" class="dropdown-item py-2" data-fee-reports-action="export-csv">
                <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
            </button>
        </li>
    </ul>
</div>
<?php elseif (($active_report ?? '') === 'daily-cash'):
    $dFilters = $daily_cash_report['filters'] ?? $daily_filters ?? [];
    $exportDailyCashUrl = $feeReportsExportController . '?' . http_build_query([
        'action'              => 'export_daily_cash_csv',
        'ajax'                => 1,
        'daily_date'          => $dFilters['date'] ?? date('Y-m-d'),
        'daily_start_date'    => $dFilters['start_date'] ?? '',
        'daily_end_date'      => $dFilters['end_date'] ?? '',
        'payment_method'      => $dFilters['payment_method'] ?? 'all',
        'cashier_id'          => $dFilters['cashier_id'] ?? '',
        'daily_technology_id' => $dFilters['technology_id'] ?? 0,
        'daily_shift'         => $dFilters['shift'] ?? 'all',
        'daily_academic_year' => $dFilters['academic_year'] ?? 'all',
        'search'              => $dFilters['search'] ?? '',
    ]);
    $printDailyCashUrl = 'print_fee_report.php?' . http_build_query([
        'type'                => 'daily_cash',
        'daily_date'          => $dFilters['date'] ?? date('Y-m-d'),
        'daily_start_date'    => $dFilters['start_date'] ?? '',
        'daily_end_date'      => $dFilters['end_date'] ?? '',
        'payment_method'      => $dFilters['payment_method'] ?? 'all',
        'cashier_id'          => $dFilters['cashier_id'] ?? '',
        'daily_technology_id' => $dFilters['technology_id'] ?? 0,
        'daily_shift'         => $dFilters['shift'] ?? 'all',
        'daily_academic_year' => $dFilters['academic_year'] ?? 'all',
        'search'              => $dFilters['search'] ?? '',
    ]);
?>
<div class="d-flex align-items-center gap-2">
    <a href="<?= htmlspecialchars($printDailyCashUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="printDailyCashBtn">
        <i class="fas fa-print me-1.5"></i> Print Register
    </a>
    <a href="<?= htmlspecialchars($exportDailyCashUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="exportDailyCashBtn">
        <i class="fas fa-file-csv me-1.5"></i> Export Daily CSV
    </a>
</div>
<?php elseif (($active_report ?? '') === 'challan-register'):
    $cFilters = $challan_register['filters'] ?? $challan_filters ?? [];
    $exportChallanRegisterUrl = $feeReportsExportController . '?' . http_build_query([
        'action'                => 'export_challan_register_csv',
        'ajax'                  => 1,
        'challan_start_date'    => $cFilters['start_date'] ?? date('Y-m-01'),
        'challan_end_date'      => $cFilters['end_date'] ?? date('Y-m-t'),
        'challan_status'        => $cFilters['status'] ?? 'all',
        'challan_technology_id' => $cFilters['technology_id'] ?? 0,
        'challan_shift'         => $cFilters['shift'] ?? 'all',
        'challan_academic_year' => $cFilters['academic_year'] ?? 'all',
        'challan_search'        => $cFilters['search'] ?? '',
    ]);
    $printChallanRegisterUrl = 'print_fee_report.php?' . http_build_query([
        'type'                  => 'challans',
        'challan_start_date'    => $cFilters['start_date'] ?? date('Y-m-01'),
        'challan_end_date'      => $cFilters['end_date'] ?? date('Y-m-t'),
        'challan_status'        => $cFilters['status'] ?? 'all',
        'challan_technology_id' => $cFilters['technology_id'] ?? 0,
        'challan_shift'         => $cFilters['shift'] ?? 'all',
        'challan_academic_year' => $cFilters['academic_year'] ?? 'all',
        'challan_search'        => $cFilters['search'] ?? '',
    ]);
?>
<div class="d-flex align-items-center gap-2">
    <a href="<?= htmlspecialchars($printChallanRegisterUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="printChallanRegisterBtn">
        <i class="fas fa-print me-1.5"></i> Print Register
    </a>
    <a href="<?= htmlspecialchars($exportChallanRegisterUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="exportChallanRegisterBtn">
        <i class="fas fa-file-csv me-1.5"></i> Export CSV
    </a>
</div>
<?php elseif (($active_report ?? '') === 'installment-balances'):
    $iFilters = $installment_balance_report['filters'] ?? $installment_filters ?? [];
    $exportInstallmentBalancesUrl = $feeReportsExportController . '?' . http_build_query([
        'action'                     => 'export_student_installment_balances_csv',
        'ajax'                       => 1,
        'installment_academic_year'  => $iFilters['academic_year'] ?? 'all',
        'installment_no'             => $iFilters['installment_no'] ?? 'all',
        'installment_balance_status' => $iFilters['balance_status'] ?? 'all',
        'installment_technology_id'  => $iFilters['technology_id'] ?? 0,
        'installment_shift'          => $iFilters['shift'] ?? 'all',
        'installment_search'         => $iFilters['search'] ?? '',
    ]);
?>
<div class="d-flex align-items-center gap-2">
    <a href="<?= htmlspecialchars($exportInstallmentBalancesUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="exportInstallmentBalancesBtn">
        <i class="fas fa-file-csv me-1.5"></i> Export CSV
    </a>
</div>
<?php endif; ?>
<?php
$feeReportsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => $report_meta['icon'] ?? 'fas fa-chart-line',
    'title' => $report_meta['title'] ?? 'Fee Reports & Analytics',
    'subtitle' => $report_meta['subtitle'] ?? 'Generate detailed collection reports',
    'actions' => $feeReportsHeaderActions,
]);
