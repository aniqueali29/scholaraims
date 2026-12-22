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

<link rel="stylesheet" href="assets/css/library_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/library_workspace.css') ?>">
<div class="sa-module-page lib-space lib-personal">
    <?php
    require_once __DIR__ . '/../layout/page_header.php';
    renderPageHeader([
        'icon' => 'ti ti-books',
        'title' => 'My library portal',
        'subtitle' => 'Find a book, check its shelf location and review your loans.',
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

<script nonce="<?= CSP_NONCE ?>" src="assets/js/staff_library.js?v=<?= filemtime(__DIR__ . '/../../assets/js/staff_library.js') ?>"></script>
