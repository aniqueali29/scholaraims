<?php
/**
 * ScholarAIMS - Library Transactions Presentation Layout Shell
 * Extracted View Partial (Step 94)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?= file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion() ?>">
<link rel="stylesheet" href="assets/css/library.css?v=<?= file_exists('assets/css/library.css') ? filemtime('assets/css/library.css') : getAssetVersion() ?>">

<link rel="stylesheet" href="assets/css/library_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/library_workspace.css') ?>">
<div class="sa-module-page lib-space library-transactions-page-wrap">
    <?php include(__DIR__ . '/transactions_header.php'); ?>
    <?php include(__DIR__ . '/transactions_toolbar.php'); ?>
    <?php include(__DIR__ . '/transactions_table.php'); ?>
    <?php include(__DIR__ . '/transactions_modals.php'); ?>
</div>

<script src="assets/js/library_transactions.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/library_transactions.js') ?>" nonce="<?= CSP_NONCE ?>"></script>
