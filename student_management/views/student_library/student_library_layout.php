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
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center text-muted small mb-2">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2 text-muted library-breadcrumb-icon"></i> Library
            </div>
        </div>
    </div>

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
