<?php
/**
 * View Partial: Kiosk Header & Single-Row Action Controls
 */
?>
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
            <a href="#" class="date-nav-btn" data-global-attendance-action="nav-date" data-days="-1" title="Previous Day"><i class="fas fa-chevron-left"></i></a>
            <input type="date" id="selectedDate" class="attendance-date-input" value="<?php echo htmlspecialchars($selected_date); ?>" max="<?php echo date('Y-m-d'); ?>" data-global-attendance-change="change-date">
            <a href="#" class="date-nav-btn" data-global-attendance-action="nav-date" data-days="1" title="Next Day"><i class="fas fa-chevron-right"></i></a>
        </div>

        <button type="button" class="btn btn-outline-danger rounded-pill px-3 px-md-4 text-nowrap shadow-sm" id="btnMarkAbsences" data-global-attendance-action="send-absence-alerts" style="min-width: 120px;">
            <i class="fas fa-user-slash me-2"></i>Absences
        </button>

        <a href="#" data-global-attendance-action="load-module" data-module="global_attendance_records.php" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" style="min-width: 120px;">
            <i class="fas fa-history me-2"></i>Records
        </a>

        <button type="button" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#settingsModal" style="min-width: 120px;">
            <i class="fas fa-cog me-2"></i>Settings
        </button>
    </div>
</div>

<?php if (empty($settings['enable_scanning'])): ?>
    <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-3 py-2 px-3 d-flex align-items-center">
        <i class="fas fa-exclamation-triangle text-warning me-2"></i>
        <span class="small fw-bold">Scanning is currently Paused in Configuration Settings.</span>
    </div>
<?php endif; ?>
