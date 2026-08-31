<?php
/**
 * Admit Card Designer - Header Partial
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="admit-header-actions">
    <button type="button" class="btn btn-outline-primary rounded-pill d-inline-flex d-xl-none align-items-center justify-content-center gap-2 shadow-sm" id="admitTopPreviewModalBtn" data-bs-toggle="modal" data-bs-target="#admitCardPreviewModal">
        <i class="ti ti-eye"></i> <span>Live Preview</span>
    </button>
    <button type="button" class="btn btn-primary rounded-pill d-inline-flex align-items-center justify-content-center gap-2 shadow-sm" id="btnPrintTestCard">
        <i class="ti ti-printer"></i> <span>Print Sample Card</span>
    </button>
</div>
<?php
$admitHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-id-badge-2',
    'title' => 'Admit Card Designer',
    'subtitle' => 'Customize applicant admit card branding, colors, field labels, exam rules, and live print preview.',
    'actions' => $admitHeaderActions,
]);
