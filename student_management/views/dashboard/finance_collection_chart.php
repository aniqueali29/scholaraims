<?php
/**
 * View Partial: Finance Collection Summary — Billed vs Collected vs Outstanding chart (Phase 3)
 * Uses Chart.js (already included in layout). Data passed via inline JS.
 */
$summary  = $metrics['collection_summary'] ?? [];
$currency = htmlspecialchars($metrics['currency'] ?? 'Rs.');
$billed      = floatval($summary['billed'] ?? 0);
$collected   = floatval($summary['collected'] ?? 0);
$outstanding = floatval($summary['outstanding'] ?? 0);
$month_label = htmlspecialchars($summary['month_label'] ?? formatDisplayMonth('now'));
?>
<div class="db-card finance-collection-card d-flex flex-column h-100" style="margin-bottom:0;" id="finance-collection-summary">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-chart-bar me-2 text-primary"></i>
            Financial Health — <?= $month_label ?>
        </div>
        <div class="db-card-badge">Billed vs Collected</div>
    </div>
    <div class="db-card-body">
        <?php if ($billed == 0 && $collected == 0): ?>
            <div class="finance-empty-state">
                <i class="fas fa-chart-bar fa-2x mb-2 text-muted"></i>
                <p class="text-muted mb-0">No billing activity this month.</p>
            </div>
        <?php else: ?>
            <div class="finance-summary-bars">
                <div class="fin-bar-row">
                    <span class="fin-bar-label">Billed</span>
                    <div class="fin-bar-track">
                        <div class="fin-bar fin-bar-billed" style="width:100%"></div>
                    </div>
                    <span class="fin-bar-amount text-secondary"><?= $currency ?> <?= number_format($billed, 0) ?></span>
                </div>
                <div class="fin-bar-row">
                    <span class="fin-bar-label">Collected</span>
                    <div class="fin-bar-track">
                        <div class="fin-bar fin-bar-collected" style="width:<?= $billed > 0 ? min(100, round(($collected/$billed)*100)) : 0 ?>%"></div>
                    </div>
                    <span class="fin-bar-amount text-success"><?= $currency ?> <?= number_format($collected, 0) ?></span>
                </div>
                <div class="fin-bar-row">
                    <span class="fin-bar-label">Outstanding</span>
                    <div class="fin-bar-track">
                        <div class="fin-bar fin-bar-outstanding" style="width:<?= $billed > 0 ? min(100, round(($outstanding/$billed)*100)) : 0 ?>%"></div>
                    </div>
                    <span class="fin-bar-amount text-warning"><?= $currency ?> <?= number_format($outstanding, 0) ?></span>
                </div>
            </div>
            <div class="fin-collection-chart-wrap mt-3">
                <canvas id="financeCollectionChart" height="90"></canvas>
            </div>
        <?php endif; ?>
    </div>
</div>
<script nonce="<?= CSP_NONCE ?>">
window.financeCollectionData = {
    billed:      <?= json_encode($billed) ?>,
    collected:   <?= json_encode($collected) ?>,
    outstanding: <?= json_encode($outstanding) ?>,
    currency:    <?= json_encode($currency) ?>,
    monthLabel:  <?= json_encode($month_label) ?>
};
</script>
