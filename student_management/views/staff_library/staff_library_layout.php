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

<div class="container-fluid p-4">
    <!-- Header -->
    <div class="mb-4">
        <h4 class="m-0 fw-800 text-slate-800" style="font-size: 1.5rem; letter-spacing: -0.02em;">My Library Portal</h4>
        <p class="text-muted small m-0">Browse library inventory, view physical location, and track your active borrowings &amp; fines</p>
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
