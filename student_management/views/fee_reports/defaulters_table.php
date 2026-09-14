<?php
/**
 * views/fee_reports/defaulters_table.php
 * ScholarAIMS - Outstanding Balances & Defaulters Register
 * Standardized Phase 2 / Batch B Layout
 * Requires: $defaulters (array), $total_outstanding (float)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$defaulters = $defaulters ?? [];
$currSymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currCode = defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR';

$grand_total_defaulter_balance = 0.0;
$overdueCount = 0;
$studentIds = [];

foreach ($defaulters as $d) {
    $grand_total_defaulter_balance += (float)($d['balance'] ?? 0.0);
    if ((int)($d['days_overdue'] ?? 0) > 0) {
        $overdueCount++;
    }
    if (!empty($d['student_id'])) {
        $studentIds[$d['student_id']] = true;
    }
}

$displayOutstanding = (float)($total_outstanding ?? $grand_total_defaulter_balance);
if ($displayOutstanding <= 0.0 && $grand_total_defaulter_balance > 0.0) {
    $displayOutstanding = $grand_total_defaulter_balance;
}
$uniqueStudentCount = count($studentIds);
if ($uniqueStudentCount === 0 && !empty($defaulters)) {
    $uniqueStudentCount = count(array_unique(array_filter(array_column($defaulters, 'student_name'))));
}

// -------------------------------------------------------------
// 1. Report Context Row
// Preserved Test Contract: "Date Basis: Current Outstanding Session Balance as of today"
// -------------------------------------------------------------
$context_items = [
    [
        'icon'       => 'fas fa-calendar-check',
        'icon_color' => 'text-danger',
        'label'      => 'Date Basis',
        'value_html' => 'Date Basis: Current Outstanding Session Balance as of today (<code>' . date('M d, Y') . '</code>)',
        'class'      => 'bg-light text-secondary border',
    ],
    [
        'icon'       => 'fas fa-file-invoice-dollar',
        'icon_color' => 'text-primary',
        'label'      => 'Invoice Scope',
        'value'      => 'Open & Partially Paid Invoices',
        'class'      => 'bg-light text-dark border',
    ],
];
$context_session = $institution['active_session_name'] ?? $institution['active_session'] ?? $institution['session_name'] ?? '';
$context_note_html = 'Authoritative receivable invoice aging ledger (<code>fee_invoices</code>)';

include __DIR__ . '/components/report_context.php';

// -------------------------------------------------------------
// 2. KPI Summary Strip
// -------------------------------------------------------------
$report_kpis = [
    [
        'title'      => 'Outstanding Balance',
        'value_html' => htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') . ' ' . number_format($displayOutstanding, 2),
        'subtitle'   => 'Receivable invoice balance',
        'color'      => 'danger',
        'icon'       => 'fas fa-hourglass-half',
    ],
    [
        'title'      => 'Defaulter Invoices',
        'value'      => count($defaulters),
        'subtitle'   => 'Open and partially settled invoices',
        'color'      => 'primary',
        'icon'       => 'fas fa-file-invoice-dollar',
    ],
    [
        'title'      => 'Unique Students',
        'value'      => $uniqueStudentCount,
        'subtitle'   => 'Students with pending balance',
        'color'      => 'dark',
        'icon'       => 'fas fa-user-graduate',
    ],
    [
        'title'      => 'Overdue Invoices',
        'value'      => $overdueCount,
        'subtitle'   => 'Past published challan due date',
        'color'      => 'warning',
        'icon'       => 'fas fa-calendar-times',
    ],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-3';

include __DIR__ . '/components/report_kpi_grid.php';

// -------------------------------------------------------------
// 3. Primary Content Shell & Table
// Preserved Selectors:
//   - data-tour="reports-defaulters-table"
//   - id="defaultersTable"
//   - tr.defaulter-row, tr.defaulter-empty-row
//   - th.report-footer-label, th.defaulter-footer-val
// -------------------------------------------------------------
ob_start();
?>
<table id="defaultersTable" class="lib-table fee-report-table w-100 <?= empty($defaulters) ? 'has-empty-state' : '' ?>">
    <thead class="table-light">
        <tr>
            <th class="ps-3 ps-md-4">Student</th>
            <th>Roll No</th>
            <th>Class / Program</th>
            <th>Challan / Title</th>
            <th>Due Date</th>
            <th class="text-end">Total</th>
            <th class="text-end">Paid</th>
            <th class="text-end">Discount</th>
            <th class="text-end pe-3">Balance (<?= htmlspecialchars($currCode, ENT_QUOTES, 'UTF-8') ?>)</th>
            <th class="text-center">Overdue</th>
            <th class="pe-3 pe-md-4 text-center">Status</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($defaulters)): ?>
        <tr class="defaulter-empty-row">
            <td colspan="11" class="text-center py-5 defaulter-empty-state border-0">
                <?php
                $empty_icon = 'fas fa-shield-alt';
                $empty_icon_color = 'icon-success';
                $empty_title = 'No outstanding balances found';
                $empty_desc = 'All student invoices in this session are fully cleared and settled. There are currently no overdue accounts or pending fee installments.';
                $empty_actions_html = '<span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill font-size-12 fw-bold"><i class="fas fa-check-circle me-1"></i> 100% Session Clearance</span>';
                include __DIR__ . '/components/report_empty_state.php';
                ?>
            </td>
        </tr>
        <?php else: ?>
        <?php foreach ($defaulters as $d):
            $isOverdue = (int)$d['days_overdue'] > 0;
            $challanDisplay = !empty($d['challan_no']) ? $d['challan_no'] : (!empty($d['consumer_number']) ? $d['consumer_number'] : ('INV-' . ($d['invoice_id'] ?? '')));
        ?>
        <tr class="defaulter-row">
            <!-- Student -->
            <td class="ps-3 ps-md-4" data-label="Student">
                <div class="text-dark fw-bold text-truncate defaulter-student-name" title="<?= htmlspecialchars($d['student_name'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($d['student_name'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div class="small text-muted">ID: #<?= (int)$d['student_id'] ?></div>
            </td>

            <!-- Roll No -->
            <td data-label="Roll No">
                <span class="badge bg-light text-dark border"><?= htmlspecialchars($d['roll_no'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span>
            </td>

            <!-- Class / Program -->
            <td data-label="Class / Program">
                <div class="fw-semibold text-dark"><?= htmlspecialchars($d['class_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></div>
                <?php if (!empty($d['session_name'])): ?>
                    <span class="small text-muted"><?= htmlspecialchars($d['session_name'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </td>

            <!-- Invoice / Challan -->
            <td data-label="Challan / Title">
                <div class="fw-bold text-primary font-size-13"><?= htmlspecialchars($challanDisplay, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="small text-muted text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($d['invoice_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($d['invoice_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                </div>
            </td>

            <!-- Due Date -->
            <td data-label="Due Date">
                <span class="small text-nowrap fw-semibold <?= $isOverdue ? 'text-danger' : 'text-muted' ?>">
                    <?= date('M d, Y', strtotime($d['due_date'])) ?>
                </span>
            </td>

            <!-- Total Amount -->
            <td class="text-end" data-label="Total Amount">
                <span class="fw-semibold text-dark">
                    <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$d['total_amount'], 2) ?>
                </span>
            </td>

            <!-- Paid Amount -->
            <td class="text-end text-success" data-label="Paid Amount">
                <span class="fw-semibold">
                    <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$d['paid_amount'], 2) ?>
                </span>
            </td>

            <!-- Discount -->
            <td class="text-end text-muted" data-label="Discount">
                <span class="small">
                    <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$d['discount_amount'], 2) ?>
                </span>
            </td>

            <!-- Balance -->
            <td class="text-end pe-3 text-danger fw-bold" data-label="Balance">
                <span class="font-monospace">
                    <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format((float)$d['balance'], 2) ?>
                </span>
            </td>

            <!-- Overdue -->
            <td class="text-center" data-label="Days Overdue">
                <?php if ($isOverdue): ?>
                    <span class="badge bg-danger rounded-pill px-2 py-1 font-size-11">
                        <i class="fas fa-clock me-1"></i><?= (int)$d['days_overdue'] ?>d late
                    </span>
                <?php else: ?>
                    <span class="badge bg-light text-secondary border rounded-pill px-2 py-1 font-size-11">
                        Not due
                    </span>
                <?php endif; ?>
            </td>

            <!-- Status -->
            <td class="pe-3 pe-md-4 text-center" data-label="Status">
                <?php
                    $status = strtolower($d['status']);
                    if ($status === 'unpaid') {
                        echo '<span class="badge bg-danger text-white rounded-pill px-2 py-1">Unpaid</span>';
                    } elseif ($status === 'partial') {
                        echo '<span class="badge bg-warning text-dark rounded-pill px-2 py-1">Partial</span>';
                    } elseif ($status === 'overdue') {
                        echo '<span class="badge bg-dark text-white rounded-pill px-2 py-1">Overdue</span>';
                    } else {
                        echo '<span class="badge bg-secondary text-white rounded-pill px-2 py-1">' . htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8') . '</span>';
                    }
                ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <?php if (!empty($defaulters)): ?>
    <tfoot class="table-light">
        <tr class="report-footer-row fw-bold">
            <th colspan="8" class="text-end fw-bold report-footer-label">Total Outstanding Balance (<?= count($defaulters) ?> Accounts):</th>
            <th class="text-end pe-3 fw-bold text-danger defaulter-footer-val font-monospace">
                <?= htmlspecialchars($currSymbol, ENT_QUOTES, 'UTF-8') ?> <?= number_format($displayOutstanding, 2) ?>
            </th>
            <th colspan="2"></th>
        </tr>
    </tfoot>
    <?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_class = 'lib-table-card fee-report-table-card';
$content_shell_id = '';
$content_shell_header_html = '';

// Re-wrap in data-tour container for tour step 52.09 preservation
?>
<div data-tour="reports-defaulters-table">
    <?php include __DIR__ . '/components/report_content_shell.php'; ?>
</div>

<?php
// -------------------------------------------------------------
// 4. Audit & Source Disclosures
// -------------------------------------------------------------
$report_disclosures = [
    '<strong>Receivable Accounting Basis:</strong> Calculated from all active student invoices (<code>fee_invoices</code>) in open, partial, or overdue status where net balance (<code>total_amount - paid_amount</code>) is greater than zero.',
    '<strong>Aging Determination:</strong> Overdue days are measured strictly from the published challan due date against the current system date (<code>DATEDIFF(CURRENT_DATE(), due_date)</code>).',
    '<strong>Tenant &amp; Session Scoping:</strong> Strictly isolated to this institution and active academic session. Fully settled invoices are automatically excluded.',
];
$report_warnings = [];

include __DIR__ . '/components/report_disclosure.php';
