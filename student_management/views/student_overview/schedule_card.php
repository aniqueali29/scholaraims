<div class="m-card mb-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h6 class="m-card-title">Today's Schedule</h6>
        <span class="section-badge"><?php echo count($overview['schedule']); ?> Periods</span>
    </div>
    
    <div class="row g-3">
        <?php if (empty($overview['schedule'])): ?>
            <div class="col-12 text-center py-5">
                <i class="fas fa-calendar-times text-muted mb-3 empty-icon-lg"></i>
                <p class="text-muted fw-bold mb-1">No classes scheduled for today.</p>
                <p class="text-muted small mb-0">You're all caught up!</p>
            </div>
        <?php else: ?>
            <?php foreach ($overview['schedule'] as $s): ?>
                <div class="col-md-6">
                    <div class="list-item-modern">
                        <div class="schedule-dot <?php echo !empty($s['is_break']) ? 'bg-warning' : 'bg-primary'; ?>"></div>
                        <div class="flex-grow-1">
                            <div class="fw-bold text-dark"><?php echo !empty($s['is_break']) ? htmlspecialchars($s['break_label']) : htmlspecialchars($s['subject_name']); ?></div>
                            <div class="text-muted small"><?php echo date('g:i A', strtotime($s['start_time'])); ?> - <?php echo date('g:i A', strtotime($s['end_time'])); ?></div>
                        </div>
                        <i class="fas fa-chevron-right text-muted small"></i>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
