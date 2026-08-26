<?php
/**
 * ScholarAIMS - Admissions Analytics KPI Cards Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- 4-Column Responsive KPI Grid (Matches Global Records & Performance Analysis) -->
<div class="perf-kpi-row" id="admissions-stats-container">

    <!-- KPI 1: Total Applications -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Total Applications</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light); color: var(--perf-primary);">
                <i class="fas fa-file-lines"></i>
            </div>
        </div>
        <div class="perf-kpi-value admissions-stat-total" id="stat-total-applications"><?php echo (int)$total_overall; ?></div>
        <div class="perf-kpi-context" id="stat-total-applications-sub">
            <i class="fas fa-layer-group text-muted"></i> Overall submissions
        </div>
    </div>

    <!-- KPI 2: Pending Review -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Pending Review</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-warning-light); color: var(--perf-warning);">
                <i class="fas fa-clock"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-warning admissions-stat-pending" id="stat-pending-review"><?php echo (int)$pending_count; ?></div>
        <div class="perf-kpi-context text-warning" id="stat-pending-review-sub">
            <i class="fas fa-hourglass-half"></i> Awaiting decision
        </div>
    </div>

    <!-- KPI 3: Approved/Enrolled -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Approved/Enrolled</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-success-light); color: var(--perf-success);">
                <i class="fas fa-user-check"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-success admissions-stat-approved" id="stat-approved-enrolled"><?php echo (int)$approved_count; ?></div>
        <div class="perf-kpi-context text-success" id="stat-approved-enrolled-sub">
            <i class="fas fa-check-double"></i> Accepted applicants
        </div>
    </div>

    <!-- KPI 4: Avg. Eval Score -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Avg. Eval Score</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-info-light); color: var(--perf-info);">
                <i class="fas fa-chart-simple"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-primary admissions-stat-score" id="stat-avg-score"><?php echo number_format($avg_score, 1); ?>%</div>
        <div class="perf-kpi-context" id="stat-avg-score-sub">
            <i class="fas fa-star-half-stroke text-muted"></i> Overall merit
        </div>
    </div>

</div>
