<?php
/**
 * ScholarAIMS - Class Management: Registered Sections Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="col-lg-12">
    <div class="glass-panel p-4">
        <h5 class="fw-800 mb-4 text-dark text-uppercase" style="font-size: 0.9rem; letter-spacing: 1px;">
            <i class="fas fa-columns me-2 text-info"></i>System Registered Sections
        </h5>
        
        <?php if (empty($sections)): ?>
            <div class="text-center py-5">
                <div class="mb-3 text-muted" style="opacity: 0.3;"><i class="fas fa-layer-group fa-4x"></i></div>
                <h6 class="fw-bold text-secondary">No recorded sections in your system yet.</h6>
                <p class="small text-muted mb-0">Sections will be detected automatically from student records.</p>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($sections as $s): ?>
                    <div class="col-xxl-3 col-xl-4 col-sm-6">
                        <div class="class-card border-info-subtle">
                            <div class="d-flex align-items-center gap-3 overflow-hidden" style="min-width: 0;">
                                <div class="class-icon-wrapper bg-info-subtle text-info">
                                    <i class="fas fa-shapes"></i>
                                </div>
                                <span class="fw-800 text-dark text-truncate" style="font-size: 1rem;" title="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></span>
                            </div>
                            <button class="btn-rename-pill bg-info-subtle text-info js-btn-rename-section" data-section-name="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-pen me-1"></i> Rename
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
