<div class="m-card">
    <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom"><h6 class="m-card-title"><i class="fas fa-book-open me-2 text-primary"></i>Pending Assignments</h6></div>
    <?php if (empty($overview['pending_assignments'])): ?>
        <div class="text-center py-4"><i class="fas fa-check-circle text-muted mb-3 empty-icon-sm"></i><p class="text-muted small fw-bold mb-0">All clear!</p><p class="text-muted small mb-0 tiny-muted">No pending assignments.</p></div>
    <?php else: foreach ($overview['pending_assignments'] as $hw): $dueTime = strtotime($hw['due_date']); $isOverdue = time() > $dueTime; ?>
        <div class="mb-3 pb-3 border-bottom last-child-no-border"><div class="d-flex justify-content-between align-items-start mb-1"><h6 class="fw-bold mb-0 small text-truncate compact-title"><?php echo htmlspecialchars($hw['title']); ?></h6><span class="badge border <?php echo $isOverdue ? 'border-danger bg-danger bg-opacity-10 text-danger' : 'border-warning bg-warning bg-opacity-10 text-warning'; ?> small micro-badge"><?php echo $isOverdue ? 'Overdue' : 'Due ' . date('M d', $dueTime); ?></span></div><div class="text-muted mb-3 compact-muted"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div><button class="btn btn-sm btn-info w-100 rounded-pill py-2 fw-bold text-white shadow-sm js-btn-load-module compact-action" data-module="student_homework.php">Solve Now</button></div>
    <?php endforeach; endif; ?>
</div>
