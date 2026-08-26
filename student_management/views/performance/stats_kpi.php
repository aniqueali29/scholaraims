<?php
/**
 * Academic Performance - Enterprise KPI Cards Partial
 */
?>
<!-- 5-Column Responsive KPI Grid -->
<div class="perf-kpi-row" id="perf-stats-container">
    
    <!-- KPI 1: Academic Average -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Academic Average</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light); color: var(--perf-primary);">
                <i class="fas fa-chart-line"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-avg">&mdash;</div>
        <div class="perf-kpi-context" id="stat-avg-sub">
            <i class="fas fa-circle-info text-muted"></i> No graded assessments
        </div>
    </div>

    <!-- KPI 2: Pass Rate -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Pass Rate (&ge;50%)</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-success-light); color: var(--perf-success);">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-pass-rate">&mdash;</div>
        <div class="perf-kpi-context" id="stat-pass-sub">
            <i class="fas fa-users text-muted"></i> No evidence
        </div>
    </div>

    <!-- KPI 3: Students At Risk -->
    <div class="perf-kpi-card kpi-risk-interactive" id="kpiCardRisk">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Students At Risk</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-danger-light); color: var(--perf-danger);">
                <i class="fas fa-triangle-exclamation"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-risk-count">&mdash;</div>
        <div class="perf-kpi-context text-danger" id="stat-risk-sub">
            <i class="fas fa-shield-halved"></i> Intervention needed
        </div>
    </div>

    <!-- KPI 4: Assessment Coverage -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Coverage</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-info-light); color: var(--perf-info);">
                <i class="fas fa-list-check"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-coverage">&mdash;</div>
        <div class="perf-kpi-context" id="stat-coverage-sub">
            <i class="fas fa-tasks text-muted"></i> Overall completion
        </div>
    </div>

    <!-- KPI 5: Top Performer -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Top Performer</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-warning-light); color: var(--perf-warning);">
                <i class="fas fa-trophy"></i>
            </div>
        </div>
        <div class="perf-kpi-value fs-4 text-truncate" style="max-width: 100%;" id="stat-top" title="Top Performer">&mdash;</div>
        <div class="perf-kpi-context" id="stat-top-sub">
            <i class="fas fa-star text-muted"></i> Insufficient evidence
        </div>
    </div>

</div>
