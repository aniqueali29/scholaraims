<?php
/**
 * View Partial: Library Transactions Header
 */
?>
<div class="row mb-4 align-items-center">
    <div class="col-md-6">
        <h3 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
            <i class="ti ti-arrows-exchange text-primary"></i> Library Lending &amp; Transactions
        </h3>
        <p class="text-muted small mb-0">Track active checkouts, process returns, calculate overdue fines, and manage lost book replacements.</p>
    </div>
    <div class="col-md-6 text-md-end mt-3 mt-md-0 d-flex gap-3 justify-content-md-end flex-wrap align-items-center">
        <a href="library-books" class="btn-header-nav">
            <i class="ti ti-book"></i> Book Inventory
        </a>
        <a href="library_report_export.php" class="btn-add-main btn-export-csv" target="_blank">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
        <button type="button" class="btn-add-main" data-bs-toggle="modal" data-bs-target="#issueBookModal">
            <i class="ti ti-plus"></i> Issue Book
        </button>
    </div>
</div>
