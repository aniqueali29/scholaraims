<?php
/**
 * ScholarAIMS - Class Management: Header & Analytics Overview Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-layer-group text-primary page-title-icon"></i>
            Grade &amp; Class Management
        </h2>
        <p class="text-secondary mb-0"><i class="fas fa-globe me-1"></i> Global: Applies to all academic sessions</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
        <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#addClassModal" style="min-width: 120px;">
            <i class="fas fa-plus me-2"></i>New Class
        </button>
    </div>
</div>

<!-- Analytics Dashboard -->
<div class="row g-4 mb-5">
    <div class="col-xl-3 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-primary-subtle text-primary">
                    <i class="fas fa-chalkboard"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo count($classes); ?></h3>
                    <p class="text-muted small fw-bold mb-0 text-uppercase" style="letter-spacing: 1px;">Active Classes</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-info-subtle text-info">
                    <i class="fas fa-shapes"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo count($sections); ?></h3>
                    <p class="text-muted small fw-bold mb-0 text-uppercase" style="letter-spacing: 1px;">Active Sections</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-success-subtle text-success">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo (int)$total_students; ?></h3>
                    <p class="text-muted small fw-bold mb-0 text-uppercase" style="letter-spacing: 1px;">Total Enrolled</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-warning-subtle text-warning">
                    <i class="fas fa-book"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo (int)$total_subjects; ?></h3>
                    <p class="text-muted small fw-bold mb-0 text-uppercase" style="letter-spacing: 1px;">Mapped Subjects</p>
                </div>
            </div>
        </div>
    </div>
</div>
