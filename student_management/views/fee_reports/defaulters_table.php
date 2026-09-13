<?php
/**
 * views/fee_reports/defaulters_table.php
 * Outstanding Balances & Defaulters table with DataTables support.
 * Requires: $defaulters (array), $total_outstanding (float)
 */
$grand_total_defaulter_balance = 0.0;
?>
<div class="fee-report-table-heading d-flex justify-content-between align-items-center mb-3">
    <div>
        <h5 class="fw-bold text-dark mb-1">
            <i class="fas fa-user-clock text-danger me-2"></i>Outstanding Balances & Defaulters
        </h5>
        <div class="small text-muted">
            <i class="fas fa-info-circle me-1"></i>Date Basis: Current Outstanding Session Balance as of today (<code><?= date('M d, Y') ?></code>). Shows all open and partially paid invoices.
        </div>
    </div>
    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill font-size-13 fw-bold">
        <?php echo count($defaulters); ?> Defaulter <?php echo count($defaulters) === 1 ? 'Record' : 'Records'; ?>
    </span>
</div>

<div class="lib-table-card fee-report-table-card" data-tour="reports-defaulters-table">
    <div class="table-responsive fee-report-table-responsive">
        <table id="defaultersTable" class="lib-table fee-report-table w-100">
            <thead>
                <tr>
                    <th class="ps-3 ps-md-4">Student</th>
                    <th>Roll No</th>
                    <th>Class / Program</th>
                    <th>Challan / Title</th>
                    <th>Due Date</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Discount</th>
                    <th class="text-end pe-3">Balance (<?php echo htmlspecialchars(INST_CURRENCY_CODE, ENT_QUOTES, 'UTF-8'); ?>)</th>
                    <th class="text-center">Overdue</th>
                    <th class="pe-3 pe-md-4 text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($defaulters)): ?>
                <tr class="defaulter-empty-row">
                    <td colspan="11" class="text-center py-5 defaulter-empty-state border-0">
                        <div class="sa-table-empty-state">
                            <div class="sa-table-empty-icon icon-success">
                                <i class="fas fa-shield-alt"></i>
                            </div>
                            <div class="sa-table-empty-title">No outstanding balances found</div>
                            <p class="sa-table-empty-desc mb-3">
                                All student invoices in this session are fully cleared and settled. There are currently no overdue accounts or pending fee installments.
                            </p>
                            <div class="sa-table-empty-actions">
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill font-size-12 fw-bold">
                                    <i class="fas fa-check-circle me-1"></i> 100% Session Clearance
                                </span>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($defaulters as $d):
                    $grand_total_defaulter_balance += $d['balance'];
                    $isOverdue = (int)$d['days_overdue'] > 0;
                ?>
                <tr class="defaulter-row">
                    <!-- Student -->
                    <td class="ps-3 ps-md-4" data-label="Student">
                        <div class="text-dark fw-bold text-truncate defaulter-student-name" title="<?php echo htmlspecialchars($d['student_name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($d['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="small text-muted">ID: #<?php echo (int)$d['student_id']; ?></div>
                    </td>

                    <!-- Roll No -->
                    <td data-label="Roll No">
                        <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($d['roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>

                    <!-- Class / Program -->
                    <td data-label="Class / Program">
                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($d['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php if (!empty($d['session_name'])): ?>
                            <span class="small text-muted"><?php echo htmlspecialchars($d['session_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </td>

                    <!-- Invoice / Challan -->
                    <td data-label="Challan / Title">
                        <?php $challanDisplay = !empty($d['challan_no']) ? $d['challan_no'] : (!empty($d['consumer_number']) ? $d['consumer_number'] : ('INV-' . ($d['invoice_id'] ?? ''))); ?>
                        <div class="fw-bold text-primary font-size-13"><?php echo htmlspecialchars($challanDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="small text-muted text-truncate" style="max-width: 170px;" title="<?php echo htmlspecialchars($d['invoice_title'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($d['invoice_title'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </td>

                    <!-- Due Date -->
                    <td data-label="Due Date">
                        <span class="small text-nowrap fw-semibold <?php echo $isOverdue ? 'text-danger' : 'text-muted'; ?>">
                            <?php echo date('M d, Y', strtotime($d['due_date'])); ?>
                        </span>
                    </td>

                    <!-- Total Amount -->
                    <td class="text-end" data-label="Total Amount">
                        <span class="fw-semibold text-dark">
                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($d['total_amount'], 2); ?>
                        </span>
                    </td>

                    <!-- Paid Amount -->
                    <td class="text-end text-success" data-label="Paid Amount">
                        <span class="fw-semibold">
                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($d['paid_amount'], 2); ?>
                        </span>
                    </td>

                    <!-- Discount -->
                    <td class="text-end text-muted" data-label="Discount">
                        <span class="small">
                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($d['discount_amount'], 2); ?>
                        </span>
                    </td>

                    <!-- Balance -->
                    <td class="text-end pe-3 text-danger fw-bold" data-label="Balance">
                        <span>
                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($d['balance'], 2); ?>
                        </span>
                    </td>

                    <!-- Overdue -->
                    <td class="text-center" data-label="Days Overdue">
                        <?php if ($isOverdue): ?>
                            <span class="badge bg-danger rounded-pill px-2 py-1 font-size-11">
                                <i class="fas fa-clock me-1"></i><?php echo (int)$d['days_overdue']; ?>d late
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
            <tfoot>
                <tr class="report-footer-row">
                    <th colspan="8" class="text-end fw-bold report-footer-label">Total Outstanding Balance:</th>
                    <th class="text-end pe-3 fw-bold text-danger defaulter-footer-val">
                        <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($total_outstanding ?? $grand_total_defaulter_balance, 2); ?>
                    </th>
                    <th colspan="2"></th>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
