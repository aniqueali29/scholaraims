<?php
/**
 * views/fee_reports/header.php
 * Fee Reports page header section.
 * Requires: no additional variables beyond those set in fee_reports.php controller.
 */
?>
<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-chart-line text-primary page-title-icon"></i>
            Fee Reports &amp; Analytics
        </h2>
        <p class="text-secondary mb-0"><i class="fas fa-calendar-alt me-1"></i> Generate detailed collection reports</p>
    </div>
    <div class="dropdown">
        <button type="button" class="btn btn-success rounded-pill shadow-sm px-4 py-2 text-nowrap dropdown-toggle fee-report-export-btn" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fas fa-file-export me-2"></i><span>Export</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
            <li>
                <button type="button" class="dropdown-item" data-fee-reports-action="export-pdf">
                    <i class="fas fa-file-pdf text-danger me-2"></i> PDF Preview
                </button>
            </li>
            <li>
                <button type="button" class="dropdown-item" data-fee-reports-action="export-csv">
                    <i class="fas fa-file-csv text-success me-2"></i> CSV Preview
                </button>
            </li>
        </ul>
    </div>
</div>
