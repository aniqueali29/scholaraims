<?php
/**
 * View Partial: Library Transactions Header
 */
?>
<div class="page-header-row d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3 w-100">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="ti ti-arrows-exchange text-primary page-title-icon"></i>
            Library Lending &amp; Transactions
        </h2>
        <p class="text-secondary mb-0">Track active checkouts, process returns, calculate overdue fines, and manage lost book replacements.</p>
    </div>
    <div class="page-header-actions d-flex gap-3 justify-content-md-end flex-wrap align-items-center ms-md-auto">
        <a href="library_report_export.php" class="btn-add-main btn-export-csv sa-btn-success" target="_blank">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
        <button type="button" class="btn-add-main sa-btn-primary" data-bs-toggle="modal" data-bs-target="#issueBookModal">
            <i class="ti ti-plus"></i> Issue Book
        </button>
    </div>
</div>
