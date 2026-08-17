<?php
/**
 * View Partial: Fullscreen Projective QR Modal
 * Namespace: views/attendance/subject/modals.php
 */
?>
<!-- Full Screen QR Modal (Ultra-HD Projector View) -->
<div class="modal fade" id="fullscreenQRModal" tabindex="-1" aria-modal="true" role="dialog" style="z-index: 9999;">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body text-center p-4 p-md-5">
                <button type="button" class="btn-close position-absolute top-0 end-0 m-4 shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                <h2 class="fw-bold mb-2">Projector Attendance</h2>
                <p class="text-muted mb-4 fs-5">Scan to check in to today's classroom session.</p>
                <div class="full-qr-wrapper mb-4 p-3 bg-white shadow-sm rounded-4 d-inline-block border">
                    <div id="modalQRCanvas" style="image-rendering: pixelated;" aria-label="Large Attendance QR Code" role="img"></div>
                </div>
                <div class="d-flex justify-content-center gap-3 mt-2">
                    <div class="badge bg-light text-primary border border-primary-subtle rounded-pill px-3 py-2">
                        <i class="fas fa-info-circle me-1"></i> Ultra HD 4K
                    </div>
                    <div class="badge bg-light text-success border border-success-subtle rounded-pill px-3 py-2">
                        <i class="fas fa-sync me-1"></i> Real-time Sync
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
