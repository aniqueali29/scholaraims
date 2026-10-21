<?php
/**
 * ScholarAIMS - Fee Heads & Category Analytics Tab View Partial
 * Standardized Phase 2 / Batch C Layout
 * Preserved Test Contract: "Date Basis: Invoice Issue Date (<code>i.created_at</code>)"
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$summary = $fee_heads_summary ?? [
    'total_categories'   => 0,
    'total_invoices'     => 0,
    'total_billed'       => 0.0,
    'total_discount'     => 0.0,
    'net_billed'         => 0.0,
    'total_paid'         => 0.0,
    'total_balance'      => 0.0,
    'collection_rate'    => 0.0,
    'tuition_billed'     => 0.0,
    'other_billed'       => 0.0,
    'sbte_billed'        => 0.0,
    'is_line_itemized'   => false,
];

$titles = $invoice_titles ?? [];
$boardLabel = $board_label ?? 'Board';
$currSymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

$isLineItemizedVal = $summary['is_line_itemized'] ?? false;
$isMixedVal = ($isLineItemizedVal === 'mixed');
$isItemizedVal = ($isLineItemizedVal === true || $isLineItemizedVal === 1 || $isLineItemizedVal === '1');

// -------------------------------------------------------------
// 1. Filter Panel (Standard 2-Row Filter Card Shell)
// -------------------------------------------------------------
$filter_form_id = 'feeHeadsFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'fee-heads',
    'tab'    => 'fee-heads',
];
$filter_reset_url = 'fee_reports.php?report=fee-heads';
$filter_reset_id = 'feeHeadsResetBtn';
$filter_reset_title = 'Reset Filters';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'feeHeadsFilterSubmitBtn';

$selected_category = $_GET['category'] ?? $_GET['fee_heads_category'] ?? 'all';

// Search bar configuration for Row 2
$search_name = 'fee_heads_search';
$search_value = $_GET['fee_heads_search'] ?? $_GET['search'] ?? '';
$search_placeholder = 'Search fee head title, invoice description, or category...';
$search_id = 'feeHeadsFilterSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label for="feeHeadsFilterStartDate" class="report-filter-label">From Date</label>
    <input type="date" class="form-control report-form-control" id="feeHeadsFilterStartDate" name="start_date" value="<?= htmlspecialchars($start_date ?? date('Y-m-01'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label for="feeHeadsFilterEndDate" class="report-filter-label">To Date</label>
    <input type="date" class="form-control report-form-control" id="feeHeadsFilterEndDate" name="end_date" value="<?= htmlspecialchars($end_date ?? date('Y-m-t'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-4">
    <label for="feeHeadsFilterSession" class="report-filter-label">Academic Session</label>
    <select class="form-select report-form-control" id="feeHeadsFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-4">
    <label for="feeHeadsFilterCategory" class="report-filter-label">Classification Category</label>
    <select class="form-select report-form-control" id="feeHeadsFilterCategory" name="category">
        <option value="all" <?= $selected_category === 'all' ? 'selected' : '' ?>>All Classifications</option>
        <option value="tuition_academic" <?= $selected_category === 'tuition_academic' ? 'selected' : '' ?>>Tuition &amp; Academic</option>
        <option value="other_auxiliary" <?= $selected_category === 'other_auxiliary' ? 'selected' : '' ?>>Other &amp; Auxiliary</option>
        <option value="sbte_board" <?= $selected_category === 'sbte_board' ? 'selected' : '' ?>><?= htmlspecialchars($boardLabel, ENT_QUOTES, 'UTF-8') ?> Exam Fees</option>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 2. Informative Basis & Itemization Notice Banner
// Preserved Selectors & Test Assertions:
//   - .alert-info
//   - "Reporting Basis"
//   - "fee_invoices.title"
// -------------------------------------------------------------
?>
<div class="alert alert-info border-info-subtle bg-info-subtle text-dark rounded-3 d-flex align-items-start gap-3 p-3 mb-3">
    <div class="font-size-20 text-info mt-1">
        <i class="fas <?= $isItemizedVal ? 'fa-check-circle text-success' : ($isMixedVal ? 'fa-balance-scale text-warning' : 'fa-info-circle text-info') ?>"></i>
    </div>
    <div class="font-size-13 flex-grow-1">
        <div class="fw-bold mb-1 d-flex flex-wrap align-items-center gap-2">
            <span>Reporting Basis &amp; Fee-Head Itemization Scope:</span>
            <?php if ($isItemizedVal): ?>
                <span class="badge bg-success text-white font-size-11 px-2.5 py-1 rounded-pill">
                    <i class="fas fa-check-double me-1"></i>Relational Ledger (Itemized)
                </span>
            <?php elseif ($isMixedVal): ?>
                <span class="badge bg-warning text-dark font-size-11 px-2.5 py-1 rounded-pill">
                    <i class="fas fa-layer-group me-1"></i>Mixed Basis (Items &amp; Titles)
                </span>
            <?php else: ?>
                <span class="badge bg-light text-dark border font-size-11 px-2.5 py-1 rounded-pill">
                    <i class="fas fa-tag me-1 text-info"></i>Invoice-Title Fallback
                </span>
            <?php endif; ?>
        </div>
        <div class="text-secondary mb-1">
            <strong>Billing Basis:</strong> Summarizes invoices created between <strong><?= htmlspecialchars(formatDisplayDate($start_date ?? null), ENT_QUOTES, 'UTF-8') ?></strong> and <strong><?= htmlspecialchars(formatDisplayDate($end_date ?? null), ENT_QUOTES, 'UTF-8') ?></strong>. Paid amounts reflect lifetime captured payments received to date against these period invoices.
        </div>
        <div class="text-muted font-size-12">
            <?php if ($isItemizedVal): ?>
                <i class="fas fa-shield-alt me-1 text-success"></i> Categorization is sourced from normalized line-item ledger records (<code>fee_invoice_items</code>), with graceful fallback to <code>fee_invoices.title</code> when items are not present.
            <?php elseif ($isMixedVal): ?>
                <i class="fas fa-shield-alt me-1 text-warning"></i> Report includes both itemized ledger vouchers (<code>fee_invoice_items</code>) and historical legacy vouchers classified via invoice titles (<code>fee_invoices.title</code>).
            <?php else: ?>
                <i class="fas fa-shield-alt me-1 text-info"></i> Categorization is currently structured on invoice-level fee heads (<code>fee_invoices.title</code>). Line-item relational ledger itemization per voucher (<code>fee_invoice_items</code>) is active for itemized invoices.
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
// -------------------------------------------------------------
// 3. KPI Summary Strip (4 Cards)
// Preserved Test Assertions:
//   - .fee-head-stat-box count = 4
//   - "Fee Heads Active", "Total Net Billed", "Paid to Date", "Outstanding Balance"
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Fee Heads Active',
        'value_html' => (int)$summary['total_categories'] . ' <span class="font-size-13 text-muted fw-normal">Categories</span>',
        'subtitle'   => (int)$summary['total_invoices'] . ' total invoices issued',
        'color'      => 'primary',
        'icon'       => 'fas fa-tags',
    ],
    [
        'title'      => 'Total Net Billed',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($summary['net_billed'], 2),
        'subtitle'   => 'Gross: ' . htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($summary['total_billed'], 2) . ' | Disc: ' . htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($summary['total_discount'], 2),
        'color'      => 'dark',
        'icon'       => 'fas fa-file-invoice-dollar',
    ],
    [
        'title'      => 'Paid to Date',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($summary['total_paid'], 2),
        'subtitle'   => 'Settled against period billing',
        'color'      => 'success',
        'icon'       => 'fas fa-hand-holding-usd',
    ],
    [
        'title'      => 'Outstanding Balance',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($summary['total_balance'], 2),
        'subtitle'   => 'Recovery Rate: ' . number_format($summary['collection_rate'], 1) . '%',
        'color'      => $summary['total_balance'] > 0.005 ? 'danger' : 'success',
        'icon'       => $summary['total_balance'] > 0.005 ? 'fas fa-exclamation-circle' : 'fas fa-check-circle',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';
$kpi_card_class = 'fee-head-stat-box';

include __DIR__ . '/components/report_kpi_grid.php';

// -------------------------------------------------------------
// 4. Quick Classification Filter Pills Panel
// Preserved Test Selectors:
//   - .fee-head-filter-btn
//   - data-filter="all", "tuition_academic", "other_auxiliary", "sbte_board"
//   - #feeHeadsShowingText
// -------------------------------------------------------------
?>
<div class="p-3 rounded-2 bg-white border mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3 shadow-none">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
            <i class="fas fa-filter me-1 text-muted"></i>Classification:
        </span>
        <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill active fee-head-filter-btn" data-filter="all" data-filter-type="all" data-fee-heads-filter="all">
            All Categories <span class="badge bg-secondary-subtle text-secondary rounded-pill ms-1"><?= count($titles) ?></span>
        </button>
        <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill fee-head-filter-btn" data-filter="tuition_academic" data-filter-type="tuition_academic" data-fee-heads-filter="tuition_academic">
            <i class="fas fa-graduation-cap text-primary me-1"></i> <?= htmlspecialchars(FeeService::getCategoryLabel('tuition_academic'), ENT_QUOTES, 'UTF-8') ?>
        </button>
        <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill fee-head-filter-btn" data-filter="other_auxiliary" data-filter-type="other_auxiliary" data-fee-heads-filter="other_auxiliary">
            <i class="fas fa-puzzle-piece text-warning me-1"></i> <?= htmlspecialchars(FeeService::getCategoryLabel('other_auxiliary'), ENT_QUOTES, 'UTF-8') ?>
        </button>
        <button type="button" class="btn btn-sm btn-white border px-3 py-1 rounded-pill fee-head-filter-btn" data-filter="sbte_board" data-filter-type="sbte_board" data-fee-heads-filter="sbte_board">
            <i class="fas fa-user-graduate text-info me-1"></i> <?= htmlspecialchars(FeeService::getCategoryLabel('sbte_board', $boardLabel), ENT_QUOTES, 'UTF-8') ?>
        </button>
    </div>
    <div class="font-size-12 text-muted" id="feeHeadsShowingText">
        Showing <?= count($titles) ?> fee heads
    </div>
</div>

<?php
// -------------------------------------------------------------
// 5. Primary Content Shell & Fee Heads Table
// Preserved Test Selectors:
//   - id="feeHeadsTable"
//   - tr.fee-heads-empty-row
//   - Header columns: FEE HEAD / INVOICE TITLE, TYPE, INVOICES, GROSS BILLED (PKR), DISCOUNTS (PKR), NET BILLED (PKR), PAID TO DATE (PKR), OUTSTANDING (PKR), COLLECTION RATE
//   - "Stored Itemized Head" & "Approximate (Legacy Title Fallback)" badges
// -------------------------------------------------------------
ob_start();
?>
<table class="table align-middle table-hover mb-0 fee-report-table w-100" id="feeHeadsTable">
    <thead class="table-light">
        <tr>
            <th class="ps-3 fee-head-title-col" style="width: 18%;">FEE HEAD / INVOICE TITLE</th>
            <th class="text-center" style="width: 12%;">TYPE</th>
            <th class="text-center" style="width: 7%;">INVOICES</th>
            <th class="text-end" style="width: 11%;">GROSS BILLED (PKR)</th>
            <th class="text-end" style="width: 9%;">DISCOUNTS (PKR)</th>
            <th class="text-end" style="width: 11%;">NET BILLED (PKR)</th>
            <th class="text-end" style="width: 11%;">PAID TO DATE (PKR)</th>
            <th class="text-end" style="width: 11%;">OUTSTANDING (PKR)</th>
            <th class="text-center" style="width: 5%;">COLLECTION RATE</th>
            <th class="text-center pe-3" style="width: 5%;">STATUS</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($titles)): ?>
            <tr class="fee-heads-empty-row">
                <td colspan="10" class="text-center py-5 border-0">
                    <?php
                    $empty_icon = 'fas fa-layer-group';
                    $empty_icon_color = 'icon-warning';
                    $empty_title = 'No Fee Head Records Found';
                    $empty_desc = 'No invoices or fee categories were generated in the selected period (' . htmlspecialchars(formatDisplayDate($start_date ?? null), ENT_QUOTES, 'UTF-8') . ' &ndash; ' . htmlspecialchars(formatDisplayDate($end_date ?? null), ENT_QUOTES, 'UTF-8') . '). Select a different reporting period to analyze fee heads.';
                    $empty_actions_html = '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" data-empty-filter="this_year"><i class="fas fa-calendar-alt me-1"></i> View Full Year</button>';
                    include __DIR__ . '/components/report_empty_state.php';
                    ?>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($titles as $it):
                $isSettled = ($it['balance'] <= 0.005);
                $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                if ($it['category_type'] === 'sbte_board') {
                    $badgeClass = 'bg-info-subtle text-info border border-info-subtle';
                } elseif ($it['category_type'] === 'other_auxiliary') {
                    $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                }
            ?>
                <tr data-category-type="<?= htmlspecialchars($it['category_type'], ENT_QUOTES, 'UTF-8') ?>">
                    <td class="ps-3 py-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="fee-recon-stat-icon bg-light text-secondary border flex-shrink-0" style="width: 32px; height: 32px; font-size: 0.85rem;">
                                <i class="fas fa-<?= htmlspecialchars($it['category_icon'] ?? 'tag', ENT_QUOTES, 'UTF-8') ?>"></i>
                            </div>
                            <div class="fee-head-title-col">
                                <span class="fw-bold text-dark font-size-13 d-block text-wrap">
                                    <?= htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <span class="font-size-11 <?= !empty($it['is_itemized']) ? 'text-success' : 'text-muted' ?>">
                                    <?php if (!empty($it['is_itemized'])): ?>
                                        <i class="fas fa-check-circle text-success me-1"></i>Stored Itemized Head
                                    <?php else: ?>
                                        <i class="fas fa-info-circle text-secondary me-1"></i>Approximate (Legacy Title Fallback)
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </td>
                    <td class="text-center py-3">
                        <span class="badge rounded-pill font-size-11 px-2 py-1 <?= $badgeClass ?>">
                            <?= htmlspecialchars($it['category_label'] ?? FeeService::getCategoryLabel($it['category_type'] ?? '', $boardLabel), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                    <td class="text-center py-3">
                        <span class="badge bg-light text-dark border rounded-pill font-size-12 px-2 py-1">
                            <?= (int)$it['count'] ?>
                        </span>
                    </td>
                    <td class="text-end py-3 text-muted fw-semibold">
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($it['total_billed'], 2) ?>
                    </td>
                    <td class="text-end py-3 text-muted">
                        <?= $it['total_discount'] > 0.001 ? (htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($it['total_discount'], 2)) : '—' ?>
                    </td>
                    <td class="text-end py-3 fw-bold text-dark">
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($it['net_billed'], 2) ?>
                    </td>
                    <td class="text-end py-3 text-success fw-bold">
                        <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($it['total_paid'], 2) ?>
                    </td>
                    <td class="text-end py-3">
                        <?php if ($isSettled): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-11 px-2 py-1">
                                <i class="fas fa-check me-1"></i>Settled
                            </span>
                        <?php else: ?>
                            <span class="text-danger fw-bold">
                                <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($it['balance'], 2) ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center py-3">
                        <div class="d-flex align-items-center justify-content-center gap-1">
                            <div class="progress flex-grow-1" style="height: 5px; background-color: #f1f5f9; border-radius: 3px; max-width: 45px;">
                                <div class="progress-bar <?= $it['collection_rate'] >= 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar" style="width: <?= min(100, max(0, $it['collection_rate'])) ?>%;" aria-valuenow="<?= round($it['collection_rate']) ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                            <span class="font-size-11 fw-semibold text-dark">
                                <?= number_format($it['collection_rate'], 1) ?>%
                            </span>
                        </div>
                    </td>
                    <td class="text-center pe-3 py-3">
                        <?php if ($isSettled): ?>
                            <span class="badge bg-success text-white rounded-pill font-size-11 px-3 py-1">
                                Fully Paid
                            </span>
                        <?php elseif ($it['total_paid'] > 0.001): ?>
                            <span class="badge bg-warning text-dark rounded-pill font-size-11 px-3 py-1">
                                Partial (<?= number_format($it['collection_rate'], 0) ?>%)
                            </span>
                        <?php else: ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill font-size-11 px-3 py-1">
                                Unpaid
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = '';
$content_shell_id = '';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';
?>

<!-- Filter Empty State Card (Shown when classification filter yields 0 matches) -->
<div id="feeHeadsFilterEmptyCard" class="sa-table-empty-screen-wrap border rounded-2 bg-white mb-3 shadow-none" style="display: none;">
    <?php
    $empty_icon = 'fas fa-tags';
    $empty_icon_color = 'icon-primary';
    $empty_title = 'No Fee Heads in Selected Category';
    $empty_desc = 'No billed invoice fee heads match the <strong id="feeHeadsEmptyCategoryName" class="text-dark">selected</strong> classification for this reporting period.';
    $empty_actions_html = '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3.5 py-1.5 fw-semibold" id="feeHeadsResetFilterBtn">Show All Categories</button>';
    include __DIR__ . '/components/report_empty_state.php';
    ?>
</div>

<?php
$otherFeeFilters = $other_fee_report['filters'] ?? $other_fee_filters ?? [];
$otherFeeExportController = $feeReportsExportController ?? (getAppBaseUrl() . 'student_management/fee_reports.php');
$otherFeeExportUrl = $otherFeeExportController . '?' . http_build_query([
    'action'                   => 'export_other_fee_csv',
    'ajax'                     => 1,
    'other_fee_start_date'     => $otherFeeFilters['start_date'] ?? '',
    'other_fee_end_date'       => $otherFeeFilters['end_date'] ?? '',
    'other_fee_category'       => $otherFeeFilters['category'] ?? 'all',
    'other_fee_balance_status' => $otherFeeFilters['balance_status'] ?? 'all',
    'other_fee_technology_id'  => $otherFeeFilters['technology_id'] ?? 0,
    'other_fee_shift'          => $otherFeeFilters['shift'] ?? 'all',
    'other_fee_academic_year'  => $otherFeeFilters['academic_year'] ?? 'all',
    'other_fee_search'         => $otherFeeFilters['search'] ?? '',
    'session_id'               => $selected_session_val,
]);
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4 mb-3" id="other-charge-details">
    <div>
        <h5 class="fw-bold text-dark mb-1"><i class="fas fa-tags text-warning me-2"></i>Other &amp; Board Charge Detail</h5>
        <p class="text-muted font-size-13 mb-0">Itemized auxiliary, statutory, and board charges behind the fee-head totals above.</p>
    </div>
    <a href="<?= htmlspecialchars($otherFeeExportUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-sm btn-outline-success rounded-pill px-3 py-1.5 fw-semibold" id="exportOtherFeeRegisterBtn">
        <i class="fas fa-file-csv me-1"></i> Export Charge Detail
    </a>
</div>
<?php
$embedded_other_fees = true;
include __DIR__ . '/other_fee_register_tab.php';
?>

?>
