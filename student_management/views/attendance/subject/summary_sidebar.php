<?php
/**
 * View Partial: Attendance Summary & Live KPI Sidebar
 * Namespace: views/attendance/subject/summary_sidebar.php
 */
?>
<div class="summary-sidebar">
    <div class="glass-panel">
        <h5 class="mb-4 fw-bold"><i class="fas fa-chart-pie me-2 text-primary"></i>Live Summary</h5>

        <!-- Auto-Subject Suggestion Toggle -->
        <div id="autoSuggestToggleWrap" class="suggest-toggle-wrap mb-4" data-attendance-action="toggle-auto-suggest" title="When ON, auto-selects the subject currently scheduled in your timetable">
            <i class="fas fa-bolt text-warning" style="font-size:1.1rem;"></i>
            <div class="flex-grow-1">
                <div class="fw-bold text-dark" style="font-size: 0.85rem; line-height: 1.2;">Smart Subject Suggest</div>
                <div class="text-muted" style="font-size: 0.72rem;">Auto-select from timetable</div>
            </div>
            <label class="suggest-toggle-switch" data-attendance-action="stop-propagation">
                <input type="checkbox" id="autoSuggestToggle" checked data-attendance-change="suggest-toggle">
                <span class="suggest-toggle-slider"></span>
            </label>
        </div>
        
        <div class="stat-ring-container d-flex align-items-center justify-content-center bg-light rounded-circle border mb-4">
            <div class="text-center">
                <h2 class="mb-0 fw-bold text-dark" id="totalCount"><?php echo $stats['total'] ?? 0; ?></h2>
                <small class="text-muted fw-bold text-uppercase">Total</small>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6">
                <div class="stat-box">
                    <div class="stat-number text-success" id="presentCount"><?php echo $stats['present'] ?? 0; ?></div>
                    <div class="stat-label">Present</div>
                </div>
            </div>
            <div class="col-6">
                <div class="stat-box">
                    <div class="stat-number text-danger" id="absentCount"><?php echo $stats['absent'] ?? 0; ?></div>
                    <div class="stat-label">Absent</div>
                </div>
            </div>
            <div class="col-6">
                <div class="stat-box">
                    <div class="stat-number text-warning" id="lateCount"><?php echo $stats['late'] ?? 0; ?></div>
                    <div class="stat-label">Late</div>
                </div>
            </div>
            <div class="col-6">
                <div class="stat-box">
                    <div class="stat-number text-info" id="excusedCount"><?php echo $stats['excused'] ?? 0; ?></div>
                    <div class="stat-label">Excused</div>
                </div>
            </div>
            <div class="col-12">
                <div class="stat-box bg-light border-primary-subtle">
                    <div class="stat-number text-primary" id="remainingCount"><?php echo $stats['remaining'] ?? 0; ?></div>
                    <div class="stat-label fw-bold">Remaining Students</div>
                </div>
            </div>
        </div>
        
        <div class="alert alert-light border small text-muted d-flex align-items-start rounded-3 mb-0">
            <i class="fas fa-info-circle me-2 mt-1 text-primary"></i> 
            <div>Stats calculate in real-time as you mark attendance. Don't forget to save changes!</div>
        </div>
    </div>
</div>
