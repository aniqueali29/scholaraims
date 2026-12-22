<?php
/**
 * ScholarAIMS - Library Stock Audit Layout Shell (Milestone 5)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/library.css?v=<?= getAssetVersion() ?>">

<link rel="stylesheet" href="assets/css/library_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/library_workspace.css') ?>">
<div class="sa-module-page lib-space library-audit-page-wrap">
    <?php include(__DIR__ . '/audit_header.php'); ?>

    <?php if ($active_session_id > 0 && !empty($sessionDetails['session'])): ?>
        <?php include(__DIR__ . '/audit_workbench.php'); ?>
    <?php else: ?>
        <?php include(__DIR__ . '/audit_sessions_table.php'); ?>
    <?php endif; ?>

    <?php include(__DIR__ . '/audit_modals.php'); ?>
</div>

<script src="assets/js/library_audit.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/library_audit.js') ?>" nonce="<?= CSP_NONCE ?>"></script>
