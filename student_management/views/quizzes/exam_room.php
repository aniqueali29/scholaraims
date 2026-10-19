<?php
/**
 * View Partial: Interactive Exam Room & Live Test Interface
 */
?>
<div class="exam-header-sticky">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($quiz['title']); ?></h5>
            <span class="small text-muted">
                <?php echo htmlspecialchars($quiz['class_name'] ?? ''); ?> • <?php echo count($questions); ?> Questions • <?php echo intval($quiz['total_marks']); ?> Total Marks
            </span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <button type="button" class="btn btn-sm btn-outline-primary rounded-3 px-3 fw-semibold exam-fullscreen-btn" id="examFullscreenBtn">
                <i class="fas fa-expand me-1"></i> Full Screen
            </button>
            <div class="exam-timer-box" id="examTimerWrapper">
                <i class="far fa-clock text-primary"></i>
                <span id="examCountdown">--:--</span>
            </div>
            <button type="button" class="btn btn-sm btn-success rounded-3 px-3 fw-bold shadow-sm" data-exam-action="submit">
                <i class="fas fa-paper-plane me-1"></i> Submit Quiz
            </button>
        </div>
    </div>
</div>

<div class="sa-module-page">
    <!-- Anti-Cheat Banner -->
    <div class="exam-anti-cheat-alert d-flex align-items-center justify-content-between mb-4">
        <div>
            <i class="fas fa-shield-alt me-1"></i>
            <b>Proctoring Active:</b> Tab-switching and leaving the exam window is strictly monitored.
        </div>
        <span class="badge bg-warning text-dark border">
            Violation Limit: <?php echo intval($quiz['violation_limit'] ?? 3); ?>
        </span>
    </div>

    <div class="row g-4">
        <!-- Left Side: Active Question Slide -->
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 bg-white p-4">
                <?php foreach ($questions as $idx => $q): 
                    $q_num = $idx + 1;
                    $saved = $saved_answers[$q['id']] ?? '';
                ?>
                    <div class="exam-question-slide" id="qSlide_<?php echo $q_num; ?>" data-question-id="<?php echo $q['id']; ?>" data-q-num="<?php echo $q_num; ?>" style="<?php echo ($q_num === 1) ? '' : 'display: none;'; ?>">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill fw-bold">
                                Question <?php echo $q_num; ?> of <?php echo count($questions); ?>
                            </span>
                            <span class="small text-muted fw-semibold">
                                <?php echo intval($q['marks'] ?? 1); ?> Mark(s)
                            </span>
                        </div>

                        <!-- Question Statement -->
                        <h5 class="fw-semibold text-dark mb-4 lh-base">
                            <?php echo nl2br(htmlspecialchars($q['question_text'])); ?>
                        </h5>

                        <!-- Options List -->
                        <div class="mb-4 exam-options" role="radiogroup" aria-label="Answer choices for question <?php echo $q_num; ?>">
                            <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $letter => $field): 
                                if (empty($q[$field])) continue;
                                $isSelected = ($saved === $letter);
                            ?>
                                <button type="button" class="exam-option-card <?php echo $isSelected ? 'selected' : ''; ?>" data-opt="<?php echo $letter; ?>" role="radio" aria-checked="<?php echo $isSelected ? 'true' : 'false'; ?>">
                                    <div class="opt-letter"><?php echo $letter; ?></div>
                                    <div class="exam-option-text">
                                        <?php echo htmlspecialchars($q[$field]); ?>
                                    </div>
                                    <span class="option-save-state" aria-hidden="true"><i class="fas fa-check"></i></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <!-- Bottom Slide Controls -->
                        <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                            <button type="button" class="btn btn-sm btn-light border rounded-3 px-3 fw-semibold" data-exam-action="prev" <?php echo ($q_num === 1) ? 'disabled' : ''; ?>>
                                <i class="fas fa-chevron-left me-1"></i> Previous
                            </button>
                            <?php if ($q_num < count($questions)): ?>
                                <button type="button" class="btn btn-sm btn-primary rounded-3 px-4 fw-semibold" data-exam-action="next">
                                    Next <i class="fas fa-chevron-right ms-1"></i>
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-success rounded-3 px-4 fw-bold shadow-sm" data-exam-action="submit">
                                    Finish & Submit <i class="fas fa-check ms-1"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Right Side: Question Navigator Grid -->
        <div class="col-12 col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 bg-white p-4">
                <h6 class="fw-bold text-dark mb-3">
                    <i class="fas fa-th-large text-primary me-2"></i>Question Navigator
                </h6>
                <div class="question-grid-nav mb-3">
                    <?php foreach ($questions as $idx => $q): 
                        $q_num = $idx + 1;
                        $hasAnswer = !empty($saved_answers[$q['id']]);
                    ?>
                        <button type="button" class="q-nav-bubble <?php echo ($q_num === 1) ? 'active' : ''; ?> <?php echo $hasAnswer ? 'answered' : ''; ?>" data-q="<?php echo $q_num; ?>" data-exam-action="go-to" aria-label="Go to question <?php echo $q_num; ?>">
                            <?php echo $q_num; ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- Legend -->
                <div class="d-flex flex-column gap-2 small text-muted pt-2 border-top">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-circle" style="width: 10px; height: 10px; padding: 0;"></span> Answered
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-white border border-secondary rounded-circle" style="width: 10px; height: 10px; padding: 0;"></span> Unanswered
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="exam-fullscreen-gate is-visible" id="examFullscreenGate" role="dialog" aria-modal="true" aria-labelledby="examFullscreenTitle">
    <div class="exam-fullscreen-panel">
        <span class="exam-fullscreen-icon"><i class="fas fa-expand"></i></span>
        <h2 id="examFullscreenTitle">Continue in full screen</h2>
        <p>Your assessment uses full-screen mode. Leaving it may be recorded as a proctoring violation.</p>
        <button type="button" class="btn btn-primary btn-lg rounded-3 fw-bold px-4" id="examEnterFullscreenBtn">
            <i class="fas fa-expand me-2"></i>Enter Full Screen
        </button>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
document.addEventListener('DOMContentLoaded', function() {
    window.initExamRoom({
        attemptId: <?php echo intval($attempt['id']); ?>,
        deadlineEpochMs: <?php echo intval($attempt['deadline_epoch'] ?? 0) * 1000; ?>,
        durationMinutes: <?php echo intval($quiz['duration_minutes'] ?? 30); ?>,
        violationLimit: <?php echo intval($quiz['violation_limit'] ?? 3); ?>,
        totalQuestions: <?php echo count($questions); ?>
    });
});
</script>
