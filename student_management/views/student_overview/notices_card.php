<div class="m-card">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h6 class="m-card-title">Notice Board</h6>
        <button type="button" class="js-btn-load-module link-view-all border-0 bg-transparent p-0" data-module="student_announcements.php">View All</button>
    </div>
    
    <?php if (empty($overview['announcements'])): ?>
        <div class="text-center py-5">
            <i class="fas fa-bell-slash text-muted mb-3 empty-icon-md"></i>
            <p class="text-muted fw-bold mb-1">No announcements right now.</p>
            <p class="text-muted small mb-0">Check back later for updates.</p>
        </div>
    <?php else: ?>
        <?php foreach ($overview['announcements'] as $a): ?>
            <div class="list-item-modern js-btn-load-module" data-module="student_announcements.php">
                <div class="s-icon rounded-circle bg-light text-primary notice-icon"><i class="fas fa-bell"></i></div>
                <div class="flex-grow-1">
                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($a['title']); ?></div>
                    <div class="text-muted x-small"><?php echo date('M d, Y', strtotime($a['created_at'])); ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
