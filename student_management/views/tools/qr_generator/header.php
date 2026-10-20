<?php
/**
 * Bulk QR & Barcode Generator - Header Partial
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="d-flex flex-wrap flex-md-nowrap gap-2 align-items-center">
    <!-- Live Preview Button for Small Screens (< 1200px) -->
    <button type="button" class="btn btn-outline-primary rounded-pill px-3 py-2 d-inline-flex align-items-center justify-content-center d-xl-none shadow-sm" id="btnTopQrPreviewModal" data-bs-toggle="modal" data-bs-target="#qrSheetPreviewModal">
        <i class="fas fa-eye me-2"></i><span><span class="d-none d-sm-inline">Sheet </span>Preview</span>
    </button>

    <button type="button" class="btn btn-outline-danger rounded-pill px-3 py-2 d-inline-flex align-items-center justify-content-center shadow-sm" id="btnReloadQr">
        <i class="fas fa-rotate-left me-2"></i><span>Reset Defaults</span>
    </button>

    <a href="id-cards" class="btn btn-primary rounded-pill px-3 py-2 d-inline-flex align-items-center justify-content-center shadow-sm" id="btnBackIdCards">
        <i class="fas fa-id-badge me-2"></i><span>ID Designer</span>
    </a>
</div>
<?php
$qrHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-qrcode',
    'title' => 'Bulk QR Generator',
    'subtitle' => 'Generate and print bulk QR codes and sticker sheets for enrolled students.',
    'breadcrumb' => [
        ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
        ['label' => 'Registration & Examinations', 'html' => '<span class="text-muted">Registration &amp; Examinations</span>'],
        ['label' => 'Bulk QR Generator']
    ],
    'actions' => $qrHeaderActions,
]);
