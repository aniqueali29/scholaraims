<?php
/**
 * Student Portal - Active & Upcoming Quizzes Partial
 */
$quizzes = $overview['upcoming_quizzes'] ?? [];
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-brain text-success me-2"></i>
            Active &amp; Upcoming Quizzes
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-success js-btn-load-module" data-module="student_quizzes.php">
            All Quizzes <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($quizzes) && count($quizzes) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.75rem;">
            <?php foreach ($quizzes as $quiz): 
                $isAttempted = !empty($quiz['attempt_status']) && $quiz['attempt_status'] === 'completed';
            ?>
                <div style="padding:0.75rem 1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.5rem;">
                    <div>
                        <div style="font-weight:600;font-size:0.875rem;color:var(--text-main,#1e293b);">
                            <?= htmlspecialchars($quiz['title']) ?>
                        </div>
                        <div style="font-size:0.775rem;color:#64748b;">
                            <?= htmlspecialchars($quiz['subject_name'] ?? 'General') ?>
                            • Marks: <strong style="color:#334155"><?= (int)$quiz['total_marks'] ?></strong>
                            <?php if (!empty($quiz['duration_minutes'])): ?>
                                • <?= (int)$quiz['duration_minutes'] ?> mins
                            <?php endif; ?>
                        </div>
                    </div>
                    <div>
                        <?php if ($isAttempted): ?>
                            <span class="badge bg-success-subtle text-success fw-bold" style="font-size:0.75rem;padding:0.25rem 0.6rem;border-radius:9999px;">
                                Score: <?= (float)($quiz['attempt_score'] ?? 0) ?>
                            </span>
                        <?php else: ?>
                            <button type="button" 
                                    class="btn btn-sm btn-outline-success js-btn-load-module" 
                                    data-module="student_quizzes.php"
                                    style="font-size:0.75rem;padding:0.25rem 0.6rem;border-radius:0.375rem;"
                                    title="Take Online Quiz">
                                <i class="fas fa-play me-1"></i> Start Quiz
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2.5rem 1rem;color:#64748b;">
            <i class="fas fa-brain fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem;"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem;">No Active Quizzes</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0;">You are all caught up on online quizzes and assessments.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
