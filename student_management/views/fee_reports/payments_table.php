<?php
/**
 * views/fee_reports/payments_table.php
 * Fee Reports detailed payment collection table with DataTables.
 * Requires: $payments (array), $total_collected (float)
 */
?>
<!-- Detailed Table -->
<div class="fee-report-table-heading d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h5 class="fw-bold text-dark mb-0">
        <i class="fas fa-list-ol text-primary me-2"></i>Detailed Collection Records
    </h5>
    <span class="badge bg-light text-secondary border px-3 py-1.5 rounded-pill font-size-12">
        <i class="fas fa-calendar-check me-1 text-primary"></i> Date Basis: Payment Captured Date (<code>p.payment_date</code>)
    </span>
</div>
<div class="lib-table-card fee-report-table-card" data-tour="reports-collections-table">
    <div class="table-responsive fee-report-table-responsive">
        <table id="reportsTable" class="lib-table fee-report-table w-100">
            <thead>
                <tr>
                    <th class="ps-3 ps-md-4 report-col-date">Date</th>
                    <th class="report-col-receipt">Receipt #</th>
                    <th class="report-col-student">Student</th>
                    <th class="report-col-class">Class</th>
                    <th class="report-col-session">Session</th>
                    <th class="report-col-invoice">Invoice Details</th>
                    <th class="report-col-method">Method</th>
                    <th class="text-end pe-3 pe-md-4 report-col-amount">Amount (<?php echo htmlspecialchars(INST_CURRENCY_CODE, ENT_QUOTES, 'UTF-8'); ?>)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                <tr class="report-empty-row">
                    <td colspan="8" class="text-center py-5 report-empty-state border-0">
                        <div class="sa-table-empty-state">
                            <div class="sa-table-empty-icon icon-primary">
                                <i class="fas fa-receipt"></i>
                            </div>
                            <div class="sa-table-empty-title">No payment records found</div>
                            <p class="sa-table-empty-desc mb-3">
                                No fee collections were recorded during the period (<strong><?php echo htmlspecialchars(date('M d, Y', strtotime($start_date ?? 'today')), ENT_QUOTES, 'UTF-8'); ?></strong> &ndash; <strong><?php echo htmlspecialchars(date('M d, Y', strtotime($end_date ?? 'today')), ENT_QUOTES, 'UTF-8'); ?></strong>). Try selecting a different date range or filter preset.
                            </p>
                            <div class="sa-table-empty-actions">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" data-empty-filter="this_year">
                                    <i class="fas fa-calendar-alt me-1"></i> View Entire Year
                                </button>
                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 fw-semibold" data-empty-filter="this_month">
                                    <i class="fas fa-calendar-day me-1"></i> This Month
                                </button>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($payments as $p): ?>
                <tr class="report-row">
                    <td class="ps-3 ps-md-4 report-cell-date" data-label="Date">
                        <span class="report-field-label">Date & Time</span>
                        <div class="report-field-value report-date-wrap">
                            <span class="small text-muted text-nowrap report-date-day"><?php echo date('M d, Y', strtotime($p['payment_date'])); ?></span>
                            <?php if (!empty($p['recorded_at'])): ?>
                                <span class="small text-muted report-date-time" title="System recorded at <?php echo htmlspecialchars($p['recorded_at'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo date('h:i A', strtotime($p['recorded_at'])); ?></span>
                            <?php else: ?>
                                <span class="small text-muted report-date-time"><?php echo date('h:i A', strtotime($p['payment_date'])); ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-muted report-cell-receipt" data-label="Receipt #">
                        <span class="report-field-label">Receipt</span>
                        <span class="report-field-value report-receipt-badge">#<?php echo htmlspecialchars($p['receipt_id']); ?></span>
                    </td>
                    <td class="report-cell-student" data-label="Student">
                        <div class="text-dark fw-bold text-truncate report-student-name" title="<?php echo htmlspecialchars($p['student_name']); ?>"><?php echo htmlspecialchars($p['student_name']); ?></div>
                        <div class="small text-muted report-student-meta">
                            <span class="report-student-roll">Roll: <?php echo htmlspecialchars($p['roll_no']); ?></span>
                            <span class="report-meta-dot">&bull;</span>
                            <span class="report-student-class"><?php echo htmlspecialchars($p['class_name']); ?></span>
                            <?php if (!empty($p['session_name'])): ?>
                                <span class="report-meta-dot">&bull;</span>
                                <span class="badge bg-secondary rounded-pill report-session-inline-badge"><?php echo htmlspecialchars($p['session_name']); ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="report-cell-class" data-label="Class">
                        <span class="report-field-label">Class</span>
                        <span class="report-field-value report-class-text"><?php echo htmlspecialchars($p['class_name']); ?></span>
                    </td>
                    <td class="report-cell-session" data-label="Session">
                        <span class="report-field-label">Session</span>
                        <span class="report-field-value"><span class="badge bg-secondary rounded-pill text-nowrap report-session-badge"><?php echo htmlspecialchars($p['session_name'] ?? 'N/A'); ?></span></span>
                    </td>
                    <td class="report-cell-invoice" data-label="Invoice Details">
                        <div class="report-invoice-pill">
                            <i class="fas fa-file-invoice text-primary report-invoice-icon me-1"></i>
                            <span class="text-truncate d-inline-block report-invoice-title" title="<?php echo htmlspecialchars($p['invoice_title']); ?>"><?php echo htmlspecialchars($p['invoice_title']); ?></span>
                        </div>
                    </td>
                    <td class="report-cell-method" data-label="Method">
                        <span class="report-field-label">Payment Method</span>
                        <span class="report-field-value">
                            <span class="badge bg-light text-dark border text-nowrap report-method-badge">
                                <i class="fas fa-<?php echo $p['payment_method'] === 'bank_transfer' ? 'university' : 'money-bill'; ?> text-secondary me-1"></i>
                                <?php echo ucwords(str_replace('_', ' ', $p['payment_method'])); ?>
                            </span>
                        </span>
                    </td>
                    <td class="text-end pe-3 pe-md-4 text-success report-cell-amount" data-label="Amount">
                        <span class="report-field-label">Amount Collected</span>
                        <span class="report-field-value report-amount-value fw-bold text-success">
                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($p['amount'], 2); ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($payments)): ?>
            <tfoot>
                <tr class="report-footer-row">
                    <th colspan="7" class="text-end fw-bold report-footer-label">Grand Total:</th>
                    <th class="text-end pe-3 pe-md-4 fw-bold text-success report-footer-val"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($total_collected, 2); ?></th>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
