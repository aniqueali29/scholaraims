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
    ['title' => 'Students', 'value' => (int)($totals['students'] ?? 0), 'subtitle' => (int)($totals['cleared_students'] ?? 0) . ' cleared · ' . (int)($totals['outstanding_students'] ?? 0) . ' outstanding', 'color' => 'primary', 'icon' => 'fas fa-users'],
    ['title' => 'Annual Fee', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['gross_billed'] ?? 0), 2), 'subtitle' => 'Full contract and standalone charges', 'color' => 'primary', 'icon' => 'fas fa-file-invoice-dollar'],
    ['title' => 'Concession', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['discount_amount'] ?? 0), 2), 'subtitle' => 'Approved annual discounts', 'color' => 'warning', 'icon' => 'fas fa-percent'],
    ['title' => 'Net Fee', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['net_billed'] ?? 0), 2), 'subtitle' => 'Final fee after concession', 'color' => 'info', 'icon' => 'fas fa-calculator'],
    ['title' => 'Received', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['paid_amount'] ?? 0), 2), 'subtitle' => number_format((float)($totals['collection_rate'] ?? 0), 2) . '% of final fee', 'color' => 'success', 'icon' => 'fas fa-money-bill-wave'],
    ['title' => 'Closing Balance', 'value_html' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['outstanding_amount'] ?? 0), 2), 'subtitle' => htmlspecialchars($currency) . ' ' . number_format((float)($totals['current_arrears'] ?? 0), 2) . ' currently due', 'color' => 'danger', 'icon' => 'fas fa-wallet'],
];
$kpi_col_class = 'col-12 col-sm-6 col-xl-4 col-xxl-2';
include __DIR__ . '/components/report_kpi_grid.php';

ob_start();
?>
<table class="table table-hover align-middle mb-0 fee-report-table w-100 student-position-table">
    <thead class="table-light"><tr>
        <th class="ps-3">Student</th><th>Fee Category</th><th class="text-end">Annual Fee</th>
        <th class="text-end">Concession</th><th class="text-end">Net Fee</th><th class="text-end">Received</th>
        <th class="text-end">Closing Balance</th><th class="text-center">Records</th><th class="text-center pe-3">Position</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="9" class="text-center text-muted py-5">No student fee positions match these filters.</td></tr>
    <?php else: foreach ($rows as $row):
        $detailId = 'studentFeeStatement' . (int)$row['student_id'];
    ?>
        <tr class="student-position-summary-row">
            <td class="ps-3" data-label="Student">
                <div class="d-flex align-items-start gap-2">
                    <button class="btn btn-sm btn-light border rounded-circle student-statement-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $detailId ?>" aria-expanded="false" aria-controls="<?= $detailId ?>" title="Open complete annual statement"><i class="fas fa-chevron-down"></i></button>
                    <div><div class="fw-semibold text-dark"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="small text-muted"><?= htmlspecialchars($row['roll_no'] ?: 'No roll number', ENT_QUOTES, 'UTF-8') ?></div>
                <?php if (!empty($row['father_name'])): ?><div class="small text-muted">S/O <?= htmlspecialchars($row['father_name'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <div class="small text-muted"><?= htmlspecialchars($row['technology_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(trim(($row['class_name'] ?? '') . ' / ' . ($row['section'] ?? ''), ' /'), ENT_QUOTES, 'UTF-8') ?></div></div></div>
            </td>
            <td data-label="Fee Category"><span class="badge bg-light text-dark border"><?= htmlspecialchars($row['fee_category'], ENT_QUOTES, 'UTF-8') ?></span></td>
            <td class="text-end fw-semibold" data-label="Annual Fee"><?= number_format((float)$row['gross_billed'], 2) ?></td>
            <td class="text-end text-warning" data-label="Concession"><?= number_format((float)$row['discount_amount'], 2) ?></td>
            <td class="text-end fw-semibold" data-label="Net Fee"><?= number_format((float)$row['net_billed'], 2) ?></td>
            <td class="text-end text-success fw-semibold" data-label="Received"><?= number_format((float)$row['paid_amount'], 2) ?></td>
            <td class="text-end fw-bold <?= $row['outstanding_amount'] > 0.009 ? 'text-danger' : 'text-success' ?>" data-label="Closing Balance"><?= number_format((float)$row['outstanding_amount'], 2) ?><?php if ($row['credit_amount'] > 0.009): ?><div class="small text-info">Credit <?= number_format((float)$row['credit_amount'], 2) ?></div><?php endif; ?></td>
            <td class="text-center" data-label="Records"><div class="small text-nowrap"><?= (int)$row['invoice_count'] ?> invoice(s)</div><div class="small text-muted text-nowrap"><?= (int)$row['receipt_count'] ?> receipt(s)</div></td>
            <td class="text-center pe-3" data-label="Position"><span class="badge bg-<?= $row['collection_status'] === 'cleared' ? 'success' : 'danger' ?>-subtle text-<?= $row['collection_status'] === 'cleared' ? 'success' : 'danger' ?> border text-uppercase"><?= htmlspecialchars($row['collection_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
        </tr>
        <tr class="student-position-detail-row">
            <td colspan="9" class="p-0 border-0">
                <div class="collapse" id="<?= $detailId ?>">
                    <div class="student-annual-statement p-3 p-lg-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div><h6 class="fw-bold mb-1">Complete annual fee statement</h6><div class="small text-muted">All invoices, receipts, and scheduled annual dues for <?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?>.</div></div>
                            <span class="badge bg-primary-subtle text-primary border"><?= htmlspecialchars($row['fee_category'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="row g-2 mb-4 student-statement-totals">
                            <?php foreach ([
                                ['Annual Fee', $row['gross_billed'], 'text-primary'], ['Concession', $row['discount_amount'], 'text-warning'],
                                ['Final Net Fee', $row['net_billed'], 'text-dark'], ['Received', $row['paid_amount'], 'text-success'],
                                ['Due To Date', $row['due_to_date'], 'text-info'], ['Current Arrears', $row['current_arrears'], 'text-danger'],
                                ['Future Dues', $row['future_amount'], 'text-muted'], ['Closing Balance', $row['outstanding_amount'], 'text-danger'],
                            ] as $statementTotal): ?>
                                <div class="col-6 col-md-3"><div class="statement-total-card"><span><?= htmlspecialchars($statementTotal[0], ENT_QUOTES, 'UTF-8') ?></span><strong class="<?= $statementTotal[2] ?>"><?= htmlspecialchars($currency) ?> <?= number_format((float)$statementTotal[1], 2) ?></strong></div></div>
                            <?php endforeach; ?>
                        </div>

                        <h6 class="statement-section-title"><i class="fas fa-file-invoice me-2"></i>Invoices (<?= count($row['invoices']) ?>)</h6>
                        <div class="table-responsive mb-4"><table class="table table-sm statement-detail-table mb-0"><thead><tr><th>Invoice</th><th>Title</th><th>Issue Date</th><th>Due Date</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
                            <?php if (!$row['invoices']): ?><tr><td colspan="8" class="text-center text-muted py-3">No invoices found.</td></tr><?php else: foreach ($row['invoices'] as $invoice): ?>
                                <tr><td>#<?= (int)$invoice['id'] ?><?php if (!empty($invoice['consumer_number'])): ?><div class="small text-muted"><?= htmlspecialchars($invoice['consumer_number'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?></td><td><?= htmlspecialchars($invoice['title'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(formatDisplayDate($invoice['issue_date']), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(formatDisplayDate($invoice['due_date']), ENT_QUOTES, 'UTF-8') ?></td><td class="text-end"><?= number_format((float)$invoice['total_amount'], 2) ?></td><td class="text-end text-success"><?= number_format((float)$invoice['paid_amount'], 2) ?></td><td class="text-end"><?= number_format((float)$invoice['balance_amount'], 2) ?></td><td><span class="badge bg-light text-dark border text-uppercase"><?= htmlspecialchars($invoice['status'], ENT_QUOTES, 'UTF-8') ?></span></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody></table></div>

                        <h6 class="statement-section-title"><i class="fas fa-receipt me-2"></i>Payment receipts (<?= count($row['receipts']) ?>)</h6>
                        <div class="table-responsive mb-4"><table class="table table-sm statement-detail-table mb-0"><thead><tr><th>Receipt</th><th>Received Date</th><th>Invoice</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th><th class="text-end">Action</th></tr></thead><tbody>
                            <?php if (!$row['receipts']): ?><tr><td colspan="7" class="text-center text-muted py-3">No payments received.</td></tr><?php else: foreach ($row['receipts'] as $receipt): ?>
                                <tr><td>#<?= (int)$receipt['id'] ?></td><td><?= htmlspecialchars(formatDisplayDate($receipt['payment_date']), ENT_QUOTES, 'UTF-8') ?></td><td>#<?= (int)$receipt['invoice_id'] ?></td><td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $receipt['payment_method'])), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($receipt['transaction_ref'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td><td class="text-end fw-semibold text-success"><?= number_format((float)$receipt['amount'], 2) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(getAppBaseUrl() . 'print-fee-payment-receipt?payment_id=' . (int)$receipt['id'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><i class="fas fa-print me-1"></i>Receipt</a></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody></table></div>

                        <h6 class="statement-section-title"><i class="fas fa-calendar-alt me-2"></i>Annual installment schedule</h6>
                        <div class="table-responsive"><table class="table table-sm statement-detail-table mb-0"><thead><tr><th>#</th><th>Fee / Installment</th><th>Due Date</th><th>Source</th><th class="text-end">Scheduled Amount</th></tr></thead><tbody>
                            <?php if (!$row['schedule']): ?><tr><td colspan="5" class="text-center text-muted py-3">No annual schedule found.</td></tr><?php else: foreach ($row['schedule'] as $index => $item): ?>
                                <tr><td><?= $index + 1 ?></td><td><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(formatDisplayDate($item['due_date']), ENT_QUOTES, 'UTF-8') ?></td><td><span class="badge bg-light text-dark border text-capitalize"><?= htmlspecialchars($item['source'], ENT_QUOTES, 'UTF-8') ?></span></td><td class="text-end fw-semibold"><?= number_format((float)$item['amount'], 2) ?></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody></table></div>
                    </div>
                </div>
            </td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
    <?php if ($rows): ?><tfoot><tr class="table-light fw-bold"><td class="ps-3" colspan="2">Filtered totals</td><td class="text-end"><?= number_format((float)$totals['gross_billed'], 2) ?></td><td class="text-end text-warning"><?= number_format((float)$totals['discount_amount'], 2) ?></td><td class="text-end"><?= number_format((float)$totals['net_billed'], 2) ?></td><td class="text-end text-success"><?= number_format((float)$totals['paid_amount'], 2) ?></td><td class="text-end text-danger"><?= number_format((float)$totals['outstanding_amount'], 2) ?></td><td colspan="2"></td></tr></tfoot><?php endif; ?>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_id = 'studentFeePositionReport';
$content_shell_class = 'fee-report-table-card student-position-report';
$content_shell_header_html = '<div><h6 class="mb-1 fw-bold">Annual student fee register</h6><p class="mb-0 text-muted font-size-12">One student per row. Open a row to review every invoice, receipt, and scheduled installment without losing the annual totals.</p></div>';
include __DIR__ . '/components/report_content_shell.php';

