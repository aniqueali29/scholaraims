<?php
/**
 * views/fee_reports/components/report_empty_state.php
 * Standardized zero-records empty state for report tables.
 */
$emptyIcon = $empty_icon ?? 'fas fa-inbox';
$emptyIconColor = $empty_icon_color ?? 'icon-success';
$emptyTitle = $empty_title ?? 'No records found';
$emptyDesc = $empty_desc ?? 'No data matches the selected criteria.';
$emptyActionsHtml = $empty_actions_html ?? '';
?>
<div class="sa-table-empty-state py-4 text-center">
    <div class="sa-table-empty-icon <?= htmlspecialchars($emptyIconColor, ENT_QUOTES, 'UTF-8') ?> mb-2">
        <i class="<?= htmlspecialchars($emptyIcon, ENT_QUOTES, 'UTF-8') ?>"></i>
    </div>
    <div class="sa-table-empty-title fw-bold text-dark mb-1 font-size-15"><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></div>
    <p class="sa-table-empty-desc text-muted mb-3 font-size-13"><?= $emptyDesc ?></p>
    <?php if ($emptyActionsHtml !== ''): ?>
        <div class="sa-table-empty-actions d-flex flex-wrap justify-content-center gap-2">
            <?= $emptyActionsHtml ?>
        </div>
    <?php endif; ?>
</div>
