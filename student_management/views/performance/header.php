<?php
/**
 * Academic Performance - Header Partial
 */
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="head-header mb-0"><i class="fas fa-chart-bar me-2 text-primary"></i>Performance Analysis</h2>
        <p class="text-secondary mb-0">Track academic progress, strength radars, and grade insights.</p>
    </div>
    <div class="d-flex gap-2">
        <div class="dropdown btn-group">
            <button class="btn btn-outline-primary rounded-pill px-4 dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 export-menu">
                <li><a class="dropdown-item py-2" href="#" id="btnExportPdf">
                    <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Report (PDF)
                </a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item py-2" href="#" id="btnExportCsv">
                    <i class="fas fa-file-csv me-2 text-success"></i>Raw Data (CSV)
                </a></li>
            </ul>
        </div>
    </div>
</div>
