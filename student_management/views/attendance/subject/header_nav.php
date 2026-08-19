<?php
/**
 * View Partial: Attendance Header & Date Stepper Navigation
 * Namespace: views/attendance/subject/header_nav.php
 */
?>
<!-- Mobile Sticky Stats Bar (Fixed Bottom) -->
<div class="mobile-sticky-stats d-lg-none justify-content-between" id="mobileStatsBar">
    <div class="d-flex align-items-center gap-3">
        <div class="d-flex flex-column align-items-center bg-success-subtle text-success px-3 py-1 rounded-3">
            <span class="small fw-bold text-uppercase" style="font-size: 0.65rem;">Present</span>
            <span class="fs-5 fw-bold" id="mobPresent"><?php echo $stats['present'] ?? 0; ?></span>
        </div>
        <div class="d-flex flex-column align-items-center bg-danger-subtle text-danger px-3 py-1 rounded-3">
            <span class="small fw-bold text-uppercase" style="font-size: 0.65rem;">Absent</span>
            <span class="fs-5 fw-bold" id="mobAbsent"><?php echo $stats['absent'] ?? 0; ?></span>
        </div>
    </div>
    <button id="mobileSaveBtn" class="btn btn-primary rounded-pill px-4 py-2 fw-bold shadow-lg flex-grow-1 <?php echo $active_tab !== 'manual-mode' ? 'd-none' : ''; ?>" data-attendance-action="save-manual">
        <i class="fas fa-save me-2"></i>Save
    </button>
</div>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-calendar-check text-primary page-title-icon"></i>
            Attendance
        </h2>
        <p class="text-secondary mb-0">Manage daily student attendance and physical scanner check-ins</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto"> 
        <!-- Sleek Unified Date Stepper Widget -->
        <div class="attendance-date-stepper">
            <button type="button" data-attendance-action="load-module" data-module="attendance.php?date=<?php echo htmlspecialchars(date('Y-m-d', strtotime($selected_date . ' -1 day')), ENT_QUOTES, 'UTF-8'); ?>&class=<?php echo htmlspecialchars(urlencode($class_filter), ENT_QUOTES, 'UTF-8'); ?>&section=<?php echo htmlspecialchars(urlencode($section_filter), ENT_QUOTES, 'UTF-8'); ?>&subject=<?php echo (int)$subject_filter; ?>" class="date-nav-btn" title="Previous Day">
                <i class="fas fa-chevron-left"></i>
            </button>
            <input type="date" id="attendanceDateInput" class="attendance-date-input" value="<?php echo htmlspecialchars($selected_date); ?>">
            <button type="button" data-attendance-action="load-module" data-module="attendance.php?date=<?php echo htmlspecialchars(date('Y-m-d', strtotime($selected_date . ' +1 day')), ENT_QUOTES, 'UTF-8'); ?>&class=<?php echo htmlspecialchars(urlencode($class_filter), ENT_QUOTES, 'UTF-8'); ?>&section=<?php echo htmlspecialchars(urlencode($section_filter), ENT_QUOTES, 'UTF-8'); ?>&subject=<?php echo (int)$subject_filter; ?>" class="date-nav-btn" title="Next Day">
                <i class="fas fa-chevron-right"></i>
            </button>
        </div>

        <button type="button" data-attendance-action="load-module" data-module="attendance_records.php" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" style="min-width: 120px;">
            <i class="fas fa-history me-2"></i>Records
        </button>
    </div>
</div>
