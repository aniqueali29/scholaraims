<?php
/**
 * Academic Performance - Modern Responsive Header Partial
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-2 mb-1 flex-wrap">
            <i class="fas fa-chart-pie text-primary page-title-icon"></i>
            Performance Analysis
        </h2>
        <p class="text-secondary mb-0">Track academic progress, strength radars, attendance patterns, and grade insights.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <!-- Mobile Filter Drawer Button -->
        <button class="btn btn-outline-primary rounded-pill px-3 py-2 d-lg-none header-action-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#filterSidebar" aria-controls="filterSidebar">
            <i class="fas fa-filter me-1"></i>Filters
        </button>

        <div class="dropdown">
            <button class="btn btn-outline-primary rounded-pill px-3 py-2 dropdown-toggle d-inline-flex align-items-center gap-2 shadow-sm performance-export-btn sa-btn-export" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-file-export"></i>
                <span class="fw-semibold">Export</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-3 mt-2 export-menu sa-export-menu">
                <li>
                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" id="btnExportPdf">
                        <i class="fas fa-file-pdf text-danger"></i>
                        <span>Raw Report (PDF)</span>
                    </button>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" id="btnExportCsv">
                        <i class="fas fa-file-csv text-success"></i>
                        <span>Raw Data (CSV)</span>
                    </button>
                </li>
            </ul>
        </div>
        <button type="button" class="btn btn-outline-primary rounded-circle d-inline-flex align-items-center justify-content-center p-0 shadow-sm performance-settings-btn" id="btnOpenRiskPolicyModal" data-bs-toggle="modal" data-bs-target="#academicRiskModal" title="Academic Risk Policy Settings" style="width: 38px; height: 38px;">
            <i class="fas fa-cog"></i>
        </button>
    </div>
</div>
