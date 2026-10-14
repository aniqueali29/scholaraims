<?php
/**
 * Student 360° Profile Modal Layout
 * Rendered by student_management/admin_view_student_modal.php
 * Housing styles, tab partial inclusions, and Chart.js initialization logic.
 */
defined('SCHOLARAIMS_ROOT') || define('SCHOLARAIMS_ROOT', dirname(dirname(dirname(__DIR__))));
?>

<!-- Dynamic Styling for Visual KPIs & Progress Bars -->
<style nonce="<?= CSP_NONCE ?>">
    .student-attendance-progress { height: 8px; }
    .student-attendance-progress-bar {
        width: <?= max(0, min(100, (float)$attendance_percentage)); ?>%;
        background-color: var(--success-color) !important;
    }
    .student-chart-sm { height: 250px; }
    .student-table-row { border-bottom: 1px solid rgba(0,0,0,0.05); }
    .student-homework-subject { max-width: 200px; }
    .student-ann-date { font-size: 0.7rem; }
    <?php foreach (array_slice($subject_perf, 0, 3) as $idx => $subj): ?>
    .student-subject-progress-<?= (int)$idx ?> { width: <?= max(0, min(100, (float)$subj['avg_percentage'])); ?>%; }
    <?php endforeach; ?>
</style>

<!-- 1. Header Summary Partial -->
<?php require __DIR__ . '/header_summary.php'; ?>

<!-- 2. Statistics KPI Cards Row Partial -->
<?php require __DIR__ . '/tab_overview.php'; ?>

<!-- 2.1 Admissions History & Academic Lifecycle Partial -->
<?php require __DIR__ . '/tab_admissions.php'; ?>

<!-- 3. Attendance Chart & Logs Partial -->
<?php require __DIR__ . '/tab_attendance.php'; ?>

<!-- 4. Performance Chart & Exam Results Partial -->
<?php require __DIR__ . '/tab_performance.php'; ?>

<!-- 5. Homework & Announcements Row Partials -->
<div class="row g-4 mt-2">
    <?php require __DIR__ . '/tab_homework.php'; ?>
    <?php require __DIR__ . '/tab_fees.php'; ?>
</div>

<!-- Dynamic Charts & Print Interaction Script -->
<script nonce="<?= CSP_NONCE ?>">
    document.addEventListener('click', function(event) {
        const button = event.target.closest('[data-student-modal-action="print"]');
        if (!button) return;
        event.preventDefault();
        window.print();
    });

    if (typeof Chart !== 'undefined') {
        Chart.defaults.font.family = "'Inter', sans-serif";
        Chart.defaults.font.weight = '600';
        Chart.defaults.color = '#475569';
    }

    function mountChart(canvasId, config) {
        var canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') return;

        if (canvas.chartInstance) {
            canvas.chartInstance.destroy();
        }

        var ctx = canvas.getContext('2d');
        canvas.chartInstance = new Chart(ctx, config);
    }

    <?php if (($attendance_stats['total_days'] ?? 0) > 0): ?>
    try {
        mountChart('attendanceChart_v2', {
            type: 'doughnut',
            data: {
                labels: ['Present', 'Absent', 'Late', 'Excused'],
                datasets: [{
                    data: [
                        <?= (int)($attendance_stats['present'] ?? 0); ?>, 
                        <?= (int)($attendance_stats['absent'] ?? 0); ?>,
                        <?= (int)($attendance_stats['late'] ?? 0); ?>,
                        <?= (int)($attendance_stats['excused'] ?? 0); ?>
                    ],
                    backgroundColor: [
                        '#10B981',
                        '#EF4444',
                        '#F59E0B',
                        '#3B82F6'
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { padding: 20, usePointStyle: true, font: { weight: 'bold' } }
                    }
                }
            }
        });
    } catch(e) { console.error("Attendance Chart Error:", e); }
    <?php endif; ?>

    <?php if (!empty($subject_perf)): ?>
    try {
        mountChart('performanceChart_v2', {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_map(function($s) { return $s['subject_name']; }, array_slice($subject_perf, 0, 8))); ?>,
                datasets: [{
                    label: 'Average Score (%)',
                    data: <?= json_encode(array_map(function($s) { return $s['avg_percentage']; }, array_slice($subject_perf, 0, 8))); ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.8)',
                    borderRadius: 6,
                    barThickness: 25
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        grid: { borderDash: [2, 2], drawBorder: false }
                    },
                    x: {
                        grid: { display: false }
                    }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    } catch(e) { console.error("Performance Chart Error:", e); }
    <?php endif; ?>
</script>
