<?php
/**
 * views/fee_reports/components/report_filter_shell.php
 * Reusable filter panel shell providing standardized padding, border, and button container.
 */
$formId = $filter_form_id ?? 'reportFilterForm';
$formAction = $filter_form_action ?? 'fee_reports.php';
$formMethod = $filter_form_method ?? 'GET';
$hiddenFields = $filter_hidden_fields ?? [];
$resetUrl = $filter_reset_url ?? 'fee_reports.php';
$resetId = $filter_reset_id ?? 'reportFilterResetBtn';
$resetTitle = $filter_reset_title ?? 'Reset Filters';
$submitTitle = $filter_submit_title ?? 'Apply Filters';
$submitText = $filter_submit_text ?? 'Filter';
$submitId = $filter_submit_id ?? '';
$fieldsHtml = $filter_fields_html ?? '';
?>
<div class="fee-report-filter-panel p-3 rounded-2 bg-white border mb-3 shadow-none">
    <form method="<?= htmlspecialchars($formMethod, ENT_QUOTES, 'UTF-8') ?>" action="<?= htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8') ?>" id="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>" class="fee-report-filter-form" data-ajax-self="1">
        <?php foreach ($hiddenFields as $name => $value): ?>
            <input type="hidden" name="<?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>

        <div class="row g-2 align-items-end">
            <?= $fieldsHtml ?>

            <div class="col-12 col-sm-auto d-flex align-items-end gap-1 ms-auto fee-report-filter-actions mt-2 mt-sm-0">
                <button type="submit" <?= !empty($submitId) ? 'id="' . htmlspecialchars($submitId, ENT_QUOTES, 'UTF-8') . '"' : '' ?> class="btn btn-sm btn-primary rounded-2 px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1.5" title="<?= htmlspecialchars($submitTitle, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fas fa-filter font-size-12"></i>
                    <span><?= htmlspecialchars($submitText, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
                <a href="<?= htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-secondary rounded-2 px-2.5 py-1.5 d-inline-flex align-items-center justify-content-center" id="<?= htmlspecialchars($resetId, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($resetTitle, ENT_QUOTES, 'UTF-8') ?>" data-fee-report-reset data-bs-toggle="tooltip">
                    <i class="fas fa-redo font-size-12"></i>
                </a>
            </div>
        </div>
    </form>
</div>
