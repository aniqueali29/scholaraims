<?php
/**
 * views/fee_reports/stat_cards.php
 * Fee Reports KPI summary cards: billed, collected, discounts, outstanding, collection rate.
 * Requires: $total_billed (float), $total_collected (float), $total_discount (float),
 *           $total_outstanding (float), $collection_rate (float), $start_date (string), $end_date (string)
 */
$display_outstanding = $total_outstanding ?? $total_pending ?? 0.0;
?>
<!-- Summary Cards -->
<div class="fee-report-kpi-grid mb-4" data-tour="reports-kpi-grid">
    <!-- Card 1: Total Billed -->
    <div class="fee-report-kpi-card fee-report-kpi-billed rounded-2" data-tour="reports-kpi-billed">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Total Billed</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-file-invoice-dollar"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($total_billed ?? 0, 2); ?>
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-file-invoice"></i> Invoices in period</div>
        </div>
    </div>

    <!-- Card 2: Total Collected -->
    <div class="fee-report-kpi-card fee-report-kpi-collected rounded-2" data-tour="reports-kpi-collected">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Total Collected</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($total_collected, 2); ?>
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-calendar-check"></i> <?php echo htmlspecialchars(formatDisplayDate($start_date ?? null), ENT_QUOTES, 'UTF-8'); ?> – <?php echo htmlspecialchars(formatDisplayDate($end_date ?? null), ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
    </div>

    <!-- Card 3: Discounts Granted -->
    <div class="fee-report-kpi-card fee-report-kpi-discount rounded-2" data-tour="reports-kpi-discount">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Discounts Granted</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-tags"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($total_discount, 2); ?>
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-receipt"></i> Concessions applied</div>
        </div>
    </div>

    <!-- Card 4: Outstanding Balance -->
    <div class="fee-report-kpi-card fee-report-kpi-pending rounded-2" data-tour="reports-kpi-outstanding">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Outstanding Balance</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-circle-exclamation"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($display_outstanding, 2); ?>
            </h3>
            <div class="fee-report-stat-context text-danger"><i class="fas fa-clock"></i> All active open balances</div>
            <div class="fee-report-stat-basis text-muted mt-1"><span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="fas fa-info-circle me-1"></i>Active session open balance</span></div>
        </div>
    </div>

    <!-- Card 5: Collection Rate % -->
    <div class="fee-report-kpi-card fee-report-kpi-rate rounded-2" data-tour="reports-kpi-rate">
        <div class="fee-report-kpi-head">
            <h6 class="fee-report-stat-label">Collection Rate</h6>
            <div class="fee-report-stat-icon">
                <i class="fas fa-chart-pie"></i>
            </div>
        </div>
        <div>
            <h3 class="fee-report-stat-value">
                <?php echo number_format($collection_rate ?? 0, 1); ?>%
            </h3>
            <div class="fee-report-stat-context"><i class="fas fa-bullseye"></i> Collected vs Net Billed</div>
            <div class="progress mt-2" style="height: 5px; background-color: #f1f5f9; border-radius: 4px;">
                <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo min(100, max(0, $collection_rate ?? 0)); ?>%;" aria-valuenow="<?php echo round($collection_rate ?? 0); ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
        </div>
    </div>
</div>
