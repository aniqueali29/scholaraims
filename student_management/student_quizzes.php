<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');

$institution = requireInstitutionApproval($conn, '../auth/login.php');
$institution_id = $institution['id'];

// Identify Student robustly
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Get Student Class
$stmt = $conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student_data = $stmt->get_result()->fetch_assoc();
$class_name = $student_data['class_name'] ?? '';
$section = $student_data['section'] ?? '';
$session_id = $student_data['session_id'] ?? 0;
$student_dept_id = $student_data['department_id'] ?? 0;
$student_tech_id = $student_data['technology_id'] ?? 0;
$stmt->close();

// Fetch Quizzes for this class
$quizzes = [];
$now = date('Y-m-d H:i:s');
$sql = "SELECT q.*, q.token,
        NOW() as current_db_time,
        s.subject_name,
        qa.id as attempt_id, 
        qa.status as attempt_status, 
        qa.score,
        (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as question_count,
        (SELECT COUNT(*) FROM quiz_answers WHERE attempt_id = qa.id AND is_correct = 1) as correct_questions_count
        FROM quizzes q
        LEFT JOIN subjects s ON q.subject_id = s.id
        LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id AND qa.student_id = ?
        WHERE q.institution_id = ? AND q.class_name = ? AND q.session_id = ?
        AND (q.section = ? OR q.section = '0' OR q.section = '' OR q.section IS NULL)
        AND (q.department_id = ? OR q.department_id IS NULL OR q.department_id = 0)
        AND (q.technology_id = ? OR q.technology_id IS NULL OR q.technology_id = 0)
        ORDER BY q.start_time DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iisisii", $student_id, $institution_id, $class_name, $session_id, $section, $student_dept_id, $student_tech_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $start = $row['start_time'];
    $end = $row['end_time'];
    $db_now = $row['current_db_time'];
    
    if ($row['attempt_status'] === 'completed') {
        if ($row['score'] !== null && $row['total_marks'] > 0) {
            $percentage = ($row['score'] / $row['total_marks']) * 100;
            $passing = $row['passing_percentage'] ?? 50; 
            
            if ($percentage >= $passing) {
                $row['display_status'] = 'Passed';
                $row['display_class'] = 'success';
            } else {
                $row['display_status'] = 'Failed';
                $row['display_class'] = 'danger';
            }
        } else {
            $row['display_status'] = 'Completed';
            $row['display_class'] = 'success';
        }
    } elseif ($row['attempt_status'] === 'ongoing') {
        if ($db_now > $end) {
             $row['display_status'] = 'Expired';
             $row['display_class'] = 'danger';
        } else {
             $row['display_status'] = 'Resume';
             $row['display_class'] = 'warning';
        }
    } elseif ($db_now < $start) {
        $row['display_status'] = 'Upcoming';
        $row['display_class'] = 'info';
    } elseif ($db_now > $end) {
        $row['display_status'] = 'Missed';
        $row['display_class'] = 'secondary';
    } else {
        $row['display_status'] = 'Available';
        $row['display_class'] = 'primary';
    }
    
    $quizzes[] = $row;
}
$stmt->close();
$stats = [
    'total' => count($quizzes),
    'submitted' => 0,
    'passed' => 0,
    'failed' => 0
];

foreach ($quizzes as $q) {
    if ($q['attempt_status'] === 'completed') {
        $stats['submitted']++;
        if ($q['display_status'] === 'Passed') {
             $stats['passed']++; 
        } elseif ($q['display_status'] === 'Failed') {
             $stats['failed']++;
        }
    }
}
?>
<?php if (!isset($_GET['ajax'])) {
    // Redirect to portal if accessed directly
    header("Location: student_portal.php#student_quizzes.php");
    exit;
}
?>
<!-- AJAX CONTENT WRAPPER -->
<!-- Manually include styles for Ajax Load -->
<!-- Note: Common fonts/icons are inherited from parent portal -->
<style>
    /* Shared Styles duplicated for AJAX context */
    .glass-panel {
        background: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }
    .info-box {
        background-color: #f8f9fa;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .table-custom th {
        font-weight: 600;
        color: #6b7280;
        /* Using box-shadow to force a visible 1px line without browser rounding issues */
        box-shadow: inset 0 -1px 0 0 #e2d9d9;
        border-bottom: none !important;
        padding: 15px;
        text-transform: capitalize;
        font-size: 0.9rem;
    }
    .table-custom td {
        vertical-align: middle;
        padding: 15px;
        color: #333;
        font-size: 0.95rem;
    }
    .stat-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        height: 100%;
        transition: box-shadow 0.2s;
    }
    .stat-card:hover { box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
    .stat-number { font-size: 1.75rem; font-weight: 400; color: #1f2937; margin-bottom: 4px; }
    .stat-label { color: #6b7280; font-size: 0.9rem; font-weight: 500; }
    .icon-circle { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
</style>

<div class="row">
    <div class="col-12">

    <!-- Breadcrumb -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center text-muted small mb-2">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
                <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Quizzes
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs border-0 mb-4" id="quizTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-bold border-0 rounded-pill px-4 me-2 bg-light text-dark" id="available-tab" data-bs-toggle="tab" data-bs-target="#available" type="button" role="tab">Available Quizzes</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold border-0 rounded-pill px-4 bg-light text-dark" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button" role="tab">My History</button>
        </li>
    </ul>

    <div class="tab-content" id="quizTabContent">
        <!-- Available Quizzes Tab -->
        <div class="tab-pane fade show active" id="available" role="tabpanel">


        <!-- Info Box -->
    <div class="info-box">
         <h6 class="fw-bold mb-3"><i class="fas fa-exclamation-triangle me-2 text-secondary"></i>Important Information</h6>
         <ul class="text-muted small mb-0 ps-3">
             <li class="mb-1">Once started, quizzes must be completed in one session</li>
             <li class="mb-1">Switching tabs or leaving the window will be recorded</li>
             <li class="mb-1">Ensure you have a stable internet connection</li>
             <li>The quiz will open in fullscreen mode</li>
         </ul>
    </div>


    <!-- Quizzes Table -->
    <div class="glass-panel p-0">
        <div class="table-responsive">
            <table class="table table-custom mb-0">
                <thead>
                    <tr>
                        <th>Module</th>
                        <th>Title</th>
                        <th class="text-center">Questions</th>
                        <th class="text-center">Attempts</th>
                        <th class="text-center">Score</th>
                        <th class="text-center">Percentage</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Info</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $available_quizzes = array_filter($quizzes, function($q) {
                        return $q['attempt_status'] !== 'completed';
                    });
                    
                    if (empty($available_quizzes)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-5">
                                <h5 class="text-muted mb-2">No active quizzes available</h5>
                                <p class="text-muted small">Check back later for upcoming assessments</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($available_quizzes as $quiz): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-light text-dark border rounded-pill">
                                        <?php echo htmlspecialchars((!empty($quiz['subject_name'])) ? $quiz['subject_name'] : 'General'); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="fw-bold text-dark"><?php echo htmlspecialchars($quiz['title'] ?? ''); ?></span>
                                </td>
                                <td class="text-center"><?php echo $quiz['question_count']; ?></td>
                                <td class="text-center">
                                    <?php echo $quiz['attempt_status'] ? '1/1' : '0/1'; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($quiz['score'] !== null): ?>
                                        <div class="fw-bold"><?php echo intval($quiz['score']); ?> / <?php echo $quiz['total_marks']; ?> <span class="text-muted small fw-normal">Marks</span></div>
                                        <small class="text-muted"><?php echo $quiz['correct_questions_count'] ?? 0; ?> / <?php echo $quiz['question_count']; ?> Qs</small>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php 
                                    if ($quiz['score'] !== null && $quiz['total_marks'] > 0) {
                                        echo round(($quiz['score'] / $quiz['total_marks']) * 100, 1) . '%';
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-<?php echo $quiz['display_class']; ?> bg-opacity-10 text-<?php echo $quiz['display_class']; ?> px-3 py-2 rounded-pill">
                                        <?php echo $quiz['display_status']; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="small text-muted text-start">
                                        <div class="mb-1"><i class="far fa-clock me-1"></i> <?php echo $quiz['duration_minutes']; ?>m</div>
                                        <div class="mb-1 text-nowrap"><i class="fas fa-play-circle me-1 text-success"></i> <?php echo date('M d, h:i A', strtotime($quiz['start_time'])); ?></div>
                                        <div class="text-nowrap"><i class="fas fa-stop-circle me-1 text-danger"></i> <?php echo date('M d, h:i A', strtotime($quiz['end_time'])); ?></div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <?php if ($quiz['display_status'] === 'Available' || $quiz['display_status'] === 'Resume'): ?>
                                        <a href="take_quiz.php?token=<?php echo $quiz['token']; ?>" class="btn btn-primary btn-sm rounded-pill px-4">
                                            <?php echo $quiz['display_status'] === 'Resume' ? 'Resume' : 'Start'; ?>
                                        </a>
                                    <?php else: ?>
                                             <button class="btn btn-light btn-sm rounded-pill border px-3 text-muted" disabled>Locked</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    </div>

    <!-- History Tab -->
    <div class="tab-pane fade" id="history" role="tabpanel">
        <div class="glass-panel p-0">
            <div class="table-responsive">
                <table class="table table-custom mb-0">
                    <thead>
                        <tr>
                            <th>Module</th>
                            <th>Title</th>
                            <th class="text-center">Score</th>
                            <th class="text-center">Percentage</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Date Taken</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $history_quizzes = array_filter($quizzes, function($q) {
                            return $q['attempt_status'] === 'completed';
                        });
                        
                        if (empty($history_quizzes)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <h5 class="text-muted mb-2">No past attempts found</h5>
                                    <p class="text-muted small">Your quiz performance history will appear here</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($history_quizzes as $quiz): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-light text-dark border rounded-pill">
                                            <?php echo htmlspecialchars((!empty($quiz['subject_name'])) ? $quiz['subject_name'] : 'General'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark"><?php echo htmlspecialchars($quiz['title'] ?? ''); ?></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="fw-bold text-dark"><?php echo intval($quiz['score']); ?> / <?php echo $quiz['total_marks']; ?> <span class="text-muted small fw-normal">Marks</span></div>
                                        <small class="text-muted"><?php echo $quiz['correct_questions_count'] ?? 0; ?> / <?php echo $quiz['question_count']; ?> Questions</small>
                                    </td>
                                    <td class="text-center fw-bold">
                                        <?php echo ($quiz['total_marks'] > 0) ? round(($quiz['score'] / $quiz['total_marks']) * 100, 1) . '%' : '0%'; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-<?php echo $quiz['display_class']; ?> bg-opacity-10 text-<?php echo $quiz['display_class']; ?> px-3 py-2 rounded-pill">
                                            <?php echo $quiz['display_status']; ?>
                                        </span>
                                    </td>
                                    <td class="text-center text-muted small">
                                        <?php echo date('M d, Y h:i A', strtotime($quiz['end_time'])); ?>
                                    </td>
                                    <td class="text-center">
                                        <a href="javascript:void(0)" class="btn btn-outline-primary btn-sm rounded-pill px-3 js-btn-load-module" data-module="student_quiz_review.php?attempt_id=<?php echo intval($quiz['attempt_id']); ?>">
                                            <i class="fas fa-eye me-1"></i> Review
                                        </a>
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
    
    <div class="text-center mt-4 mb-5">
        <p class="text-muted small">Contact your instructor if you have any issues accessing your quizzes.</p>
    </div>

    </div>
</div>

<script>
(function() {
    document.addEventListener('click', function(e) {
        const modBtn = e.target.closest('.js-btn-load-module[data-module]');
        if (modBtn) {
            const modUrl = modBtn.dataset.module;
            if (modUrl && typeof loadModule === 'function') loadModule(modUrl, modBtn);
        }
    });
})();
</script>
