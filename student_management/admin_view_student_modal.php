<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// Prevent Caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// REQUIRE LOGIN & ADMIN ROLE
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die('<div class="alert alert-danger">Access Denied: Please log in.</div>');
}

// Role Check - Use dynamic permission system
if (!checkPermission('students')) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied. Authorized personnel only.</div>');
}

// REQUIRE INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// Get student ID from query parameter
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;

if ($student_id <= 0) {
    die('<div class="alert alert-warning">Invalid Student ID.</div>');
}

// Enable exception mode for proper try-catch handling
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Get student details (verify it belongs to this institution)
$stmt = $conn->prepare("SELECT * FROM students WHERE id = ? AND institution_id = ?");
$stmt->bind_param("ii", $student_id, $institution_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();
$stmt->close();

if (!$student) {
    die('<div class="alert alert-danger">Student not found.</div>');
}

// Get attendance statistics
$attendance_query = "SELECT 
    COUNT(*) as total_days,
    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
    SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
    SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
    SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused
    FROM attendance 
    WHERE student_id = ?";
$stmt = $conn->prepare($attendance_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$attendance_stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

$attendance_percentage = $attendance_stats['total_days'] > 0 
    ? round(($attendance_stats['present'] / $attendance_stats['total_days']) * 100, 2) 
    : 0;

// Get recent attendance
$recent_attendance = [];
$recent_query = "SELECT * FROM attendance WHERE student_id = ? ORDER BY date DESC LIMIT 30";
$stmt = $conn->prepare($recent_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_attendance[] = $row;
}
$stmt->close();

// Get performance statistics
$perf_query = "SELECT 
    COUNT(*) as total_exams,
    AVG(percentage) as avg_percentage,
    MAX(percentage) as max_percentage,
    MIN(percentage) as min_percentage
    FROM performance 
    WHERE student_id = ?";
$stmt = $conn->prepare($perf_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$perf_stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get subject-wise performance
$subject_perf = [];
$subj_query = "SELECT 
    s.subject_name,
    AVG(p.percentage) as avg_percentage,
    COUNT(*) as exam_count,
    MAX(p.percentage) as max_percentage,
    MIN(p.percentage) as min_percentage
    FROM performance p
    JOIN subjects s ON p.subject_id = s.id
    WHERE p.student_id = ?
    GROUP BY s.id, s.subject_name
    ORDER BY avg_percentage DESC";
$stmt = $conn->prepare($subj_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $subject_perf[] = $row;
}
$stmt->close();

// Get recent performance
$recent_performance = [];
$recent_perf_query = "SELECT p.*, s.subject_name 
                      FROM performance p
                      JOIN subjects s ON p.subject_id = s.id
                      WHERE p.student_id = ?
                      ORDER BY p.exam_date DESC, p.created_at DESC
                      LIMIT 10";
$stmt = $conn->prepare($recent_perf_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_performance[] = $row;
}
$stmt->close();


// Get Recent Homework
$homework_list = [];
$cls = $student['class_name'] ?? '';
if ($cls) {
    $hw_q = "SELECT h.*, s.subject_name FROM homework h 
                LEFT JOIN subjects s ON h.subject_id = s.id
                WHERE h.institution_id = ? AND h.class_name = ? 
                ORDER BY h.due_date DESC LIMIT 5";
    $stmt = $conn->prepare($hw_q);
    $stmt->bind_param("is", $institution_id, $cls);
    $stmt->execute();
    $h_res = $stmt->get_result();
    while ($row = $h_res->fetch_assoc()) $homework_list[] = $row;
    $stmt->close();
}

// Get Announcements
$announcements = []; // Audience: all, or students
$ann_q = "SELECT * FROM announcements 
            WHERE institution_id = ? AND (audience = 'all' OR audience = 'students') 
            ORDER BY created_at DESC LIMIT 3";
$stmt = $conn->prepare($ann_q);
$stmt->bind_param("i", $institution_id);
$stmt->execute();
$a_res = $stmt->get_result();
while ($row = $a_res->fetch_assoc()) $announcements[] = $row;
    $stmt->close();

} catch (Exception $e) {
    // Handle all database errors centrally
    error_log("View Student Modal Error: " . $e->getMessage());
    die('<div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle me-2"></i>
        Unable to load student data. Details: ' . htmlspecialchars($e->getMessage()) . '
    </div>');
}
?>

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

<!-- Individual Student Dashboard Content (Modal Ready) -->
<div class="row align-items-center mb-4">
    <div class="col-md-8">
        <h2 class="glass-header mb-0">
            <?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?>
        </h2>
        <div class="d-flex align-items-center gap-3 mt-2">
            <span class="badge bg-primary text-white rounded-pill px-3 shadow-sm">
                Roll #<?php echo htmlspecialchars($student['roll_no'], ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span class="small fw-bold text-dark"><i class="fas fa-layer-group me-1 text-secondary"></i> Class <?php echo htmlspecialchars($student['class_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="small fw-bold text-dark"><i class="fas fa-users-rectangle me-1 text-secondary"></i> Section <?php echo htmlspecialchars($student['section'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>
    <div class="col-md-4 text-md-end mt-3 mt-md-0">
        <button data-student-modal-action="print" class="btn print-btn rounded-pill px-4 me-2">
            <i class="fas fa-print me-2"></i>Print Report
        </button>
    </div>
</div>

<!-- Statistics Row -->
<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-calendar-check stat-icon text-theme-success"></i>
            <div class="stat-value text-theme-success"><?php echo number_format($attendance_percentage, 1); ?>%</div>
            <div class="stat-label">Attendance Rate</div>
            <div class="progress mt-3 bg-light border student-attendance-progress">
                <div class="progress-bar bg-success student-attendance-progress-bar" role="progressbar" aria-valuenow="<?php echo $attendance_percentage; ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
        </div>
    </div>
    <!-- Calculate Grade Average Color -->
    <?php 
        $avg = max(0, min(100, (float)($perf_stats['avg_percentage'] ?? 0)));
        $avgColor = $avg >= 80 ? 'text-theme-primary' : ($avg >= 60 ? 'text-theme-warning' : 'text-theme-danger');
    ?>
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-chart-line stat-icon <?php echo $avgColor; ?>"></i>
            <div class="stat-value <?php echo $avgColor; ?>"><?php echo number_format($avg, 1); ?>%</div>
            <div class="stat-label">Average Score</div>
            <div class="small fw-bold text-secondary mt-2">Across <?php echo $perf_stats['total_exams'] ?? 0; ?> exams</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-trophy stat-icon text-theme-warning"></i>
            <div class="stat-value text-theme-warning"><?php echo number_format($perf_stats['max_percentage'] ?? 0, 1); ?>%</div>
            <div class="stat-label">Highest Score</div>
            <div class="small fw-bold text-secondary mt-2">Best Performance</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <i class="fas fa-user-clock stat-icon text-theme-info"></i>
            <div class="stat-value text-theme-info"><?php echo $attendance_stats['present'] ?? 0; ?></div>
            <div class="stat-label">Days Present</div>
            <div class="small fw-bold text-secondary mt-2">Out of <?php echo $attendance_stats['total_days'] ?? 0; ?> days</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Data Visualizations -->
        <div class="col-md-8">
        <div class="glass-panel h-100">
            <h5 class="mb-4 text-dark fw-bold"><i class="fas fa-chart-bar me-2 text-primary"></i>Subject Performance</h5>
            <div class="chart-container">
                <?php if (empty($subject_perf)): ?>
                    <div class="d-flex align-items-center justify-content-center h-100 flex-column text-muted">
                        <i class="fas fa-chart-bar fa-3x mb-3 opacity-25"></i>
                        <p class="fw-bold">No exam data available yet.</p>
                    </div>
                <?php else: ?>
                    <canvas id="performanceChart_v2"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="glass-panel h-100">
            <h5 class="mb-4 text-dark fw-bold"><i class="fas fa-chart-pie me-2 text-primary"></i>Attendance Overview</h5>
            <div class="chart-container student-chart-sm">
                    <?php if (($attendance_stats['total_days'] ?? 0) == 0): ?>
                    <div class="d-flex align-items-center justify-content-center h-100 flex-column text-muted">
                        <i class="fas fa-chart-pie fa-3x mb-3 opacity-25"></i>
                        <p class="fw-bold">No attendance data yet.</p>
                    </div>
                <?php else: ?>
                    <canvas id="attendanceChart_v2"></canvas>
                <?php endif; ?>
            </div>
            <div class="mt-4 text-center">
                <div class="row text-center g-2">
                    <div class="col-6">
                        <div class="p-2 border rounded bg-white shadow-sm">
                            <div class="fw-bold text-theme-success fs-5"><?php echo $attendance_stats['present'] ?? 0; ?></div>
                            <div class="small text-secondary fw-bold">Present</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 border rounded bg-white shadow-sm">
                            <div class="fw-bold text-theme-danger fs-5"><?php echo $attendance_stats['absent'] ?? 0; ?></div>
                            <div class="small text-secondary fw-bold">Absent</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activity & Details -->
    <div class="col-md-6">
        <div class="glass-panel h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0 text-dark fw-bold"><i class="fas fa-history me-2 text-primary"></i>Recent Attendance</h5>
                <span class="badge bg-white text-dark border shadow-sm">Last 30 Days</span>
            </div>
            <?php if (empty($recent_attendance)): ?>
                <p class="text-muted text-center py-4">No attendance records found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-borderless align-middle mb-0">
                        <thead class="text-secondary small border-bottom fw-bold">
                            <tr>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="text-end">Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($recent_attendance, 0, 8) as $att): ?>
                                <?php
                                    $attStatus = strtolower((string)($att['status'] ?? ''));
                                    $allowedStatuses = ['present', 'absent', 'late', 'excused'];
                                    $attStatusClass = in_array($attStatus, $allowedStatuses, true) ? $attStatus : 'unknown';
                                ?>
                                <tr class="student-table-row">
                                    <td class="py-3 fw-bold text-dark"><?php echo date('M d, Y', strtotime($att['date'])); ?></td>
                                    <td class="py-3">
                                        <span class="attendance-badge badge-<?php echo htmlspecialchars($attStatusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if($attStatus === 'present') echo '<i class="fas fa-check-circle"></i>'; ?>
                                            <?php if($attStatus === 'absent') echo '<i class="fas fa-times-circle"></i>'; ?>
                                            <?php if($attStatus === 'late') echo '<i class="fas fa-clock"></i>'; ?>
                                            <?php if($attStatus === 'excused') echo '<i class="fas fa-file-medical"></i>'; ?>
                                            <?php echo htmlspecialchars(ucfirst($attStatusClass), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="text-end text-muted small py-3 fw-bold">
                                        <?php echo $att['check_in_time'] ? date('h:i A', strtotime($att['check_in_time'])) : '-'; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-6">
        <div class="glass-panel h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0 text-dark fw-bold"><i class="fas fa-graduation-cap me-2 text-primary"></i>Academic Performance</h5>
            </div>
            <?php if (empty($subject_perf)): ?>
                <p class="text-muted text-center py-4">No performance records found.</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-3 mb-4">
                    <?php foreach (array_slice($subject_perf, 0, 3) as $idx => $subj): ?>
                        <div class="p-3 bg-white rounded-3 border">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($subj['subject_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="fw-bold text-theme-primary"><?php echo number_format($subj['avg_percentage'], 1); ?>%</span>
                            </div>
                            <div class="custom-progress">
                                <?php $subjectAvg = max(0, min(100, (float)$subj['avg_percentage'])); ?>
                                <div class="custom-progress-bar student-subject-progress-<?= (int)$idx ?>"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-3 pt-3 border-top">
                <h5 class="mb-0 text-dark fw-bold"><i class="fas fa-file-signature me-2 text-primary"></i>Recent Exam Results</h5>
            </div>
            <?php if (empty($recent_performance)): ?>
                <p class="text-muted text-center">No recent exams found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-borderless align-middle mb-0">
                        <thead class="text-secondary small border-bottom fw-bold">
                            <tr>
                                <th>Exam</th>
                                <th>Subject</th>
                                <th class="text-end">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($recent_performance, 0, 5) as $res): ?>
                                <tr class="student-table-row">
                                    <td class="py-2 text-dark small fw-bold"><?php echo date('M d', strtotime($res['exam_date'])); ?></td>
                                    <td class="py-2 text-muted small"><?php echo htmlspecialchars($res['subject_name']); ?></td>
                                    <td class="py-2 text-end">
                                        <span class="badge <?php echo $res['percentage'] >= 50 ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 text-<?php echo $res['percentage'] >= 50 ? 'success' : 'danger'; ?> border-<?php echo $res['percentage'] >= 50 ? 'success' : 'danger'; ?> border">
                                            <?php echo number_format($res['percentage'], 0); ?>%
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<!-- Fees, Homework & Announcements -->
<div class="row g-4 mt-2">

    <!-- Homework -->
    <div class="col-md-4">
        <div class="glass-panel h-100">
            <h5 class="mb-3 text-dark fw-bold"><i class="fas fa-book-open me-2 text-primary"></i>Due Homework</h5>
            <?php if (empty($homework_list)): ?>
                <p class="text-muted small">No homework due soon.</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($homework_list as $hw): ?>
                        <div class="p-2 bg-white border rounded hover-bg-light">
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold text-dark small text-truncate"><?php echo htmlspecialchars($hw['title']); ?></span>
                                <span class="badge bg-light text-dark border"><?php echo date('M d', strtotime($hw['due_date'])); ?></span>
                            </div>
                            <small class="text-secondary d-block text-truncate student-homework-subject"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Announcements -->
    <div class="col-md-4">
        <div class="glass-panel h-100">
            <h5 class="mb-3 text-dark fw-bold"><i class="fas fa-bullhorn me-2 text-primary"></i>Announcements</h5>
            <?php if (empty($announcements)): ?>
                <p class="text-muted small">No recent announcements.</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($announcements as $ann): ?>
                        <div class="border-start border-4 border-info ps-3">
                            <h6 class="fw-bold text-dark mb-0 small"><?php echo htmlspecialchars($ann['title']); ?></h6>
                            <p class="text-muted small mb-0 text-truncate"><?php echo htmlspecialchars($ann['message']); ?></p>
                            <small class="text-secondary student-ann-date"><?php echo date('M d', strtotime($ann['created_at'])); ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
    document.addEventListener('click', function(event) {
        const button = event.target.closest('[data-student-modal-action="print"]');
        if (!button) return;
        event.preventDefault();
        window.print();
    });

    // Use bolder fonts for charts
    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.font.weight = '600';
    Chart.defaults.color = '#475569'; /* Slate 600 */

    // Helper to store chart instance on the DOM element to avoid global namespace pollution
    function mountChart(canvasId, config) {
        var canvas = document.getElementById(canvasId);
        if (!canvas) return;

        // Destroy existing chart if present on this element
        if (canvas.chartInstance) {
            canvas.chartInstance.destroy();
        }

        var ctx = canvas.getContext('2d');
        canvas.chartInstance = new Chart(ctx, config);
    }

    <?php if (($attendance_stats['total_days'] ?? 0) > 0): ?>
    // Attendance Chart
    try {
        mountChart('attendanceChart_v2', {
            type: 'doughnut',
            data: {
                labels: ['Present', 'Absent', 'Late', 'Excused'],
                datasets: [{
                    data: [
                        <?php echo $attendance_stats['present'] ?? 0; ?>, 
                        <?php echo $attendance_stats['absent'] ?? 0; ?>,
                        <?php echo $attendance_stats['late'] ?? 0; ?>,
                        <?php echo $attendance_stats['excused'] ?? 0; ?>
                    ],
                    backgroundColor: [
                        '#10B981', // Emerald 500
                        '#EF4444', // Red 500
                        '#F59E0B', // Amber 500
                        '#3B82F6'  // Blue 500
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
    // Performance Chart
    try {
        mountChart('performanceChart_v2', {
            type: 'bar',
            data: {
                labels: <?php 
                    $labels = array_map(function($s) { return $s['subject_name']; }, array_slice($subject_perf, 0, 8));
                    echo json_encode($labels); 
                ?>,
                datasets: [{
                    label: 'Average Score (%)',
                    data: <?php 
                        $data = array_map(function($s) { return $s['avg_percentage']; }, array_slice($subject_perf, 0, 8));
                        echo json_encode($data); 
                    ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.8)', // Primary Blue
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
