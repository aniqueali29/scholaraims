<?php
/**
 * View Partial: Library Analytics KPI Cards
 */
$kpis = $analytics['kpis'];
?>
<!-- 4-Column Responsive KPI Grid (Matches Global Records, Performance, Admissions) -->
<div class="perf-kpi-row" id="library-analytics-stats-container">

    <!-- KPI 1: Total Inventory -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Total Inventory</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light); color: var(--perf-primary);">
                <i class="fas fa-book"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-total-books"><?= number_format($kpis['total_books']) ?></div>
        <div class="perf-kpi-context" id="stat-total-books-sub">
            <i class="fas fa-layer-group text-muted"></i> Physical copies across all racks
        </div>
    </div>

    <!-- KPI 2: Active Checkouts -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Active Checkouts</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-info-light); color: var(--perf-info);">
                <i class="fas fa-book-bookmark"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-info" id="stat-active-loans"><?= number_format($kpis['active_loans']) ?></div>
        <div class="perf-kpi-context" id="stat-active-loans-sub">
            <i class="fas fa-book-reader text-muted"></i> Books currently with borrowers
        </div>
    </div>

    <!-- KPI 3: Overdue Loans -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Overdue Loans</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-danger-light); color: var(--perf-danger);">
                <i class="fas fa-triangle-exclamation"></i>
            </div>
        </div>
        <div class="perf-kpi-value <?= $kpis['overdue_count'] > 0 ? 'text-danger' : '' ?>" id="stat-overdue-count">
            <?= number_format($kpis['overdue_count']) ?>
        </div>
        <div class="perf-kpi-context <?= $kpis['overdue_count'] > 0 ? 'text-danger' : '' ?>" id="stat-overdue-sub">
            <i class="fas fa-clock"></i> Passed return deadline
        </div>
    </div>

    <!-- KPI 4: Fines & Penalties -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Fines &amp; Penalties</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-success-light); color: var(--perf-success);">
                <i class="fas fa-coins"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-success" id="stat-total-fines">Rs. <?= number_format($kpis['total_fines'], 2) ?></div>
        <div class="perf-kpi-context text-success" id="stat-total-fines-sub">
            <i class="fas fa-circle-check"></i> Total collected revenue
        </div>
    </div>

</div>
