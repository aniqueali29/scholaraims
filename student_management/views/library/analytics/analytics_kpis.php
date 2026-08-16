<?php
/**
 * View Partial: Library Analytics KPI Cards
 */
$kpis = $analytics['kpis'];
?>
<div class="row g-3 mb-4">
    <!-- Total Books -->
    <div class="col-sm-6 col-xl-3">
        <div class="lib-kpi-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="text-muted small fw-bold text-uppercase">Total Inventory</span>
                <div class="lib-kpi-icon bg-primary-subtle text-primary"><i class="ti ti-books"></i></div>
            </div>
            <h3 class="fw-bold text-dark mb-1"><?= number_format($kpis['total_books']) ?></h3>
            <span class="small text-muted">Physical copies across all racks</span>
        </div>
    </div>

    <!-- Active Loans -->
    <div class="col-sm-6 col-xl-3">
        <div class="lib-kpi-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="text-muted small fw-bold text-uppercase">Active Checkouts</span>
                <div class="lib-kpi-icon bg-info-subtle text-info"><i class="ti ti-book-upload"></i></div>
            </div>
            <h3 class="fw-bold text-dark mb-1"><?= number_format($kpis['active_loans']) ?></h3>
            <span class="small text-muted">Books currently with borrowers</span>
        </div>
    </div>

    <!-- Overdue Loans Alert -->
    <div class="col-sm-6 col-xl-3">
        <div class="lib-kpi-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="text-muted small fw-bold text-uppercase">Overdue Loans</span>
                <div class="lib-kpi-icon bg-danger-subtle text-danger"><i class="ti ti-alert-triangle"></i></div>
            </div>
            <h3 class="fw-bold <?= $kpis['overdue_count'] > 0 ? 'text-danger' : 'text-dark' ?> mb-1">
                <?= number_format($kpis['overdue_count']) ?>
            </h3>
            <span class="small text-muted">Passed return deadline</span>
        </div>
    </div>

    <!-- Fines Revenue -->
    <div class="col-sm-6 col-xl-3">
        <div class="lib-kpi-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="text-muted small fw-bold text-uppercase">Fines & Penalties</span>
                <div class="lib-kpi-icon bg-success-subtle text-success"><i class="ti ti-coin"></i></div>
            </div>
            <h3 class="fw-bold text-dark mb-1">Rs. <?= number_format($kpis['total_fines'], 2) ?></h3>
            <span class="small text-muted">Total collected revenue</span>
        </div>
    </div>
</div>
