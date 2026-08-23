<?php
/**
 * View Partial: Payment Method Distribution Widget (Phase 3)
 * Shows breakdown of captured payments by method (Cash, Bank Transfer, Online, etc.)
 */
$methods  = $metrics['payment_methods'] ?? [];
$currency = htmlspecialchars($metrics['currency'] ?? 'Rs.');

// Aggregate totals for percentage calculation
$grand_total = 0;
foreach ($methods as $m) { $grand_total += floatval($m['total_amount']); }

// Method icon map
$method_icons = [
    'Cash'          => 'fa-money-bill-wave',
    'Bank Transfer' => 'fa-university',
    'Online'        => 'fa-globe',
    'Cheque'        => 'fa-file-alt',
    'Card'          => 'fa-credit-card',
    'Other'         => 'fa-ellipsis-h',
];
$method_colors = ['#4CAF50','#2196F3','#9C27B0','#FF9800','#00BCD4','#607D8B'];
?>
<div class="db-card finance-methods-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title"><i class="fas fa-chart-pie me-2 text-info"></i>Payment Method Distribution</div>
    </div>
    <div class="db-card-body">
        <?php if (empty($methods)): ?>
            <div class="finance-empty-state">
                <i class="fas fa-chart-pie fa-2x mb-2 text-muted"></i>
                <p class="text-muted mb-0">No payment records yet.</p>
            </div>
        <?php else: ?>
            <div class="fin-method-chart-wrap">
                <canvas id="financeMethodChart" height="130"></canvas>
            </div>
            <div class="fin-method-legend mt-2">
                <?php foreach ($methods as $i => $m): ?>
                    <?php
                    $pct    = $grand_total > 0 ? round((floatval($m['total_amount']) / $grand_total) * 100) : 0;
                    $icon   = $method_icons[$m['method']] ?? 'fa-circle';
                    $color  = $method_colors[$i % count($method_colors)];
                    ?>
                    <div class="fin-method-row">
                        <span class="fin-method-dot" style="background:<?= htmlspecialchars($color) ?>"></span>
                        <i class="fas <?= $icon ?> me-1 text-muted" style="font-size:.85rem"></i>
                        <span class="fin-method-name"><?= htmlspecialchars($m['method']) ?></span>
                        <span class="fin-method-pct ms-auto"><?= $pct ?>%</span>
                        <span class="fin-method-amt text-muted"><?= $currency ?> <?= number_format(floatval($m['total_amount']), 0) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<script nonce="<?= CSP_NONCE ?>">
window.financeMethodData = <?= json_encode(array_map(function($m) {
    return ['label' => $m['method'], 'value' => floatval($m['total_amount']), 'count' => intval($m['count'])];
}, $methods)) ?>;
</script>
