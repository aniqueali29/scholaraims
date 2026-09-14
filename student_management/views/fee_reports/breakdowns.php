<?php
/**
 * views/fee_reports/breakdowns.php
 * Payment Methods and Fee Head / Invoice Title Breakdowns.
 * Requires: $payment_methods (array), $invoice_titles (array), $total_collected (float)
 */
?>
<div class="row g-3 mb-4 fee-report-breakdowns-row" data-tour="reports-breakdowns">
    <!-- Payment Methods Breakdown -->
    <div class="col-lg-5 col-xl-4">
        <div class="fee-report-breakdown-card rounded-2 h-100" data-tour="reports-payment-methods">
            <div class="fee-report-breakdown-header">
                <h6 class="fee-report-breakdown-title mb-0">
                    <i class="fas fa-wallet text-primary me-2"></i>Payment Methods
                </h6>
                <span class="badge bg-light text-secondary border rounded-pill small">
                    <?php echo count($payment_methods); ?> <?php echo count($payment_methods) === 1 ? 'Method' : 'Methods'; ?>
                </span>
            </div>
            <div class="fee-report-breakdown-body">
                <?php if (empty($payment_methods)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-credit-card fa-2x mb-2 opacity-50"></i>
                        <p class="small mb-0">No payment records found in this period</p>
                    </div>
                <?php else: ?>
                    <div class="fee-report-methods-list">
                        <?php foreach ($payment_methods as $pm):
                            $methodKey = strtolower($pm['method']);
                            $icon = 'money-bill-wave';
                            $iconColor = 'text-success';
                            if (strpos($methodKey, 'bank') !== false) {
                                $icon = 'university';
                                $iconColor = 'text-primary';
                            } elseif (strpos($methodKey, 'online') !== false || strpos($methodKey, 'card') !== false) {
                                $icon = 'credit-card';
                                $iconColor = 'text-info';
                            } elseif (strpos($methodKey, 'cheque') !== false) {
                                $icon = 'money-check';
                                $iconColor = 'text-warning';
                            }
                        ?>
                            <div class="fee-report-method-item mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="fee-report-method-icon-wrap">
                                            <i class="fas fa-<?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                        </div>
                                        <div>
                                            <span class="fw-bold text-dark font-size-13"><?php echo htmlspecialchars($pm['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="badge bg-secondary-subtle text-secondary rounded-pill ms-1" style="font-size: 0.7rem;">
                                                <?php echo (int)$pm['count']; ?> txns
                                            </span>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-bold text-dark font-size-13">
                                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($pm['total'], 2); ?>
                                        </div>
                                        <div class="small text-muted" style="font-size: 0.72rem;">
                                            <?php echo number_format($pm['percentage'], 1); ?>%
                                        </div>
                                    </div>
                                </div>
                                <div class="progress" style="height: 6px; background-color: #f1f5f9; border-radius: 3px;">
                                    <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo min(100, max(0, $pm['percentage'])); ?>%;" aria-valuenow="<?php echo round($pm['percentage']); ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Fee Title / Head Breakdown -->
    <div class="col-lg-7 col-xl-8">
        <div class="fee-report-breakdown-card rounded-2 h-100" data-tour="reports-invoice-titles">
            <div class="fee-report-breakdown-header">
                <div>
                    <h6 class="fee-report-breakdown-title mb-0">
                        <i class="fas fa-layer-group text-primary me-2"></i>Invoice Title Breakdown <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-size-11 fw-normal ms-1">Billing Basis</span>
                    </h6>
                    <div class="small text-muted font-size-11 mt-1">
                        <i class="fas fa-info-circle me-1"></i>Invoices billed in this period with payments received to date and remaining balance.
                    </div>
                </div>
                <span class="badge bg-light text-secondary border rounded-pill small">
                    <?php echo count($invoice_titles); ?> <?php echo count($invoice_titles) === 1 ? 'Category' : 'Categories'; ?>
                </span>
            </div>
            <div class="fee-report-breakdown-body">
                <?php if (empty($invoice_titles)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-file-invoice fa-2x mb-2 opacity-50"></i>
                        <p class="small mb-0">No invoice records found in this period</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 fee-report-titles-table">
                            <thead>
                                <tr class="text-muted text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.04em;">
                                    <th class="ps-2">Invoice Title / Category</th>
                                    <th class="text-center">Invoices</th>
                                    <th class="text-end">Billed</th>
                                    <th class="text-end">Paid to Date</th>
                                    <th class="text-end pe-2">Outstanding</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($invoice_titles as $it): ?>
                                    <tr>
                                        <td class="ps-2 py-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="fas fa-tag text-muted small"></i>
                                                <span class="fw-semibold text-dark text-truncate" style="max-width: 260px;" title="<?php echo htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php echo htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-center py-2">
                                            <span class="badge bg-light text-dark border rounded-pill">
                                                <?php echo (int)$it['invoice_count']; ?>
                                            </span>
                                        </td>
                                        <td class="text-end py-2 text-muted fw-semibold">
                                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($it['total_billed'], 2); ?>
                                        </td>
                                        <td class="text-end py-2 text-success fw-bold">
                                            <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($it['total_paid'], 2); ?>
                                        </td>
                                        <td class="text-end pe-2 py-2">
                                            <?php if ($it['balance'] > 0.001): ?>
                                                <span class="text-danger fw-bold">
                                                    <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($it['balance'], 2); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success rounded-pill" style="font-size: 0.7rem;">Settled</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
