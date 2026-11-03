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

$summaryItems = [
    ['Students', number_format((int)($totals['students'] ?? 0)), (int)($totals['cleared_students'] ?? 0) . ' cleared · ' . (int)($totals['outstanding_students'] ?? 0) . ' outstanding', ''],
    ['Total Fee', $currency . ' ' . number_format((float)($totals['gross_billed'] ?? 0), 0), '', ''],
    ['Discount', $currency . ' ' . number_format((float)($totals['discount_amount'] ?? 0), 0), '', 'text-warning'],
    ['Fee After Discount', $currency . ' ' . number_format((float)($totals['net_billed'] ?? 0), 0), '', ''],
    ['Amount Paid', $currency . ' ' . number_format((float)($totals['paid_amount'] ?? 0), 0), number_format((float)($totals['collection_rate'] ?? 0), 1) . '% collected', 'text-success'],
    ['Balance Left', $currency . ' ' . number_format((float)($totals['outstanding_amount'] ?? 0), 0), '', 'text-danger'],
];
?>
<section class="student-position-filter-summary mb-3" aria-label="Filtered report summary">
    <?php foreach ($summaryItems as [$label, $value, $meta, $valueClass]): ?>
        <div class="student-position-filter-summary-item">
            <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
            <strong class="<?= htmlspecialchars($valueClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?></strong>
            <?php if ($meta !== ''): ?><small><?= htmlspecialchars($meta, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
<?php

ob_start();
?>
<table class="table table-hover align-middle mb-0 fee-report-table w-100 student-position-table">
    <thead class="table-light"><tr>
        <th class="ps-3">Student</th><th>Fee / Discount Type</th><th class="text-end">Total Fee</th>
        <th class="text-end">Discount</th><th class="text-end">Fee After Discount</th><th class="text-end">Amount Paid</th>
        <th class="text-end">Balance Left</th><th class="text-center">Records</th><th class="text-center pe-3">Position</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="9" class="text-center text-muted py-5">No student fee positions match these filters.</td></tr>
    <?php else: foreach ($rows as $row):
        $detailId = 'studentFeeStatement' . (int)$row['student_id'];
        $scheduleId = 'studentInstallmentSchedule' . (int)$row['student_id'];
        $followUpCase = $row['follow_up_case'] ?? null;
        $followUpStatus = (string)($followUpCase['status'] ?? '');
        $followUpLabel = $followUpStatus !== '' ? ($finance_follow_up_statuses[$followUpStatus] ?? ucfirst($followUpStatus)) : 'Open case';
        $admissionScheduleCount = count(array_filter($row['schedule'], static fn(array $item): bool => ($item['purpose'] ?? '') === 'admission'));
        $installmentScheduleCount = count($row['schedule']) - $admissionScheduleCount;
        $scheduleSummary = $admissionScheduleCount > 0
            ? ($installmentScheduleCount > 0 ? 'Admission + ' . $installmentScheduleCount . ' installments' : 'Admission fee')
            : $installmentScheduleCount . ' installments';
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
            <td data-label="Fee / Discount Type"><span class="badge bg-light text-dark border"><?= htmlspecialchars($row['fee_category'], ENT_QUOTES, 'UTF-8') ?></span></td>
            <td class="text-end fw-semibold" data-label="Total Fee"><?= number_format((float)$row['gross_billed'], 2) ?></td>
            <td class="text-end text-warning" data-label="Discount"><?= number_format((float)$row['discount_amount'], 2) ?></td>
            <td class="text-end fw-semibold" data-label="Fee After Discount"><?= number_format((float)$row['net_billed'], 2) ?></td>
            <td class="text-end text-success fw-semibold" data-label="Amount Paid"><?= number_format((float)$row['paid_amount'], 2) ?></td>
            <td class="text-end fw-bold <?= $row['outstanding_amount'] > 0.009 ? 'text-danger' : 'text-success' ?>" data-label="Balance Left"><?= number_format((float)$row['outstanding_amount'], 2) ?><?php if ($row['credit_amount'] > 0.009): ?><div class="small text-info">Credit <?= number_format((float)$row['credit_amount'], 2) ?></div><?php endif; ?></td>
            <td class="text-center" data-label="Records"><div class="small text-nowrap"><?= (int)$row['invoice_count'] ?> invoice(s)</div><div class="small text-muted text-nowrap"><?= (int)($row['collection_count'] ?? $row['receipt_count']) ?> collection(s)</div><button type="button" class="finance-case-button<?= $followUpStatus !== '' ? ' has-case' : '' ?>" data-finance-case-open data-student-id="<?= (int)$row['student_id'] ?>" data-session-id="<?= (int)($positionFilters['session_id'] ?? 0) ?>" data-student-name="<?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-clipboard-check"></i><span><?= htmlspecialchars($followUpLabel, ENT_QUOTES, 'UTF-8') ?></span></button></td>
            <td class="text-center pe-3" data-label="Position"><span class="badge bg-<?= $row['collection_status'] === 'cleared' ? 'success' : 'danger' ?>-subtle text-<?= $row['collection_status'] === 'cleared' ? 'success' : 'danger' ?> border text-uppercase"><?= htmlspecialchars($row['collection_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
        </tr>
        <tr class="student-position-detail-row">
            <td colspan="9" class="p-0 border-0">
                <div class="collapse" id="<?= $detailId ?>">
                    <div class="student-annual-statement p-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div><h6 class="fw-bold mb-0">Annual fee statement</h6><div class="small text-muted"><?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?> · all invoices, receipts, and installments</div></div>
                            <span class="badge bg-primary-subtle text-primary border"><?= htmlspecialchars($row['fee_category'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="student-statement-totals mb-3">
                            <?php foreach ([
                                ['Total Fee', $row['gross_billed'], 'text-primary'], ['Discount', $row['discount_amount'], 'text-warning'],
                                ['Fee After Discount', $row['net_billed'], 'text-dark'], ['Amount Paid', $row['paid_amount'], 'text-success'],
                                ['Expected By Today', $row['due_to_date'], 'text-info'], ['Late Payment', $row['current_arrears'], 'text-danger'],
                                ['Not Yet Due', $row['future_amount'], 'text-muted'], ['Balance Left', $row['outstanding_amount'], 'text-danger'],
                            ] as $statementTotal): ?>
                                <div class="statement-total-item"><span><?= htmlspecialchars($statementTotal[0], ENT_QUOTES, 'UTF-8') ?></span><strong class="<?= $statementTotal[2] ?>"><?= htmlspecialchars($currency) ?> <?= number_format((float)$statementTotal[1], 0) ?></strong></div>
                            <?php endforeach; ?>
                        </div>

                        <div class="statement-record-grid mb-3">
                        <section><h6 class="statement-section-title"><i class="fas fa-file-invoice me-2"></i>Charges raised <span><?= count($row['invoices']) ?></span></h6><div class="statement-section-help">Each invoice is an amount charged to the student.</div>
                        <div class="table-responsive statement-scroll"><table class="table table-sm statement-detail-table statement-invoice-table mb-0"><thead><tr><th>Invoice / Title</th><th>Dates</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th>Status</th></tr></thead><tbody>
                            <?php if (!$row['invoices']): ?><tr><td colspan="8" class="text-center text-muted py-3">No invoices found.</td></tr><?php else: foreach ($row['invoices'] as $invoice): ?>
                                <tr><td><strong>#<?= (int)$invoice['id'] ?></strong><?php if (!empty($invoice['consumer_number'])): ?><span class="small text-muted ms-1"><?= htmlspecialchars($invoice['consumer_number'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?><div class="text-muted statement-cell-title"><?= htmlspecialchars($invoice['title'], ENT_QUOTES, 'UTF-8') ?></div></td><td class="installment-dates"><span><small>Issued</small><?= htmlspecialchars(formatDisplayDate($invoice['issue_date']), ENT_QUOTES, 'UTF-8') ?></span><span><small>Due</small><?= htmlspecialchars(formatDisplayDate($invoice['due_date']), ENT_QUOTES, 'UTF-8') ?></span><span><small>Received</small><?= !empty($invoice['received_date']) ? htmlspecialchars(formatDisplayDate($invoice['received_date']), ENT_QUOTES, 'UTF-8') : '—' ?></span></td><td class="text-end"><?= number_format((float)$invoice['total_amount'], 0) ?></td><td class="text-end text-success"><?= number_format((float)$invoice['paid_amount'], 0) ?><div class="small text-muted">Bal <?= number_format((float)$invoice['balance_amount'], 0) ?></div></td><td><span class="statement-status status-<?= htmlspecialchars(strtolower($invoice['status']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($invoice['status'], ENT_QUOTES, 'UTF-8') ?></span></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody></table></div></section>

                        <?php $paymentCollections = $row['collections'] ?? FeeReportService::consolidatePaymentCollections($row['receipts'] ?? []); ?>
                        <section><h6 class="statement-section-title"><i class="fas fa-receipt me-2"></i>Payments received <span><?= count($paymentCollections) ?></span></h6><div class="statement-section-help">One collection is one cashier transaction; its amount may be allocated across several invoices.</div>
                        <div class="table-responsive statement-scroll"><table class="table table-sm statement-detail-table statement-payment-table mb-0"><thead><tr><th>Receipt / Invoice</th><th>Received / Method</th><th class="text-end">Amount</th><th class="text-end">Action</th></tr></thead><tbody>
                            <?php if (!$paymentCollections): ?><tr><td colspan="7" class="text-center text-muted py-3">No payments received.</td></tr><?php else: foreach ($paymentCollections as $collection): $invoiceLabels = implode(' | ', array_map(static fn(int $id): string => '#' . $id, $collection['invoice_ids'])); $printQuery = count($collection['payment_ids']) > 1 ? 'payment_ids=' . implode(',', $collection['payment_ids']) : 'payment_id=' . (int)$collection['id']; ?>
                                <tr><td><strong><?= htmlspecialchars($collection['receipt_code'], ENT_QUOTES, 'UTF-8') ?></strong><div class="small text-muted statement-cell-meta"><span>Invoice<?= count($collection['invoice_ids']) === 1 ? '' : 's' ?> <?= htmlspecialchars($invoiceLabels, ENT_QUOTES, 'UTF-8') ?></span><?php if (!empty($collection['transaction_ref'])): ?><span><?= htmlspecialchars($collection['transaction_ref'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></div></td><td><span class="text-nowrap"><?= htmlspecialchars(formatDisplayDate($collection['payment_date']), ENT_QUOTES, 'UTF-8') ?></span><div class="small text-muted"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $collection['payment_method'])), ENT_QUOTES, 'UTF-8') ?></div></td><td class="text-end fw-semibold text-success"><?= number_format((float)$collection['amount'], 0) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary statement-receipt-btn" href="<?= htmlspecialchars(getAppBaseUrl() . 'print-fee-payment-receipt?' . $printQuery, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" aria-label="Print <?= htmlspecialchars($collection['receipt_code'], ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-print"></i></a></td></tr>
                            <?php endforeach; endif; ?>
                        </tbody></table></div></section></div>

                        <?php if (!$row['schedule']): ?><div class="text-center text-muted py-3">No annual schedule found.</div><?php else: ?>
                            <button class="installment-schedule-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $scheduleId ?>" aria-expanded="false" aria-controls="<?= $scheduleId ?>">
                                <span><i class="fas fa-calendar-alt me-2"></i><strong>Annual installment schedule</strong><small><?= htmlspecialchars($scheduleSummary, ENT_QUOTES, 'UTF-8') ?></small></span>
                                <span class="installment-schedule-action">View details <i class="fas fa-chevron-down"></i></span>
                            </button>
                            <div class="collapse installment-schedule-content" id="<?= $scheduleId ?>"><div class="table-responsive installment-register-wrap"><table class="table table-sm installment-register-table mb-0"><thead><tr><th>Installment</th><th>Dates</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
                            <?php $installmentSequence = 0; foreach ($row['schedule'] as $item): $isAdmission = ($item['purpose'] ?? '') === 'admission'; if (!$isAdmission) $installmentSequence++; ?>
                                <tr><td><span class="installment-sequence"><?= $isAdmission ? 'A' : $installmentSequence ?></span><strong><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></strong></td><td class="installment-dates"><span><small>Issued</small><?= $item['issue_date'] !== '' ? htmlspecialchars(formatDisplayDate($item['issue_date']), ENT_QUOTES, 'UTF-8') : '—' ?></span><span><small>Due</small><?= $item['due_date'] !== '' ? htmlspecialchars(formatDisplayDate($item['due_date']), ENT_QUOTES, 'UTF-8') : '—' ?></span><span><small>Received</small><?= $item['received_date'] !== '' ? htmlspecialchars(formatDisplayDate($item['received_date']), ENT_QUOTES, 'UTF-8') : '—' ?></span></td><td class="text-end fw-semibold"><?= number_format((float)$item['amount'], 0) ?></td><td class="text-end text-success"><?= number_format((float)$item['paid_amount'], 0) ?></td><td class="text-end <?= $item['balance_amount'] > 0.009 ? 'text-danger' : 'text-muted' ?>"><?= number_format((float)$item['balance_amount'], 0) ?></td><td><span class="statement-status status-<?= htmlspecialchars($item['payment_status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($item['payment_status'], ENT_QUOTES, 'UTF-8') ?></span></td></tr>
                            <?php endforeach; ?>
                            </tbody></table></div></div>
                        <?php endif; ?>
                    </div>
                </div>
            </td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>
<?php
$content_html = ob_get_clean();
$content_shell_id = 'studentFeePositionReport';
$content_shell_class = 'fee-report-table-card student-position-report';
$content_shell_header_html = '<div><h6 class="mb-1 fw-bold">Annual student fee register</h6><p class="mb-0 text-muted font-size-12">One student per row. Open a row to review every invoice, receipt, and scheduled installment without losing the annual totals.</p></div>';
include __DIR__ . '/components/report_content_shell.php';

$positionPagination = $student_fee_position_pagination ?? ['page' => 1, 'pages' => 1, 'total' => count($rows), 'page_size' => 50];
if ((int)$positionPagination['pages'] > 1):
    $positionPageParams = [
        'report' => 'student-fee-position',
        'session_id' => $selected_session_val,
        'position_date_basis' => $positionFilters['date_basis'] ?? 'received',
        'position_start_date' => $positionFilters['start_date'] ?? '',
        'position_end_date' => $positionFilters['end_date'] ?? '',
        'position_status' => $positionFilters['status'] ?? 'all',
        'position_technology_id' => $positionFilters['technology_id'] ?? 0,
        'position_shift' => $positionFilters['shift'] ?? 'all',
        'position_academic_year' => $positionFilters['academic_year'] ?? 'all',
        'position_search' => $positionFilters['search'] ?? '',
    ];
    $positionPageLink = static function(int $page) use ($positionPageParams): string {
        return 'fee_reports.php?' . http_build_query(array_merge($positionPageParams, ['position_page' => $page]));
    };
?>
<nav class="fee-position-pagination" aria-label="Student fee register pages">
    <span>Showing <?= (($positionPagination['page'] - 1) * $positionPagination['page_size']) + 1 ?>–<?= min($positionPagination['total'], $positionPagination['page'] * $positionPagination['page_size']) ?> of <?= (int)$positionPagination['total'] ?> students</span>
    <div class="btn-group btn-group-sm">
        <a class="btn btn-outline-secondary <?= $positionPagination['page'] <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars($positionPageLink(max(1, $positionPagination['page'] - 1)), ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($positionPageLink(max(1, $positionPagination['page'] - 1)), ENT_QUOTES, 'UTF-8') ?>" aria-label="Previous page">Previous</a>
        <span class="btn btn-light disabled">Page <?= (int)$positionPagination['page'] ?> of <?= (int)$positionPagination['pages'] ?></span>
        <a class="btn btn-outline-secondary <?= $positionPagination['page'] >= $positionPagination['pages'] ? 'disabled' : '' ?>" href="<?= htmlspecialchars($positionPageLink(min($positionPagination['pages'], $positionPagination['page'] + 1)), ENT_QUOTES, 'UTF-8') ?>" data-module="<?= htmlspecialchars($positionPageLink(min($positionPagination['pages'], $positionPagination['page'] + 1)), ENT_QUOTES, 'UTF-8') ?>" aria-label="Next page">Next</a>
    </div>
</nav>
<?php endif; ?>

<?php
$feeReportPreviewUrl = getAppBaseUrl() . 'student_management/preview';
$feeReportPreviewCsrf = (string)($_SESSION['csrf_token'] ?? generateCSRFToken());
?>
<iframe class="d-none" name="studentPositionExportTarget" title="Excel export download"></iframe>
<div class="modal fade" id="studentPositionExportModal" tabindex="-1" aria-labelledby="studentPositionExportTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow-lg fee-position-export-modal">
            <form id="studentPositionExportForm" class="student-fee-excel-export-form" method="POST" action="<?= htmlspecialchars(getAppBaseUrl() . 'student_management/fee_reports.php', ENT_QUOTES, 'UTF-8') ?>" target="studentPositionExportTarget">
                <div class="modal-header border-bottom px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-bold" id="studentPositionExportTitle"><i class="fas fa-file-excel me-2 text-success"></i>Export Consolidated Fee Position</h5>
                        <div class="small text-muted mt-1">Download the filtered student-level summary workbook.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="export_student_fee_position_xlsx">
                    <input type="hidden" name="ajax" value="1">
                    <input type="hidden" name="source" value="fee_reports">
                    <input type="hidden" name="doc_type" value="workbook">
                    <input type="hidden" name="workbook_type" value="student_fee_position">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($feeReportPreviewCsrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="session_id" value="<?= htmlspecialchars((string)$selected_session_val, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_date_basis" value="<?= htmlspecialchars((string)($positionFilters['date_basis'] ?? 'received'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_start_date" value="<?= htmlspecialchars((string)($positionFilters['start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_end_date" value="<?= htmlspecialchars((string)($positionFilters['end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_status" value="<?= htmlspecialchars((string)($positionFilters['status'] ?? 'all'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_technology_id" value="<?= (int)($positionFilters['technology_id'] ?? 0) ?>">
                    <input type="hidden" name="position_shift" value="<?= htmlspecialchars((string)($positionFilters['shift'] ?? 'all'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_academic_year" value="<?= htmlspecialchars((string)($positionFilters['academic_year'] ?? 'all'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_search" value="<?= htmlspecialchars((string)($positionFilters['search'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <fieldset class="mb-3">
                        <legend class="fee-position-export-section-title">Export format</legend>
                        <div class="fee-position-export-format-card">
                            <span class="fee-position-export-format-icon"><i class="fas fa-file-excel" aria-hidden="true"></i></span>
                            <span><strong>Excel workbook</strong><small>Fee register, payments, and installments</small></span>
                            <i class="fas fa-check-circle ms-auto text-success" aria-hidden="true"></i>
                        </div>
                    </fieldset>
                    <div class="fee-position-export-record-filter mb-3">
                        <span class="fee-position-export-section-title mb-2">Records to export</span>
                        <div class="form-control bg-white">Current filtered student fee register</div>
                        <div class="small text-muted mt-2">The selected session, date range, program, academic year, shift, position, and search filters will be applied automatically.</div>
                    </div>
                    <details class="fee-position-export-column-customizer">
                        <summary>
                            <span><strong>Customize columns</strong><small><span id="studentPositionExportCount"><?= count($student_position_export_default_columns ?? []) ?></span> of <?= array_sum(array_map('count', $student_position_export_columns ?? [])) ?> selected</small></span>
                            <i class="fas fa-chevron-down fee-position-export-column-customizer-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="fee-position-export-column-customizer-body">
                            <div class="d-flex justify-content-end mb-3">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Column selection controls">
                                    <button type="button" class="btn btn-outline-primary" data-fee-position-export="select-all">Select all</button>
                                    <button type="button" class="btn btn-outline-secondary" data-fee-position-export="clear">Clear</button>
                                </div>
                            </div>
                            <div class="fee-position-export-groups">
                                <?php foreach (($student_position_export_columns ?? []) as $group => $columns): ?>
                                    <fieldset class="fee-position-export-group">
                                        <legend><?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?></legend>
                                        <div class="fee-position-export-grid">
                                            <?php foreach ($columns as $key => $label): $isDefault = in_array($key, $student_position_export_default_columns ?? [], true); ?>
                                                <label class="fee-position-export-option">
                                                    <input class="form-check-input" type="checkbox" name="export_columns[]" value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" data-default="<?= $isDefault ? '1' : '0' ?>" <?= $isDefault ? 'checked' : '' ?>>
                                                    <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </details>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-outline-primary rounded-pill px-4 fw-bold" data-report-preview formaction="<?= htmlspecialchars($feeReportPreviewUrl, ENT_QUOTES, 'UTF-8') ?>" formtarget="_blank"><i class="fas fa-eye me-2"></i>Preview in Portal</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" data-excel-download><i class="fas fa-download me-2"></i>Download Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="studentReceivablesMasterExportModal" tabindex="-1" aria-labelledby="studentReceivablesMasterExportTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow-lg fee-position-export-modal">
            <form id="studentReceivablesMasterExportForm" class="student-fee-excel-export-form" method="POST" action="<?= htmlspecialchars(getAppBaseUrl() . 'student_management/fee_reports.php', ENT_QUOTES, 'UTF-8') ?>" target="studentPositionExportTarget">
                <div class="modal-header border-bottom px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-bold" id="studentReceivablesMasterExportTitle"><i class="fas fa-file-invoice-dollar me-2 text-success"></i>Export Student Receivables Master</h5>
                        <div class="small text-muted mt-1">Choose the invoice columns for the detailed receivables workbook.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="export_student_receivables_master_xlsx">
                    <input type="hidden" name="ajax" value="1">
                    <input type="hidden" name="source" value="fee_reports">
                    <input type="hidden" name="doc_type" value="workbook">
                    <input type="hidden" name="workbook_type" value="student_receivables_master">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($feeReportPreviewCsrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="session_id" value="<?= htmlspecialchars((string)$selected_session_val, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_date_basis" value="<?= htmlspecialchars((string)($positionFilters['date_basis'] ?? 'received'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_start_date" value="<?= htmlspecialchars((string)($positionFilters['start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_end_date" value="<?= htmlspecialchars((string)($positionFilters['end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_status" value="<?= htmlspecialchars((string)($positionFilters['status'] ?? 'all'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_technology_id" value="<?= (int)($positionFilters['technology_id'] ?? 0) ?>">
                    <input type="hidden" name="position_shift" value="<?= htmlspecialchars((string)($positionFilters['shift'] ?? 'all'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_academic_year" value="<?= htmlspecialchars((string)($positionFilters['academic_year'] ?? 'all'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="position_search" value="<?= htmlspecialchars((string)($positionFilters['search'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <fieldset class="mb-3">
                        <legend class="fee-position-export-section-title">Export format</legend>
                        <div class="fee-position-export-format-card">
                            <span class="fee-position-export-format-icon"><i class="fas fa-file-excel" aria-hidden="true"></i></span>
                            <span><strong>Excel workbook</strong><small>Invoice receivables, receipt allocations, and installment schedule</small></span>
                            <i class="fas fa-check-circle ms-auto text-success" aria-hidden="true"></i>
                        </div>
                    </fieldset>
                    <div class="fee-position-export-record-filter mb-3">
                        <span class="fee-position-export-section-title mb-2">Records to export</span>
                        <div class="form-control bg-white">Current filtered student receivables</div>
                        <div class="small text-muted mt-2">The current session, date, program, academic year, shift, position, and search filters are applied automatically.</div>
                    </div>
                    <details class="fee-position-export-column-customizer">
                        <summary>
                            <span><strong>Customize invoice columns</strong><small><span id="studentReceivablesExportCount"><?= count($student_receivables_export_default_columns ?? []) ?></span> of <?= array_sum(array_map('count', $student_receivables_export_columns ?? [])) ?> selected</small></span>
                            <i class="fas fa-chevron-down fee-position-export-column-customizer-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="fee-position-export-column-customizer-body">
                            <div class="d-flex justify-content-end mb-3">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Receivables column selection controls">
                                    <button type="button" class="btn btn-outline-primary" data-receivables-export="recommended">Recommended</button>
                                    <button type="button" class="btn btn-outline-primary" data-receivables-export="select-all">Select all</button>
                                    <button type="button" class="btn btn-outline-secondary" data-receivables-export="clear">Clear</button>
                                </div>
                            </div>
                            <div class="fee-position-export-groups">
                                <?php foreach (($student_receivables_export_columns ?? []) as $group => $columns): ?>
                                    <fieldset class="fee-position-export-group">
                                        <legend><?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?></legend>
                                        <div class="fee-position-export-grid">
                                            <?php foreach ($columns as $key => $label): $isDefault = in_array($key, $student_receivables_export_default_columns ?? [], true); ?>
                                                <label class="fee-position-export-option">
                                                    <input class="form-check-input" type="checkbox" name="master_columns[]" value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" data-default="<?= $isDefault ? '1' : '0' ?>" <?= $isDefault ? 'checked' : '' ?>>
                                                    <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </details>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-outline-primary rounded-pill px-4 fw-bold" data-report-preview formaction="<?= htmlspecialchars($feeReportPreviewUrl, ENT_QUOTES, 'UTF-8') ?>" formtarget="_blank"><i class="fas fa-eye me-2"></i>Preview in Portal</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" data-excel-download><i class="fas fa-download me-2"></i>Download Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$studentFeeReportCommonFields = [
    'ajax' => '1',
    'source' => 'fee_reports',
    'doc_type' => 'workbook',
    'csrf_token' => $feeReportPreviewCsrf,
    'session_id' => (string)$selected_session_val,
    'position_date_basis' => (string)($positionFilters['date_basis'] ?? 'received'),
    'position_start_date' => (string)($positionFilters['start_date'] ?? ''),
    'position_end_date' => (string)($positionFilters['end_date'] ?? ''),
    'position_status' => (string)($positionFilters['status'] ?? 'all'),
    'position_technology_id' => (string)(int)($positionFilters['technology_id'] ?? 0),
    'position_shift' => (string)($positionFilters['shift'] ?? 'all'),
    'position_academic_year' => (string)($positionFilters['academic_year'] ?? 'all'),
    'position_search' => (string)($positionFilters['search'] ?? ''),
];
?>
<div class="modal fade" id="studentCollectionsReconciliationExportModal" tabindex="-1" aria-labelledby="studentCollectionsReconciliationExportTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg fee-position-export-modal">
            <form id="studentCollectionsReconciliationExportForm" class="student-fee-excel-export-form" method="POST" action="<?= htmlspecialchars(getAppBaseUrl() . 'student_management/fee_reports.php', ENT_QUOTES, 'UTF-8') ?>" target="studentPositionExportTarget">
                <div class="modal-header border-bottom px-4 py-3">
                    <div><h5 class="modal-title fw-bold" id="studentCollectionsReconciliationExportTitle"><i class="fas fa-building-columns me-2 text-info"></i>Collections &amp; Bank Reconciliation</h5><div class="small text-muted mt-1">Receipt-level collections prepared for matching against a bank statement.</div></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="export_collections_reconciliation_xlsx">
                    <input type="hidden" name="workbook_type" value="collections_reconciliation">
                    <?php foreach ($studentFeeReportCommonFields as $name => $value): ?><input type="hidden" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
                    <div class="fee-position-export-format-card mb-3"><span class="fee-position-export-format-icon"><i class="fas fa-file-excel"></i></span><span><strong>Excel workbook</strong><small>Collections register and payment-method control summary</small></span><i class="fas fa-check-circle ms-auto text-success"></i></div>
                    <div class="fee-position-export-record-filter"><span class="fee-position-export-section-title mb-2">Reconciliation scope</span><div class="form-control bg-white">Current filtered receipts and student fee records</div><div class="small text-muted mt-2">System transaction references are exported. Bank statement reference, value date, match status, variance, and remarks remain ready for reconciliation without inventing a bank match.</div></div>
                </div>
                <div class="modal-footer border-top px-4 py-3"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-outline-primary rounded-pill px-4 fw-bold" data-report-preview formaction="<?= htmlspecialchars($feeReportPreviewUrl, ENT_QUOTES, 'UTF-8') ?>" formtarget="_blank"><i class="fas fa-eye me-2"></i>Preview in Portal</button><button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" data-excel-download><i class="fas fa-download me-2"></i>Download Excel</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="studentOutstandingAgingExportModal" tabindex="-1" aria-labelledby="studentOutstandingAgingExportTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg fee-position-export-modal">
            <form id="studentOutstandingAgingExportForm" class="student-fee-excel-export-form" method="POST" action="<?= htmlspecialchars(getAppBaseUrl() . 'student_management/fee_reports.php', ENT_QUOTES, 'UTF-8') ?>" target="studentPositionExportTarget">
                <div class="modal-header border-bottom px-4 py-3">
                    <div><h5 class="modal-title fw-bold" id="studentOutstandingAgingExportTitle"><i class="fas fa-clock-rotate-left me-2 text-danger"></i>Outstanding Receivables &amp; Aging</h5><div class="small text-muted mt-1">One student summary row with separate unpaid invoice detail.</div></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="export_outstanding_aging_xlsx">
                    <input type="hidden" name="workbook_type" value="outstanding_aging">
                    <?php foreach ($studentFeeReportCommonFields as $name => $value): ?><input type="hidden" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
                    <div class="fee-position-export-format-card mb-3"><span class="fee-position-export-format-icon"><i class="fas fa-file-excel"></i></span><span><strong>Excel workbook</strong><small>Outstanding summary, aging, and unpaid invoice detail</small></span><i class="fas fa-check-circle ms-auto text-success"></i></div>
                    <div class="fee-position-export-record-filter"><span class="fee-position-export-section-title mb-2">Records to export</span><div class="form-control bg-white">Students with a remaining package balance</div><div class="small text-muted mt-2">Overdue and future amounts remain separate. Package balances are counted once per student.</div></div>
                </div>
                <div class="modal-footer border-top px-4 py-3"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-outline-primary rounded-pill px-4 fw-bold" data-report-preview formaction="<?= htmlspecialchars($feeReportPreviewUrl, ENT_QUOTES, 'UTF-8') ?>" formtarget="_blank"><i class="fas fa-eye me-2"></i>Preview in Portal</button><button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" data-excel-download><i class="fas fa-download me-2"></i>Download Excel</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="financeFollowUpModal" tabindex="-1" aria-labelledby="financeFollowUpTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content finance-follow-up-modal">
            <div class="modal-header">
                <div><h5 class="modal-title" id="financeFollowUpTitle">Finance follow-up</h5><div class="small text-muted" id="financeFollowUpStudent"></div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="financeFollowUpForm" method="POST" action="fee_reports.php?ajax=1" data-ajax-self="true">
                <div class="modal-body">
                    <input type="hidden" name="action" value="save_finance_follow_up">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($finance_follow_up_csrf ?? generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="student_id" id="financeCaseStudentId" value="">
                    <input type="hidden" name="session_id" id="financeCaseSessionId" value="">
                    <input type="hidden" name="case_id" id="financeCaseId" value="">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="financeCaseIssueType">Issue type</label><select class="form-select" id="financeCaseIssueType" name="issue_type" required><?php foreach ($finance_follow_up_issue_types as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label" for="financeCaseStatus">Status</label><select class="form-select" id="financeCaseStatus" name="status" required><?php foreach ($finance_follow_up_statuses as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label" for="financeCaseAssignee">Assigned to</label><select class="form-select" id="financeCaseAssignee" name="assigned_to_user_id"><option value="">Unassigned</option><?php foreach ($finance_follow_up_users as $staff): ?><option value="<?= (int)$staff['id'] ?>"><?= htmlspecialchars($staff['name'] . (!empty($staff['designation']) ? ' · ' . $staff['designation'] : ''), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label" for="financeCaseFollowUpDate">Follow-up date</label><input class="form-control" type="date" id="financeCaseFollowUpDate" name="follow_up_date"></div>
                        <div class="col-12"><label class="form-label" for="financeCaseNote">Note</label><textarea class="form-control" id="financeCaseNote" name="note" rows="3" maxlength="2000" placeholder="What is the issue and what should happen next?" required></textarea></div>
                    </div>
                    <div class="finance-case-history mt-4"><h6 class="mb-2">History</h6><div id="financeCaseHistory" class="finance-case-history-list"><div class="text-muted small">No follow-up history yet.</div></div></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="financeCaseSaveButton"><i class="fas fa-check me-1"></i> Save follow-up</button></div>
            </form>
        </div>
    </div>
</div>

