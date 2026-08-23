<?php
/**
 * View Partial: Recent Fee Transactions Feed (Phase 3)
 * Shows last 10 captured fee payments with student + collector info.
 */
$transactions = $metrics['recent_transactions'] ?? [];
$currency     = htmlspecialchars($metrics['currency'] ?? 'Rs.');
?>
<div class="db-card finance-transactions-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-receipt me-2 text-success"></i>
            Recent Fee Transactions
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="fees.php">
            All Payments <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="db-card-body p-0">
        <?php if (empty($transactions)): ?>
            <div class="finance-empty-state p-4">
                <i class="fas fa-inbox fa-2x mb-2 text-muted"></i>
                <p class="text-muted mb-0">No recent fee transactions.</p>
            </div>
        <?php else: ?>
            <div class="fin-txn-list">
                <?php foreach ($transactions as $txn): ?>
                    <?php
                    $method = htmlspecialchars($txn['payment_method'] ?? 'Other');
                    $ref    = htmlspecialchars($txn['transaction_ref'] ?? '—');
                    $amt    = floatval($txn['amount'] ?? 0);
                    $date   = htmlspecialchars($txn['payment_date'] ?? '');
                    $name   = htmlspecialchars($txn['student_name'] ?? 'Unknown Student');
                    $roll   = htmlspecialchars($txn['roll_no'] ?? '');
                    $class  = htmlspecialchars($txn['class_name'] ?? '');
                    $by     = htmlspecialchars($txn['recorded_by_name'] ?? '');
                    $method_icon = [
                        'Cash' => 'fa-money-bill-wave', 'Bank Transfer' => 'fa-university',
                        'Online' => 'fa-globe', 'Cheque' => 'fa-file-alt',
                        'Card' => 'fa-credit-card'
                    ][$method] ?? 'fa-circle';
                    ?>
                    <div class="fin-txn-row">
                        <div class="fin-txn-icon">
                            <i class="fas <?= $method_icon ?>"></i>
                        </div>
                        <div class="fin-txn-info">
                            <div class="fin-txn-name fw-semibold"><?= $name ?></div>
                            <div class="fin-txn-meta text-muted small">
                                <?= $roll ?><?= $roll && $class ? ' · ' : '' ?><?= $class ?>
                                <?php if ($method): ?><span class="ms-1 badge bg-light text-dark"><?= $method ?></span><?php endif; ?>
                                <?php if ($ref !== '—'): ?><span class="text-muted ms-1">#<?= $ref ?></span><?php endif; ?>
                            </div>
                        </div>
                        <div class="fin-txn-right text-end">
                            <div class="fin-txn-amount text-success fw-bold"><?= $currency ?> <?= number_format($amt, 0) ?></div>
                            <div class="fin-txn-date text-muted small"><?= $date ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
