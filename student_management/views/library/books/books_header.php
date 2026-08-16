<?php
/**
 * View Partial: Library Books Header
 */
?>
<div class="row mb-4 align-items-center">
    <div class="col-md-6">
        <h3 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
            <i class="ti ti-book text-primary"></i> Library Book Inventory
        </h3>
        <p class="text-muted small mb-0">Manage library catalog, rack locations, stock availability, and acquisition sources.</p>
    </div>
    <div class="col-md-6 text-md-end mt-3 mt-md-0 d-flex gap-3 justify-content-md-end flex-wrap align-items-center">
        <a href="library-transactions" class="btn-header-nav">
            <i class="ti ti-arrows-exchange"></i> Lending Log
        </a>
        <a href="library_report_export.php" class="btn-add-main btn-export-csv" target="_blank">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
        <button type="button" class="btn-add-main" data-bs-toggle="modal" data-bs-target="#addBookModal">
            <i class="ti ti-plus"></i> Add Book
        </button>
    </div>
</div>
