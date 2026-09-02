<?php
/**
 * View Partial: Library Books Floating Bulk Selection Action Toolbar
 * ScholarAIMS Glassmorphic Floating Toolbar Design System
 */
?>
<div id="libraryBulkToolbar" class="lib-bulk-floating-toolbar" style="display: none;">
    <div class="lib-bulk-toolbar-inner d-flex align-items-center gap-2 flex-wrap">
        <div class="lib-bulk-count-badge d-flex align-items-center gap-1.5 pe-2 border-end">
            <span class="badge bg-primary rounded-pill px-2.5 py-1.5 fw-bold font-monospace fs-7" id="bulkSelectedCount">0</span>
            <span class="small fw-semibold text-dark d-none d-sm-inline">selected</span>
        </div>

        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 d-inline-flex align-items-center gap-1.5" id="bulkBtnCategory" title="Bulk update category for selected books">
            <i class="ti ti-folder"></i> <span class="d-none d-md-inline">Category</span>
        </button>

        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 d-inline-flex align-items-center gap-1.5" id="bulkBtnRack" title="Bulk update shelf rack location">
            <i class="ti ti-map-pin"></i> <span class="d-none d-md-inline">Rack</span>
        </button>

        <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-3 d-inline-flex align-items-center gap-1.5" id="bulkBtnStock" title="Bulk adjust total and available stock">
            <i class="ti ti-adjustments"></i> <span class="d-none d-md-inline">Stock</span>
        </button>

        <div class="dropdown d-inline-block">
            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 dropdown-toggle d-inline-flex align-items-center gap-1.5" id="bulkBtnExportDrop" data-bs-toggle="dropdown" aria-expanded="false" title="Export selected books">
                <i class="ti ti-download"></i> <span class="d-none d-md-inline">Export</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2" aria-labelledby="bulkBtnExportDrop">
                <li>
                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" id="bulkExportCsvBtn">
                        <i class="fas fa-file-csv text-success"></i> Export Selected (CSV)
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" id="bulkExportPdfBtn">
                        <i class="fas fa-file-pdf text-danger"></i> Export Selected (PDF)
                    </button>
                </li>
            </ul>
        </div>

        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 d-inline-flex align-items-center gap-1.5" id="bulkBtnDelete" title="Bulk delete selected books">
            <i class="ti ti-trash"></i> <span class="d-none d-md-inline">Delete</span>
        </button>

        <button type="button" class="btn btn-sm btn-link text-muted text-decoration-none px-2" id="bulkBtnClear" title="Deselect all">
            <i class="ti ti-x"></i> <span class="d-none d-sm-inline">Clear</span>
        </button>
    </div>
</div>
