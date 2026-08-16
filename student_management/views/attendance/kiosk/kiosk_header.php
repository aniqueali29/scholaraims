<?php
/**
 * View Partial: Kiosk Header & Single-Row Action Controls
 */
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-2 mb-1">
            <i class="fas fa-id-card text-primary" style="font-size: 1.8rem;"></i>
            Global Attendance Scanning
        </h2>
        <p class="text-muted mb-0">Automated gate check-in and check-out via RFID cards, barcodes, and camera scanner.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <!-- Date Changer -->
        <div class="attendance-date-stepper">
            <a href="#" class="date-nav-btn" data-global-attendance-action="nav-date" data-days="-1" title="Previous Day"><i class="fas fa-chevron-left"></i></a>
            <input type="date" id="selectedDate" class="attendance-date-input" value="<?php echo htmlspecialchars($selected_date); ?>" max="<?php echo date('Y-m-d'); ?>" data-global-attendance-change="change-date">
            <a href="#" class="date-nav-btn" data-global-attendance-action="nav-date" data-days="1" title="Next Day"><i class="fas fa-chevron-right"></i></a>
        </div>

        <button type="button" class="action-btn-header btn-mark-absences" id="btnMarkAbsences" data-global-attendance-action="send-absence-alerts" title="Mark Absences">
            <i class="fas fa-user-slash"></i>
        </button>

        <button type="button" class="action-btn-header btn-history" data-global-attendance-action="load-module" data-module="global_attendance_records.php" title="History Records">
            <i class="fas fa-history"></i>
        </button>

        <button type="button" class="action-btn-header btn-config" data-bs-toggle="modal" data-bs-target="#settingsModal" title="System Settings">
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
