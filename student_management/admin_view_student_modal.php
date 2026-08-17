<?php
/**
 * ScholarAIMS - Student 360° Profile Modal Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from monolithic endpoint into Service-Layer Architecture.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/StudentService.php');

// Prevent Caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Require Login
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die('<div class="alert alert-danger">Access Denied: Please log in.</div>');
}

// Role Check - Dynamic permission system
if (!checkPermission('students')) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied. Authorized personnel only.</div>');
}

// Require Institution Approval
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Validate Student ID
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
if ($student_id <= 0) {
    http_response_code(400);
    die('<div class="alert alert-warning">Invalid Student ID.</div>');
}

// Delegate Data Aggregation to StudentService
try {
    $studentService = new StudentService($conn, $institution_id, $active_session_id);
    $profileData = $studentService->getStudent360Profile($student_id);

    if (!$profileData['found']) {
        http_response_code(404);
        die('<div class="alert alert-danger">' . htmlspecialchars($profileData['error'] ?? 'Student not found.', ENT_QUOTES, 'UTF-8') . '</div>');
    }

    $student               = $profileData['student'];
    $attendance_stats      = $profileData['attendance_stats'];
    $attendance_percentage = $profileData['attendance_percentage'];
    $recent_attendance     = $profileData['recent_attendance'];
    $perf_stats            = $profileData['perf_stats'];
    $subject_perf          = $profileData['subject_perf'];
    $recent_performance    = $profileData['recent_performance'];
    $homework_list         = $profileData['homework_list'];
    $announcements         = $profileData['announcements'];

} catch (Throwable $e) {
    error_log("View Student Modal Error: " . $e->getMessage());
    http_response_code(500);
    die('<div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle me-2"></i>
        Unable to load student data. Details: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '
    </div>');
}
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
<?php require __DIR__ . '/views/students/profile_modal/header_summary.php'; ?>

<!-- 2. Statistics KPI Cards Row Partial -->
<?php require __DIR__ . '/views/students/profile_modal/tab_overview.php'; ?>

<!-- 3. Attendance Chart & Logs Partial -->
<?php require __DIR__ . '/views/students/profile_modal/tab_attendance.php'; ?>

<!-- 4. Performance Chart & Exam Results Partial -->
<?php require __DIR__ . '/views/students/profile_modal/tab_performance.php'; ?>

<!-- 5. Homework & Announcements Row Partials -->
<div class="row g-4 mt-2">
    <?php require __DIR__ . '/views/students/profile_modal/tab_homework.php'; ?>
    <?php require __DIR__ . '/views/students/profile_modal/tab_fees.php'; ?>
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
