<?php
/**
 * View Partial: Kiosk Header & Single-Row Action Controls
 */
?>
<div class="page-header-row d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3 w-100">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-id-card text-primary page-title-icon"></i>
            Global Attendance Scanning
        </h2>
        <p class="text-secondary mb-0">Automated gate check-in and check-out via RFID cards, barcodes, and camera scanner.</p>
    </div>
    <div class="kiosk-header-controls page-header-actions d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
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
