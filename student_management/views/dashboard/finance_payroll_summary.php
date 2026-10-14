<?php
/**
 * View Partial: Payroll & Expense MTD Summary Card (Phase 3)
 */
$pe       = $metrics['payroll_expense'] ?? [];
$payroll  = $pe['payroll'] ?? ['pending' => 0, 'paid' => 0, 'voided' => 0, 'total_records' => 0];
$mtd_exp  = floatval($pe['mtd_expenses'] ?? 0);
$exp_cnt  = intval($pe['mtd_expense_count'] ?? 0);
$currency = htmlspecialchars($metrics['currency'] ?? 'Rs.');
$cur_month = formatDisplayMonth('now');
?>
<div class="db-card finance-payroll-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-users-cog me-2 text-purple"></i>
            Payroll &amp; Expenses — <?= htmlspecialchars($cur_month) ?>
        </div>
    </div>
    <div class="db-card-body">
        <?php if ($payroll['total_records'] == 0 && $exp_cnt == 0): ?>
            <div class="finance-empty-state">
                <i class="fas fa-clipboard-list fa-2x mb-2 text-muted"></i>
                <p class="text-muted mb-0">No payroll or expense records this month.</p>
            </div>
        <?php else: ?>
            <!-- Payroll Summary -->
            <?php if ($payroll['total_records'] > 0): ?>
            <div class="fin-payroll-row mb-2">
                <span class="text-muted small fw-semibold">PAYROLL (<?= $cur_month ?>)</span>
                <div class="d-flex gap-3 mt-1">
                    <div class="fin-payroll-stat">
                        <div class="text-success fw-bold"><?= $currency ?> <?= number_format($payroll['paid'] ?? 0, 0) ?></div>
                        <div class="text-muted small">Paid</div>
                    </div>
                    <div class="fin-payroll-stat">
                        <div class="text-warning fw-bold"><?= $currency ?> <?= number_format($payroll['pending'] ?? 0, 0) ?></div>
                        <div class="text-muted small">Pending</div>
                    </div>
                    <div class="fin-payroll-stat">
                        <div class="text-secondary"><?= intval($payroll['total_records']) ?></div>
                        <div class="text-muted small">Records</div>
                    </div>
                </div>
            </div>
            <hr class="my-2">
            <?php endif; ?>

            <!-- Expenses Summary -->
            <div class="fin-expense-row">
                <span class="text-muted small fw-semibold">MTD EXPENSES</span>
                <div class="d-flex align-items-center gap-2 mt-1">
                    <i class="fas fa-receipt text-danger"></i>
                    <div class="fw-bold text-danger">
                        <?= $mtd_exp > 0 ? $currency . ' ' . number_format($mtd_exp, 0) : ('No expenses recorded') ?>
                    </div>
                    <?php if ($exp_cnt > 0): ?>
                        <span class="badge bg-light text-dark"><?= $exp_cnt ?> item<?= $exp_cnt !== 1 ? 's' : '' ?></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
