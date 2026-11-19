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
if (!$can_manage_global_classes) $classesHeaderActions = '';

renderPageHeader([
    'icon' => 'fas fa-layer-group',
    'title' => 'Classes & Sections',
    'subtitle' => $can_manage_global_classes ? 'Global: Applies to all academic sessions' : 'Shared class setup · counts for your assigned technologies',
    'actions' => $classesHeaderActions,
]);
?>

<section class="ec-metrics" id="classes-stats-container">
    <div class="ec-metric kpi-total">
        <div class="ec-kpi-icon-box"><i class="fas fa-chalkboard"></i></div>
        <div>
            <strong><?php echo count($classes); ?></strong>
            <span>Active Classes</span>
        </div>
    </div>
    <div class="ec-metric kpi-info">
        <div class="ec-kpi-icon-box"><i class="fas fa-shapes"></i></div>
        <div>
            <strong><?php echo count($sections); ?></strong>
            <span>Active Sections</span>
        </div>
    </div>
    <div class="ec-metric kpi-sent">
        <div class="ec-kpi-icon-box"><i class="fas fa-user-graduate"></i></div>
        <div>
            <strong><?php echo (int)$total_students; ?></strong>
            <span>Total Enrolled</span>
        </div>
    </div>
    <div class="ec-metric kpi-queued">
        <div class="ec-kpi-icon-box"><i class="fas fa-book"></i></div>
        <div>
            <strong><?php echo (int)$total_subjects; ?></strong>
            <span>Mapped Subjects</span>
        </div>
    </div>
</section>

