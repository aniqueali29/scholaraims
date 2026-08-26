<div class="row g-4 mb-4">
    <!-- Subject Performance Chart -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-dark mb-0">Subject-wise Mastery</h5>
                <span class="badge bg-light text-muted border">Exams & Tests</span>
            </div>
            <?php if (empty($dossier['subject_perf'])): ?>
                <div class="student-empty-state">
                    <div class="empty-icon-circle">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <div class="empty-title">No Exam Records Yet</div>
                    <p class="empty-desc">Subject performance metrics and test scores will populate here as assessments are graded.</p>
                </div>
            <?php else: ?>
                <div class="chart-container flex-grow-1 position-relative" style="min-height: 250px;">
                    <canvas id="subjectPerformanceChart" data-chart="<?php echo htmlspecialchars(json_encode($dossier['subject_perf']), ENT_QUOTES, 'UTF-8'); ?>"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Attendance Breakdown Doughnut -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-dark mb-0">Attendance Status</h5>
                <span class="badge bg-light text-muted border"><?php echo (int)$dossier['attendance_stats']['total_days']; ?> Total Days</span>
            </div>
            <?php if ((int)$dossier['attendance_stats']['total_days'] === 0): ?>
                <div class="student-empty-state empty-state-attendance">
                    <div class="empty-icon-circle">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="empty-title">No Attendance Recorded</div>
                    <p class="empty-desc">Daily roll calls and card scans will be tracked here once attendance is logged.</p>
                </div>
            <?php else: ?>
                <div class="chart-container position-relative d-flex align-items-center justify-content-center" style="min-height: 200px;">
                    <canvas id="attendanceDoughnutChart" data-chart="<?php echo htmlspecialchars(json_encode($dossier['attendance_stats']), ENT_QUOTES, 'UTF-8'); ?>"></canvas>
                </div>
                <div class="row g-2 text-center mt-3 pt-2 border-top">
                    <div class="col-3">
                        <small class="text-success d-block fw-bold">Present</small>
                        <span class="fw-semibold text-dark"><?php echo (int)$dossier['attendance_stats']['present']; ?></span>
                    </div>
                    <div class="col-3">
                        <small class="text-danger d-block fw-bold">Absent</small>
                        <span class="fw-semibold text-dark"><?php echo (int)$dossier['attendance_stats']['absent']; ?></span>
                    </div>
                    <div class="col-3">
                        <small class="text-warning d-block fw-bold">Late</small>
                        <span class="fw-semibold text-dark"><?php echo (int)$dossier['attendance_stats']['late']; ?></span>
                    </div>
                    <div class="col-3">
                        <small class="text-info d-block fw-bold">Excused</small>
                        <span class="fw-semibold text-dark"><?php echo (int)$dossier['attendance_stats']['excused']; ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
