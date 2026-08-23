<?php
/**
 * View Partial: Admissions & Registration Dashboard — 4-Column KPI Cards (Phase 4 MVP)
 * Variables from DashboardService::getAdmissionsMetrics()
 */
$kpis = $metrics['admissions_kpis'] ?? $admissions_kpis ?? [];
$sess_name = htmlspecialchars($metrics['session_name'] ?? $session_name ?? 'Active Campaign');

$total_apps   = intval($kpis['total_applications'] ?? 0);
$pending_rev  = intval($kpis['pending_review'] ?? 0);
$approved_cnt = intval($kpis['approved_count'] ?? 0);
$admit_ready  = intval($kpis['admit_cards_ready'] ?? 0);
$conv_rate    = floatval($kpis['conversion_rate'] ?? 0);
?>
<div class="grid-4" id="admissions-kpi-grid" style="margin-bottom:1.5rem">
    <!-- KPI 1: Total Applications -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Total Applications</span>
                <h3 class="kpi-val" id="count_total_applications"><?= number_format($total_apps) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(37,99,235,0.12);color:#2563eb;">
                <i class="fas fa-file-signature"></i>
            </div>
        </div>
        <span class="kpi-sub text-primary">
            <i class="fas fa-graduation-cap me-1"></i>
            <?= $sess_name ?>
        </span>
    </div>

    <!-- KPI 2: Pending Review -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Pending Verification</span>
                <h3 class="kpi-val" id="count_pending_review"><?= number_format($pending_rev) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(245,158,11,0.12);color:#f59e0b;">
                <i class="fas fa-user-clock"></i>
            </div>
        </div>
        <span class="kpi-sub <?= $pending_rev > 0 ? 'text-warning' : 'text-muted' ?>">
            <i class="fas fa-clock me-1"></i>
            <?= $pending_rev > 0 ? 'Awaiting staff review' : 'All caught up' ?>
        </span>
    </div>

    <!-- KPI 3: Approved / Qualified -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Approved Candidates</span>
                <h3 class="kpi-val" id="count_approved_applications"><?= number_format($approved_cnt) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(16,185,129,0.12);color:#10b981;">
                <i class="fas fa-user-check"></i>
            </div>
        </div>
        <span class="kpi-sub text-success">
            <i class="fas fa-check-circle me-1"></i>
            <?= $conv_rate ?>% qualification rate
        </span>
    </div>

    <!-- KPI 4: Admit Cards Ready -->
    <div class="db-card kpi-card">
        <div class="kpi-top">
            <div class="kpi-meta">
                <span class="kpi-label">Admit Cards Ready</span>
                <h3 class="kpi-val" id="count_admit_cards_ready"><?= number_format($admit_ready) ?></h3>
            </div>
            <div class="kpi-icon-wrap" style="background:rgba(139,92,246,0.12);color:#8b5cf6;">
                <i class="fas fa-id-card"></i>
            </div>
        </div>
        <span class="kpi-sub text-purple">
            <i class="fas fa-print me-1"></i>
            Verified &amp; printable
        </span>
    </div>
</div>
