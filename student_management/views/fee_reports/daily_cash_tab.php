<?php
/**
 * views/fee_reports/daily_cash_tab.php
 * ScholarAIMS - Daily Cash Collection Register & Cashier Audit View Partial
 * Standardized Phase 1 Pilot Layout
 * Requires: $daily_cash_report (array|null)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$dailyData = $daily_cash_report ?? [
    'target_date'        => date('Y-m-d'),
    'is_range'           => false,
    'total_collected'    => 0.0,
    'cash_total'         => 0.0,
    'bank_total'         => 0.0,
    'transaction_count'  => 0,
    'unique_students'    => 0,
    'cashier_breakdown'  => [],
    'available_cashiers' => [],
    'rows'               => [],
    'filters'            => [
        'date'           => date('Y-m-d'),
        'start_date'     => '',
        'end_date'       => '',
        'payment_method' => 'all',
        'cashier_id'     => '',
        'search'         => '',
    ]
];

$activeFilters = $dailyData['filters'] ?? [];
$rows = $dailyData['rows'] ?? [];
$cashiers = $dailyData['available_cashiers'] ?? [];
$breakdowns = $dailyData['cashier_breakdown'] ?? [];
$technologies = $dailyData['available_technologies'] ?? [];
$yearBreakdowns = $dailyData['year_breakdown'] ?? [];
$targetDateDisplay = !empty($dailyData['target_date']) ? date('M d, Y', strtotime($dailyData['target_date'])) : date('M d, Y');

$currSymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

// -------------------------------------------------------------
// 1. Report Context Row
// -------------------------------------------------------------
$context_items = [
    [
        'icon'       => 'fas fa-calendar-check',
        'icon_color' => 'text-success',
        'label'      => 'Date Basis',
        'value_html' => 'Payment Captured Date (<code>p.payment_date</code>)',
        'class'      => 'bg-light text-secondary border',
    ],
    [
        'icon'       => 'fas fa-calendar-day',
        'icon_color' => 'text-primary',
        'label'      => 'Register Date',
        'value'      => $targetDateDisplay,
        'class'      => 'bg-light text-dark border',
    ],
];
$context_session = $institution['active_session_name'] ?? $institution['active_session'] ?? $institution['session_name'] ?? '';
$context_note_html = 'FoxPro <code>fee_daily</code> cashier shift lineage';

include __DIR__ . '/components/report_context.php';

// -------------------------------------------------------------
// 2. Filter Panel
// -------------------------------------------------------------
$filter_form_id = 'dailyCashFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'daily-cash',
    'tab'    => 'daily_cash',
];
// Standard reset button contract: id="dailyCashResetBtn"
$filter_reset_url = 'fee_reports.php?report=daily-cash';
$filter_reset_id = 'dailyCashResetBtn';
$filter_reset_title = 'Reset to Today';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'dailyFilterSubmitBtn';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-2">
    <label for="dailyFilterDate" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-calendar-day me-1 text-primary"></i>Collection Date
    </label>
    <input type="date" class="form-control form-control-sm rounded-2" id="dailyFilterDate" name="daily_date" value="<?= htmlspecialchars($activeFilters['date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label for="dailyFilterTechnology" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-graduation-cap me-1 text-primary"></i>Program / Tech
    </label>
    <select class="form-select form-select-sm rounded-2" id="dailyFilterTechnology" name="daily_technology_id">
        <option value="0">All Programs</option>
        <?php foreach ($technologies as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ((int)($activeFilters['technology_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label for="dailyFilterAcademicYear" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-layer-group me-1 text-info"></i>Academic Year
    </label>
    <select class="form-select form-select-sm rounded-2" id="dailyFilterAcademicYear" name="daily_academic_year">
        <option value="all" <?= ($activeFilters['academic_year'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Years</option>
        <option value="1" <?= ($activeFilters['academic_year'] ?? '') === '1' ? 'selected' : '' ?>>1st Year</option>
        <option value="2" <?= ($activeFilters['academic_year'] ?? '') === '2' ? 'selected' : '' ?>>2nd Year</option>
        <option value="3" <?= ($activeFilters['academic_year'] ?? '') === '3' ? 'selected' : '' ?>>3rd Year</option>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-1">
    <label for="dailyFilterShift" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-clock me-1 text-secondary"></i>Shift
    </label>
    <select class="form-select form-select-sm rounded-2" id="dailyFilterShift" name="daily_shift">
        <option value="all" <?= ($activeFilters['shift'] ?? 'all') === 'all' ? 'selected' : '' ?>>All</option>
        <option value="Morning" <?= ($activeFilters['shift'] ?? '') === 'Morning' ? 'selected' : '' ?>>Morning</option>
        <option value="Evening" <?= ($activeFilters['shift'] ?? '') === 'Evening' ? 'selected' : '' ?>>Evening</option>
        <option value="Weekend" <?= ($activeFilters['shift'] ?? '') === 'Weekend' ? 'selected' : '' ?>>Weekend</option>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label for="dailyFilterMethod" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-wallet me-1 text-warning"></i>Method
    </label>
    <select class="form-select form-select-sm rounded-2" id="dailyFilterMethod" name="payment_method">
        <option value="all" <?= ($activeFilters['payment_method'] ?? 'all') === 'all' ? 'selected' : '' ?>>All Methods</option>
        <option value="cash" <?= ($activeFilters['payment_method'] ?? '') === 'cash' ? 'selected' : '' ?>>Cash Only</option>
        <option value="bank" <?= ($activeFilters['payment_method'] ?? '') === 'bank' ? 'selected' : '' ?>>Bank Deposit</option>
        <option value="bank_transfer" <?= ($activeFilters['payment_method'] ?? '') === 'bank_transfer' ? 'selected' : '' ?>>Bank Transfer</option>
        <option value="online" <?= ($activeFilters['payment_method'] ?? '') === 'online' ? 'selected' : '' ?>>Online Payment</option>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-2">
    <label for="dailyFilterCashier" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-user-check me-1 text-info"></i>Operator
    </label>
    <select class="form-select form-select-sm rounded-2" id="dailyFilterCashier" name="cashier_id">
        <option value="">All Operators</option>
        <?php foreach ($cashiers as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= ((string)($activeFilters['cashier_id'] ?? '') === (string)$c['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-12 col-md-3">
    <label for="dailyFilterSearch" class="form-label font-size-12 fw-bold text-secondary mb-1">
        <i class="fas fa-search me-1 text-muted"></i>Search Student / Challan
    </label>
    <input type="text" class="form-control form-control-sm rounded-2" id="dailyFilterSearch" name="search" placeholder="Name, Roll #, Challan #" value="<?= htmlspecialchars($activeFilters['search'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';

// -------------------------------------------------------------
// 3. KPI Strip
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Total Daily Collections',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$dailyData['total_collected'], 2),
        'subtitle'   => (int)$dailyData['transaction_count'] . ' receipts on ' . htmlspecialchars($targetDateDisplay, ENT_QUOTES, 'UTF-8'),
        'color'      => 'success',
        'icon'       => 'fas fa-coins',
    ],
    [
        'title'      => 'Cash Register Total',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$dailyData['cash_total'], 2),
        'subtitle'   => 'Counter physical cash in hand',
        'color'      => 'primary',
        'icon'       => 'fas fa-money-bill-wave',
    ],
    [
        'title'      => 'Bank & Digital Collections',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$dailyData['bank_total'], 2),
        'subtitle'   => 'Bank transfers & online deposits',
        'color'      => 'info',
        'icon'       => 'fas fa-university',
    ],
    [
        'title'      => 'Unique Students Settled',
        'value'      => (int)$dailyData['unique_students'],
        'subtitle'   => 'Across ' . (int)$dailyData['transaction_count'] . ' voucher receipts',
        'color'      => 'dark',
        'icon'       => 'fas fa-user-graduate',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';

include __DIR__ . '/components/report_kpi_grid.php';

// -------------------------------------------------------------
// 4. Grouping & Subtotal Bars
// -------------------------------------------------------------
?>
<?php if (!empty($breakdowns)): ?>
    <div class="p-2.5 px-3 rounded-2 bg-white border mb-3 d-flex flex-wrap align-items-center gap-2">
        <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
            <i class="fas fa-id-badge me-1 text-muted"></i>Operator Breakdown:
        </span>
        <?php foreach ($breakdowns as $cb): ?>
            <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded-pill font-size-12 fw-medium">
                <i class="fas fa-user-circle text-primary me-1"></i>
                <strong><?= htmlspecialchars($cb['cashier_name'], ENT_QUOTES, 'UTF-8') ?></strong>:
                <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$cb['total_amount'], 2) ?>
                <span class="text-muted ms-1">(<?= (int)$cb['count'] ?> txns)</span>
            </span>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($yearBreakdowns)): ?>
    <div class="p-2.5 px-3 rounded-2 bg-white border mb-3 d-flex flex-wrap align-items-center gap-2">
        <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
            <i class="fas fa-layer-group me-1 text-primary"></i>Academic Year Subtotals:
        </span>
        <?php foreach ($yearBreakdowns as $yb): ?>
            <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded-pill font-size-12 fw-medium">
                <i class="fas fa-graduation-cap text-info me-1"></i>
                <strong><?= htmlspecialchars($yb['year_label'], ENT_QUOTES, 'UTF-8') ?></strong>:
                <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$yb['total_amount'], 2) ?>
                <span class="text-muted ms-1">(<?= (int)$yb['count'] ?> txns)</span>
            </span>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
// -------------------------------------------------------------
// 5. Primary Table & Content Shell
// -------------------------------------------------------------
ob_start();
?>
<table class="table align-middle table-hover mb-0 fee-report-table <?= empty($rows) ? 'has-empty-state' : '' ?>" id="dailyCashTable" style="width: 100%;">
    <thead class="table-light">
        <tr>
            <th class="ps-3" style="width: 9%;">RECEIPT #</th>
            <th style="width: 12%;">CAPTURED AT</th>
            <th style="width: 13%;">CHALLAN / CONSUMER</th>
            <th style="width: 18%;">STUDENT DETAILS</th>
            <th style="width: 14%;">PROGRAM / YEAR / SHIFT</th>
            <th style="width: 12%;">METHOD / REF</th>
            <th style="width: 12%;">CASHIER / OPERATOR</th>
            <th class="text-end pe-3" style="width: 10%;">AMOUNT (<?= htmlspecialchars($currCode, ENT_QUOTES, 'UTF-8') ?>)</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($rows)): ?>
            <tr class="daily-cash-empty-row report-empty-row">
                <td colspan="8" class="text-center py-5 border-0">
                    <?php
                    $empty_icon = 'fas fa-cash-register';
                    $empty_icon_color = 'icon-success';
                    $empty_title = 'No cash or bank collections recorded';
                    $empty_desc = 'No fee payment transactions were captured for <strong>' . htmlspecialchars($targetDateDisplay, ENT_QUOTES, 'UTF-8') . '</strong> with the selected filters.';
                    $empty_actions_html = '<a href="fee-reports/payments" data-module="fee_reports.php?report=payments" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold"><i class="fas fa-calendar-alt me-1"></i> View Payment Register</a>';
                    include __DIR__ . '/components/report_empty_state.php';
                    ?>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($rows as $r):
                $method = strtolower($r['payment_method'] ?? 'cash');
                $methodBadge = match($method) {
                    'cash' => 'bg-success-subtle text-success border border-success-subtle',
                    'bank', 'bank_transfer' => 'bg-info-subtle text-info border border-info-subtle',
                    default => 'bg-primary-subtle text-primary border border-primary-subtle'
                };
                $methodIcon = match($method) {
                    'cash' => 'fa-money-bill-wave',
                    'bank', 'bank_transfer' => 'fa-university',
                    default => 'fa-credit-card'
                };
            ?>
                <tr class="daily-cash-row">
                    <td class="ps-3" data-label="Receipt #">
                        <span class="badge bg-light text-primary border font-size-12 px-2 py-1 font-monospace">
                            RCPT-#<?= (int)$r['receipt_id'] ?>
                        </span>
                    </td>
                    <td data-label="Captured At">
                        <div class="fw-semibold text-dark font-size-13">
                            <?= date('M d, Y', strtotime($r['payment_date'])) ?>
                        </div>
                        <?php if (!empty($r['recorded_at'])): ?>
                            <span class="font-size-11 text-muted">
                                <?= date('h:i A', strtotime($r['recorded_at'])) ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Challan / Consumer">
                        <div class="fw-bold text-dark font-size-13 font-monospace">
                            <?= htmlspecialchars($r['challan_number'] ?? $r['consumer_number'] ?? ('INV-' . $r['invoice_id']), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <span class="font-size-11 text-muted d-block text-truncate" style="max-width: 140px;" title="<?= htmlspecialchars($r['invoice_title'] ?? '') ?>">
                            <?= htmlspecialchars($r['invoice_title'] ?? 'Fee Invoice') ?>
                        </span>
                    </td>
                    <td data-label="Student Details">
                        <div class="fw-bold text-dark font-size-13">
                            <?= htmlspecialchars($r['student_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <span class="font-size-11 text-muted d-block font-monospace">
                            Roll: <?= htmlspecialchars($r['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>
                    <td data-label="Program / Year / Shift">
                        <?php if (!empty($r['program_name']) && $r['program_name'] !== 'N/A'): ?>
                            <div class="fw-semibold text-primary font-size-12 mb-0.5">
                                <?= htmlspecialchars($r['program_name'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endif; ?>
                        <span class="badge bg-light text-dark border font-size-11 px-2 py-0.5">
                            <?= htmlspecialchars($r['academic_year_label'] ?? $r['class_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <?php if (!empty($r['shift'])): ?>
                            <span class="badge bg-secondary-subtle text-secondary font-size-10 px-1.5 py-0.5 ms-1">
                                <?= htmlspecialchars($r['shift'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Method / Ref">
                        <span class="badge rounded-pill px-2 py-1 font-size-11 <?= $methodBadge ?>">
                            <i class="fas <?= $methodIcon ?> me-1"></i><?= ucfirst(str_replace('_', ' ', $method)) ?>
                        </span>
                        <?php if (!empty($r['transaction_ref'])): ?>
                            <span class="font-size-10 text-muted d-block font-monospace mt-0.5" title="<?= htmlspecialchars($r['transaction_ref'], ENT_QUOTES, 'UTF-8') ?>">
                                Ref: <?= htmlspecialchars($r['transaction_ref'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Cashier / Operator">
                        <div class="d-flex align-items-center gap-1.5">
                            <i class="fas fa-user-tie text-secondary font-size-12"></i>
                            <span class="font-size-12 fw-semibold text-dark">
                                <?= htmlspecialchars($r['cashier_name'] ?? 'System Administrator', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </td>
                    <td class="text-end pe-3" data-label="Amount">
                        <span class="font-size-14 fw-bold text-success font-monospace">
                            <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$r['amount'], 2) ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if (!empty($rows)): ?>
        <tfoot class="table-light">
            <tr class="fw-bold font-size-13 text-dark">
                <td colspan="5" class="ps-3">
                    DAILY REGISTER TOTALS (<?= count($rows) ?> TRANSACTIONS):
                </td>
                <td colspan="2" class="text-end text-muted font-size-12">
                    Cash: <strong class="text-primary font-monospace"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['cash_total'], 2) ?></strong>
                    &bull; Bank: <strong class="text-info font-monospace"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['bank_total'], 2) ?></strong>
                </td>
                <td class="text-end pe-3 font-monospace text-success font-size-14">
                    <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$dailyData['total_collected'], 2) ?>
                </td>
            </tr>
        </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = '';
$content_shell_header_html = '';
include __DIR__ . '/components/report_content_shell.php';

// -------------------------------------------------------------
// 6. Audit & Source Disclosure
// -------------------------------------------------------------
$report_disclosures = [
    '<strong>Payment Capture Basis:</strong> Figures reflect actual transactions captured in the system on the selected date (<code>p.payment_date</code>). Stored payment amounts (<code>p.amount</code>) reflect authoritative cashier audit entries.',
    '<strong>FoxPro Compatibility:</strong> Parity with legacy <code>fee_daily.scx</code>, <code>fee_daily.frx</code>, and <code>fee_daily_yearwise.frx</code> operational reports, including cashier shift audit breakdown and academic-year grouping.',
    '<strong>Tenant Isolation:</strong> Strictly isolated to this institution instance. Multi-shift and multi-technology allocations are preserved.',
];
$report_warnings = [];

include __DIR__ . '/components/report_disclosure.php';
?>
