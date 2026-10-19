<?php
/**
 * ScholarAIMS - Student Quiz Attempt Review Presentation Layout Shell
 * Extracted View Partial (Step 74)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
$isDisqualified = ($attempt['completion_reason'] ?? '') === 'disqualified';
?>
<div class="student-quiz-review-page">
<div class="row">
    <div class="col-12">
        <!-- Breadcrumb & Back -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="text-muted small">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2 quiz-review-breadcrumb-icon"></i> Quizzes
                <i class="fas fa-chevron-right mx-2 quiz-review-breadcrumb-icon"></i> Review
            </div>
            <button class="btn btn-light btn-sm rounded-pill border px-4 js-btn-load-module" data-module="student_quizzes.php">
                <i class="fas fa-arrow-left me-2"></i> Back to Quizzes
            </button>
        </div>

        <!-- Result Overview Header Card -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
            <div class="card-header bg-gradient-primary text-white p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <span class="badge bg-white text-primary rounded-pill px-3 py-2 fw-bold text-uppercase mb-2">Quiz Review</span>
                        <h3 class="fw-bold mb-1 text-white"><?php echo htmlspecialchars($attempt['quiz_title'] ?? 'Quiz'); ?></h3>
                        <p class="mb-0 text-white-50 small">Subject: <?php echo htmlspecialchars($attempt['subject_name'] ?? 'General'); ?></p>
                    </div>
                    <div class="text-end">
                        <span class="badge <?php echo $passed && !$isDisqualified ? 'bg-success' : 'bg-danger'; ?> fs-6 px-4 py-2 rounded-pill shadow-sm">
                            <i class="fas <?php echo $isDisqualified ? 'fa-ban' : ($passed ? 'fa-check-circle' : 'fa-times-circle'); ?> me-2"></i>
                            <?php echo $isDisqualified ? 'DISQUALIFIED' : ($passed ? 'PASSED' : 'FAILED'); ?>
                        </span>
                    </div>
                </div>
            </div>
            <div class="card-body p-4 bg-light">
                <div class="row g-3 text-center">
                    <div class="col-md-3 col-6">
                        <div class="p-3 bg-white rounded-3 border">
                            <span class="text-muted small d-block mb-1">Score Obtained</span>
                            <h4 class="fw-bold text-primary mb-0"><?php echo number_format($attempt['score'], 1); ?> / <?php echo number_format($attempt['total_marks'], 1); ?></h4>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="p-3 bg-white rounded-3 border">
                            <span class="text-muted small d-block mb-1">Percentage</span>
                            <h4 class="fw-bold <?php echo $passed ? 'text-success' : 'text-danger'; ?> mb-0"><?php echo number_format($percentage, 1); ?>%</h4>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="p-3 bg-white rounded-3 border">
                            <span class="text-muted small d-block mb-1">Correct Answers</span>
                            <h4 class="fw-bold text-dark mb-0"><?php echo $correct_questions; ?> / <?php echo $total_questions; ?></h4>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="p-3 bg-white rounded-3 border">
                            <span class="text-muted small d-block mb-1">Attempt Date</span>
                            <h5 class="fw-bold text-dark mb-0 mt-1"><?php echo !empty($attempt['submit_time']) ? date('M d, Y', strtotime($attempt['submit_time'])) : '-'; ?></h5>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Question-by-Question Breakdown -->
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4 border-bottom">
                <h5 class="fw-bold mb-0 text-dark"><i class="fas fa-tasks me-2 text-primary"></i>Question Breakdown</h5>
            </div>
            <div class="card-body p-4">
                <?php if (empty($attempt['answers_released'])): ?>
                    <div class="alert alert-info border-0 mb-0 text-center" role="status">
                        <i class="fas fa-lock me-2"></i>
                        Answer review will be available after the quiz closes
                        <?php if (!empty($attempt['quiz_end_time'])): ?>
                            on <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($attempt['quiz_end_time']))); ?>.
                        <?php else: ?>.<?php endif; ?>
                    </div>
                <?php elseif (empty($questions)): ?>
                    <p class="text-muted text-center py-4">No detailed question responses found for this attempt.</p>
                <?php else: ?>
                    <?php foreach ($questions as $idx => $q): 
                        $is_correct = isset($q['is_correct']) && $q['is_correct'] == 1;
                    ?>
                        <div class="p-3 mb-3 rounded-3 border <?php echo $is_correct ? 'border-success bg-success bg-opacity-10' : 'border-danger bg-danger bg-opacity-10'; ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6 class="fw-bold mb-0">Q<?php echo $idx + 1; ?>: <?php echo htmlspecialchars($q['question_text']); ?></h6>
                                <span class="badge <?php echo $is_correct ? 'bg-success' : 'bg-danger'; ?> rounded-pill px-3">
                                    <?php echo $is_correct ? 'Correct' : 'Incorrect'; ?>
                                </span>
                            </div>
                            <div class="small text-muted">
                                <div>Your Choice: <strong><?php echo htmlspecialchars($q['user_answer'] ?? 'Not Answered'); ?></strong></div>
                                <?php if (!$is_correct && !empty($q['correct_answer'])): ?>
                                    <div class="text-success mt-1">Correct Choice: <strong><?php echo htmlspecialchars($q['correct_answer']); ?></strong></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</div>
