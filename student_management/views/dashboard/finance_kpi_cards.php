<?php
/**
 * View Partial: Finance & Accounts Dashboard — 4-Column KPI Cards (Phase 3)
 * Variables from DashboardService::getFinanceMetrics()
 */
$kpis = $metrics['finance_kpis'] ?? [];
$currency = htmlspecialchars($metrics['currency'] ?? 'Rs.');

$today_amount   = $kpis['today_amount'] ?? 0;
$today_count    = $kpis['today_count'] ?? 0;
$mtd_amount     = $kpis['mtd_amount'] ?? 0;
$mtd_count      = $kpis['mtd_count'] ?? 0;
$outstanding    = $kpis['outstanding'] ?? 0;
$overdue_count  = $kpis['overdue_count'] ?? 0;
$overdue_amount = $kpis['overdue_amount'] ?? 0;
?>
<div class="grid-4" id="finance-kpi-grid" style="margin-bottom:1.5rem">
    <!-- KPI 1: Today's Collections -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Today's Collections</span>
                <h3 class="kpi-val"><?= $currency ?> <?= number_format($today_amount, 0) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(16,185,129,0.12);color:#10b981;">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
        </div>
        <span class="kpi-sub text-success">
            <i class="fas fa-receipt me-1"></i>
            <?= $today_count ?> transaction<?= $today_count !== 1 ? 's' : '' ?> today
        </span>
    </div>

    <!-- KPI 2: Month-to-Date Collections -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">MTD Collections</span>
                <h3 class="kpi-val"><?= $currency ?> <?= number_format($mtd_amount, 0) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(37,99,235,0.12);color:#2563eb;">
                <i class="fas fa-calendar-check"></i>
            </div>
        </div>
        <span class="kpi-sub text-primary">
            <i class="far fa-calendar-alt me-1"></i>
            <?= $mtd_count ?> payment<?= $mtd_count !== 1 ? 's' : '' ?> this month
        </span>
    </div>

    <!-- KPI 3: Outstanding Receivables -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Outstanding Receivables</span>
                <h3 class="kpi-val"><?= $outstanding > 0 ? $currency . ' ' . number_format($outstanding, 0) : $currency . ' 0' ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(245,158,11,0.12);color:#f59e0b;">
                <i class="fas fa-file-invoice-dollar"></i>
            </div>
        </div>
        <span class="kpi-sub text-warning">
            <i class="fas fa-clock me-1"></i>
            Unpaid &amp; partial invoices
        </span>
    </div>

    <!-- KPI 4: Overdue Defaulters -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Overdue Defaulters</span>
                <h3 class="kpi-val"><?= $overdue_count ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(239,68,68,0.12);color:#ef4444;">
                <i class="fas fa-exclamation-circle"></i>
            </div>
        </div>
        <span class="kpi-sub <?= $overdue_count > 0 ? 'text-danger' : 'text-muted' ?>">
            <i class="fas fa-user-times me-1"></i>
            <?php if ($overdue_count > 0): ?>
                <?= $currency ?> <?= number_format($overdue_amount, 0) ?> overdue (&gt;15 days)
            <?php else: ?>
                No accounts overdue &gt;15 days
            <?php endif; ?>
        </span>
    </div>
</div>
