<?php
/**
 * Academic Performance - Header Partial
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-chart-bar text-primary page-title-icon"></i>
            Performance Analysis
        </h2>
        <p class="text-secondary mb-0">Track academic progress, strength radars, and grade insights.</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
        <!-- Mobile Filter Drawer Button -->
        <button class="btn btn-outline-primary rounded-pill px-3 d-lg-none shadow-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#perfFilterSidebar" aria-controls="perfFilterSidebar">
            <i class="fas fa-filter me-1"></i>Filters
        </button>

        <div class="dropdown">
            <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle text-nowrap shadow-sm" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 export-menu">
                <li><button type="button" class="dropdown-item py-2" id="btnExportPdf">
                    <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Report (PDF)
                </button></li>
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item py-2" id="btnExportCsv">
                    <i class="fas fa-file-csv me-2 text-success"></i>Raw Data (CSV)
                </button></li>
            </ul>
        </div>
    </div>
</div>
