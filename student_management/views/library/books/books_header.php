<?php
/**
 * View Partial: Library Books Header
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="library-books-header-actions d-flex gap-2 justify-content-md-end flex-wrap align-items-center">
    <div class="dropdown">
        <button class="btn btn-outline-primary rounded-pill px-3 py-2 dropdown-toggle text-nowrap shadow-sm sa-btn-export" type="button" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false" aria-label="Export library books">
            <i class="fas fa-file-export" aria-hidden="true"></i><span class="library-header-action-label">Export</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu library-export-menu">
            <li><button type="button" class="dropdown-item py-2" data-library-action="export" data-source="library_books" data-format="pdf">
                <i class="ti ti-file-type-pdf me-2 text-danger"></i>Raw Records (PDF)
            </button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item py-2" data-library-action="export" data-source="library_books" data-format="csv">
                <i class="ti ti-file-type-csv me-2 text-success"></i>Raw Records (CSV)
            </button></li>
        </ul>
    </div>
    <button type="button" class="btn btn-outline-primary rounded-pill px-3 py-2 text-nowrap shadow-sm sa-btn-import" data-bs-toggle="modal" data-bs-target="#importBooksModal" aria-label="Import books">
        <i class="fas fa-file-import" aria-hidden="true"></i><span class="library-header-action-label">Import Books</span>
    </button>
    <button type="button" class="btn-add-main sa-btn-primary d-none d-md-inline-flex" data-bs-toggle="modal" data-bs-target="#addBookModal">
        <i class="ti ti-plus"></i> Add Book
    </button>
</div>
<?php
$libraryBooksHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-book',
    'title' => 'Library Books',
    'subtitle' => 'Manage catalog, stock, racks, and acquisition sources.',
    'actions' => $libraryBooksHeaderActions,
]);
