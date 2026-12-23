<?php
/**
 * Student ID Card Designer - Header View Partial
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="id-header-actions">
    <button type="button" class="btn btn-outline-primary rounded-pill d-inline-flex d-xl-none align-items-center justify-content-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#idCardPreviewModal" id="idTopPreviewModalBtn">
        <i class="ti ti-eye"></i> <span>Live Preview</span>
    </button>
    <button type="button" class="btn btn-primary rounded-pill d-inline-flex align-items-center justify-content-center gap-2 shadow-sm" id="idTopTestPrintBtn">
        <i class="ti ti-printer"></i> <span>Print Sample Card</span>
    </button>
</div>
<?php
$idHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => '',
    'title' => 'Student ID cards',
    'subtitle' => 'Design both sides of the card and print cards for selected students.',
    'actions' => $idHeaderActions,
]);
