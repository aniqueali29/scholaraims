<?php
/**
 * ScholarAIMS - Student Fees Portal Presentation Layout Shell
 * Extracted View Partial (Step 57)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!-- Breadcrumb -->
<div class="student-fees-page">
<?php
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$totalBilled = 0.0;
$totalPaid = 0.0;
$currentInvoice = null;
foreach ($invoices as $invoice) {
    $status = strtolower((string)($invoice['status'] ?? 'unpaid'));
    if (in_array($status, ['cancelled', 'exempted'], true)) continue;
    $totalBilled += (float)($invoice['total_amount'] ?? 0);
    $totalPaid += (float)($invoice['paid_amount'] ?? 0);
    if ($currentInvoice === null && $status !== 'paid' && !empty($invoice['token'])) $currentInvoice = $invoice;
}
$outstanding = max(0, $totalBilled - $totalPaid);
?>
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 fees-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2 fees-breadcrumb-icon"></i> Fees
        </div>
        <h2 class="fw-bold mb-1">My Fees &amp; Vouchers</h2>
        <p class="text-muted mb-0">View balances and print your latest bank challan anytime.</p>
    </div>
    <?php if ($currentInvoice): ?>
        <form method="POST" action="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-challan', ENT_QUOTES, 'UTF-8'); ?>" target="_blank">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($currentInvoice['token'], ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" class="btn btn-primary rounded-pill px-4 py-2 shadow-sm student-current-voucher-btn">
                <i class="fas fa-file-invoice-dollar me-2"></i>Print Current Voucher
            </button>
        </form>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4 student-fee-summary">
    <div class="col-12 col-md-4"><div class="fee-summary-card">
        <span>Total Billed</span><strong><?php echo $currency; ?> <?php echo number_format($totalBilled, 2); ?></strong>
    </div></div>
    <div class="col-12 col-md-4"><div class="fee-summary-card is-paid">
        <span>Total Paid</span><strong><?php echo $currency; ?> <?php echo number_format($totalPaid, 2); ?></strong>
    </div></div>
    <div class="col-12 col-md-4"><div class="fee-summary-card <?php echo $outstanding > 0 ? 'is-due' : 'is-paid'; ?>">
        <span>Outstanding</span><strong><?php echo $currency; ?> <?php echo number_format($outstanding, 2); ?></strong>
    </div>
</div></div>

<!-- Info Box -->
<div class="info-box">
     <h6 class="fw-bold mb-3"><i class="fas fa-exclamation-circle me-2 text-secondary"></i>Payment Information</h6>
     <ul class="text-muted small mb-0 ps-3">
         <li class="mb-1">Fees are due by the 10th of every month (unless specified otherwise)</li>
         <li class="mb-1">Keep your payment receipts for future reference</li>
         <li>Late fees may apply after the due date</li>
     </ul>
</div>

<!-- Fee Table -->
<div class="glass-panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-custom mb-0">
            <thead>
                <tr>
                    <th>Ref ID</th>
                    <th>Title</th>
                    <th>Due Date</th>
                    <th>Amount</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Payment Mode</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <h5 class="text-muted mb-2">No fee records found</h5>
                            <p class="text-muted small">You are all caught up!</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php 
                    foreach ($invoices as $inv): 
                        $consumer_number = $inv['consumer_number'];
                    ?>
                    <tr>
                        <td>
                            <span class="text-muted small">#<?php echo $inv['id']; ?></span>
                        </td>
                        <td>
                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($inv['title']); ?></span>
                        </td>
                        <td>
                            <span class="text-muted small"><?php echo htmlspecialchars(formatDisplayDate($inv['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></span>
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?php echo $currency; ?> <?php echo number_format($inv['total_amount']); ?></div>
                            <?php if($inv['paid_amount'] > 0): ?>
                                <div class="small text-success">Paid: <?php echo $currency; ?> <?php echo number_format($inv['paid_amount']); ?></div>
                            <?php endif; ?>
                        </td>

                        <td class="text-center">
                            <span class="badge <?php echo $inv['status'] == 'paid' ? 'bg-success' : ($inv['status'] == 'partial' ? 'bg-warning' : 'bg-danger'); ?> bg-opacity-10 text-<?php echo $inv['status'] == 'paid' ? 'success' : ($inv['status'] == 'partial' ? 'warning' : 'danger'); ?> px-3 py-2 rounded-pill">
                                <?php echo ucfirst($inv['status']); ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <?php if ($inv['status'] !== 'paid'): ?>
                                <div class="small text-muted"><i class="fas fa-building me-1"></i> Cash / Bank</div>
                            <?php else: ?>
                                <span class="small text-success"><i class="fas fa-check me-1"></i> Cleared</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                             <?php if ($inv['status'] !== 'paid'): ?>
                                <form method="POST" action="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-challan', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($inv['token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 shadow-sm ms-1">
                                        <i class="fas fa-print me-1"></i> Print Challan
                                    </button>
                                </form>
                             <?php else: ?>
                                <button class="btn btn-light btn-sm rounded-pill border px-3 text-muted" disabled>Paid</button>
                             <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</div>
