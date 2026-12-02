<?php
/**
 * View Partial: Kiosk Manual Search & Camera Viewfinder Modals
 */
?>
<!-- Manual Search Modal -->
<div class="modal fade" id="manualSearchModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0">Manual Student Search</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="position-relative mb-3 d-flex align-items-center">
                    <i class="fas fa-search position-absolute text-muted" style="left: 16px; top: 50%; transform: translateY(-50%); font-size: 0.9rem; z-index: 5; pointer-events: none;"></i>
                    <input type="text" id="manualSearchInput" class="form-control shadow-none search-input-clearable" placeholder="Type name or roll no..." data-global-attendance-keyup="manual-search" style="padding-left: 42px; padding-right: 36px; height: 44px; border-radius: 50px; font-size: 0.88rem; border: 1.5px solid #e2e8f0; background: #fff;">
                </div>
                <ul class="list-group list-group-flush rounded-3 border" id="manualSearchList">
                    <li class="list-group-item text-muted small py-3">Type name or roll to search...</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Camera Scanner Modal -->
<div class="modal fade" id="cameraModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0">WebCam Barcode / QR Scanner</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-global-attendance-action="stop-camera"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div id="cameraScannerContainer" class="mb-3">
                    <div id="reader"></div>
                </div>
                <p class="small text-muted mb-0">Present student cards continuously. The scanner stays ready after every result.</p>
                <div id="cameraScanFeedback" class="alert alert-light py-2 px-3 mb-0 mt-3" role="status" aria-live="polite">Ready for the next card.</div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($canConfigureAttendance)): ?>
<div class="modal fade" id="offlineDeviceSetupModal" tabindex="-1" aria-labelledby="offlineDeviceSetupTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0" id="offlineDeviceSetupTitle">Set Up Another Attendance PC</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <label for="offlineDeviceName" class="form-label fw-bold small">Device name</label>
                <input id="offlineDeviceName" class="form-control mb-3" maxlength="120" value="Main Gate Attendance PC">
                <button type="button" class="btn btn-primary w-100" data-global-attendance-action="generate-offline-device-key">Generate private setup key</button>
                <div id="offlineDeviceKeyPanel" class="mt-3" hidden>
                    <label for="offlineDeviceKey" class="form-label fw-bold small">Setup key — show only on the intended PC</label>
                    <div class="input-group">
                        <input id="offlineDeviceKey" class="form-control font-monospace" readonly>
                        <button type="button" class="btn btn-outline-primary" data-global-attendance-action="copy-offline-device-key">Copy</button>
                    </div>
                    <p class="small text-muted mt-2 mb-0">On the new PC, open the Offline Attendance app, paste this key, then install the app.</p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
