<?php
/**
 * ScholarAIMS - Student QR Scan Portal Presentation Layout Shell
 * Extracted View Partial (Step 86)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-scan-page" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>">
<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center justify-content-between bg-white p-3 rounded-4 shadow-sm border border-light">
            <div>
                <h4 class="fw-bold mb-1 text-dark">
                    <i class="fa-solid fa-qrcode text-primary me-2"></i> Scan Attendance QR
                </h4>
                <p class="text-muted small mb-0">Point your mobile camera at the live classroom QR code to mark attendance.</p>
            </div>
            <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill fw-semibold">
                Class: <?php echo htmlspecialchars($class_name); ?>
            </span>
        </div>
    </div>
</div>

<!-- Scanner UI Container -->
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-body p-4 text-center">
                <div id="qr-reader-container" class="mb-3 position-relative" style="min-height: 280px; background: #000; border-radius: 16px;">
                    <div id="qr-reader" style="width: 100%;"></div>
                </div>
                
                <div id="scan-result-feedback" class="mt-3 display-none"></div>

                <div class="d-flex gap-2 justify-content-center mt-3">
                    <button id="btn-restart-scan" class="btn btn-outline-primary rounded-pill px-4" style="display: none;">
                        <i class="fa-solid fa-rotate-right me-1"></i> Scan Again
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
