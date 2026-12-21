<?php
/**
 * Student 360 Profile - Homework Assignments Partial
 */
?>
<div class="col-md-6">
    <div class="glass-panel h-100">
        <h5 class="mb-3 text-dark fw-bold"><i class="fas fa-book-open me-2 text-primary"></i>Upcoming Assignments</h5>
        <?php if (empty($homework_list)): ?>
            <p class="text-muted small">No assignments due soon.</p>
        <?php else: ?>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($homework_list as $hw): ?>
                    <div class="p-2 bg-white border rounded hover-bg-light">
                        <div class="d-flex justify-content-between">
                            <span class="fw-bold text-dark small text-truncate"><?= htmlspecialchars($hw['title']); ?></span>
                            <span class="badge bg-light text-dark border"><?= htmlspecialchars(formatDisplayDate($hw['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <small class="text-secondary d-block text-truncate student-homework-subject"><?= htmlspecialchars($hw['subject_name'] ?? 'General'); ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
