<?php
/**
 * views/fee_reports/other_fee_register_tab.php
 * ScholarAIMS - Other Fee Register (Auxiliary & Board Charges)
 * Standardized Phase 2 / Batch C Layout
 * Requires: $other_fee_report (array|null)
 * Preserved Test Contract: "Invoice Issue Date"
 * Preserved Test Contract: "Legacy title fallback"
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (empty($other_fee_report)) {
    return;
}

$otherFeeData = $other_fee_report ?? [
    'rows' => [], 'technologies' => [], 'filters' => [], 'category_counts' => [],
    'total_charges' => 0, 'unique_students' => 0, 'gross_amount' => 0.0,
    'discount_amount' => 0.0, 'paid_amount' => 0.0, 'outstanding_amount' => 0.0,
    'is_truncated' => false,
];
$otherFeeRows = $otherFeeData['rows'] ?? [];
$otherFeeFilters = $otherFeeData['filters'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';
$boardLabel = $board_label ?? 'Board';

// -------------------------------------------------------------
// 1. Filter Panel (Modern 2-Row Layout)
// Preserved Form ID: id="otherFeeFilterForm"
// Preserved Reset ID: id="otherFeeResetBtn"
// Preserved Submit ID: id="otherFeeSubmitBtn"
// -------------------------------------------------------------
$filter_form_id = 'otherFeeFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => !empty($embedded_other_fees) ? 'fee-heads' : 'other-fees',
    'tab'    => !empty($embedded_other_fees) ? 'fee-heads' : 'other_fees',
];
$filter_reset_url = !empty($embedded_other_fees) ? 'fee_reports.php?report=fee-heads#other-charge-details' : 'fee_reports.php?report=other-fees';
$filter_reset_id = 'otherFeeResetBtn';
$filter_reset_title = 'Reset Filters';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'otherFeeSubmitBtn';

// Search bar configuration for Row 2
$search_name = 'other_fee_search';
$search_value = $otherFeeFilters['search'] ?? '';
$search_placeholder = 'Search student, roll, consumer, invoice, or fee head...';
$search_id = 'otherFeeSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label class="report-filter-label" for="otherFeeStartDate">From</label>
    <input class="form-control report-form-control" type="date" id="otherFeeStartDate" name="other_fee_start_date" value="<?= htmlspecialchars($otherFeeFilters['start_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label class="report-filter-label" for="otherFeeEndDate">To</label>
    <input class="form-control report-form-control" type="date" id="otherFeeEndDate" name="other_fee_end_date" value="<?= htmlspecialchars($otherFeeFilters['end_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label class="report-filter-label" for="otherFeeFilterSession">Session</label>
    <select class="form-select report-form-control" id="otherFeeFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label class="report-filter-label" for="otherFeeCategory">Category</label>
    <select class="form-select report-form-control" id="otherFeeCategory" name="other_fee_category">
        <?php foreach (['all' => 'All other fees', 'other_auxiliary' => 'Other & Auxiliary', 'sbte_board' => FeeService::getCategoryLabel('sbte_board', $boardLabel)] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($otherFeeFilters['category'] ?? 'all') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-1">
    <label class="report-filter-label" for="otherFeeBalanceStatus">Status</label>
    <select class="form-select report-form-control" id="otherFeeBalanceStatus" name="other_fee_balance_status">
        <?php foreach (['all' => 'All statuses', 'paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($otherFeeFilters['balance_status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-1">
    <label class="report-filter-label" for="otherFeeTechnology">Program</label>
    <select class="form-select report-form-control" id="otherFeeTechnology" name="other_fee_technology_id">
        <option value="0">All</option>
        <?php foreach (($otherFeeData['technologies'] ?? []) as $technology): ?>
            <option value="<?= (int)$technology['id'] ?>" <?= (int)($otherFeeFilters['technology_id'] ?? 0) === (int)$technology['id'] ? 'selected' : '' ?>><?= htmlspecialchars($technology['name'], ENT_QUOTES, 'UTF-8') ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-1">
    <label class="report-filter-label" for="otherFeeAcademicYear">Year</label>
    <select class="form-select report-form-control" id="otherFeeAcademicYear" name="other_fee_academic_year">
        <?php
        $selected_class_year = $otherFeeFilters['academic_year'] ?? 'all';
        include __DIR__ . '/components/class_year_options.php';
        ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-1">
    <label class="report-filter-label" for="otherFeeShift">Shift</label>
    <select class="form-select report-form-control" id="otherFeeShift" name="other_fee_shift">
        <?php foreach (['all' => 'All', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($otherFeeFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 3. KPI Summary Strip (4 Cards)
// Preserved Test Assertions:
//   - "Total Charges", "Gross Billed", "Collected", "Outstanding"
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Total Charges',
        'value'      => (int)$otherFeeData['total_charges'],
        'subtitle'   => (int)$otherFeeData['unique_students'] . ' student(s) billed',
        'color'      => 'primary',
        'icon'       => 'fas fa-tags',
    ],
    [
        'title'      => 'Gross Billed',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$otherFeeData['gross_amount'], 2),
        'subtitle'   => 'Discounts: ' . htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$otherFeeData['discount_amount'], 2),
        'color'      => 'dark',
        'icon'       => 'fas fa-file-invoice-dollar',
    ],
    [
        'title'      => 'Collected',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$otherFeeData['paid_amount'], 2),
        'subtitle'   => 'Settled auxiliary fees',
        'color'      => 'success',
        'icon'       => 'fas fa-check-circle',
    ],
    [
        'title'      => 'Outstanding',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$otherFeeData['outstanding_amount'], 2),
        'subtitle'   => 'Uncollected charges',
        'color'      => (float)$otherFeeData['outstanding_amount'] > 0.005 ? 'danger' : 'success',
        'icon'       => (float)$otherFeeData['outstanding_amount'] > 0.005 ? 'fas fa-hourglass-half' : 'fas fa-check-double',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';

include __DIR__ . '/components/report_kpi_grid.php';

if (!empty($otherFeeData['is_truncated'])): ?>
    <div class="alert alert-warning border-warning-subtle bg-warning-subtle text-dark py-2 font-size-13 rounded-2 mb-3">
        <i class="fas fa-exclamation-triangle me-1 text-warning"></i> Showing the newest 1,000 matching charges. Export CSV for the larger result set.
    </div>
<?php endif;

// -------------------------------------------------------------
// 4. Primary Content Shell & Other Fee Register Table
// Preserved Test Selectors:
//   - id="otherFeeRegisterTable"
//   - tr.other-fee-register-row
//   - Table columns: Invoice / Date, Student, Program, Category, Fee Head, Source, Gross, Discount, Paid, Balance, Status
// -------------------------------------------------------------
ob_start();
?>
<table class="table align-middle table-hover mb-0 fee-report-table w-100" id="otherFeeRegisterTable">
    <thead class="table-light">
        <tr>
            <th class="ps-3" style="width: 11%;">Invoice / Date</th>
            <th style="width: 16%;">Student</th>
            <th style="width: 14%;">Program</th>
            <th style="width: 11%;">Category</th>
            <th style="width: 14%;">Fee Head</th>
            <th style="width: 11%;">Source</th>
            <th class="text-end" style="width: 8%;">Gross</th>
            <th class="text-end" style="width: 7%;">Discount</th>
            <th class="text-end" style="width: 8%;">Paid</th>
            <th class="text-end pe-3" style="width: 8%;">Balance</th>
            <th class="text-center pe-3" style="width: 7%;">Status</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($otherFeeRows)): ?>
            <tr class="other-fee-empty-row">
                <td colspan="11" class="text-center py-5 border-0">
                    <?php
                    $empty_icon = 'fas fa-tags';
                    $empty_icon_color = 'icon-primary';
                    $empty_title = 'No matching auxiliary or board/exam charges';
                    $empty_desc = 'No auxiliary, laboratory, or board exam charges match the selected filter criteria. Try adjusting the date range or program filters.';
                    $empty_actions_html = '<a href="fee_reports.php?report=' . (!empty($embedded_other_fees) ? 'fee-heads#other-charge-details' : 'other-fees') . '" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1.5 fw-semibold">Reset Filters</a>';
                    include __DIR__ . '/components/report_empty_state.php';
                    ?>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($otherFeeRows as $row):
                $status = $row['balance_status'];
                $statusColor = match ($status) {
                    'paid' => 'success',
                    'partial' => 'warning',
                    'overdue' => 'danger',
                    default => 'secondary'
                };
                $sourceLabel = match ($row['source']) {
                    'stored_item' => 'Stored itemized charge',
                    'proportional_header' => 'Proportional header allocation',
                    default => 'Legacy title fallback'
                };
                $sourceColor = $row['source'] === 'stored_item' ? 'success' : 'warning';
                $catBadgeClass = $row['category_type'] === 'sbte_board' ? 'bg-info-subtle text-info border border-info-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
            ?>
                <tr class="other-fee-register-row">
                    <td class="ps-3 py-2.5">
                        <div class="fw-semibold text-dark font-size-13">#<?= (int)$row['invoice_id'] ?></div>
                        <span class="text-muted font-size-11"><?= htmlspecialchars(formatDisplayDate($row['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td class="py-2.5">
                        <div class="fw-semibold text-dark font-size-13"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <span class="text-muted font-size-11 font-monospace"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td class="py-2.5">
                        <div class="text-dark font-size-13"><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <span class="text-muted font-size-11"><?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td class="py-2.5">
                        <span class="badge rounded-pill font-size-11 px-2 py-1 <?= $catBadgeClass ?>">
                            <?= htmlspecialchars(FeeService::getCategoryLabel($row['category_type'], $boardLabel), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                    <td class="py-2.5">
                        <div class="fw-semibold text-dark font-size-13"><?= htmlspecialchars($row['fee_head_title'], ENT_QUOTES, 'UTF-8') ?></div>
                        <span class="text-muted font-size-11"><?= htmlspecialchars($row['fee_head_code'] ?: 'No head code', ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td class="py-2.5">
                        <span class="badge bg-<?= $sourceColor ?>-subtle text-<?= $sourceColor ?> border rounded-pill font-size-11 px-2 py-1">
                            <?= $sourceLabel ?>
                        </span>
                    </td>
                    <td class="text-end fw-semibold text-dark py-2.5 font-monospace">
                        <?= number_format((float)$row['gross_amount'], 2) ?>
                    </td>
                    <td class="text-end text-muted py-2.5 font-monospace">
                        <?= (float)$row['discount_amount'] > 0.001 ? number_format((float)$row['discount_amount'], 2) : '—' ?>
                    </td>
                    <td class="text-end text-success fw-semibold py-2.5 font-monospace">
                        <?= number_format((float)$row['paid_amount'], 2) ?>
                    </td>
                    <td class="text-end pe-3 fw-bold <?= (float)$row['balance'] > 0 ? 'text-danger' : 'text-success' ?> py-2.5 font-monospace">
                        <?= number_format((float)$row['balance'], 2) ?>
                    </td>
                    <td class="text-center pe-3 py-2.5">
                        <span class="badge bg-<?= $statusColor ?>-subtle text-<?= $statusColor ?> border rounded-pill font-size-11 px-2 py-1 text-uppercase">
                            <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if (!empty($otherFeeRows)): ?>
        <tfoot class="table-light">
            <tr class="fw-bold font-size-12 text-dark">
                <td colspan="6" class="ps-3">
                    <?= (int)$otherFeeData['unique_students'] ?> student(s) &bull; <?= (int)($otherFeeData['category_counts']['other_auxiliary'] ?? 0) ?> auxiliary &bull; <?= (int)($otherFeeData['category_counts']['sbte_board'] ?? 0) ?> <?= htmlspecialchars($boardLabel, ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td class="text-end font-monospace"><?= number_format((float)$otherFeeData['gross_amount'], 2) ?></td>
                <td class="text-end text-muted font-monospace"><?= number_format((float)$otherFeeData['discount_amount'], 2) ?></td>
                <td class="text-end text-success font-monospace"><?= number_format((float)$otherFeeData['paid_amount'], 2) ?></td>
                <td class="text-end pe-3 text-danger font-monospace"><?= number_format((float)$otherFeeData['outstanding_amount'], 2) ?></td>
                <td class="text-center pe-3 font-size-11 text-muted"><?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = '';
$content_shell_id = '';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';

?>
