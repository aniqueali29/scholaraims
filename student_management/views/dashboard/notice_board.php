<?php
/**
 * Executive Dashboard - Notice Board Partial
 * 
 * Variables expected:
 * - $announcements: array
 */
?>
<div class="sec-divider">
    <div class="section-header">
        <h5 class="section-title">Notice Board</h5>
        <button type="button" class="btn-view-all" data-dashboard-module="announcements.php">View All</button>
    </div>
    <?php if (empty($announcements)): ?>
        <div class="empty-state">No announcements to display.</div>
    <?php else: ?>
        <div class="notice-list">
            <?php foreach ($announcements as $ann): ?>
            <div class="notice-item" data-dashboard-module="announcements.php" role="button" tabindex="0">
                <div class="notice-icon"><i class="fas fa-bell"></i></div>
                <div class="notice-body">
                    <div class="notice-meta">
                        <span class="notice-title-text"><?php echo htmlspecialchars($ann['title']); ?></span>
                        <span class="notice-date"><?php echo date('M d', strtotime($ann['created_at'])); ?></span>
                    </div>
                    <p class="notice-msg"><?php echo htmlspecialchars($ann['message']); ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
