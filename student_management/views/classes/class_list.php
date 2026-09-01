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
    <div class="panel-section-header d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom border-light-subtle">
        <div class="d-flex align-items-center">
            <div class="panel-section-icon bg-primary-subtle text-primary me-3">
                <i class="fas fa-th-list"></i>
            </div>
            <div>
                <h6 class="fw-bold text-dark mb-0 fs-6">Registered Classes</h6>
                <div class="text-muted small" style="font-size: 0.74rem; line-height: 1.25;">Academic grade levels</div>
            </div>
        </div>
        <span class="badge bg-primary-subtle text-primary fw-bold px-2.5 py-1 rounded-pill" style="font-size: 0.74rem;"><?php echo count($classes); ?> Active</span>
    </div>
    
    <?php if (empty($classes)): ?>
        <div class="text-center py-4">
            <div class="mb-2 text-muted" style="opacity: 0.3;"><i class="fas fa-folder-open fa-3x"></i></div>
            <h6 class="fw-bold text-secondary fs-6">No recorded classes yet.</h6>
            <p class="small text-muted mb-0">Classes are detected automatically from Students and Subjects.</p>
        </div>
    <?php else: ?>
        <div class="d-flex flex-wrap gap-2.5">
            <?php foreach ($classes as $c): ?>
                <div class="class-pill">
                    <div class="class-pill-icon bg-primary-subtle text-primary">
                        <i class="fas fa-school"></i>
                    </div>
                    <span class="class-pill-title"><?php echo htmlspecialchars($c); ?></span>
                    <button type="button" class="class-pill-btn js-btn-rename-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>" title="Rename Class">
                        <i class="fas fa-pen"></i>
                        <span>Rename</span>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

