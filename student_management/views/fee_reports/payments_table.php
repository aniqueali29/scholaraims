<?php
/**
 * views/fee_reports/payments_table.php
 * Fee Reports detailed payment collection table with DataTables.
 * Requires: $payments (array), $total_collected (float)
 */
?>
<!-- Detailed Table -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <h5 class="fw-bold text-dark mb-4 pb-3">
            <i class="fas fa-list-ol text-primary me-2"></i>Detailed Collection Records
        </h5>
        <div class="table-responsive">
            <table id="reportsTable" class="table table-compact w-100">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Receipt #</th>
                        <th>Student</th>
                        <th>Class</th>
                        <th>Session</th>
                        <th>Invoice Details</th>
                        <th>Method</th>
                        <th class="text-end">Amount (<?php echo INST_CURRENCY_CODE; ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><?php echo date('M d, Y h:i A', strtotime($p['payment_date'])); ?></td>
                        <td class="fw-bold text-muted">#<?php echo htmlspecialchars($p['receipt_id']); ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($p['student_name']); ?></div>
                            <div class="small text-muted">Roll: <?php echo htmlspecialchars($p['roll_no']); ?></div>
                        </td>
                        <td><?php echo htmlspecialchars($p['class_name']); ?></td>
                        <td><span class="badge bg-secondary rounded-pill"><?php echo htmlspecialchars($p['session_name'] ?? 'N/A'); ?></span></td>
                        <td><?php echo htmlspecialchars($p['invoice_title']); ?></td>
                        <td>
                            <span class="badge bg-light text-dark border">
                                <i class="fas fa-<?php echo $p['payment_method'] === 'bank_transfer' ? 'university' : 'money-bill'; ?> text-secondary me-1"></i>
                                <?php echo ucwords(str_replace('_', ' ', $p['payment_method'])); ?>
                            </span>
                        </td>
                        <td class="text-end fw-bold text-success">
                            <?php echo number_format($p['amount'], 2); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="7" class="text-end fw-bolder fs-6">Grand Total:</th>
                        <th class="text-end fw-bolder fs-6 text-success"><?php echo number_format($total_collected, 2); ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
