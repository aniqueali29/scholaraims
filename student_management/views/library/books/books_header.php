<?php
/**
 * View Partial: Library Books Header
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="ti ti-book text-primary page-title-icon"></i>
            Library Book Inventory
        </h2>
        <p class="text-secondary mb-0">Manage library catalog, rack locations, stock availability, and acquisition sources.</p>
    </div>
    <div class="d-flex gap-3 justify-content-md-end flex-wrap align-items-center">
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
