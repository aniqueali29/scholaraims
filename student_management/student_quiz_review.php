<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');

// Identify Student
$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$attempt_id = isset($_GET['attempt_id']) ? intval($_GET['attempt_id']) : 0;

if (!$attempt_id) {
    die('<div class="alert alert-danger">Invalid Attempt ID.</div>');
}

// 1. Ownership & Status Check
$stmt = $conn->prepare("
    SELECT qa.*, q.title, q.total_marks, q.passing_percentage, s.subject_name 
    FROM quiz_attempts qa 
    JOIN quizzes q ON qa.quiz_id = q.id 
    LEFT JOIN subjects s ON q.subject_id = s.id
    WHERE qa.id = ? AND qa.student_id = ? AND qa.status = 'completed'
");
$stmt->bind_param("ii", $attempt_id, $student_id);
$stmt->execute();
$attempt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$attempt) {
    die('<div class="alert alert-danger">Attempt not found or not yet completed.</div>');
}

// 2. Fetch Detailed Answers
$sql = "
    SELECT qq.question_text, qq.option_a, qq.option_b, qq.option_c, qq.option_d, qq.correct_option, qq.marks,
           qa.selected_option, qa.is_correct
    FROM quiz_questions qq
    LEFT JOIN quiz_answers qa ON qq.id = qa.question_id AND qa.attempt_id = ?
    WHERE qq.quiz_id = ?
    ORDER BY qq.id ASC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $attempt_id, $attempt['quiz_id']);
$stmt->execute();
$questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$percentage = ($attempt['total_marks'] > 0) ? ($attempt['score'] / $attempt['total_marks']) * 100 : 0;
$passed = $percentage >= ($attempt['passing_percentage'] ?? 50);

$correct_questions = 0;
foreach ($questions as $q) {
    if (isset($q['is_correct']) && $q['is_correct'] == 1) {
        $correct_questions++;
    }
}
$total_questions = count($questions);

?>

<style>
    .review-header {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 30px;
        margin-bottom: 30px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.02);
    }
    .question-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 24px;
        margin-bottom: 20px;
        transition: transform 0.2s;
    }
    .question-card:hover {
        border-color: #d1d5db;
    }
    .option-row {
        padding: 12px 18px;
        border-radius: 10px;
        margin-bottom: 8px;
        border: 1px solid #f3f4f6;
        background: #fdfdfd;
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 0.95rem;
    }
    .option-correct {
        background-color: #ecfdf5 !important;
        border-color: #10b981 !important;
        color: #065f46 !important;
        font-weight: 600;
    }
    .option-incorrect {
        background-color: #fef2f2 !important;
        border-color: #ef4444 !important;
        color: #991b1b !important;
    }
    .option-selected {
        border-width: 2px !important;
    }
    .status-badge-lg {
        font-size: 1.1rem;
        padding: 8px 25px;
        border-radius: 50px;
        font-weight: 700;
    }
    .marks-pill {
        background: #f1f5f9;
        color: #475569;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 4px 12px;
        border-radius: 50px;
    }
</style>

<div class="row">
    <div class="col-12">
        <!-- Breadcrumb & Back -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="text-muted small">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Quizzes
                <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Review
            </div>
            <button class="btn btn-light btn-sm rounded-pill border px-4 js-btn-load-module" data-module="student_quizzes.php">
                <i class="fas fa-arrow-left me-2"></i> Back to List
            </button>
        </div>

        <!-- Summary Header -->
        <div class="review-header">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <h2 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($attempt['title']); ?></h2>
                    <p class="text-muted mb-0"><?php echo htmlspecialchars($attempt['subject_name'] ?? 'General Assessment'); ?> • Completed on <?php echo date('M d, Y', strtotime($attempt['end_time'])); ?></p>
                </div>
                <div class="col-md-5 text-md-end mt-3 mt-md-0">
                    <div class="d-inline-block text-center me-4">
                        <div class="h2 fw-bold mb-0"><?php echo intval($attempt['score']); ?> / <?php echo intval($attempt['total_marks']); ?> <span class="text-muted small fw-normal">Marks</span></div>
                        <div class="text-muted small fw-bold text-uppercase"><?php echo $correct_questions; ?> / <?php echo $total_questions; ?> Questions Correct</div>
                    </div>
                    <div class="d-inline-block text-center">
                        <span class="status-badge-lg bg-<?php echo $passed ? 'success' : 'danger'; ?> bg-opacity-10 text-<?php echo $passed ? 'success' : 'danger'; ?>">
                            <?php echo $passed ? 'PASSED' : 'FAILED'; ?>
                        </span>
                    </div>
                </div>
            </div>
            <div class="progress mt-4" style="height: 10px; border-radius: 50px;">
                <div class="progress-bar bg-<?php echo $passed ? 'success' : 'danger'; ?>" role="progressbar" style="width: <?php echo $percentage; ?>%"></div>
            </div>
        </div>

        <!-- Questions Review -->
        <div id="questions-container">
            <?php foreach ($questions as $idx => $q): 
                $isCorrect = $q['is_correct'] == 1;
                $isUnanswered = empty($q['selected_option']);
            ?>
                <div class="question-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-2 fw-bold">Question <?php echo $idx + 1; ?></span>
                            <span class="marks-pill"><?php echo $q['marks']; ?> Marks</span>
                        </div>
                        <div>
                            <?php if ($isUnanswered): ?>
                                <span class="text-muted small fw-bold"><i class="fas fa-minus-circle me-1"></i> Not Attempted</span>
                            <?php elseif ($isCorrect): ?>
                                <span class="text-success small fw-bold"><i class="fas fa-check-circle me-1"></i> Correct</span>
                            <?php else: ?>
                                <span class="text-danger small fw-bold"><i class="fas fa-times-circle me-1"></i> Incorrect</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <h5 class="fw-bold text-dark lh-base mb-4"><?php echo nl2br(htmlspecialchars($q['question_text'])); ?></h5>

                    <div class="options-container">
                        <?php foreach (['A', 'B', 'C', 'D'] as $opt): 
                            $optText = $q['option_' . strtolower($opt)];
                            if (empty($optText)) continue;

                            $isCorrectOpt = $q['correct_option'] === $opt;
                            $isSelectedOpt = $q['selected_option'] === $opt;

                            $cls = '';
                            if ($isCorrectOpt) $cls .= ' option-correct';
                            if ($isSelectedOpt && !$isCorrectOpt) $cls .= ' option-incorrect';
                            if ($isSelectedOpt) $cls .= ' option-selected';
                        ?>
                            <div class="option-row <?php echo $cls; ?>">
                                <div class="fw-bold" style="width: 25px;"><?php echo $opt; ?>.</div>
                                <div class="flex-grow-1"><?php echo htmlspecialchars($optText); ?></div>
                                <?php if ($isSelectedOpt): ?>
                                    <span class="ms-auto badge rounded-pill bg-light text-dark border small fw-bold">Your Choice</span>
                                <?php endif; ?>
                                <?php if ($isCorrectOpt): ?>
                                    <span class="ms-2 text-success"><i class="fas fa-check-circle"></i></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="text-center py-5 mt-4">
            <button class="btn btn-primary btn-lg rounded-pill px-5 shadow-sm js-btn-load-module" data-module="student_quizzes.php">
                Done Reviewing
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    document.addEventListener('click', function(e) {
        const modBtn = e.target.closest('.js-btn-load-module[data-module]');
        if (modBtn) {
            const modUrl = modBtn.dataset.module;
            if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
        }
    });
})();
</script>
