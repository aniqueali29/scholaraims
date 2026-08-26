<?php
/**
 * View Partial: Teacher Quiz Activity Widget (Phase 2 MVP)
 */
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-brain text-success me-2"></i>
            Active &amp; Recent Quizzes
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-success" data-dashboard-module="quizzes.php">
            <i class="fas fa-plus me-1"></i> New Quiz
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($active_quizzes) && count($active_quizzes) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.6rem">
            <?php foreach ($active_quizzes as $quiz): ?>
                <div style="padding:0.75rem 1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.5rem">
                    <div>
                        <div style="font-weight:600;font-size:0.875rem;color:var(--text-main,#1e293b)">
                            <?= htmlspecialchars($quiz['title']) ?>
                        </div>
                        <div style="font-size:0.775rem;color:#64748b">
                            <?= htmlspecialchars($quiz['subject_name'] ?? 'General') ?>
                            • Total Marks: <?= (int)$quiz['total_marks'] ?>
                            • Submissions: <span style="font-weight:600;color:#10b981"><?= (int)($quiz['attempt_count'] ?? 0) ?></span>
                        </div>
                    </div>
                    <div>
                        <a href="javascript:void(0)" 
                           data-dashboard-module="quizzes.php" 
                           class="btn btn-sm btn-outline-success" 
                           style="font-size:0.75rem;padding:0.2rem 0.5rem;border-radius:0.375rem"
                           title="Manage Quiz">
                            <i class="fas fa-chart-bar me-1"></i> Results
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2rem 1rem;color:#64748b">
            <i class="fas fa-brain fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem">No Active Quizzes</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0">Create online assessments to test student proficiency.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
