<?php
/**
 * views/fee_reports/header.php
 * Fee Reports page header section.
 * Requires: no additional variables beyond those set in fee_reports.php controller.
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="dropdown">
    <button type="button" class="btn btn-outline-primary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap dropdown-toggle sa-btn-export" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="true" aria-expanded="false" style="min-width: 110px;">
        <i class="fas fa-file-export me-1.5"></i> Export
    </button>
    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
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
<?php
$feeReportsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-chart-line',
    'title' => 'Fee Reports & Analytics',
    'subtitle' => 'Generate detailed collection reports',
    'actions' => $feeReportsHeaderActions,
]);
