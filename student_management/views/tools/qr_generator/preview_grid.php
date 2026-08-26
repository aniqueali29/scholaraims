<?php
/**
 * Bulk QR & Barcode Generator - Right Column Live Canvas Preview Partial
 */
?>
<!-- Desktop Preview Slot (Visible on >= 1200px) -->
<div class="canvas-sticky-wrap d-none d-xl-block" id="qrPreviewDesktopSlot">
    <div class="canvas-studio-card" id="qrCanvasElement">
        
        <!-- Toolbar -->
        <div class="canvas-toolbar">
            <div class="d-flex align-items-center gap-1.5 gap-sm-2 flex-wrap">
                <span class="kpi-pill"><i class="ti ti-users"></i> <span id="s-total">0</span></span>
                <span class="kpi-pill"><i class="ti ti-layers-subtract"></i> <span id="s-perpage">30</span> / Sheet</span>
                <span class="kpi-pill"><i class="ti ti-files"></i> <span id="s-pages">0</span> Page</span>
            </div>

            <div class="d-flex align-items-center gap-1.5 gap-sm-2">
                <button type="button" class="btn btn-sm btn-light border px-2" id="prev-btn" title="Previous Page" disabled>
                    <i class="ti ti-chevron-left"></i>
                </button>
                <span class="small fw-semibold px-1 text-nowrap"><span id="cur-page">0</span> / <span id="total-pages">0</span></span>
                <button type="button" class="btn btn-sm btn-light border px-2" id="next-btn" title="Next Page" disabled>
                    <i class="ti ti-chevron-right"></i>
                </button>

                <div class="btn-group ms-1">
                    <button type="button" class="btn btn-sm btn-light border px-2" id="zoomOutBtn" title="Zoom Out"><i class="ti ti-zoom-out"></i></button>
                    <button type="button" class="btn btn-sm btn-light border fw-semibold px-2" id="zoomResetBtn" style="font-size:0.75rem;">100%</button>
                    <button type="button" class="btn btn-sm btn-light border px-2" id="zoomInBtn" title="Zoom In"><i class="ti ti-zoom-in"></i></button>
                </div>
            </div>
        </div>

        <!-- Progress Bar -->
        <div id="gen-progress-bar" class="is-hidden"><div id="gen-progress-fill"></div></div>

        <!-- Viewport -->
        <div class="canvas-viewport">
            <div id="qr-page"></div>
        </div>

    </div>
</div>

<!-- Modal for Small Screens (< 1200px) -->
<div class="modal fade" id="qrSheetPreviewModal" tabindex="-1" aria-labelledby="qrSheetPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom py-3 px-3 px-sm-4 bg-light d-flex align-items-center justify-content-between">
                <h5 class="modal-title fw-bold fs-6 mb-0 text-nowrap d-flex align-items-center gap-2" id="qrSheetPreviewModalLabel">
                    <i class="ti ti-qrcode text-primary fs-5"></i>
                    <span>Live Sheet Preview</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0" id="qrModalPreviewBody">
                <!-- Dynamically hosted canvas preview on small screens -->
            </div>
            <div class="modal-footer py-2.5 px-3 px-sm-4 bg-light border-top d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1.5 text-nowrap" id="btnModalPrintA4">
                    <i class="ti ti-printer"></i> Print A4 PDF
                </button>
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3 py-1.5 fw-semibold text-nowrap" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
