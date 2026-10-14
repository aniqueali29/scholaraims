<?php
/**
 * views/fee_reports/defaulters_table.php
 * ScholarAIMS - Outstanding Balances & Defaulters Register
 * Standardized Phase 2 / Batch B Layout
 * Requires: $defaulters (array), $total_outstanding (float)
 * Preserved Test Contract: "Date Basis: Current Outstanding Session Balance as of today"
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
// 1. Filter Panel (Standard 2-Row Filter Card Shell)
// -------------------------------------------------------------
$filter_form_id = 'defaultersFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_form_method = 'GET';
$filter_hidden_fields = [
    'report' => 'defaulters',
    'tab'    => 'defaulters',
];
$filter_reset_url = 'fee_reports.php?report=defaulters';
$filter_reset_id = 'defaultersResetBtn';
$filter_reset_title = 'Reset Filters';
$filter_submit_title = 'Apply Filters';
$filter_submit_text = 'Filter';
$filter_submit_id = 'defaulterFilterSubmitBtn';

$selected_tech_id = isset($_GET['defaulter_technology_id']) ? (int)$_GET['defaulter_technology_id'] : 0;
$selected_class_year = $_GET['defaulter_academic_year'] ?? 'all';
$selected_overdue_status = $_GET['overdue_status'] ?? 'all';
$techOptions = $available_technologies ?? [];

// Search bar configuration for Row 2
$search_name = 'defaulter_search';
$search_value = $_GET['defaulter_search'] ?? $_GET['search'] ?? '';
$search_placeholder = 'Search defaulter by student name, roll number, or challan #...';
$search_id = 'defaulterFilterSearch';

ob_start();
?>
<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="defaulterFilterSession" class="report-filter-label">Academic Session</label>
    <select class="form-select report-form-control" id="defaulterFilterSession" name="session_id">
        <?php include __DIR__ . '/components/session_options.php'; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="defaulterFilterTechnology" class="report-filter-label">Program / Tech</label>
    <select class="form-select report-form-control" id="defaulterFilterTechnology" name="defaulter_technology_id">
        <option value="0">All Programs</option>
        <?php foreach ($techOptions as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ($selected_tech_id === (int)$t['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="defaulterFilterAcademicYear" class="report-filter-label">Academic Year</label>
    <select class="form-select report-form-control" id="defaulterFilterAcademicYear" name="defaulter_academic_year">
        <?php include __DIR__ . '/components/class_year_options.php'; ?>
    </select>
</div>

<div class="col-12 col-sm-6 col-md-3 col-lg-3">
    <label for="defaulterFilterStatus" class="report-filter-label">Overdue Status</label>
    <select class="form-select report-form-control" id="defaulterFilterStatus" name="overdue_status">
        <option value="all" <?= $selected_overdue_status === 'all' ? 'selected' : '' ?>>All Unsettled</option>
        <option value="overdue_only" <?= $selected_overdue_status === 'overdue_only' ? 'selected' : '' ?>>Overdue (> 0 Days)</option>
        <option value="current" <?= $selected_overdue_status === 'current' ? 'selected' : '' ?>>Current (Within Due Date)</option>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();

include __DIR__ . '/components/report_filter_shell.php';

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
                    <?= htmlspecialchars(formatDisplayDate($d['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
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


