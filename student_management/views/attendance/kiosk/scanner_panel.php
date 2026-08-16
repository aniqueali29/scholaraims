<?php
/**
 * View Partial: Kiosk Live Scanner Box & Active Windows Panel
 */
?>
<div class="col-lg-5">
    <div class="card kiosk-scanner-card shadow-sm border-0 rounded-4 mb-4">
        <div class="card-body p-4 text-center">
            <div id="scannerWrapper" class="scanner-view focus-active" data-global-attendance-action="focus-scanner">
                <div class="pulse-ring"></div>
                
                <div class="live-indicator mb-3 position-relative z-2">
                    <span class="blob green"></span>
                    <span class="text-success fw-bold small text-uppercase tracking-wider" style="font-size: 0.65rem;">Scanner Active</span>
                </div>

                <div class="scanner-icon-box mb-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="text-primary opacity-75">
                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                        <rect x="7" y="7" width="3" height="3"></rect>
                        <rect x="14" y="7" width="3" height="3"></rect>
                        <rect x="7" y="14" width="3" height="3"></rect>
                        <rect x="14" y="14" width="3" height="3"></rect>
                    </svg>
                    <div class="scanner-laser"></div>
                </div>
                
                <h6 class="fw-bolder text-dark mb-1 position-relative z-2">Awaiting Card Scan</h6>
                <p class="text-secondary small mb-2 px-3 position-relative z-2" style="font-size: 0.75rem;">Tap student RFID card or scan barcode.</p>
                
                <input type="text" id="qrInput" class="scanner-input" autocomplete="off" autofocus>
                
                <!-- Pop-up Verification Overlay Animation -->
                <div id="scanResultOverlay">
                    <i id="scanResultIcon" class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                    <div id="scanResultName" style="font-size: 1.4rem;">Student Name</div>
                    <div id="scanResultMsg" style="font-size: 0.9rem;">Checked In</div>
                </div>
            </div>
                
            <!-- Horizontal Action Mode Buttons -->
            <div class="kiosk-mode-actions">
                <button type="button" class="kiosk-mode-btn active" data-global-attendance-action="focus-scanner">
                    <i class="fas fa-keyboard text-primary"></i> Ready
                </button>
                <button type="button" class="kiosk-mode-btn" data-bs-toggle="modal" data-bs-target="#cameraModal">
                    <i class="fas fa-camera text-primary"></i> Camera
                </button>
                <button type="button" class="kiosk-mode-btn" data-bs-toggle="modal" data-bs-target="#manualSearchModal">
                    <i class="fas fa-search text-success"></i> Manual
                </button>
            </div>
        </div>
    </div>
    
    <!-- Active Time Windows Card -->
    <div class="card shadow-sm border-0 rounded-4">
         <div class="card-body p-4">
             <h6 class="fw-bold mb-3"><i class="far fa-clock text-primary me-2"></i>Active Windows</h6>
             <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center gap-1 mb-2 px-3 py-2 bg-light rounded-3">
                 <span class="text-muted fw-bold small text-nowrap">Entry Window</span>
                 <span class="text-dark fw-bold px-2 bg-white rounded border small text-nowrap">
                     <?php echo !empty($settings['checkin_start']) ? date('h:i A', strtotime($settings['checkin_start'])) . ' - ' . date('h:i A', strtotime($settings['checkin_end'])) : 'Disabled'; ?>
                 </span>
             </div>
             <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center gap-1 mb-2 px-3 py-2 bg-warning bg-opacity-10 rounded-3">
                 <span class="text-muted fw-bold small text-nowrap">Late Threshold</span>
                 <span class="text-dark fw-bold px-2 bg-white rounded border small text-nowrap">
                     <?php echo !empty($settings['late_starts_at']) ? date('h:i A', strtotime($settings['late_starts_at'])) : '--:--'; ?>
                 </span>
             </div>
             <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center gap-1 px-3 py-2 bg-light rounded-3">
                 <span class="text-muted fw-bold small text-nowrap">Exit Window</span>
                 <span class="text-dark fw-bold px-2 bg-white rounded border small text-nowrap">
                     <?php echo !empty($settings['checkout_start']) ? date('h:i A', strtotime($settings['checkout_start'])) . ' - ' . date('h:i A', strtotime($settings['checkout_end'])) : 'Disabled'; ?>
                 </span>
             </div>
         </div>
    </div>
</div>
