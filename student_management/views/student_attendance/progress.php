<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fw-bold text-dark fs-6"><?php echo $attData['is_daily'] ? 'Daily Attendance Overview' : 'Overall Subject Attendance'; ?></span>
                <span class="fw-bold text-primary fs-5"><?php echo $attData['percentage']; ?>%</span>
            </div>
            <div class="progress rounded-pill progress-container">
                <div class="progress-bar bg-primary rounded-pill" role="progressbar" style="width: <?php echo $attData['percentage']; ?>%"></div>
            </div>
            <div class="text-muted small mt-2 d-flex justify-content-between">
                <span>Total Tracked Records: <?php echo $attData['stats']['total_days'] ?? 0; ?></span>
                <span>
                    <?php if ($attData['percentage'] >= 75): ?>
                        <span class="text-success"><i class="fas fa-check-circle me-1"></i>Good Standing</span>
                    <?php elseif ($attData['percentage'] >= 50): ?>
                        <span class="text-warning"><i class="fas fa-exclamation-circle me-1"></i>Average</span>
                    <?php else: ?>
                        <span class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>Low Attendance</span>
                    <?php endif; ?>
                </span>
            </div>
        </div>
    </div>
</div>
