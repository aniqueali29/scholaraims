<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/student_security_helpers.php');

// Identify Student robustly
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Get Student Class for Breadcrumb
$stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$class_name = $stmt->get_result()->fetch_assoc()['class_name'] ?? 'Class';
$stmt->close();

// Fetch exam records
$exams = [];
$exam_q = "SELECT p.*, s.subject_name 
           FROM performance p 
           JOIN subjects s ON p.subject_id = s.id 
           WHERE p.student_id = ? 
           ORDER BY p.exam_date DESC";
$stmt = $conn->prepare($exam_q);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();
while($row = $res->fetch_assoc()) $exams[] = $row;
$stmt->close();

// Prepare Chart Data (Average per Subject) & Averages for Engine
$chart_data = [];
$subj_q = "SELECT s.subject_name, AVG(p.percentage) as avg_score 
           FROM performance p 
           JOIN subjects s ON p.subject_id = s.id 
           WHERE p.student_id = ? 
           GROUP BY s.id";
$stmt = $conn->prepare($subj_q);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();
while($row = $res->fetch_assoc()) {
    $chart_data['labels'][] = $row['subject_name'];
    $chart_data['data'][] = round($row['avg_score'], 1);
}
$stmt->close();

// PERFORMANCE ENGINE CALCULATIONS
// 1. Exam Avg
$stmt = $conn->prepare("SELECT AVG(percentage) as avg FROM performance WHERE student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$exam_raw = $stmt->get_result()->fetch_assoc()['avg'];
$stmt->close();

// 2. Quiz Avg
$stmt = $conn->prepare("SELECT AVG((qa.score / NULLIF(qz.total_marks, 0)) * 100) as avg 
                        FROM quiz_attempts qa JOIN quizzes qz ON qa.quiz_id = qz.id 
                        WHERE qa.student_id = ? AND qa.status = 'completed'");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$quiz_raw = $stmt->get_result()->fetch_assoc()['avg'];
$stmt->close();

// 3. Homework Avg
$stmt = $conn->prepare("SELECT AVG(CAST(grade AS DECIMAL(10,2))) as avg 
                        FROM homework_submissions WHERE student_id = ? AND (status = 'approved' OR (grade IS NOT NULL AND grade != ''))");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$hw_raw = $stmt->get_result()->fetch_assoc()['avg'];
$stmt->close();

// Dynamically distribute weights based on available categories
$weights = [];
$scores = [];

if ($exam_raw !== null) {
    $weights[] = 0.60;
    $scores[] = floatval($exam_raw) * 0.60;
}
if ($quiz_raw !== null) {
    $weights[] = 0.25;
    $scores[] = floatval($quiz_raw) * 0.25;
}
if ($hw_raw !== null) {
    $weights[] = 0.15;
    $scores[] = floatval($hw_raw) * 0.15;
}

$sum_weights = array_sum($weights);
$weighted_index = $sum_weights > 0 ? array_sum($scores) / $sum_weights : 0;

$exam_avg = floatval($exam_raw ?? 0);
$quiz_avg = floatval($quiz_raw ?? 0);
$hw_avg = floatval($hw_raw ?? 0);

// Helper for Grade Color/Label
if (!function_exists('getGradeDetails')) {
function getGradeDetails($percentage) {
    if ($percentage === null) return ['grade' => '-', 'color' => '#6b7280', 'bg' => '#f3f4f6'];
    $pct = floatval($percentage);
    if($pct >= 90) return ['grade' => 'A+', 'color' => '#059669', 'bg' => '#d1fae5'];
    if($pct >= 80) return ['grade' => 'A', 'color' => '#059669', 'bg' => '#d1fae5'];
    if($pct >= 70) return ['grade' => 'B', 'color' => '#2563eb', 'bg' => '#dbeafe'];
    if($pct >= 60) return ['grade' => 'C', 'color' => '#d97706', 'bg' => '#fef3c7'];
    if($pct >= 50) return ['grade' => 'D', 'color' => '#4b5563', 'bg' => '#f3f4f6'];
    return ['grade' => 'F', 'color' => '#ef4444', 'bg' => '#fee2e2'];
}
}

?>

<!-- Import Inter Font for a cleaner look -->
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    body { font-family: 'Inter', sans-serif !important; background-color: #f8fafc; }
    
    /* Stats Cards - Clean and professional design matching Attendance page */
    .stat-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 20px 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        min-height: 100px;
    }
    .stat-number { 
        font-size: 1.75rem; 
        font-weight: 600; 
        color: #1f2937; 
        margin-bottom: 2px; 
        line-height: 1;
    }
    .stat-value { 
        color: #0f172a; 
        font-size: 1.75rem; 
        font-weight: 600; 
        line-height: 1;
    }
    
    @media (max-width: 768px) {
        .chart-container {
            height: 250px !important;
        }
        .stat-card {
            padding: 16px 14px;
        }
        .stat-number {
            font-size: 1.5rem;
        }
        .icon-circle {
            width: 36px;
            height: 36px;
        }
    }
    .stat-label { 
        color: #6b7280; 
        font-size: 0.813rem; 
        font-weight: 500; 
        line-height: 1.3;
    }
    .icon-circle { 
        width: 40px; 
        height: 40px; 
        border-radius: 50%; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        flex-shrink: 0;
    }
</style>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Performance
        </div>
    </div>
</div>

<!-- Performance Summary Engine Grid -->
<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($weighted_index, 1); ?>%</div>
                <div class="stat-label">Weighted Index</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-star"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($exam_avg, 1); ?>%</div>
                <div class="stat-label">Exam Average</div>
            </div>
            <div class="icon-circle bg-info bg-opacity-10 text-info">
                <i class="fas fa-graduation-cap"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($quiz_avg, 1); ?>%</div>
                <div class="stat-label">Quiz Average</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-bolt"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($hw_avg, 1); ?>%</div>
                <div class="stat-label">Homework Avg</div>
            </div>
            <div class="icon-circle bg-purple bg-opacity-10 text-purple" style="color: #6f42c1; background-color: rgba(111, 66, 193, 0.1) !important;">
                <i class="fas fa-list-ul"></i>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Chart Section -->
    <!-- Chart Section -->
    <div class="col-lg-12 grid-margin stretch-card">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <h4 class="card-title fw-bold mb-1" style="font-size: 1.1rem;">Performance Analysis</h4>
                <p class="card-description text-muted small mb-4">Average score per subject</p>
                <div class="chart-container" style="position: relative; height: 300px; width: 100%;">
                    <canvas id="studentPerfChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Exam History -->
    <div class="col-lg-12 grid-margin stretch-card">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <h4 class="card-title fw-bold mb-4" style="font-size: 1.1rem;">Exam History</h4>
                <div class="table-responsive" style="overflow-x: visible !important;">
                    <table class="table" style="table-layout: fixed; width: 100%;">
                        <thead>
                            <tr class="text-muted" style="border-bottom: 1px solid #f3f4f6;">
                                <th class="fw-normal border-0 ps-0" style="width: 25%; font-size: 0.813rem;">Date</th>
                                <th class="fw-normal border-0" style="width: 30%; font-size: 0.813rem;">Subject</th>
                                <th class="fw-normal border-0 text-center" style="width: 15%; font-size: 0.813rem;">Grade</th>
                                <th class="fw-normal border-0 text-end pe-0" style="width: 30%; font-size: 0.813rem;">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($exams)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">No exam records found.</td></tr>
                            <?php else: ?>
                                <?php foreach($exams as $ex): 
                                    $gd = getGradeDetails($ex['percentage']);
                                    $grade = $gd['grade'];
                                    $color = $gd['color'];
                                    $bg_color = $gd['bg'];
                                ?>
                                <tr style="border-bottom: 1px solid #f3f4f6;">
                                    <td class="ps-0 py-3">
                                        <div class="fw-bold text-dark" style="font-size: 0.85rem;"><?php echo date('M d', strtotime($ex['exam_date'])); ?></div>
                                        <div class="text-muted small" style="font-size: 0.75rem;"><?php echo date('Y', strtotime($ex['exam_date'])); ?></div>
                                    </td>
                                    <td class="py-3">
                                        <div class="fw-bold text-dark" style="font-size: 0.85rem;"><?php echo htmlspecialchars($ex['subject_name']); ?></div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem; max-width: 100px;"><?php echo htmlspecialchars($ex['exam_type']); ?></div>
                                    </td>
                                    <td class="text-center py-3">
                                        <span class="badge rounded-pill" style="background-color: <?php echo $bg_color; ?>; color: <?php echo $color; ?>; font-weight: 700; width: 35px; height: 35px; display: inline-flex; align-items: center; justify-content: center;">
                                            <?php echo $grade; ?>
                                        </span>
                                    </td>
                                    <td class="text-end pe-0 py-3">
                                        <div class="fw-bold text-dark" style="font-size: 0.85rem;"><?php echo $ex['marks']; ?>/<?php echo $ex['max_marks']; ?></div>
                                        <div class="text-muted small" style="font-size: 0.75rem;"><?php echo round($ex['percentage'], 0); ?>%</div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize Chart
(function() {
    const ctx = document.getElementById('studentPerfChart');
    if(ctx) {
        // Explicitly check global window property
        if(typeof window.studentPerfChartInstance !== 'undefined' && window.studentPerfChartInstance) {
            window.studentPerfChartInstance.destroy();
        }

        window.studentPerfChartInstance = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($chart_data['labels'] ?? []); ?>,
                datasets: [{
                    label: 'Average Score (%)',
                    data: <?php echo json_encode($chart_data['data'] ?? []); ?>,
                    backgroundColor: 'rgba(75, 73, 172, 0.7)', // Skydash Purple
                    borderColor: 'rgba(75, 73, 172, 1)',
                    borderWidth: 1,
                    borderRadius: 5,
                    barPercentage: 0.5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { 
                        beginAtZero: true, 
                        max: 100,
                        grid: {
                            color: "rgba(200, 200, 200, 0.1)"
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    }
})();
</script>
