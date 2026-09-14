<?php
/**
 * views/fee_reports/installment_balance_tab.php
 * ScholarAIMS - Student Installment Balance Report
 * Standardized Phase 2 / Batch B Layout
 * Requires: $installment_balance_report (array|null)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

if (empty($installment_balance_report)) {
    return;
}

$installmentData = $installment_balance_report ?? [
    'rows' => [], 'technologies' => [], 'filters' => [], 'status_counts' => [],
    'total_installments' => 0, 'unique_students' => 0, 'gross_amount' => 0,
    'discount_amount' => 0, 'paid_amount' => 0, 'outstanding_amount' => 0,
    'unmapped_invoice_count' => 0, 'is_truncated' => false,
    'legacy_year_rows' => [], 'legacy_installment_rows' => [],
    'legacy_balance_total' => 0, 'legacy_retained_total' => 0,
];
$installmentRows = $installmentData['rows'] ?? [];
$legacyYearRows = $installmentData['legacy_year_rows'] ?? [];
$legacyInstallmentRows = $installmentData['legacy_installment_rows'] ?? [];
$installmentFilters = $installmentData['filters'] ?? [];
$currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

// -------------------------------------------------------------
// 1. Report Context Row
// -------------------------------------------------------------
$context_items = [
    [
        'icon'       => 'fas fa-calendar-check',
        'icon_color' => 'text-success',
        'label'      => 'Date Basis',
        'value_html' => 'Schedule &amp; Invoice Due Date (<code>i.due_date</code>)',
        'class'      => 'bg-light text-secondary border',
    ],
    [
        'icon'       => 'fas fa-layer-group',
        'icon_color' => 'text-primary',
        'label'      => 'Installment Matrix',
        'value'      => '14-Installment Matrix & Ceiling',
        'class'      => 'bg-light text-dark border',
    ],
];
$context_session = $institution['active_session_name'] ?? $institution['active_session'] ?? $institution['session_name'] ?? '';
$context_note_html = 'FoxPro <code>addmition.dbf</code> &amp; modern fee plan lineage';

include __DIR__ . '/components/report_context.php';

// -------------------------------------------------------------
// 2. Filter Panel
// Preserved Form ID: id="installmentBalanceFilterForm"
// Preserved Reset ID: id="installmentBalanceResetBtn"
// -------------------------------------------------------------
$filter_form_id = 'installmentBalanceFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'installment-balances',
    'tab'    => 'installments',
];
$filter_reset_url = 'fee_reports.php?report=installment-balances';
$filter_reset_id = 'installmentBalanceResetBtn';
$filter_reset_title = 'Reset Filters';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'installmentFilterSubmitBtn';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="installmentAcademicYear">
        <i class="fas fa-calendar-alt me-1 text-primary"></i>Academic Year
    </label>
    <select class="form-select form-select-sm rounded-2" id="installmentAcademicYear" name="installment_academic_year">
        <option value="all">All years</option>
        <?php for ($year = 1; $year <= 3; $year++): ?>
            <option value="<?= $year ?>" <?= (string)($installmentFilters['academic_year'] ?? 'all') === (string)$year ? 'selected' : '' ?>>Year <?= $year ?></option>
        <?php endfor; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="installmentNumber">
        <i class="fas fa-list-ol me-1 text-primary"></i>Installment
    </label>
    <select class="form-select form-select-sm rounded-2" id="installmentNumber" name="installment_no">
        <option value="all">All installments</option>
        <?php for ($number = 1; $number <= 14; $number++): ?>
            <option value="<?= $number ?>" <?= (string)($installmentFilters['installment_no'] ?? 'all') === (string)$number ? 'selected' : '' ?>>Installment <?= $number ?></option>
        <?php endfor; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="installmentBalanceStatus">
        <i class="fas fa-tasks me-1 text-primary"></i>Balance Status
    </label>
    <select class="form-select form-select-sm rounded-2" id="installmentBalanceStatus" name="installment_balance_status">
        <?php foreach (['all' => 'All statuses', 'paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($installmentFilters['balance_status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="installmentTechnology">
        <i class="fas fa-graduation-cap me-1 text-primary"></i>Program
    </label>
    <select class="form-select form-select-sm rounded-2" id="installmentTechnology" name="installment_technology_id">
        <option value="0">All programs</option>
        <?php foreach (($installmentData['technologies'] ?? []) as $technology): ?>
            <option value="<?= (int)$technology['id'] ?>" <?= (int)($installmentFilters['technology_id'] ?? 0) === (int)$technology['id'] ? 'selected' : '' ?>><?= htmlspecialchars($technology['name'], ENT_QUOTES, 'UTF-8') ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="installmentShift">
        <i class="fas fa-clock me-1 text-primary"></i>Shift
    </label>
    <select class="form-select form-select-sm rounded-2" id="installmentShift" name="installment_shift">
        <?php foreach (['all' => 'All shifts', 'Morning' => 'Morning', 'Evening' => 'Evening', 'Weekend' => 'Weekend'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($installmentFilters['shift'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label class="form-label font-size-12 fw-bold text-secondary mb-1" for="installmentSearch">
        <i class="fas fa-search me-1 text-primary"></i>Search
    </label>
    <input class="form-control form-control-sm rounded-2" id="installmentSearch" name="installment_search" maxlength="100" value="<?= htmlspecialchars($installmentFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Student or roll">
</div>
<?php
$filter_fields_html = ob_get_clean();
include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 3. KPI Summary Strip
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Students',
        'value'      => (int)$installmentData['unique_students'],
        'subtitle'   => 'Students assessed in schedule',
        'color'      => 'dark',
        'icon'       => 'fas fa-user-graduate',
    ],
    [
        'title'      => 'Installments',
        'value'      => (int)$installmentData['total_installments'],
        'subtitle'   => 'Scheduled installment records',
        'color'      => 'info',
        'icon'       => 'fas fa-list-ol',
    ],
    [
        'title'      => 'Paid Amount',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$installmentData['paid_amount'], 2),
        'subtitle'   => 'Settled installment collections',
        'color'      => 'success',
        'icon'       => 'fas fa-circle-check',
    ],
    [
        'title'      => 'Outstanding Balance',
        'value_html' => htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$installmentData['outstanding_amount'], 2),
        'subtitle'   => 'Remaining receivable balance',
        'color'      => 'danger',
        'icon'       => 'fas fa-hourglass-half',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';

include __DIR__ . '/components/report_kpi_grid.php';

// -------------------------------------------------------------
// 4. Primary Content Shell & Table
// Preserved Table ID: id="installmentBalanceTable"
// -------------------------------------------------------------
ob_start();
?>
<?php if ((int)($installmentData['unmapped_invoice_count'] ?? 0) > 0): ?>
    <div class="alert alert-warning py-2 px-3 font-size-12 rounded-2 mb-3 d-flex align-items-center gap-2">
        <i class="fas fa-exclamation-triangle flex-shrink-0 text-warning"></i>
        <span><strong><?= (int)$installmentData['unmapped_invoice_count'] ?> invoice(s) excluded:</strong> no configured installment allocation or recognized split-invoice title was available.</span>
    </div>
<?php endif; ?>

<?php if (!empty($installmentData['is_truncated'])): ?>
    <div class="alert alert-warning py-2 px-3 font-size-12 rounded-2 mb-3 d-flex align-items-center gap-2">
        <i class="fas fa-info-circle flex-shrink-0 text-warning"></i>
        <span>Showing the first 1,000 matching installment rows. Narrow the filters or export up to 20,000 rows.</span>
    </div>
<?php endif; ?>

<table class="table table-hover align-middle mb-0 fee-report-table w-100 <?= empty($installmentRows) ? 'has-empty-state' : '' ?>" id="installmentBalanceTable">
    <thead class="table-light">
        <tr>
            <th class="ps-3">Student</th>
            <th>Program / Shift</th>
            <th>Year</th>
            <th>Installment</th>
            <th>Source</th>
            <th>Due</th>
            <th>Fee Heads</th>
            <th class="text-end">Payable (<?= htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') ?>)</th>
            <th class="text-end">Paid</th>
            <th class="text-end">Balance</th>
            <th class="text-center pe-3">Status</th>
        </tr>
    </thead>
    <tbody>
    <?php if (!$installmentRows): ?>
        <tr class="installment-empty-row">
            <td colspan="11" class="text-center py-5 border-0">
                <?php
                $empty_icon = 'fas fa-list-ol';
                $empty_icon_color = 'icon-primary';
                $empty_title = 'No installment balances match these filters';
                $empty_desc = 'No student installment records were found for the selected academic year, installment number, or status filters.';
                $empty_actions_html = '<a href="fee_reports.php?report=installment-balances" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold"><i class="fas fa-redo me-1"></i> Clear Filters</a>';
                include __DIR__ . '/components/report_empty_state.php';
                ?>
            </td>
        </tr>
    <?php else: foreach ($installmentRows as $row):
        $status = $row['balance_status'];
        $statusColor = match ($status) { 'paid' => 'success', 'partial' => 'warning', 'overdue' => 'danger', default => 'secondary' };
        $sourceLabel = match ($row['source']) {
            'configured_schedule' => 'Configured schedule',
            'invoice_installment' => 'Invoice installment',
            default => 'Split title fallback',
        };
        $isAuthoritative = $row['source'] !== 'split_title_fallback';
    ?>
        <tr class="installment-balance-row">
            <td class="ps-3" data-label="Student">
                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></small>
            </td>
            <td data-label="Program / Shift">
                <div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <small class="text-muted"><?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
            </td>
            <td data-label="Year">
                <?= $row['academic_year_no'] === null ? '<span class="text-muted">Unverified</span>' : 'Year ' . (int)$row['academic_year_no'] ?>
            </td>
            <td data-order="<?= (int)$row['installment_no'] ?>" class="fw-semibold" data-label="Installment">
                #<?= (int)$row['installment_no'] ?>
            </td>
            <td data-label="Source">
                <span class="badge <?= $isAuthoritative ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?> border"><?= $sourceLabel ?></span>
            </td>
            <td data-label="Due">
                <span class="small text-nowrap"><?= htmlspecialchars(date('M d, Y', strtotime($row['due_date'])), ENT_QUOTES, 'UTF-8') ?></span>
            </td>
            <td data-label="Fee Heads">
                <span class="font-size-13"><?= htmlspecialchars($row['fee_heads'] ?: 'Unspecified', ENT_QUOTES, 'UTF-8') ?></span>
            </td>
            <td class="text-end fw-semibold" data-label="Payable">
                <?= number_format((float)$row['payable_amount'], 2) ?>
            </td>
            <td class="text-end text-success" data-label="Paid">
                <?= number_format((float)$row['paid_amount'], 2) ?>
            </td>
            <td class="text-end fw-bold <?= (float)$row['balance'] > 0 ? 'text-danger' : 'text-success' ?>" data-label="Balance">
                <?= number_format((float)$row['balance'], 2) ?>
            </td>
            <td class="text-center pe-3" data-label="Status">
                <span class="badge bg-<?= $statusColor ?>-subtle text-<?= $statusColor ?> border text-uppercase"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
            </td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top font-size-12 text-muted">
    <span><strong>Gross:</strong> <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$installmentData['gross_amount'], 2) ?> &bull; <strong>Discounts:</strong> <?= number_format((float)$installmentData['discount_amount'], 2) ?></span>
    <span><?= (int)($installmentData['status_counts']['paid'] ?? 0) ?> paid / <?= (int)($installmentData['status_counts']['partial'] ?? 0) ?> partial / <?= (int)($installmentData['status_counts']['overdue'] ?? 0) ?> overdue</span>
</div>
<?php
$content_html = ob_get_clean();
$content_shell_class = 'fee-report-table-card';
$content_shell_id = 'installmentBalanceReport';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';

// -------------------------------------------------------------
// 5. FoxPro Historical Snapshot Section
// Preserved Section ID: id="foxproInstallmentSnapshot"
// Preserved Formula String: annual ceiling - recorded installment amounts - retained credit
// -------------------------------------------------------------
?>
<div class="fee-report-content-shell p-3 rounded-2 border bg-white mb-3 shadow-none" id="foxproInstallmentSnapshot">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3 pb-2 border-bottom">
        <div>
            <h6 class="mb-1 fw-bold text-dark"><i class="fas fa-history text-secondary me-2"></i>FoxPro Historical Snapshot</h6>
            <p class="mb-0 text-muted font-size-12">Preserved annual balance formula and all 14 legacy installment audit slots</p>
        </div>
        <div class="text-end font-size-12 text-muted">
            <div>Retained credit: <strong class="text-dark"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)($installmentData['legacy_retained_total'] ?? 0), 2) ?></strong></div>
            <div>Signed legacy balance: <strong class="text-dark"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)($installmentData['legacy_balance_total'] ?? 0), 2) ?></strong></div>
        </div>
    </div>

    <div class="alert alert-secondary py-2 px-3 font-size-12 rounded-2 mb-3 d-flex align-items-center gap-2">
        <i class="fas fa-info-circle flex-shrink-0 text-secondary"></i>
        <span>Annual balance is preserved as <strong>annual ceiling - recorded installment amounts - retained credit</strong>. Legacy dates and paid flags are shown as stored; they do not create or settle ScholarAIMS invoices.</span>
    </div>

    <div class="table-responsive border rounded-2 mb-3">
        <table class="table table-hover align-middle mb-0 fee-report-table w-100" id="foxproYearBalanceTable">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">Student</th>
                    <th>Program / Shift</th>
                    <th>Year</th>
                    <th class="text-end">Annual Ceiling</th>
                    <th class="text-end">Recorded</th>
                    <th class="text-end">Retained</th>
                    <th class="text-end">Signed Balance</th>
                    <th class="text-center pe-3">Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$legacyYearRows): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No imported FoxPro annual balances match these filters.</td></tr>
            <?php else: foreach ($legacyYearRows as $row):
                $legacyStatus = $row['balance_status'];
                $legacyColor = $legacyStatus === 'paid' ? 'success' : ($legacyStatus === 'partial' ? 'warning' : 'secondary');
            ?>
                <tr>
                    <td class="ps-3"><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: $row['legacy_roll_no'], ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td><div><?= htmlspecialchars($row['program_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars(($row['class_name'] ?? '') . ' | ' . ($row['shift'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td>Year <?= (int)$row['academic_year_no'] ?></td>
                    <td class="text-end"><?= number_format((float)$row['annual_ceiling'], 2) ?></td>
                    <td class="text-end text-success"><?= number_format((float)$row['recorded_paid'], 2) ?></td>
                    <td class="text-end"><?= number_format((float)$row['retained_credit'], 2) ?></td>
                    <td class="text-end fw-bold <?= (float)$row['balance_amount'] > 0 ? 'text-danger' : 'text-success' ?>"><?= number_format((float)$row['balance_amount'], 2) ?></td>
                    <td class="text-center pe-3"><span class="badge bg-<?= $legacyColor ?>-subtle text-<?= $legacyColor ?> border text-uppercase"><?= htmlspecialchars($legacyStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="table-responsive border rounded-2">
        <table class="table table-hover align-middle mb-0 fee-report-table w-100" id="foxproInstallmentAuditTable">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">Student</th>
                    <th>Year</th>
                    <th>Installment</th>
                    <th>Legacy Date</th>
                    <th>Challan</th>
                    <th>Paid Flag</th>
                    <th class="text-end">Recorded Amount</th>
                    <th class="pe-3">Payment Audit</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$legacyInstallmentRows): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No imported FoxPro installment slots match these filters.</td></tr>
            <?php else: foreach ($legacyInstallmentRows as $row): ?>
                <tr>
                    <td class="ps-3"><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars($row['roll_no'] ?: $row['legacy_roll_no'], ENT_QUOTES, 'UTF-8') ?></small></td>
                    <td>Year <?= (int)$row['academic_year_no'] ?></td>
                    <td class="fw-semibold">#<?= (int)$row['installment_no'] ?></td>
                    <td><?= htmlspecialchars($row['legacy_date'] ?: 'Not recorded', ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($row['challan_number'] ?: 'Not recorded', ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="badge <?= $row['paid_flag'] ? 'bg-success-subtle text-success' : 'bg-light text-secondary' ?> border"><?= $row['paid_flag'] ? 'Paid' : 'Not marked' ?></span></td>
                    <td class="text-end <?= (float)$row['paid_amount'] > 0 ? 'text-success' : 'text-muted' ?>"><?= number_format((float)$row['paid_amount'], 2) ?></td>
                    <td class="pe-3 font-size-12"><?= htmlspecialchars((trim(implode(' ', array_filter([$row['payment_date'], $row['payment_time'], $row['cashier_code']]))) ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
// -------------------------------------------------------------
// 6. Audit & Source Disclosures
// Preserved Disclosure Text: Split title fallback
// -------------------------------------------------------------
$report_disclosures = [
    '<strong>Source contract:</strong> Configured fee-plan rows and structured invoice installments are authoritative for live billing. Rows marked <strong>Split title fallback</strong> predate structured metadata and remain approximate. FoxPro snapshots are historical audit evidence and are excluded from live invoice and collection totals.',
    '<strong>Historical Formula Parity:</strong> Annual balance is preserved as <code>annual ceiling - recorded installment amounts - retained credit</code> from FoxPro <code>addmition.dbf</code>.',
    '<strong>Tenant Boundary:</strong> Strictly scoped to this institution and active academic session.',
];
$report_warnings = [];

include __DIR__ . '/components/report_disclosure.php';
