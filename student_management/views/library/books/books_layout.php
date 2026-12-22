<?php
/**
 * ScholarAIMS - Library Books Inventory Presentation Layout Shell
 * Extracted View Partial (Step 97)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?= file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion() ?>">
<link rel="stylesheet" href="assets/css/library.css?v=<?= file_exists('assets/css/library.css') ? filemtime('assets/css/library.css') : getAssetVersion() ?>">

<link rel="stylesheet" href="assets/css/library_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/library_workspace.css') ?>">
<div class="sa-module-page lib-space library-books-page-wrap">
    <?php include(__DIR__ . '/books_header.php'); ?>
    <button type="button" class="library-add-book-fab sa-mobile-fab d-md-none" data-bs-toggle="modal" data-bs-target="#addBookModal" aria-label="Add book" title="Add book">
        <i class="fas fa-plus" aria-hidden="true"></i>
    </button>
    <?php include(__DIR__ . '/books_toolbar.php'); ?>
    <?php include(__DIR__ . '/books_table.php'); ?>
    <?php include(__DIR__ . '/books_bulk_toolbar.php'); ?>
    <?php include(__DIR__ . '/books_modals.php'); ?>
</div>

<script src="assets/js/library_books.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/library_books.js') ?>" nonce="<?= CSP_NONCE ?>"></script>
