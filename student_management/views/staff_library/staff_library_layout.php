<?php
/**
 * ScholarAIMS - Staff Library Portal Presentation Layout Shell
 * Extracted View Partial (Step 103)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/staff_library.css?v=<?= getAssetVersion() ?>">

<div>
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
                <i class="ti ti-books text-primary page-title-icon"></i>
                My Library Portal
            </h2>
            <p class="text-secondary mb-0">Browse library inventory, view physical location, and track your active borrowings &amp; fines</p>
        </div>
    </div>

    <!-- KPI Row Partial -->
    <?php include __DIR__ . '/kpis.php'; ?>

    <!-- Navigation Tabs Partial -->
    <?php include __DIR__ . '/tabs.php'; ?>

    <!-- TAB 1: BROWSE CATALOG -->
    <?php include __DIR__ . '/catalog_table.php'; ?>

    <!-- TAB 2: BORROW HISTORY -->
    <?php include __DIR__ . '/history_table.php'; ?>
</div>

<script nonce="<?= CSP_NONCE ?>" src="assets/js/staff_library.js?v=<?= getAssetVersion() ?>"></script>
