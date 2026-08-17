<div class="row mb-3 align-items-center">
    <div class="col-md-6 mb-2 mb-md-0">
        <div class="d-flex align-items-center text-muted small">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 text-muted attendance-breadcrumb-icon"></i> <?php echo htmlspecialchars($className ?? 'Class'); ?>
            <i class="fas fa-chevron-right mx-2 text-muted attendance-breadcrumb-icon"></i> Attendance
        </div>
    </div>
    <div class="col-md-6 text-md-end">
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
