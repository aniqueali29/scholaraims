<?php
/**
 * Bulk QR & Barcode Generator - Right Column Live Canvas Preview Partial
 */
?>
<div class="canvas-sticky-wrap">
    <div class="canvas-studio-card">
        
        <!-- Toolbar -->
        <div class="canvas-toolbar">
            <div class="d-flex align-items-center gap-2">
                <span class="kpi-pill"><i class="ti ti-users"></i> <span id="s-total">0</span></span>
                <span class="kpi-pill"><i class="ti ti-layers-subtract"></i> <span id="s-perpage">30</span> / Sheet</span>
                <span class="kpi-pill"><i class="ti ti-files"></i> <span id="s-pages">0</span> Page</span>
            </div>

            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-light border px-2" id="prev-btn" title="Previous Page" disabled>
                    <i class="ti ti-chevron-left"></i>
                </button>
                <span class="small fw-semibold px-1"><span id="cur-page">0</span> / <span id="total-pages">0</span></span>
                <button type="button" class="btn btn-sm btn-light border px-2" id="next-btn" title="Next Page" disabled>
                    <i class="ti ti-chevron-right"></i>
                </button>

                <div class="btn-group ms-1">
                    <button type="button" class="btn btn-sm btn-light border" id="zoomOutBtn" title="Zoom Out"><i class="ti ti-zoom-out"></i></button>
                    <button type="button" class="btn btn-sm btn-light border fw-semibold" id="zoomResetBtn" style="font-size:0.75rem;">100%</button>
                    <button type="button" class="btn btn-sm btn-light border" id="zoomInBtn" title="Zoom In"><i class="ti ti-zoom-in"></i></button>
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
