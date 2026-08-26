<?php
/**
 * Student Portal - Pending Homework & Assignments Partial
 */
$assignments = $overview['pending_assignments'] ?? [];
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-book-reader text-warning me-2"></i>
            Homework &amp; Assignments
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-warning js-btn-load-module" data-module="student_homework.php">
            All Homework <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($assignments) && count($assignments) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.75rem;">
            <?php foreach ($assignments as $hw): 
                $dueTime = strtotime($hw['due_date']);
                $isOverdue = (time() > ($dueTime + 86400));
                $isSubmitted = ($hw['submission_status'] === 'submitted' || $hw['submission_status'] === 'approved');
            ?>
                <div style="padding:0.75rem 1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.75rem;">
                    <div>
                        <div style="font-weight:600;font-size:0.875rem;color:var(--text-main,#1e293b);display:flex;align-items:center;gap:0.4rem;">
                            <?= htmlspecialchars($hw['title']) ?>
                            <?php if (!empty($hw['file_path'])): ?>
                                <i class="fas fa-paperclip text-muted" style="font-size:0.75rem;" title="Attachment Available"></i>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:0.775rem;color:#64748b;">
                            <?= htmlspecialchars($hw['subject_name'] ?? 'General') ?>
                            <?php if (!empty($hw['teacher_name'])): ?>
                                • By <?= htmlspecialchars($hw['teacher_name']) ?>
                            <?php endif; ?>
                            • Due: <strong style="color:<?= $isOverdue ? '#ef4444' : '#334155' ?>"><?= date('M j, Y', $dueTime) ?></strong>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <?php if ($isSubmitted): ?>
                            <span class="badge bg-success-subtle text-success fw-bold" style="font-size:0.72rem;padding:0.25rem 0.55rem;border-radius:9999px;">
                                <i class="fas fa-check me-1"></i> Submitted
                            </span>
                        <?php elseif ($isOverdue): ?>
                            <span class="badge bg-danger-subtle text-danger fw-bold" style="font-size:0.72rem;padding:0.25rem 0.55rem;border-radius:9999px;">
                                Overdue
                            </span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning fw-bold" style="font-size:0.72rem;padding:0.25rem 0.55rem;border-radius:9999px;">
                                Pending
                            </span>
                        <?php endif; ?>
                        <button type="button" 
                                class="btn btn-sm btn-outline-primary js-btn-load-module" 
                                data-module="student_homework.php"
                                style="font-size:0.75rem;padding:0.2rem 0.55rem;border-radius:0.375rem;"
                                title="Solve / Submit Assignment">
                            <i class="fas fa-upload me-1"></i> Submit
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2.5rem 1rem;color:#64748b;">
            <i class="fas fa-clipboard-check fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem;"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem;">Inbox Zero</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0;">You have no pending homework tasks waiting for submission.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
