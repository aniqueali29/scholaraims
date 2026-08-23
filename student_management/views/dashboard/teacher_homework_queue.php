<?php
/**
 * View Partial: Homework Review Queue Widget (Phase 2 MVP)
 */
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-book-reader text-warning me-2"></i>
            Homework Submissions Queue
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-warning" data-dashboard-module="homework_review.php">
            <i class="fas fa-list me-1"></i> Review All
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($homework_queue) && count($homework_queue) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.6rem">
            <?php foreach ($homework_queue as $sub): ?>
                <div style="padding:0.75rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.5rem">
                    <div>
                        <div style="font-weight:600;font-size:0.875rem;color:var(--text-main,#1e293b)">
                            <?= htmlspecialchars($sub['student_name']) ?>
                            <span style="font-weight:400;font-size:0.75rem;color:#64748b">
                                (<?= htmlspecialchars($sub['class_name'] . (!empty($sub['section']) ? '-' . $sub['section'] : '')) ?>)
                            </span>
                        </div>
                        <div style="font-size:0.8rem;color:#64748b">
                            <?= htmlspecialchars($sub['homework_title']) ?>
                            <span style="font-size:0.75rem;color:#94a3b8;margin-left:0.35rem">
                                • <?= htmlspecialchars($sub['subject_name']) ?>
                            </span>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.5rem">
                        <span style="font-size:0.72rem;padding:0.2rem 0.5rem;border-radius:9999px;background:#fef3c7;color:#92400e;font-weight:600">
                            <?= htmlspecialchars($sub['status']) ?>
                        </span>
                        <a href="javascript:void(0)" 
                           data-dashboard-module="homework_review.php" 
                           class="btn btn-sm btn-outline-primary" 
                           style="font-size:0.75rem;padding:0.2rem 0.5rem;border-radius:0.375rem"
                           title="Grade Submission">
                            <i class="fas fa-check-double"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2rem 1rem;color:#64748b">
            <i class="fas fa-inbox fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem">Inbox Zero</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0">No pending homework submissions awaiting grading.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
