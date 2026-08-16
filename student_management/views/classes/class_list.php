<?php
/**
 * ScholarAIMS - Class Management: Registered Classes Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-lg-12">
    <div class="glass-panel p-4">
        <h5 class="fw-800 mb-4 text-dark text-uppercase" style="font-size: 0.9rem; letter-spacing: 1px;">
            <i class="fas fa-th-list me-2 text-primary"></i>System Registered Classes
        </h5>
        
        <?php if (empty($classes)): ?>
            <div class="text-center py-5">
                <div class="mb-3 text-muted" style="opacity: 0.3;"><i class="fas fa-folder-open fa-4x"></i></div>
                <h6 class="fw-bold text-secondary">No recorded classes in your system yet.</h6>
                <p class="small text-muted mb-0">Classes will be detected automatically from Students and Subjects.</p>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($classes as $c): ?>
                    <div class="col-xxl-3 col-xl-4 col-sm-6">
                        <div class="class-card">
                            <div class="d-flex align-items-center gap-3 overflow-hidden" style="min-width: 0;">
                                <div class="class-icon-wrapper">
                                    <i class="fas fa-school"></i>
                                </div>
                                <span class="fw-800 text-dark text-truncate" style="font-size: 1rem;" title="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></span>
                            </div>
                            <button class="btn-rename-pill js-btn-rename-class" data-class-name="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-pen me-1"></i> Sync Rename
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
