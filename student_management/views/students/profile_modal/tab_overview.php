<?php
/**
 * Student 360 Profile - Statistics KPI Cards Row Partial
 */
$avg = max(0, min(100, (float)($perf_stats['avg_percentage'] ?? 0)));
$avgColor = $avg >= 80 ? 'text-theme-primary' : ($avg >= 60 ? 'text-theme-warning' : 'text-theme-danger');
?>
<!-- Statistics Row -->
<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-calendar-check stat-icon text-theme-success"></i>
            <div class="stat-value text-theme-success"><?= number_format($attendance_percentage, 1); ?>%</div>
            <div class="stat-label">Attendance Rate</div>
            <div class="progress mt-3 bg-light border student-attendance-progress">
                <div class="progress-bar bg-success student-attendance-progress-bar" role="progressbar" aria-valuenow="<?= $attendance_percentage; ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-chart-line stat-icon <?= $avgColor; ?>"></i>
            <div class="stat-value <?= $avgColor; ?>"><?= number_format($avg, 1); ?>%</div>
            <div class="stat-label">Average Score</div>
            <div class="small fw-bold text-secondary mt-2">Across <?= $perf_stats['total_exams'] ?? 0; ?> exams</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-trophy stat-icon text-theme-warning"></i>
            <div class="stat-value text-theme-warning"><?= number_format($perf_stats['max_percentage'] ?? 0, 1); ?>%</div>
            <div class="stat-label">Highest Score</div>
            <div class="small fw-bold text-secondary mt-2">Best Performance</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-user-clock stat-icon text-theme-info"></i>
            <div class="stat-value text-theme-info"><?= $attendance_stats['present'] ?? 0; ?></div>
            <div class="stat-label">Days Present</div>
            <div class="small fw-bold text-secondary mt-2">Out of <?= $attendance_stats['total_days'] ?? 0; ?> days</div>
        </div>
    </div>
</div>
