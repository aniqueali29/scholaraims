<?php
/**
 * views/fee_reports/payments_table.php
 * ScholarAIMS - Detailed Payment Collection Register
 * Standardized Phase 2 Layout
 * Requires: $payments (array), $total_collected (float)
 * Preserved Test Contract: "Date Basis: Payment Captured Date (<code>p.payment_date</code>)"
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$payments = $payments ?? [];
$total_collected = (float)($total_collected ?? 0.0);
$currSymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

$startDateDisplay = formatDisplayDate($start_date ?? date('Y-m-01'));
$endDateDisplay = formatDisplayDate($end_date ?? date('Y-m-t'));

// Calculate KPI summary figures
$receiptCount = count($payments);
$uniqueStudents = count(array_unique(array_filter(array_column($payments, 'roll_no'))));
if ($uniqueStudents === 0 && $receiptCount > 0) {
    $uniqueStudents = count(array_unique(array_filter(array_column($payments, 'student_name'))));
}
$averagePayment = $receiptCount > 0 ? ($total_collected / $receiptCount) : 0.0;



// -------------------------------------------------------------
// 1. Filter Panel (Standard 2-Row Filter Card Shell)
// -------------------------------------------------------------
$filter_form_id = 'paymentRegisterFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'payments',
    'tab'    => 'collections',
];
$filter_reset_url = 'fee_reports.php?report=payments';
$filter_reset_id = 'paymentRegisterResetBtn';
$filter_reset_title = 'Reset Filters';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'paymentFilterSubmitBtn';

$selected_method = $_GET['payment_method'] ?? 'all';
$selected_tech_id = isset($_GET['payments_technology_id']) ? (int)$_GET['payments_technology_id'] : 0;
$techOptions = $available_technologies ?? [];

// Search bar configuration for Row 2
$search_name = 'payments_search';
$search_value = $_GET['payments_search'] ?? $_GET['search'] ?? '';
$search_placeholder = 'Search student by name, roll number, challan, or receipt #...';
$search_id = 'paymentsFilterSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label for="paymentsFilterStartDate" class="report-filter-label">From Date</label>
    <input type="date" class="form-control report-form-control" id="paymentsFilterStartDate" name="start_date" value="<?= htmlspecialchars($start_date ?? date('Y-m-01'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label for="paymentsFilterEndDate" class="report-filter-label">To Date</label>
    <input type="date" class="form-control report-form-control" id="paymentsFilterEndDate" name="end_date" value="<?= htmlspecialchars($end_date ?? date('Y-m-t'), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="paymentsFilterSession" class="report-filter-label">Academic Session</label>
    <select class="form-select report-form-control" id="paymentsFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="paymentsFilterTechnology" class="report-filter-label">Program / Tech</label>
    <select class="form-select report-form-control" id="paymentsFilterTechnology" name="payments_technology_id">
        <option value="0">All Programs</option>
        <?php foreach ($techOptions as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ($selected_tech_id === (int)$t['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-2">
    <label for="paymentsFilterMethod" class="report-filter-label">Method</label>
    <select class="form-select report-form-control" id="paymentsFilterMethod" name="payment_method">
        <option value="all" <?= $selected_method === 'all' ? 'selected' : '' ?>>All Methods</option>
        <option value="cash" <?= $selected_method === 'cash' ? 'selected' : '' ?>>Cash</option>
        <option value="bank" <?= $selected_method === 'bank' ? 'selected' : '' ?>>Bank</option>
        <option value="bank_transfer" <?= $selected_method === 'bank_transfer' ? 'selected' : '' ?>>Bank Transfer</option>
        <option value="online" <?= $selected_method === 'online' ? 'selected' : '' ?>>Online</option>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();

if (($active_report ?? '') !== 'overview') {
    include __DIR__ . '/components/report_filter_shell.php';
}

$report_kpis = [
    [
        'title'      => 'Total Collections',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($total_collected, 2),
        'subtitle'   => $receiptCount . ' collection receipt' . ($receiptCount === 1 ? '' : 's') . ' in period',
        'color'      => 'success',
        'icon'       => 'fas fa-coins',
    ],
    [
        'title'      => 'Collection Receipts',
        'value'      => $receiptCount,
        'subtitle'   => 'Settled transaction receipts',
        'color'      => 'primary',
        'icon'       => 'fas fa-receipt',
    ],
    [
        'title'      => 'Unique Students',
        'value'      => $uniqueStudents,
        'subtitle'   => 'Students with recorded payments',
        'color'      => 'dark',
        'icon'       => 'fas fa-user-graduate',
    ],
    [
        'title'      => 'Average Receipt',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($averagePayment, 2),
        'subtitle'   => 'Mean settlement per receipt',
        'color'      => 'info',
        'icon'       => 'fas fa-calculator',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';

if (($active_report ?? '') !== 'overview') {
    include __DIR__ . '/components/report_kpi_grid.php';
}

// -------------------------------------------------------------
// 3. Primary Table & Content Shell
// -------------------------------------------------------------
ob_start();
?>
<table id="reportsTable" class="lib-table fee-report-table w-100 <?= empty($payments) ? 'has-empty-state' : '' ?>" data-tour="reports-collections-table">
    <thead class="table-light">
        <tr>
            <th class="ps-3 ps-md-4 report-col-date">Date</th>
            <th class="report-col-receipt">Receipt #</th>
            <th class="report-col-student">Student</th>
            <th class="report-col-class">Class</th>
            <th class="report-col-session">Session</th>
            <th class="report-col-invoice">Invoice Details</th>
            <th class="report-col-method">Method</th>
            <th class="text-end pe-3 pe-md-4 report-col-amount">Amount (<?= htmlspecialchars($currCode, ENT_QUOTES, 'UTF-8') ?>)</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($payments)): ?>
        <tr class="report-empty-row">
            <td colspan="8" class="text-center py-5 report-empty-state border-0">
                <?php
                $empty_icon = 'fas fa-receipt';
                $empty_icon_color = 'icon-primary';
                $empty_title = 'No payment records found';
                $empty_desc = 'No fee collections were recorded during the period (<strong>' . htmlspecialchars($startDateDisplay, ENT_QUOTES, 'UTF-8') . '</strong> &ndash; <strong>' . htmlspecialchars($endDateDisplay, ENT_QUOTES, 'UTF-8') . '</strong>). Try selecting a different date range or filter preset.';
                $empty_actions_html = '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" data-empty-filter="this_year"><i class="fas fa-calendar-alt me-1"></i> View Entire Year</button><button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 fw-semibold ms-2" data-empty-filter="this_month"><i class="fas fa-calendar-day me-1"></i> This Month</button>';
                include __DIR__ . '/components/report_empty_state.php';
                ?>
            </td>
        </tr>
        <?php else: ?>
        <?php foreach ($payments as $p):
            $isAdmissionForm = ($p['receipt_type'] ?? '') === 'admission_form';
            $receiptCode = (string)($p['receipt_code'] ?? ('#' . (int)$p['receipt_id']));
            $receiptUrl = $isAdmissionForm
                ? getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)($p['token'] ?? '')) . '&document=receipt'
                : getAppBaseUrl() . 'print-fee-payment-receipt?payment_id=' . (int)$p['receipt_id'];
        ?>
        <tr class="report-row">
            <td class="ps-3 ps-md-4 report-cell-date" data-label="Date">
                <span class="report-field-label">Date &amp; Time</span>
                <div class="report-field-value report-date-wrap">
                    <span class="small text-muted text-nowrap report-date-day"><?= htmlspecialchars(formatDisplayDate($p['payment_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!empty($p['recorded_at'])): ?>
                        <span class="small text-muted report-date-time" title="System recorded at <?= htmlspecialchars($p['recorded_at'], ENT_QUOTES, 'UTF-8') ?>"><?= date('h:i A', strtotime($p['recorded_at'])) ?></span>
                    <?php else: ?>
                        <span class="small text-muted report-date-time"><?= date('h:i A', strtotime($p['payment_date'])) ?></span>
                    <?php endif; ?>
                </div>
            </td>
            <td class="text-muted report-cell-receipt" data-label="Receipt #">
                <span class="report-field-label">Receipt</span>
                <a class="report-field-value report-receipt-badge text-decoration-none" href="<?= htmlspecialchars($receiptUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" title="Print payment receipt"><?= htmlspecialchars($receiptCode, ENT_QUOTES, 'UTF-8') ?> <i class="fas fa-print ms-1"></i></a>
            </td>
            <td class="report-cell-student" data-label="Student">
                <div class="text-dark fw-bold text-truncate report-student-name" title="<?= htmlspecialchars($p['student_name']) ?>"><?= htmlspecialchars($p['student_name']) ?></div>
                <div class="small text-muted report-student-meta">
                    <span class="report-student-roll">Roll: <?= htmlspecialchars($p['roll_no']) ?></span>
                    <span class="report-meta-dot">&bull;</span>
                    <span class="report-student-class"><?= htmlspecialchars($p['class_name']) ?></span>
                    <?php if (!empty($p['session_name'])): ?>
                        <span class="report-meta-dot">&bull;</span>
                        <span class="badge bg-secondary rounded-pill report-session-inline-badge"><?= htmlspecialchars($p['session_name']) ?></span>
                    <?php endif; ?>
                </div>
            </td>
            <td class="report-cell-class" data-label="Class">
                <span class="report-field-label">Class</span>
                <span class="report-field-value report-class-text"><?= htmlspecialchars($p['class_name']) ?></span>
            </td>
            <td class="report-cell-session" data-label="Session">
                <span class="report-field-label">Session</span>
                <span class="report-field-value"><span class="badge bg-secondary rounded-pill text-nowrap report-session-badge"><?= htmlspecialchars($p['session_name'] ?? 'N/A') ?></span></span>
            </td>
            <td class="report-cell-invoice" data-label="Invoice Details">
                <div class="report-invoice-pill">
                    <i class="fas fa-file-invoice text-primary report-invoice-icon me-1"></i>
                    <span class="text-truncate d-inline-block report-invoice-title" title="<?= htmlspecialchars($p['invoice_title']) ?>"><?= htmlspecialchars($p['invoice_title']) ?></span>
                </div>
                <div class="small mt-1">
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle"><?= htmlspecialchars($p['payment_source'] ?? 'Other invoice', ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!empty($p['payment_notes'])): ?>
                        <span class="text-muted d-block mt-1" title="<?= htmlspecialchars($p['payment_notes'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($p['payment_notes'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>
            </td>
            <td class="report-cell-method" data-label="Method">
                <span class="report-field-label">Payment Method</span>
                <span class="report-field-value">
                    <span class="badge bg-light text-dark border text-nowrap report-method-badge">
                        <i class="fas fa-<?= ($p['payment_method'] ?? '') === 'bank_transfer' ? 'university' : 'money-bill' ?> text-secondary me-1"></i>
                        <?= ucwords(str_replace('_', ' ', $p['payment_method'] ?? 'cash')) ?>
                    </span>
                </span>
            </td>
            <td class="text-end pe-3 pe-md-4 text-success report-cell-amount" data-label="Amount">
                <span class="report-field-label">Amount Collected</span>
                <span class="report-field-value report-amount-value fw-bold text-success font-monospace">
                    <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$p['amount'], 2) ?>
                </span>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if (!empty($payments)): ?>
    <tfoot class="table-light">
        <tr class="report-footer-row fw-bold">
            <th colspan="7" class="text-end fw-bold report-footer-label">GRAND TOTAL (<?= count($payments) ?> TRANSACTIONS):</th>
            <th class="text-end pe-3 pe-md-4 fw-bold text-success report-footer-val font-monospace"><?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($total_collected, 2) ?></th>
        </tr>
    </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = 'fee-report-table-card';
$content_shell_id = '';
$content_shell_header_html = '';

include __DIR__ . '/components/report_content_shell.php';


