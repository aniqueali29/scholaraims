<?php
/**
 * Student Portal - Campus Notice Board Partial
 */
$announcements = $overview['announcements'] ?? [];
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bullhorn text-info me-2"></i>
            Campus Notice Board
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-info js-btn-load-module" data-module="student_announcements.php">
            All Notices <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (!empty($announcements) && count($announcements) > 0): ?>
        <div style="display:flex;flex-direction:column;gap:0.75rem;">
            <?php foreach ($announcements as $a): 
                $priority = strtolower($a['priority'] ?? $a['category'] ?? 'general');
                $badgeCls = 'bg-primary-subtle text-primary';
                if ($priority === 'urgent' || $priority === 'high') $badgeCls = 'bg-danger-subtle text-danger';
                elseif ($priority === 'event') $badgeCls = 'bg-success-subtle text-success';
                elseif ($priority === 'holiday') $badgeCls = 'bg-warning-subtle text-warning';
            ?>
                <div style="padding:0.75rem 1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-radius:0.5rem;display:flex;align-items:center;justify-content:space-between;gap:0.75rem;">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge <?= $badgeCls ?> fw-bold" style="font-size:0.65rem;text-transform:uppercase;padding:0.2rem 0.5rem;border-radius:9999px;">
                                <?= htmlspecialchars(strtoupper($priority)) ?>
                            </span>
                            <span style="font-size:0.72rem;color:#94a3b8;">
                                <i class="far fa-clock me-1"></i><?= date('M j, Y', strtotime($a['created_at'] ?? 'now')) ?>
                            </span>
                        </div>
                        <div style="font-weight:600;font-size:0.875rem;color:var(--text-main,#1e293b);line-height:1.3;">
                            <?= htmlspecialchars($a['title']) ?>
                        </div>
                    </div>
                    <?php if (!empty($a['attachment_path'])): ?>
                        <a href="api/view_announcement_attachment.php?id=<?= (int)$a['id'] ?>" 
                           target="_blank" 
                           class="btn btn-sm btn-outline-info" 
                           style="font-size:0.75rem;padding:0.25rem 0.6rem;border-radius:0.375rem;"
                           title="Download Attached Document">
                            <i class="fas fa-paperclip"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2.5rem 1rem;color:#64748b;">
            <i class="far fa-bell-slash fa-3x" style="color:#cbd5e1;margin-bottom:0.75rem;"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem;">No Active Notices</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0;">Campus announcements and broadcast notices will appear here.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
