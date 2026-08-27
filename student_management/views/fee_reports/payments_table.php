<?php
/**
 * views/fee_reports/payments_table.php
 * Fee Reports detailed payment collection table with DataTables.
 * Requires: $payments (array), $total_collected (float)
 */
?>
<!-- Detailed Table -->
<div class="fee-report-table-heading">
    <h5 class="fw-bold text-dark mb-3">
        <i class="fas fa-list-ol text-primary me-2"></i>Detailed Collection Records
    </h5>
</div>
<div class="lib-table-card fee-report-table-card">
    <div class="table-responsive">
        <table id="reportsTable" class="lib-table fee-report-table w-100">
            <thead>
                <tr>
                    <th class="ps-3 ps-md-4" style="width: 120px;">Date</th>
                    <th style="width: 100px;">Receipt #</th>
                    <th style="min-width: 190px;">Student</th>
                    <th style="width: 110px;">Class</th>
                    <th style="width: 145px;">Session</th>
                    <th style="min-width: 190px;">Invoice Details</th>
                    <th style="width: 135px;">Method</th>
                    <th class="text-end pe-3 pe-md-4" style="width: 125px;">Amount (<?php echo INST_CURRENCY_CODE; ?>)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td class="ps-3 ps-md-4">
                        <span class="small text-muted text-nowrap"><?php echo date('M d, Y', strtotime($p['payment_date'])); ?></span>
                        <div class="small text-muted"><?php echo date('h:i A', strtotime($p['payment_date'])); ?></div>
                    </td>
                    <td class="text-muted">#<?php echo htmlspecialchars($p['receipt_id']); ?></td>
                    <td>
                        <div class="text-dark text-truncate" style="max-width: 220px;" title="<?php echo htmlspecialchars($p['student_name']); ?>"><?php echo htmlspecialchars($p['student_name']); ?></div>
                        <div class="small text-muted">Roll: <?php echo htmlspecialchars($p['roll_no']); ?></div>
                    </td>
                    <td><?php echo htmlspecialchars($p['class_name']); ?></td>
                    <td><span class="badge bg-secondary rounded-pill text-nowrap"><?php echo htmlspecialchars($p['session_name'] ?? 'N/A'); ?></span></td>
                    <td>
                        <span class="text-truncate d-inline-block" style="max-width: 240px;" title="<?php echo htmlspecialchars($p['invoice_title']); ?>"><?php echo htmlspecialchars($p['invoice_title']); ?></span>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border text-nowrap">
                            <i class="fas fa-<?php echo $p['payment_method'] === 'bank_transfer' ? 'university' : 'money-bill'; ?> text-secondary me-1"></i>
                            <?php echo ucwords(str_replace('_', ' ', $p['payment_method'])); ?>
                        </span>
                    </td>
                    <td class="text-end pe-3 pe-md-4 text-success">
                        <?php echo number_format($p['amount'], 2); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="7" class="text-end fw-normal">Grand Total:</th>
                    <th class="text-end pe-3 pe-md-4 fw-normal text-success"><?php echo number_format($total_collected, 2); ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
