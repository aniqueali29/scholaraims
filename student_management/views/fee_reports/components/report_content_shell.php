<?php
/**
 * views/fee_reports/components/report_content_shell.php
 * Reusable white card wrapper for primary tables and report content.
 */
$contentId = $content_shell_id ?? '';
$contentClass = $content_shell_class ?? '';
$contentHeaderHtml = $content_shell_header_html ?? '';
$contentHtml = $content_html ?? '';
?>
<div class="fee-report-content-shell p-3 rounded-2 border bg-white mb-3 shadow-none <?= htmlspecialchars($contentClass, ENT_QUOTES, 'UTF-8') ?>" <?php if ($contentId !== ''): ?>id="<?= htmlspecialchars($contentId, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>>
    <?php if ($contentHeaderHtml !== ''): ?>
        <div class="fee-report-content-header mb-3 pb-2 border-bottom">
            <?= $contentHeaderHtml ?>
        </div>
    <?php endif; ?>
    <div class="table-responsive fee-report-table-responsive">
        <?= $contentHtml ?>
    </div>
</div>
