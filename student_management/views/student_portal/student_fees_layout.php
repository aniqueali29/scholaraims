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
$totalBilled = (float)($account_summary['total_amount'] ?? 0);
$totalPaid = (float)($account_summary['paid_amount'] ?? 0);
$outstanding = (float)($account_summary['balance'] ?? 0);
?>
<?php
$portalTitle = 'My fees';
$portalDescription = 'Review your balance, invoices and payment history.';
include __DIR__ . '/../student_portal/page_heading.php';
?>

<div class="row g-3 mb-4 student-fee-summary">
    <div class="col-12 col-md-4"><div class="fee-summary-card">
        <div>
            <div class="fee-summary-number"><?php echo $currency; ?> <?php echo number_format($totalBilled, 2); ?></div>
            <div class="fee-summary-label">Contract Total</div>
        </div>
        <div class="icon-circle bg-primary bg-opacity-10 text-primary"><i class="fas fa-file-invoice-dollar fa-lg"></i></div>
    </div></div>
    <div class="col-12 col-md-4"><div class="fee-summary-card is-paid">
        <div>
            <div class="fee-summary-number"><?php echo $currency; ?> <?php echo number_format($totalPaid, 2); ?></div>
            <div class="fee-summary-label">Total Paid</div>
        </div>
        <div class="icon-circle bg-success bg-opacity-10 text-success"><i class="fas fa-check-circle fa-lg"></i></div>
    </div></div>
    <div class="col-12 col-md-4"><div class="fee-summary-card <?php echo $outstanding > 0 ? 'is-due' : 'is-paid'; ?>">
        <div>
            <div class="fee-summary-number"><?php echo $currency; ?> <?php echo number_format($outstanding, 2); ?></div>
            <div class="fee-summary-label">Outstanding</div>
        </div>
        <div class="icon-circle <?php echo $outstanding > 0 ? 'bg-danger bg-opacity-10 text-danger' : 'bg-success bg-opacity-10 text-success'; ?>">
            <i class="fas <?php echo $outstanding > 0 ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> fa-lg"></i>
        </div>
    </div>
</div></div>

<!-- Fee Table -->
<div class="glass-panel p-0 overflow-hidden">
    <div class="table-responsive student-invoices">
        <table class="table table-custom mb-0">
            <thead>
                <tr>
                    <th>Ref ID</th>
                    <th class="student-fee-title-cell">Title</th>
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
                        <td colspan="7" class="text-center py-5">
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
                        <td data-label="Ref ID">
                            <span class="text-muted small">#<?php echo $inv['id']; ?></span>
                        </td>
                        <td data-label="Title" class="student-fee-title-cell">
                            <span class="student-fee-title fw-bold text-dark"><?php echo htmlspecialchars($inv['title']); ?></span>
                        </td>
                        <td data-label="Due Date">
                            <span class="text-muted small"><?php echo htmlspecialchars(formatDisplayDate($inv['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></span>
                        </td>
                        <td data-label="Amount">
                            <div class="fw-bold text-dark"><?php echo $currency; ?> <?php echo number_format($inv['total_amount']); ?></div>
                            <?php if($inv['paid_amount'] > 0): ?>
                                <div class="small text-success">Paid: <?php echo $currency; ?> <?php echo number_format($inv['paid_amount']); ?></div>
                            <?php endif; ?>
                        </td>

                        <td data-label="Status" class="text-center">
                            <span class="badge <?php echo $inv['status'] == 'paid' ? 'bg-success' : ($inv['status'] == 'partial' ? 'bg-warning' : 'bg-danger'); ?> bg-opacity-10 text-<?php echo $inv['status'] == 'paid' ? 'success' : ($inv['status'] == 'partial' ? 'warning' : 'danger'); ?> px-3 py-2 rounded-pill">
                                <?php echo htmlspecialchars(ucfirst($inv['status'])); ?>
                            </span>
                        </td>
                        <td data-label="Payment Mode" class="text-center">
                            <?php if ($inv['status'] !== 'paid'): ?>
                                <div class="small text-muted"><i class="fas fa-building me-1"></i> Cash / Bank</div>
                            <?php else: ?>
                                <span class="small text-success"><i class="fas fa-check me-1"></i> Cleared</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Action" class="text-center">
                             <?php if ($inv['status'] !== 'paid'): ?>
                                <form method="POST" action="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-challan', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($inv['token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" class="btn btn-primary btn-sm rounded-pill shadow-sm student-fee-action-btn">
                                        <i class="fas fa-print me-1"></i> Print Challan
                                    </button>
                                </form>
                             <?php else: ?>
                                <span class="small text-muted" title="Paid — history only">History only</span>
                             <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<details class="sp-payment-note">
    <summary>Payment information</summary>
    <p>Check each invoice for its due date. Keep your payment receipts for future reference. Late fees may apply after the due date.</p>
</details>
</div>
