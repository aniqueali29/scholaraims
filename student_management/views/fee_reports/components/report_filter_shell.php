<?php
/**
 * views/fee_reports/components/report_filter_shell.php
 * Modern Filter Card Shell for all Fee Report views.
 */
$formId = $filter_form_id ?? 'reportFilterForm';
$formAction = $filter_form_action ?? 'fee_reports.php';
$formMethod = $filter_form_method ?? 'GET';
$hiddenFields = $filter_hidden_fields ?? [];
if (!isset($hiddenFields['session_id']) && !empty($selected_session_val) && !str_contains((string)($filter_fields_html ?? ''), 'name="session_id"')) {
    $hiddenFields['session_id'] = $selected_session_val;
}
$resetUrl = $filter_reset_url ?? 'fee_reports.php';
$resetId = $filter_reset_id ?? 'reportFilterResetBtn';
$resetTitle = $filter_reset_title ?? 'Reset Filters';
$submitTitle = $filter_submit_title ?? 'Apply Filters';
$submitText = $filter_submit_text ?? 'Filter';
$submitId = $filter_submit_id ?? '';
$fieldsHtml = $filter_fields_html ?? '';

// Check if search row is provided
$searchField = $filter_search_name ?? $search_name ?? null;
$searchVal = $filter_search_value ?? $search_value ?? '';
$searchPlaceholder = $filter_search_placeholder ?? $search_placeholder ?? 'Search records...';
$searchId = $filter_search_id ?? $search_id ?? '';
$hasSecondaryRow = !empty($searchField) || !empty($filter_has_secondary_row);
?>
<div class="fee-report-filter-panel fee-report-filter-card mb-4">
    <form method="<?= htmlspecialchars($formMethod, ENT_QUOTES, 'UTF-8') ?>" action="<?= htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8') ?>" id="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>" class="fee-report-filter-form" data-ajax-self="1">
        <?php foreach ($hiddenFields as $name => $value): ?>
            <input type="hidden" name="<?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>

        <!-- Row 1: Filter Dropdowns and Pickers -->
        <div class="row g-2.5 align-items-end mb-2">
            <?= $fieldsHtml ?>

            <?php if (!$hasSecondaryRow): ?>
            <div class="col-12 col-sm-auto d-flex align-items-end gap-2 ms-auto mt-2 mt-sm-0">
                <button type="submit" <?= !empty($submitId) ? 'id="' . htmlspecialchars($submitId, ENT_QUOTES, 'UTF-8') . '"' : '' ?> class="btn report-btn-filter text-nowrap" title="<?= htmlspecialchars($submitTitle, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fas fa-filter font-size-12 me-1.5"></i>
                    <span><?= htmlspecialchars($submitText, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
                <a href="<?= htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn report-btn-reset text-nowrap" id="<?= htmlspecialchars($resetId, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($resetTitle, ENT_QUOTES, 'UTF-8') ?>" data-fee-report-reset>
                    <i class="fas fa-redo font-size-12 me-1"></i>
                    <span>Reset</span>
                </a>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($hasSecondaryRow): ?>
        <!-- Row 2: Full-width Search Bar + Filter & Reset Buttons -->
        <div class="report-filter-row-secondary d-flex flex-wrap align-items-center gap-2">
            <div class="report-search-box flex-grow-1">
                <i class="fas fa-search"></i>
                <input type="text" class="report-search-input" name="<?= htmlspecialchars((string)$searchField, ENT_QUOTES, 'UTF-8') ?>" id="<?= htmlspecialchars((string)$searchId, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= htmlspecialchars((string)$searchPlaceholder, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string)$searchVal, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <button type="submit" <?= !empty($submitId) ? 'id="' . htmlspecialchars($submitId, ENT_QUOTES, 'UTF-8') . '"' : '' ?> class="btn report-btn-filter text-nowrap" title="<?= htmlspecialchars($submitTitle, ENT_QUOTES, 'UTF-8') ?>">
                <i class="fas fa-filter font-size-12 me-1.5"></i>
                <span><?= htmlspecialchars($submitText, ENT_QUOTES, 'UTF-8') ?></span>
            </button>
            <a href="<?= htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn report-btn-reset text-nowrap" id="<?= htmlspecialchars($resetId, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($resetTitle, ENT_QUOTES, 'UTF-8') ?>" data-fee-report-reset>
                <i class="fas fa-redo font-size-12 me-1"></i>
                <span>Reset</span>
            </a>
        </div>
        <?php endif; ?>
    </form>
</div>
