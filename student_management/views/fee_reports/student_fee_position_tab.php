<?php
if (empty($student_fee_position_report)) return;
$position = $student_fee_position_report;
$rows = $position['rows'] ?? [];
$totals = $position['totals'] ?? [];
$positionFilters = $position['filters'] ?? $student_position_filters ?? [];
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

$filter_form_id = 'studentFeePositionFilterForm';
$filter_form_action = 'fee_reports.php';
$filter_hidden_fields = ['report' => 'student-fee-position'];
$filter_reset_url = 'fee_reports.php?report=student-fee-position';
$filter_reset_id = 'studentFeePositionResetBtn';
$search_name = 'position_search';
$search_value = $positionFilters['search'] ?? '';
$search_placeholder = 'Search student, father name, roll number, or program...';
$search_id = 'studentFeePositionSearch';
ob_start();
include __DIR__ . '/components/student_position_filter_fields.php';
?>
<div class="col-12 col-sm-6 col-lg-2">
    <label class="report-filter-label" for="positionStatus">Position</label>
    <select class="form-select report-form-control" id="positionStatus" name="position_status">
        <?php foreach (['all' => 'All positions', 'cleared' => 'Cleared', 'outstanding' => 'Outstanding'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($positionFilters['status'] ?? 'all') === $value ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select>
</div>
<?php
$filter_fields_html = ob_get_clean();
include __DIR__ . '/components/report_filter_shell.php';

$report_kpis = [
    ['title' => 'Students', 'value' => (int)($totals['students'] ?? 0), 'subtitle' => 'One row per student', 'color' => 'primary', 'icon' => 'fas fa-users'],
    ['title' => 'Cleared', 'value' => (int)($totals['cleared_students'] ?? 0), 'subtitle' => 'No remaining balance', 'color' => 'success', 'icon' => 'fas fa-circle-check'],
    ['title' => 'Collected', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['paid_amount'] ?? 0), 2), 'subtitle' => number_format((float)($totals['collection_rate'] ?? 0), 2) . '% collection rate', 'color' => 'success', 'icon' => 'fas fa-money-bill-wave'],
    ['title' => 'Outstanding', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['outstanding_amount'] ?? 0), 2), 'subtitle' => (int)($totals['outstanding_students'] ?? 0) . ' students with balance', 'color' => 'danger', 'icon' => 'fas fa-wallet'],
];
include __DIR__ . '/components/report_kpi_grid.php';

ob_start();
?>
<table class="table table-hover align-middle mb-0 fee-report-table w-100 student-position-table">
    <thead class="table-light"><tr>
        <th class="ps-3">Student</th><th>Program / Class</th><th class="text-center">Invoices</th>
        <th class="text-end">Net Billed</th><th class="text-end">Concession</th><th class="text-end">Paid</th>
        <th class="text-end">Outstanding</th><th>Receipt Dates</th><th class="text-center pe-3">Position</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="9" class="text-center text-muted py-5">No student fee positions match these filters.</td></tr>
    <?php else: foreach ($rows as $row): ?>
        <tr>
            <td class="ps-3" data-label="Student">
                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="small text-muted"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></div>
                <?php if (!empty($row['father_name'])): ?><div class="small text-muted">S/O <?= htmlspecialchars($row['father_name'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            </td>
            <td data-label="Program / Class"><div><?= htmlspecialchars($row['technology_name'], ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= htmlspecialchars(trim(($row['class_name'] ?? '') . ' / ' . ($row['section'] ?? ''), ' /'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($row['shift'] ?? '', ENT_QUOTES, 'UTF-8') ?></small></td>
            <td class="text-center" data-label="Invoices"><?= (int)$row['invoice_count'] ?></td>
            <td class="text-end fw-semibold" data-label="Net Billed"><?= number_format((float)$row['net_billed'], 2) ?></td>
            <td class="text-end text-warning" data-label="Concession"><?= number_format((float)$row['discount_amount'], 2) ?></td>
            <td class="text-end text-success fw-semibold" data-label="Paid"><?= number_format((float)$row['paid_amount'], 2) ?></td>
            <td class="text-end fw-bold <?= $row['outstanding_amount'] > 0.009 ? 'text-danger' : 'text-success' ?>" data-label="Outstanding"><?= number_format((float)$row['outstanding_amount'], 2) ?></td>
            <td data-label="Receipt Dates"><div class="small text-nowrap">First: <?= htmlspecialchars(formatDisplayDate($row['first_received_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></div><div class="small text-nowrap">Last: <?= htmlspecialchars(formatDisplayDate($row['last_received_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></div><small class="text-muted"><?= (int)$row['receipt_count'] ?> receipt(s)</small><?php if (!empty($row['latest_receipt_id'])): ?><div><a class="small text-decoration-none" href="<?= htmlspecialchars(getAppBaseUrl() . 'print-fee-payment-receipt?payment_id=' . (int)$row['latest_receipt_id'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><i class="fas fa-print me-1"></i>Latest receipt</a></div><?php endif; ?></td>
            <td class="text-center pe-3" data-label="Position"><span class="badge bg-<?= $row['collection_status'] === 'cleared' ? 'success' : 'danger' ?>-subtle text-<?= $row['collection_status'] === 'cleared' ? 'success' : 'danger' ?> border text-uppercase"><?= htmlspecialchars($row['collection_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_id = 'studentFeePositionReport';
$content_shell_class = 'fee-report-table-card student-position-report';
$content_shell_header_html = '<div><h6 class="mb-1 fw-bold">Student-wise fee position</h6><p class="mb-0 text-muted font-size-12">Partial payments remain visible in Paid and Outstanding amounts; they are classified as Outstanding until the balance reaches zero.</p></div>';
include __DIR__ . '/components/report_content_shell.php';

