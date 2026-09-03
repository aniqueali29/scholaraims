<?php
/**
 * ScholarAIMS - Class Management: Registered Classes Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-lg-6 pe-lg-4 border-end-lg">
    <!-- Sub-header -->
    <div class="panel-section-header d-flex align-items-center justify-content-between pb-2 border-bottom border-light-subtle">
        <div class="d-flex align-items-center gap-3">
            <div class="panel-section-icon" style="background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <div>
                <h6 class="fw-800 text-dark mb-0" style="font-size: 1.05rem; letter-spacing: -0.01em;">Registered Classes</h6>
                <div class="text-muted small" style="font-size: 0.74rem; line-height: 1.25; color: #64748b;">Academic grade levels & tiers</div>
            </div>
        </div>
        <span class="dept-meta-pill">
            <i class="fas fa-chalkboard"></i>
            <span><?php echo count($classes); ?> Active</span>
        </span>
    </div>

    <?php if (empty($classes)): ?>
        <div class="text-center py-4">
            <div class="mb-2 text-muted" style="opacity: 0.3;"><i class="fas fa-folder-open fa-3x"></i></div>
            <h6 class="fw-bold text-secondary fs-6">No recorded classes yet.</h6>
            <p class="small text-muted mb-0">Classes are detected automatically from Students and Subjects.</p>
        </div>
    <?php else: ?>
        <div class="class-grid-responsive">
            <?php foreach ($classes as $c): ?>
                <div class="class-item-card">
                    <div class="d-flex align-items-center gap-2.5 min-w-0 flex-grow-1">
                        <div class="class-item-avatar">
                            <i class="fas fa-school"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="class-item-title text-truncate" title="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></div>
                            <div class="class-item-subtitle text-nowrap">
                                <i class="fas fa-user-graduate opacity-60"></i>
                                <span><?php echo (int)($class_student_counts[$c] ?? 0); ?> Students</span>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-action-dim edit-btn js-btn-rename-class flex-shrink-0 ms-1" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" title="Rename Class">
                        <i class="fas fa-pencil-alt" style="font-size: 0.75rem;"></i>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
