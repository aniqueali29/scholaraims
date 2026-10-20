<?php
/**
 * Admit Card Designer - Header Partial
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="admit-header-actions d-flex align-items-center gap-2">
    <a href="roll_number_settings.php" class="btn btn-outline-secondary rounded-pill d-inline-flex align-items-center justify-content-center gap-2 shadow-sm" data-module="roll_number_settings.php">
        <i class="ti ti-number"></i> <span>Roll Number Settings</span>
    </a>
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
    'subtitle' => 'Customize student examination admit cards, branding, field labels, exam rules, and live print preview.',
    'breadcrumb' => [
        ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
        ['label' => 'Registration & Examinations', 'html' => '<span class="text-muted">Registration &amp; Examinations</span>'],
        ['label' => 'Admit Card Designer']
    ],
    'actions' => $admitHeaderActions,
]);
