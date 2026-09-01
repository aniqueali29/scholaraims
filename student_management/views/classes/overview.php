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

<!-- 4-Column Responsive KPI Dashboard (Canonical ScholarAIMS Design System) -->
<div class="perf-kpi-row classes-kpi-row mb-3 mb-md-4" id="classes-stats-container">

    <!-- KPI 1: Active Classes -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light, #eff6ff); color: var(--perf-primary, #4f46e5);">
                <i class="fas fa-chalkboard"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Active Classes</h6>
                <div class="perf-kpi-context">
                    <i class="fas fa-layer-group text-muted"></i> Academic tiers
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-primary"><?php echo count($classes); ?></div>
    </div>

    <!-- KPI 2: Active Sections -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-info-light, #f0f9ff); color: var(--perf-info, #0284c7);">
                <i class="fas fa-shapes"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Active Sections</h6>
                <div class="perf-kpi-context text-info">
                    <i class="fas fa-cubes"></i> Class subdivisions
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-info"><?php echo count($sections); ?></div>
    </div>

    <!-- KPI 3: Total Enrolled -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-success-light, #ecfdf5); color: var(--perf-success, #059669);">
                <i class="fas fa-user-graduate"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Total Enrolled</h6>
                <div class="perf-kpi-context text-success">
                    <i class="fas fa-users"></i> Active student roster
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-success"><?php echo (int)$total_students; ?></div>
    </div>

    <!-- KPI 4: Mapped Subjects -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-warning-light, #fffbeb); color: var(--perf-warning, #d97706);">
                <i class="fas fa-book"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Mapped Subjects</h6>
                <div class="perf-kpi-context text-warning">
                    <i class="fas fa-book-open"></i> Course curriculum
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-warning"><?php echo (int)$total_subjects; ?></div>
    </div>

</div>

