<?php
/**
 * ScholarAIMS - Library Books Inventory Presentation Layout Shell
 * Extracted View Partial (Step 97)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">

<div class="container-fluid py-3 px-4">
    <?php include(__DIR__ . '/books_header.php'); ?>
    <?php include(__DIR__ . '/books_toolbar.php'); ?>
    <?php include(__DIR__ . '/books_table.php'); ?>
    <?php include(__DIR__ . '/books_modals.php'); ?>
</div>

<script src="assets/js/library_books.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
