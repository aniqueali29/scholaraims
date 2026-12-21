<?php
$portalTitle = 'Attendance';
$portalDescription = 'Check daily scans or review attendance by subject.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
<div class="sp-controls">
    <div>
<!-- Attendance Switcher -->
        <div class="btn-group p-1 bg-white rounded-pill shadow-sm border border-light attendance-switcher-group" role="group">
            <button type="button" 
                    class="btn rounded-pill px-4 btn-sm fw-bold js-btn-load-module <?php echo $attData['is_daily'] ? 'btn-primary text-white shadow-sm' : 'btn-light text-muted border-0'; ?>"
                    data-module="student_attendance.php?type=daily">
                <i class="fas fa-fingerprint me-2"></i>Daily Scan
            </button>
            <button type="button" 
                    class="btn rounded-pill px-4 btn-sm fw-bold js-btn-load-module <?php echo !$attData['is_daily'] ? 'btn-primary text-white shadow-sm' : 'btn-light text-muted border-0'; ?>"
                    data-module="student_attendance.php?type=subject">
                <i class="fas fa-book-reader me-2"></i>Subject Wise
            </button>
        </div>
    </div>
</div>
