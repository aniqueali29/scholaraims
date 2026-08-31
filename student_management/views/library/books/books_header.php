<?php
/**
 * View Partial: Library Books Header
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="page-header-actions d-flex gap-3 justify-content-md-end flex-wrap align-items-center">
    <div class="dropdown">
        <button class="btn btn-outline-primary rounded-pill px-3 py-2 dropdown-toggle text-nowrap shadow-sm sa-btn-export" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
            <i class="fas fa-file-export me-2"></i>Export
        </button>
        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
            <li><button type="button" class="dropdown-item py-2" data-library-action="export" data-source="library_books" data-format="pdf">
                <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
            </button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item py-2" data-library-action="export" data-source="library_books" data-format="csv">
                <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
            </button></li>
        </ul>
    </div>
    <button type="button" class="btn-add-main sa-btn-primary" data-bs-toggle="modal" data-bs-target="#addBookModal">
        <i class="ti ti-plus"></i> Add Book
    </button>
</div>
<?php
$libraryBooksHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-book',
    'title' => 'Library Book Inventory',
    'subtitle' => 'Manage library catalog, rack locations, stock availability, and acquisition sources.',
    'actions' => $libraryBooksHeaderActions,
]);
