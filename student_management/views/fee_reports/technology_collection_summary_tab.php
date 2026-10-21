<?php
if (empty($technology_collection_summary)) return;
$technologySummary = $technology_collection_summary;
$rows = $technologySummary['rows'] ?? [];
$totals = $technologySummary['totals'] ?? [];
$positionFilters = $technologySummary['filters'] ?? $student_position_filters ?? [];
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

$filter_form_id = 'technologyCollectionSummaryFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_hidden_fields = ['report' => 'technology-summary'];
$filter_reset_url = 'fee_reports.php?report=technology-summary';
$filter_reset_id = 'technologyCollectionSummaryResetBtn';
$search_name = 'position_search';
$search_value = $positionFilters['search'] ?? '';
$search_placeholder = 'Search program or a student included in the summary...';
$search_id = 'technologyCollectionSummarySearch';
ob_start();
include __DIR__ . '/components/student_position_filter_fields.php';
$filter_fields_html = ob_get_clean();
include __DIR__ . '/components/report_filter_shell.php';

$report_kpis = [
    ['title' => 'Programs', 'value' => count($rows), 'subtitle' => 'Programs in filtered scope', 'color' => 'primary', 'icon' => 'fas fa-layer-group'],
    ['title' => 'Students', 'value' => (int)($totals['students'] ?? 0), 'subtitle' => 'Students with invoices', 'color' => 'info', 'icon' => 'fas fa-users'],
    ['title' => 'Collected', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['paid_amount'] ?? 0), 2), 'subtitle' => number_format((float)($totals['collection_rate'] ?? 0), 2) . '% overall rate', 'color' => 'success', 'icon' => 'fas fa-chart-line'],
    ['title' => 'Outstanding', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['outstanding_amount'] ?? 0), 2), 'subtitle' => 'Remaining receivable', 'color' => 'danger', 'icon' => 'fas fa-wallet'],
];
include __DIR__ . '/components/report_kpi_grid.php';

ob_start();
?>
<table class="table table-hover align-middle mb-0 fee-report-table w-100 technology-summary-table">
    <thead class="table-light"><tr>
        <th class="ps-3">Program / Technology</th><th class="text-center">Students</th><th class="text-center">Cleared</th><th class="text-center">Outstanding</th>
        <th class="text-end">Net Billed</th><th class="text-end">Concession</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th class="pe-3">Collection Rate</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="9" class="text-center text-muted py-5">No technology summary is available for these filters.</td></tr>
    <?php else: foreach ($rows as $row): ?>
        <tr>
            <td class="ps-3 fw-semibold text-dark" data-label="Program"><?= htmlspecialchars($row['technology_name'], ENT_QUOTES, 'UTF-8') ?></td>
            <td class="text-center" data-label="Students"><?= (int)$row['students'] ?></td>
            <td class="text-center text-success fw-semibold" data-label="Cleared"><?= (int)$row['cleared_students'] ?></td>
            <td class="text-center text-danger fw-semibold" data-label="Outstanding"><?= (int)$row['outstanding_students'] ?></td>
            <td class="text-end" data-label="Net Billed"><?= number_format((float)$row['net_billed'], 2) ?></td>
            <td class="text-end text-warning" data-label="Concession"><?= number_format((float)$row['discount_amount'], 2) ?></td>
            <td class="text-end text-success fw-semibold" data-label="Paid"><?= number_format((float)$row['paid_amount'], 2) ?></td>
            <td class="text-end text-danger fw-bold" data-label="Balance"><?= number_format((float)$row['outstanding_amount'], 2) ?></td>
            <td class="pe-3" data-label="Collection Rate"><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 7px; min-width: 70px"><div class="progress-bar bg-success" style="width: <?= min(100, max(0, (float)$row['collection_rate'])) ?>%"></div></div><span class="small fw-semibold text-nowrap"><?= number_format((float)$row['collection_rate'], 1) ?>%</span></div></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_id = 'technologyCollectionSummaryReport';
$content_shell_class = 'fee-report-table-card technology-collection-summary-report';
$content_shell_header_html = '<div><h6 class="mb-1 fw-bold">Program-wise collection performance</h6><p class="mb-0 text-muted font-size-12">A management roll-up of the same student-level fee position data.</p></div>';
include __DIR__ . '/components/report_content_shell.php';

