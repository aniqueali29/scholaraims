<?php
/**
 * View Partial: Kiosk Header & Live KPI Stats Chips
 * Namespace: views/attendance/kiosk/stats_header.php
 */
?>
<!-- Header & Action Controls -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-id-card text-primary page-title-icon"></i>
            Global Attendance Scanning
        </h2>
        <p class="text-secondary mb-0">Automated gate check-in and check-out via RFID cards, barcodes, and camera scanner.</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
        <!-- Date Changer -->
        <div class="attendance-date-stepper">
            <button type="button" class="date-nav-btn" data-global-attendance-action="nav-date" data-days="-1" title="Previous Day"><i class="fas fa-chevron-left"></i></button>
            <input type="date" id="selectedDate" class="attendance-date-input" value="<?php echo htmlspecialchars($selected_date); ?>" max="<?php echo date('Y-m-d'); ?>" data-global-attendance-change="change-date">
            <button type="button" class="date-nav-btn" data-global-attendance-action="nav-date" data-days="1" title="Next Day"><i class="fas fa-chevron-right"></i></button>
        </div>

        <button type="button" class="btn btn-outline-danger rounded-circle d-inline-flex align-items-center justify-content-center p-0 shadow-sm" id="btnMarkAbsences" data-global-attendance-action="send-absence-alerts" title="Mark & Send Absence Alerts" data-bs-toggle="tooltip" style="width: 38px; height: 38px;">
            <i class="fas fa-user-slash"></i>
        </button>

        <button type="button" data-global-attendance-action="load-module" data-module="global_attendance_records.php" class="btn btn-outline-primary rounded-circle d-inline-flex align-items-center justify-content-center p-0 shadow-sm" title="Attendance Records" data-bs-toggle="tooltip" style="width: 38px; height: 38px;">
            <i class="fas fa-history"></i>
        </button>

        <button type="button" class="btn btn-primary rounded-circle d-inline-flex align-items-center justify-content-center p-0 shadow-sm" data-bs-toggle="modal" data-bs-target="#settingsModal" title="Kiosk Settings" style="width: 38px; height: 38px;">
            <i class="fas fa-cog"></i>
        </button>
    </div>
</div>

<?php if (empty($settings['enable_scanning'])): ?>
    <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-3 py-2 px-3 d-flex align-items-center">
        <i class="fas fa-exclamation-triangle text-warning me-2"></i>
        <span class="small fw-bold">Scanning is currently Paused in Configuration Settings.</span>
    </div>
<?php endif; ?>

<!-- KPI Stats Dashboard Chips -->
<div class="row g-2 mb-4" id="statsRow">
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-primary bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-users text-primary small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Total</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-total">--</span>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-success bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-user-check text-success small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Present</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-present">--</span>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-info bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-door-open text-info small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">In-Prem</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-inprem">--</span>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between h-100">
            <div class="d-flex align-items-center gap-2 overflow-hidden">
                <div class="rounded-3 bg-danger bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-user-slash text-danger small"></i>
                </div>
                <span class="small fw-bold text-secondary text-truncate" style="font-size: 0.75rem;">Absent</span>
            </div>
            <span class="fs-5 fw-bolder text-dark ms-2" id="stat-absent">--</span>
        </div>
    </div>

    <!-- SMS Queue Card (Dynamic) -->
    <div class="col-12" id="smsQueueCol" style="display:none;">
        <div class="bg-white rounded-3 shadow-sm border py-2 px-3 py-lg-3 px-lg-4 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <div class="rounded-3 bg-warning bg-opacity-10 d-flex flex-shrink-0 align-items-center justify-content-center" style="width:28px; height:28px;">
                    <i class="fas fa-paper-plane text-warning small"></i>
                </div>
                <span class="small fw-bold text-secondary" style="font-size: 0.75rem;">
                    Pending SMS: <span id="stat-pending-sms" class="text-dark fs-6 fw-bold ms-1">0</span>
                    <span id="autoSendBadge" class="ms-2 badge rounded-pill bg-success bg-opacity-10 text-success p-1 px-2 border border-success" style="display:none; font-size:0.6rem;">
                        <i class="fas fa-robot me-1"></i> Auto
                    </span>
                </span>
            </div>
            <button type="button" class="btn btn-sm btn-warning rounded-pill py-1 px-3 fw-bold text-white shadow-sm" data-global-attendance-action="process-sms-queue" id="btnProcessSms">
                <i class="fas fa-play small me-1"></i> Send Queue
            </button>
        </div>
    </div>
</div>
