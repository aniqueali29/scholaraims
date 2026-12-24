<?php
/**
 * Executive Dashboard - Notice Board Feed Partial
 * 
 * Variables expected:
 * - $notices: array of active institution announcements
 */
$notices_list = array_slice($notices ?? [], 0, 5);
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bullhorn text-warning me-2"></i>
            Notice Board
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="announcements.php">
            All Notices <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if (empty($notices_list)): ?>
        <div style="text-align:center;padding:1.75rem 1rem;border:1px dashed var(--sw-border,#e2e8f0);border-radius:0.5rem;background:var(--sw-inset,#f8fafc);">
            <i class="far fa-bell fa-2x" style="color:#94a3b8;margin-bottom:0.5rem"></i>
            <h6 style="font-weight:600;font-size:0.875rem;color:#475569;margin-bottom:0.2rem">No Active Notices</h6>
            <p style="font-size:0.775rem;color:#94a3b8;margin-bottom:0">Announcements broadcasted to campus will appear here.</p>
        </div>
    <?php else: ?>
        <div class="notice-list">
            <?php foreach ($notices_list as $notice):
                $badge_class = 'bg-primary';
                $t = strtolower($notice['type'] ?? '');
                if ($t === 'urgent' || $t === 'exam') $badge_class = 'bg-danger';
                elseif ($t === 'event') $badge_class = 'bg-success';
                elseif ($t === 'holiday') $badge_class = 'bg-warning text-dark';
            ?>
                <div class="notice-item">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span class="badge <?= $badge_class ?>" style="font-size:0.7rem;font-weight:600;"><?= htmlspecialchars(strtoupper($notice['type'] ?? 'GENERAL')) ?></span>
                        <span class="text-muted" style="font-size:0.75rem;"><i class="far fa-clock me-1"></i><?= date('M j', strtotime($notice['created_at'] ?? 'now')) ?></span>
                    </div>
                    <div style="font-weight:600;font-size:0.85rem;color:var(--text-main,#1e293b);line-height:1.3;margin-bottom:0.2rem;">
                        <?= htmlspecialchars($notice['title'] ?? 'Notice') ?>
                    </div>
                    <?php if (!empty($notice['description'])): ?>
                        <div style="font-size:0.775rem;color:#64748b;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                            <?= htmlspecialchars($notice['description']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
</div>
