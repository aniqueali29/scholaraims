<?php
/**
 * Student 360 Profile - Announcements & Institutional Notices Partial
 */
?>
<div class="col-md-6">
    <div class="glass-panel h-100">
        <h5 class="mb-3 text-dark fw-bold"><i class="fas fa-bullhorn me-2 text-primary"></i>Announcements</h5>
        <?php if (empty($announcements)): ?>
            <p class="text-muted small">No recent announcements.</p>
        <?php else: ?>
            <div class="d-flex flex-column gap-3">
                <?php foreach ($announcements as $ann): ?>
                    <div class="border-start border-4 border-info ps-3">
                        <h6 class="fw-bold text-dark mb-0 small"><?= htmlspecialchars($ann['title']); ?></h6>
                        <p class="text-muted small mb-0 text-truncate"><?= htmlspecialchars($ann['message']); ?></p>
                        <small class="text-secondary student-ann-date"><?= date('M d', strtotime($ann['created_at'])); ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
