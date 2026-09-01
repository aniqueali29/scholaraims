<?php
/**
 * views/fee_reports/stat_cards.php
 * Fee Reports KPI summary cards: collected, discounts, pending.
 * Requires: $total_collected (float), $total_discount (float), $total_pending (float),
 *           $start_date (string), $end_date (string)
 */
?>
<!-- Summary Cards -->
<div class="fee-report-kpi-grid mb-4">
    <div class="fee-report-kpi-card fee-report-kpi-collected">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Total Collected</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_collected, 2); ?>
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-calendar-check"></i> <?php echo htmlspecialchars(date('M d, Y', strtotime($start_date)), ENT_QUOTES, 'UTF-8'); ?> – <?php echo htmlspecialchars(date('M d, Y', strtotime($end_date)), ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
    </div>

    <div class="fee-report-kpi-card fee-report-kpi-discount">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Discounts Granted</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-tags"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_discount, 2); ?>
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-file-invoice"></i> Invoices in this period</div>
        </div>
    </div>

    <div class="fee-report-kpi-card fee-report-kpi-pending">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Outstanding Balance</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-circle-exclamation"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_pending, 2); ?>
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-clock"></i> Unpaid and partial invoices</div>
        </div>
    </div>
</div>
