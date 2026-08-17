<?php
/**
 * views/fee_reports/stat_cards.php
 * Fee Reports KPI summary cards: collected, discounts, pending.
 * Requires: $total_collected (float), $total_discount (float), $total_pending (float),
 *           $start_date (string), $end_date (string)
 */
?>
<!-- Summary Cards -->
<div class="row g-4 mb-4">
    <div class="col-12 col-md-6 col-xl-4">
        <div class="card stat-card stat-collected bg-white shadow-sm h-100 p-4">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="fw-bold text-secondary text-uppercase mb-0 fee-report-stat-label">Total Collected</h6>
                <div class="bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center fee-report-stat-icon">
                    <i class="fas fa-hand-holding-usd fs-4"></i>
                </div>
            </div>
            <h3 class="fw-bolder text-dark mb-1">
                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_collected, 2); ?>
            </h3>
            <div class="small text-muted fw-bold">From <?php echo htmlspecialchars(date('M d, Y', strtotime($start_date)), ENT_QUOTES, 'UTF-8'); ?> to <?php echo htmlspecialchars(date('M d, Y', strtotime($end_date)), ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
    </div>

    <div class="col-12 col-md-6 col-xl-4">
        <div class="card stat-card stat-discount bg-white shadow-sm h-100 p-4">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="fw-bold text-secondary text-uppercase mb-0 fee-report-stat-label">Total Discounts Granted</h6>
                <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-flex align-items-center justify-content-center fee-report-stat-icon">
                    <i class="fas fa-tags fs-4"></i>
                </div>
            </div>
            <h3 class="fw-bolder text-dark mb-1">
                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_discount, 2); ?>
            </h3>
            <div class="small text-muted fw-bold">Invoices generated in period</div>
        </div>
    </div>

    <div class="col-12 col-md-6 col-xl-4">
        <div class="card stat-card stat-pending bg-white shadow-sm h-100 p-4">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="fw-bold text-secondary text-uppercase mb-0 fee-report-stat-label">Total Pending</h6>
                <div class="bg-danger bg-opacity-10 text-danger rounded-circle d-flex align-items-center justify-content-center fee-report-stat-icon">
                    <i class="fas fa-exclamation-circle fs-4"></i>
                </div>
            </div>
            <h3 class="fw-bolder text-dark mb-1">
                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_pending, 2); ?>
            </h3>
            <div class="small text-muted fw-bold">From unpaid/partial invoices</div>
        </div>
    </div>
</div>
