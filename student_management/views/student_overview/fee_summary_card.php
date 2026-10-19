<?php
/**
 * Student Portal - Personal Fee Summary & Challan Partial
 */
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$inv = $overview['latest_invoice'] ?? null;
$fee_pending = (float)($overview['fee_pending'] ?? 0.0);
$accountSummary = $overview['fee_account_summary'] ?? [];
$accountTotal = (float)($accountSummary['total_amount'] ?? ($inv['total_amount'] ?? 0));
$accountPaid = (float)($accountSummary['paid_amount'] ?? ($inv['paid_amount'] ?? 0));
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-file-invoice-dollar text-danger me-2"></i>
            Personal Fee Summary &amp; Challan
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-danger js-btn-load-module" data-module="student_fees_view.php">
            Fee History <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="flex-grow-1 d-flex flex-column justify-content-center">
    <?php if ($inv): 
        $status = strtolower($inv['status'] ?? 'unpaid');
        $statusBadge = 'bg-danger-subtle text-danger';
        if ($status === 'paid') $statusBadge = 'bg-success-subtle text-success';
        elseif ($status === 'partial') $statusBadge = 'bg-warning-subtle text-warning';
    ?>
        <div style="padding:1rem;background:#ffffff;border:1px solid var(--border-color,#e2e8f0);border-radius:0.5rem;">
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <div>
                    <span style="font-size:0.75rem;font-weight:600;color:#64748b;text-transform:uppercase;">Latest Invoice</span>
                    <h6 style="font-weight:700;margin-bottom:0;color:var(--text-main,#1e293b);">
                        <?= htmlspecialchars($inv['title'] ?? 'Tuition Fee') ?>
                        <span style="font-size:0.75rem;font-weight:400;color:#64748b;">(#<?= (int)$inv['id'] ?>)</span>
                    </h6>
                </div>
                <span class="badge <?= $statusBadge ?>" style="font-size:0.75rem;padding:0.3rem 0.65rem;border-radius:9999px;font-weight:600;">
                    <?= htmlspecialchars(strtoupper($status)) ?>
                </span>
            </div>

            <div class="row g-2 mb-3 text-center" style="font-size:0.8rem;">
                <div class="col-4">
                    <div style="color:#64748b;font-size:0.7rem;text-transform:uppercase;">Contract Total</div>
                    <div style="font-weight:700;color:#334155;"><?= $currency ?> <?= number_format($accountTotal, 0) ?></div>
                </div>
                <div class="col-4">
                    <div style="color:#64748b;font-size:0.7rem;text-transform:uppercase;">Paid</div>
                    <div style="font-weight:700;color:#16a34a;"><?= $currency ?> <?= number_format($accountPaid, 0) ?></div>
                </div>
                <div class="col-4">
                    <div style="color:#64748b;font-size:0.7rem;text-transform:uppercase;">Outstanding</div>
                    <div style="font-weight:700;color:<?= $fee_pending > 0 ? '#dc2626' : '#16a34a' ?>;"><?= $currency ?> <?= number_format($fee_pending, 0) ?></div>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between pt-1">
                <span style="font-size:0.75rem;color:#64748b;">
                    <i class="far fa-calendar-alt me-1"></i> Due: <strong style="color:#334155;"><?= htmlspecialchars(formatDisplayDate($inv['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></strong>
                </span>
                <?php if (!empty($inv['token'])): ?>
                    <a href="<?= htmlspecialchars(getAppBaseUrl() . 'print-challan?token=' . urlencode($inv['token']), ENT_QUOTES, 'UTF-8') ?>"
                       target="_blank"
                       class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm"
                       style="font-size:0.75rem;font-weight:600;">
                        <i class="fas fa-print me-1"></i> Print Challan
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:2.5rem 1rem;color:#64748b;">
            <i class="fas fa-check-circle fa-3x" style="color:#10b981;margin-bottom:0.75rem;"></i>
            <h6 style="font-weight:600;color:#334155;margin-bottom:0.25rem;">All Fees Cleared</h6>
            <p style="font-size:0.825rem;color:#64748b;margin-bottom:0;">You have no outstanding fee invoices on your student account.</p>
        </div>
    <?php endif; ?>
    </div>
</div>
