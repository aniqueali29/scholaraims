<?php
/**
 * View Partial: Print-ready invoice report canvas.
 *
 * Variables expected:
 * - $institution_name (string)
 * - $doc_title (string)
 * - $doc_subtitle (string)
 * - $institution_logo (string)
 * - $pdf_columns (array)
 * - $summary_cards (array)
 * - $rows (array)
 * - $metrics (array)
 * - $filters (array)
 * - $report_details (array)
 * - $signature_labels (array)
 */

$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$money = static fn($value): string => 'Rs. ' . number_format((float)$value, 2);
$statusClass = static function ($status): string {
    $status = strtolower((string)($status ?: 'unpaid'));
    return preg_replace('/[^a-z0-9_-]/', '', $status) ?: 'unpaid';
};
$columnClass = static function (array $column): string {
    $key = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($column['key'] ?? '')));
    return $key !== '' ? ' col-' . $key : '';
};
$formatCell = static function (array $row, array $column) use ($e, $money, $statusClass): string {
    $key = $column['key'] ?? '';
    $type = $column['type'] ?? 'text';
    $value = $row[$key] ?? '';

    if ($type === 'currency') {
        return $e($money($value));
    }
    if ($type === 'date') {
        return $e(!empty($value) ? date('M d, Y', strtotime((string)$value)) : 'N/A');
    }
    if ($type === 'datetime') {
        return $e(!empty($value) ? date('M d, Y h:i A', strtotime((string)$value)) : 'N/A');
    }
    if ($type === 'status') {
        $status = strtolower((string)($value ?: 'unpaid'));
        $class = $e($statusClass($status));
        return '<span class="preview-status-pill status-' . $class . '">' . $e(strtoupper($status)) . '</span>';
    }
    if ($key === 'payment_method') {
        return $e(ucwords(str_replace('_', ' ', (string)$value)));
    }
    if ($key === 'id' && $value !== '') {
        return '#' . $e($value);
    }
    return $e($value !== '' ? $value : 'N/A');
};
$reportColumns = !empty($pdf_columns) ? $pdf_columns : $columns;
$isWorkflowReport = ($previewSourceClass ?? '') === 'admission_workflow';
?>
<div class="doc-scale-wrapper" id="docScaleWrapper">
    <article class="doc-paper-sheet invoice-report-sheet">
        <header class="invoice-report-header">
            <div class="report-brand">
                <?php if (!empty($institution_logo)): ?>
                    <img src="<?= $e($institution_logo) ?>" alt="<?= $e($institution_name) ?> logo" class="report-logo">
                <?php endif; ?>
                <div>
                    <p class="report-kicker">ScholarAIMS Reports</p>
                    <h1 class="report-title"><?= $e($institution_name) ?></h1>
                    <p><?= $e($doc_title) ?> &middot; <?= $e($doc_subtitle) ?></p>
                </div>
            </div>
            <div class="report-meta">
                <span>Generated</span>
                <strong><?= date('d M Y, h:i A') ?></strong>
                <?php if (!empty($filters['f_status']) && $filters['f_status'] !== 'all'): ?>
                    <span>Status</span>
                    <strong><?= $e(ucfirst((string)$filters['f_status'])) ?></strong>
                <?php endif; ?>
                <?php if (!empty($filters['q_inv'])): ?>
                    <span>Search</span>
                    <strong><?= $e($filters['q_inv']) ?></strong>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!empty($report_details)): ?>
            <section class="report-detail-grid" aria-label="Report context">
                <?php foreach ($report_details as $detail): ?>
                    <div><span><?= $e($detail['label'] ?? '') ?></span><strong><?= $e($detail['value'] ?? '') ?></strong></div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="report-summary-grid" aria-label="Report summary">
            <?php foreach ($summary_cards as $card): ?>
                <div>
                    <span><?= $e($card['label'] ?? '') ?></span>
                    <strong class="<?= $e($card['class'] ?? '') ?>"><?= $e($card['value'] ?? '') ?></strong>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="report-table-card">
            <table class="invoice-report-table">
                <thead>
                    <tr>
                        <th class="col-narrow">#</th>
                        <?php foreach ($reportColumns as $column): ?>
                            <th class="<?= (($column['type'] ?? '') === 'currency') ? 'num' : '' ?><?= $e($columnClass($column)) ?>"><?= $e($column['label'] ?? '') ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= count($reportColumns) + 1 ?>" class="report-empty"><?= $e($empty_message ?? 'No records found for these filters.') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $index => $inv): ?>
                            <tr<?= strtolower(trim((string)($inv['row_type'] ?? ''))) === 'overall total' ? ' class="report-overall-total"' : '' ?>>
                                <td class="col-narrow"><?= $index + 1 ?></td>
                                <?php foreach ($reportColumns as $column): ?>
                                    <td class="<?= (($column['type'] ?? '') === 'currency') ? 'num' : '' ?><?= $e($columnClass($column)) ?>"><?= $formatCell($inv, $column) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <?php if (!empty($signature_labels)): ?>
            <section class="report-signatures" aria-label="Report approvals">
                <?php foreach ($signature_labels as $label): ?>
                    <div><span></span><strong><?= $e($label) ?></strong></div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <footer class="invoice-report-footer">
            <span>Verified report generated by ScholarAIMS ERP.</span>
            <span><?= $isWorkflowReport ? 'Multi-page operational report' : 'Page 1 of 1' ?></span>
        </footer>
    </article>
</div>
