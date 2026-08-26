<?php
/**
 * View Partial: Attendance Records Classic Pulse Analytics (4 Glass Panels Responsive)
 */
?>
<!-- 4-Column Responsive KPI Grid (Identical to Performance Analysis) -->
<div class="perf-kpi-row" id="att-stats-container">

    <!-- KPI 1: Avg. Attendance -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Avg. Attendance</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light); color: var(--perf-primary);">
                <i class="fas fa-percentage"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-avg-attendance">&mdash;</div>
        <div class="perf-kpi-context" id="stat-avg-attendance-sub">
            <i class="fas fa-users text-muted"></i> Overall turnout
        </div>
    </div>

    <!-- KPI 2: Total Sessions -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Total Sessions</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-success-light); color: var(--perf-success);">
                <i class="fas fa-calendar-check"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-total-sessions">&mdash;</div>
        <div class="perf-kpi-context" id="stat-total-sessions-sub">
            <i class="fas fa-calendar-day text-muted"></i> Recorded periods
        </div>
    </div>

    <!-- KPI 3: Punctuality Rate -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Punctuality Rate</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-warning-light); color: var(--perf-warning);">
                <i class="fas fa-user-clock"></i>
            </div>
        </div>
        <div class="perf-kpi-value" id="stat-avg-late">&mdash;</div>
        <div class="perf-kpi-context" id="stat-avg-late-sub">
            <i class="fas fa-check-double text-muted"></i> On-time rate
        </div>
    </div>

    <!-- KPI 4: Students At Risk -->
    <div class="perf-kpi-card kpi-risk-interactive" id="kpiCardRisk">
        <div class="perf-kpi-header">
            <h6 class="perf-kpi-title">Students At Risk</h6>
            <div class="perf-kpi-icon" style="background: var(--perf-danger-light); color: var(--perf-danger);">
                <i class="fas fa-triangle-exclamation"></i>
            </div>
        </div>
        <div class="perf-kpi-value text-danger" id="stat-at-risk">&mdash;</div>
        <div class="perf-kpi-context text-danger" id="stat-at-risk-sub">
            <i class="fas fa-shield-halved"></i> Intervention needed
        </div>
    </div>

</div>
