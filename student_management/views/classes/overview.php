<?php
/**
 * ScholarAIMS - Class Management: Header & Analytics Overview Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#addClassModal" style="min-width: 120px;">
    <i class="fas fa-plus me-2"></i>New Class
</button>
<?php
$classesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-layer-group',
    'title' => 'Grade & Class Management',
    'subtitle' => 'Global: Applies to all academic sessions',
    'actions' => $classesHeaderActions,
]);
?>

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
