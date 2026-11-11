<?php
/**
 * views/fee_reports/header.php
 * Fee Reports page header section.
 * Requires: no additional variables beyond those set in fee_reports.php controller.
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
$feeReportsExportController = getAppBaseUrl() . 'student_management/fee_reports.php';
$showGeneralExport = in_array($active_report ?? 'student-fee-position', [
    'payments',
    'defaulters',
], true);
?>
<div class="d-flex align-items-center justify-content-end flex-wrap gap-2">
<?php if (!empty($can_export_fee_reports)): ?>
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
<?php elseif (in_array(($active_report ?? ''), ['student-fee-position', 'technology-summary'], true)):
    $positionFilters = (($active_report ?? '') === 'student-fee-position'
        ? ($student_fee_position_report['filters'] ?? $student_position_filters ?? [])
        : ($technology_collection_summary['filters'] ?? $student_position_filters ?? []));
    $positionExportAction = (($active_report ?? '') === 'student-fee-position')
        ? 'export_student_fee_position_xlsx'
        : 'export_technology_collection_summary_csv';
    $positionExportUrl = $feeReportsExportController . '?' . http_build_query([
        'action'                 => $positionExportAction,
        'ajax'                   => 1,
        'position_date_basis'    => $positionFilters['date_basis'] ?? 'received',
        'position_start_date'    => $positionFilters['start_date'] ?? '',
        'position_end_date'      => $positionFilters['end_date'] ?? '',
        'position_status'        => $positionFilters['status'] ?? 'all',
        'position_technology_id' => $positionFilters['technology_id'] ?? 0,
        'position_shift'         => $positionFilters['shift'] ?? 'all',
        'position_academic_year' => $positionFilters['academic_year'] ?? 'all',
        'position_search'        => $positionFilters['search'] ?? '',
        'session_id'             => $selected_session_val,
    ]);
?>
<?php if (($active_report ?? '') === 'student-fee-position'): ?>
<div class="dropdown">
    <button type="button" class="btn btn-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap dropdown-toggle sa-btn-export" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" data-tour="reports-btn-export">
        <i class="fas fa-file-lines me-1.5"></i> Reports
    </button>
    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu student-fee-report-menu">
        <li><h6 class="dropdown-header">Student fee reports</h6></li>
        <li><button type="button" id="studentPositionExportButton" class="dropdown-item py-2" data-student-fee-report-export data-bs-toggle="modal" data-bs-target="#studentPositionExportModal" <?= !empty($student_position_deferred) ? 'disabled' : '' ?>><i class="fas fa-layer-group me-2 text-primary"></i>Consolidated Student Fee Position</button></li>
        <li><button type="button" id="studentReceivablesMasterExportButton" class="dropdown-item py-2" data-student-fee-report-export data-bs-toggle="modal" data-bs-target="#studentReceivablesMasterExportModal" <?= !empty($student_position_deferred) ? 'disabled' : '' ?>><i class="fas fa-file-invoice-dollar me-2 text-success"></i>Student Receivables Master Register</button></li>
        <li><hr class="dropdown-divider"></li>
        <li><button type="button" id="studentCollectionsReconciliationExportButton" class="dropdown-item py-2" data-student-fee-report-export data-bs-toggle="modal" data-bs-target="#studentCollectionsReconciliationExportModal" <?= !empty($student_position_deferred) ? 'disabled' : '' ?>><i class="fas fa-building-columns me-2 text-info"></i>Collections &amp; Bank Reconciliation</button></li>
        <li><button type="button" id="studentOutstandingAgingExportButton" class="dropdown-item py-2" data-student-fee-report-export data-bs-toggle="modal" data-bs-target="#studentOutstandingAgingExportModal" <?= !empty($student_position_deferred) ? 'disabled' : '' ?>><i class="fas fa-clock-rotate-left me-2 text-danger"></i>Outstanding Receivables &amp; Aging</button></li>
    </ul>
</div>
<?php else: ?>
<a href="<?= htmlspecialchars($positionExportUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap">
    <i class="fas fa-file-csv me-1.5"></i> Export CSV
</a>
<?php endif; ?>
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
        'session_id'          => $selected_session_val,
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
        'session_id'          => $selected_session_val,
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
        'challan_months'        => $cFilters['months'] ?? [],
        'challan_status'        => $cFilters['status'] ?? 'all',
        'challan_source'        => $cFilters['source'] ?? 'all',
        'challan_technology_id' => $cFilters['technology_id'] ?? 0,
        'challan_shift'         => $cFilters['shift'] ?? 'all',
        'challan_academic_year' => $cFilters['academic_year'] ?? 'all',
        'challan_search'        => $cFilters['search'] ?? '',
        'session_id'            => $selected_session_val,
    ]);
    $printChallanRegisterUrl = 'print_fee_report.php?' . http_build_query([
        'type'                  => 'challans',
        'challan_start_date'    => $cFilters['start_date'] ?? date('Y-m-01'),
        'challan_end_date'      => $cFilters['end_date'] ?? date('Y-m-t'),
        'challan_months'        => $cFilters['months'] ?? [],
        'challan_status'        => $cFilters['status'] ?? 'all',
        'challan_source'        => $cFilters['source'] ?? 'all',
        'challan_technology_id' => $cFilters['technology_id'] ?? 0,
        'challan_shift'         => $cFilters['shift'] ?? 'all',
        'challan_academic_year' => $cFilters['academic_year'] ?? 'all',
        'challan_search'        => $cFilters['search'] ?? '',
        'session_id'            => $selected_session_val,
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
        'session_id'                 => $selected_session_val,
    ]);
?>
<div class="d-flex align-items-center gap-2">
    <a href="<?= htmlspecialchars($exportInstallmentBalancesUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="exportInstallmentBalancesBtn">
        <i class="fas fa-file-csv me-1.5"></i> Export CSV
    </a>
</div>
<?php elseif (($active_report ?? '') === 'fee-heads'): ?>
<div class="dropdown">
    <button type="button" class="btn btn-outline-primary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap dropdown-toggle sa-btn-export" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="true" aria-expanded="false" data-tour="reports-btn-export">
        <i class="fas fa-file-export me-1.5"></i> Export
    </button>
    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu">
        <li>
            <button type="button" class="dropdown-item py-2" data-fee-heads-export="pdf">
                <i class="fas fa-file-pdf me-2 text-danger"></i>Fee Heads (PDF)
            </button>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <button type="button" class="dropdown-item py-2" data-fee-heads-export="csv">
                <i class="fas fa-file-csv me-2 text-success"></i>Fee Heads (CSV)
            </button>
        </li>
    </ul>
</div>
<?php elseif (($active_report ?? '') === 'concessions'):
    $concessionFilters = $concession_report['filters'] ?? $concession_filters ?? [];
    $exportConcessionUrl = $feeReportsExportController . '?' . http_build_query([
        'action'                   => 'export_concession_csv',
        'ajax'                     => 1,
        'concession_technology_id' => $concessionFilters['technology_id'] ?? 0,
        'concession_shift'         => $concessionFilters['shift'] ?? 'all',
        'concession_academic_year' => $concessionFilters['academic_year'] ?? 'all',
        'concession_category'      => $concessionFilters['concession_category'] ?? 'all',
        'concession_status'        => $concessionFilters['status'] ?? 'all',
        'concession_search'        => $concessionFilters['search'] ?? '',
        'session_id'               => $selected_session_val,
    ]);
?>
<div class="d-flex align-items-center gap-2">
    <a href="<?= htmlspecialchars($exportConcessionUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="exportConcessionRegisterBtn">
        <i class="fas fa-file-csv me-1.5"></i> Export CSV
    </a>
</div>
<?php elseif (($active_report ?? '') === 'admit-card-clearance'):
    $clearanceFilters = $admit_card_clearance_report['filters'] ?? $clearance_filters ?? [];
    $exportClearanceUrl = $feeReportsExportController . '?' . http_build_query([
        'action'                  => 'export_admit_card_clearance_csv',
        'ajax'                    => 1,
        'clearance_policy_id'     => $clearanceFilters['policy_id'] ?? 0,
        'clearance_rule_group'    => $clearanceFilters['rule_group'] ?? 'all',
        'clearance_status'        => $clearanceFilters['clearance_status'] ?? 'all',
        'clearance_technology_id' => $clearanceFilters['technology_id'] ?? 0,
        'clearance_class_name'    => $clearanceFilters['class_name'] ?? '',
        'clearance_shift'         => $clearanceFilters['shift'] ?? 'all',
        'clearance_academic_year' => $clearanceFilters['academic_year'] ?? 'all',
        'clearance_search'        => $clearanceFilters['search'] ?? '',
        'session_id'              => $selected_session_val,
    ]);
?>
<div class="d-flex align-items-center gap-2">
    <a href="<?= htmlspecialchars($exportClearanceUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-outline-success rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" id="exportAdmitCardClearanceBtn">
        <i class="fas fa-file-csv me-1.5"></i> Export CSV
    </a>
</div>
<?php endif; ?>
<?php endif; ?>
</div>
<?php
$feeReportsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => $report_meta['icon'] ?? 'fas fa-chart-line',
    'title' => $report_meta['title'] ?? 'Fee Reports & Analytics',
    'subtitle' => $report_meta['subtitle'] ?? 'Generate detailed collection reports',
    'actions' => $feeReportsHeaderActions,
]);
