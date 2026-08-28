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
</div>
