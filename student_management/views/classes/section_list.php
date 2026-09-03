<?php
/**
 * ScholarAIMS - Class Management: Registered Sections Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-lg-6 ps-lg-4">
    <!-- Sub-header -->
    <div class="panel-section-header d-flex align-items-center justify-content-between pb-2 border-bottom border-light-subtle">
        <div class="d-flex align-items-center gap-3">
            <div class="panel-section-icon" style="background: rgba(2, 132, 199, 0.08); color: #0284c7;">
                <i class="fas fa-shapes"></i>
            </div>
            <div>
                <h6 class="fw-800 text-dark mb-0" style="font-size: 1.05rem; letter-spacing: -0.01em;">Registered Sections</h6>
                <div class="text-muted small" style="font-size: 0.74rem; line-height: 1.25; color: #64748b;">Classroom group subdivisions</div>
            </div>
        </div>
        <span class="dept-meta-pill">
            <i class="fas fa-cubes"></i>
            <span><?php echo count($sections); ?> Active</span>
        </span>
    </div>

    <?php if (empty($sections)): ?>
        <div class="text-center py-4">
            <div class="mb-2 text-muted" style="opacity: 0.3;"><i class="fas fa-layer-group fa-3x"></i></div>
            <h6 class="fw-bold text-secondary fs-6">No recorded sections yet.</h6>
            <p class="small text-muted mb-0">Sections are detected automatically from student records.</p>
        </div>
    <?php else: ?>
        <div class="class-grid-responsive">
            <?php foreach ($sections as $s): ?>
                <div class="class-item-card">
                    <div class="d-flex align-items-center gap-2.5 min-w-0 flex-grow-1">
                        <div class="class-item-avatar section-avatar">
                            <i class="fas fa-shapes"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="class-item-title text-truncate" title="<?php echo htmlspecialchars($s); ?>">
                                <?php echo (stripos($s, 'section') === false ? 'Section ' : '') . htmlspecialchars($s); ?>
                            </div>
                            <div class="class-item-subtitle text-nowrap">
                                <i class="fas fa-user-graduate opacity-60"></i>
                                <span><?php echo (int)($section_student_counts[$s] ?? 0); ?> Students</span>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-action-dim section-btn edit-btn js-btn-rename-section flex-shrink-0 ms-1" data-section-name="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>" title="Rename Section">
                        <i class="fas fa-pencil-alt" style="font-size: 0.75rem;"></i>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
