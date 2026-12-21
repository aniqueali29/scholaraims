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
<?php
$portalTitle = 'Scan attendance QR';
$portalDescription = 'Point your camera at the QR code displayed in class.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
<!-- Scanner UI Container -->
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-body p-4 text-center">
                <div id="qr-reader-container" class="mb-3 position-relative">
                    <div id="qr-reader"></div>
                </div>
                
                <div id="scan-result-feedback" class="mt-3"></div>

            </div>
        </div>
    </div>
</div>
</div>
<script src="assets/js/student_scan.js?v=<?php echo getAssetVersion(); ?>"></script>
<script nonce="<?= CSP_NONCE; ?>">window.initStudentScan?.();</script>
