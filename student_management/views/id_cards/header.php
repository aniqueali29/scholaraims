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
    'icon' => 'ti ti-id-badge-2',
    'title' => 'Student ID Card Designer',
    'subtitle' => 'Customize institutional student identity cards, layout elements, theme colors, QR code, and batch print.',
    'breadcrumb' => [
        ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
        ['label' => 'Registration & Examinations', 'html' => '<span class="text-muted">Registration &amp; Examinations</span>'],
        ['label' => 'Student ID Cards']
    ],
    'actions' => $idHeaderActions,
]);
