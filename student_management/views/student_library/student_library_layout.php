<?php
/**
 * ScholarAIMS - Student Library Catalog & Portal Presentation Layout Shell
 * Extracted View Partial (Step 100)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-library-page">
    <!-- Breadcrumb -->
    <?php
$portalTitle = 'Library';
$portalDescription = 'Check borrowed books, return dates and loan history.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
<!-- Stat KPIs -->
    <?php include __DIR__ . '/kpis.php'; ?>

    <!-- Tab Bar -->
    <?php include __DIR__ . '/tabs.php'; ?>

    <!-- Tab Panes -->
    <div class="tab-content" id="libraryTabsContent">
        <!-- Catalog Pane -->
        <div class="tab-pane fade show active" id="catalog-pane" role="tabpanel">
            <?php include __DIR__ . '/catalog_table.php'; ?>
        </div>

        <!-- History Pane -->
        <div class="tab-pane fade" id="history-pane" role="tabpanel">
            <?php include __DIR__ . '/history_table.php'; ?>
        </div>
    </div>
</div>

<script src="assets/js/student_library.js?v=<?php echo getAssetVersion(); ?>"></script>
