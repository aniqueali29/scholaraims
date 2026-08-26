<?php
/**
 * Bulk QR & Barcode Generator - Header Partial
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 gap-md-3 mb-3 mb-md-4">
    <div>
        <h2 class="head-header d-flex align-items-center gap-2 gap-sm-3 mb-1">
            <i class="ti ti-qrcode text-primary page-title-icon"></i>
            <span>Bulk QR &amp; Sticker Studio</span>
        </h2>
        <p class="text-secondary mb-0 small">Professional bulk QR generation, sticker sheet layouts (Avery, ID tags, attendance), and instant print/export.</p>
    </div>
    <div class="qr-header-actions ms-md-auto w-100 w-md-auto">
        <!-- Live Preview Button for Small Screens (< 1200px) -->
        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill d-inline-flex align-items-center justify-content-center d-xl-none shadow-sm" id="btnTopQrPreviewModal" data-bs-toggle="modal" data-bs-target="#qrSheetPreviewModal">
            <i class="ti ti-eye me-1"></i><span><span class="d-none d-sm-inline">Sheet </span>Preview</span>
        </button>

        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill d-inline-flex align-items-center justify-content-center shadow-sm" id="btnReloadQr">
            <i class="ti ti-refresh me-1"></i><span>Reset<span class="d-none d-sm-inline"> Defaults</span></span>
        </button>

        <a href="id-cards" class="btn btn-sm btn-primary rounded-pill d-inline-flex align-items-center justify-content-center shadow-sm" id="btnBackIdCards">
            <i class="ti ti-id-badge-2 me-1"></i><span><span class="d-none d-sm-inline">ID </span>Designer</span>
        </a>
    </div>
</div>
