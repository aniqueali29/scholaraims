<?php
/**
 * ScholarAIMS - Staff Library Portal Presentation Layout Shell
 * Extracted View Partial (Step 103)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/staff_library.css?v=<?= getAssetVersion() ?>">

<div class="sa-module-page">
    <?php
    require_once __DIR__ . '/../layout/page_header.php';
    renderPageHeader([
        'icon' => 'ti ti-books',
        'title' => 'My Library Portal',
        'subtitle' => 'Browse library inventory, view physical location, and track your active borrowings & fines',
    ]);
    ?>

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
