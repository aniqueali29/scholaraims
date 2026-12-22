<?php
/**
 * ScholarAIMS - Promotion Management Workspace Layout View Partial
 * Theme-aligned ScholarAIMS full-page workspace for Student Promotion & Transitions.
 */

defined('APP_SECURE') or define('APP_SECURE', true);
require_once __DIR__ . '/../layout/page_header.php';

$vHeader = file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time();
$vCss = file_exists('assets/css/promotion_management.css') ? filemtime('assets/css/promotion_management.css') : time();
$vJs = file_exists('assets/js/promotion_management.js') ? filemtime('assets/js/promotion_management.js') : time();
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= $vHeader ?>">
<link rel="stylesheet" href="assets/css/promotion_management.css?v=<?= $vCss ?>">

<div class="sa-module-page pm-workspace" id="promotionWorkspace">
    <!-- Canonical ScholarAIMS Page Header -->
    <?php
    $headerActions = '
        <button type="button" class="btn btn-sm btn-outline-primary px-3 fw-bold" id="btnOpenHistoryModal">
            <i class="ti ti-history me-1"></i><span class="pm-logs-label">History</span>
        </button>
    ';

    renderPageHeader([
        'title' => 'Promotion management',
        'subtitle' => 'Promote students, record graduations or readmit returning students.',
        'actions' => $headerActions
    ]);
    ?>

    <div class="pm-mode-selector" id="actionTypeSelector" role="group" aria-label="Transition type">
        <button type="button" class="pm-mode-btn active" aria-pressed="true" data-action="promote" id="modeBtnPromote">
            <i class="ti ti-arrow-up-circle"></i>
            <span>Promote</span>
        </button>
        <button type="button" class="pm-mode-btn" aria-pressed="false" data-action="graduate" id="modeBtnGraduate">
            <i class="ti ti-certificate"></i>
            <span>Graduate</span>
        </button>
        <button type="button" class="pm-mode-btn" aria-pressed="false" data-action="readmit" id="modeBtnReadmit">
            <i class="ti ti-rotate"></i>
            <span>Readmit</span>
        </button>
    </div>

    <div class="pm-config-grid">
        <!-- Step 1: Source Student Filters -->
        <div>
            <?php require __DIR__ . '/partials/source_filters.php'; ?>
        </div>

        <!-- Step 2: Target Destination Configuration -->
        <div>
            <?php require __DIR__ . '/partials/target_config.php'; ?>
        </div>
    </div>

    <!-- Step 3: Student Selection Table -->
    <?php require __DIR__ . '/partials/student_preview.php'; ?>

    <!-- Step 4: Transition & Validation Summary Bar -->
    <?php require __DIR__ . '/partials/validation_summary.php'; ?>

    <!-- Custom Modals -->
    <?php require __DIR__ . '/partials/confirm_modal.php'; ?>
    <?php require __DIR__ . '/partials/history_modal.php'; ?>
</div>

<script nonce="<?= CSP_NONCE; ?>">
window.scholarConfiguredClassSections = <?= json_encode($targetOptions['class_sections'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.scholarSourceClassSections = <?= json_encode($sourceOptions['class_sections'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.scholarPreloadedStudentIds = <?= json_encode($preloadedIds ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.scholarPreloadedStudents = <?= json_encode($preloadedStudents ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.scholarActiveSessionId = <?= json_encode($targetOptions['active_session_id'] ?? null); ?>;
window.scholarPromotionCsrfToken = <?= json_encode($csrf_token ?? ''); ?>;
</script>
<script src="assets/js/promotion_management.js?v=<?= $vJs ?>"></script>
