<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="s-card js-btn-load-module" data-module="student_attendance.php">
            <div class="s-icon i-att"><i class="fas fa-fingerprint"></i></div>
            <div>
                <div class="s-label">Attendance</div>
                <div class="s-value"><?php echo $overview['attendance_percentage']; ?>%</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="s-card js-btn-load-module" data-module="student_fees_view.php">
            <div class="s-icon i-fee"><i class="fas fa-wallet"></i></div>
            <div>
                <div class="s-label">Outstanding Fee</div>
                <div class="s-value"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($overview['fee_pending']); ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="s-card js-btn-load-module" data-module="student_homework.php">
            <div class="s-icon i-quiz"><i class="fas fa-book-open"></i></div>
            <div>
                <div class="s-label">Pending Homework</div>
                <div class="s-value"><?php echo count($overview['pending_assignments']); ?> <?php echo count($overview['pending_assignments']) === 1 ? 'Task' : 'Tasks'; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="s-card js-btn-load-module" data-module="student_online_classes.php">
            <div class="s-icon i-video"><i class="fas fa-video"></i></div>
            <div>
                <div class="s-label">Today's Classes</div>
                <div class="s-value"><?php echo count($overview['online_classes']); ?> Live</div>
            </div>
        </div>
    </div>
</div>
