<?php
/**
 * Bulk QR & Barcode Generator - Header Partial
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-qrcode text-primary page-title-icon"></i>
            Bulk QR &amp; Sticker Studio
        </h2>
        <p class="text-secondary mb-0">Professional bulk QR generation, sticker sheet layouts (Avery, ID tags, attendance), and instant print/export.</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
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
</div>
