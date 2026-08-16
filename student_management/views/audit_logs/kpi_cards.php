<?php
/**
 * View Partial: Audit Logs KPI Cards
 * 
 * Variables expected:
 * - $stats: array ['admin_today' => int, 'activity_today' => int, 'logins_today' => int, 'login_failures' => int]
 */
?>
<div class="audit-kpi-grid">
    <div class="audit-kpi-card">
        <div class="audit-kpi-icon indigo">
            <i class="fas fa-user-shield"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Admin Actions Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['admin_today'] ?? 0) ?></div>
        </div>
    </div>

    <div class="audit-kpi-card">
        <div class="audit-kpi-icon blue">
            <i class="fas fa-users-gear"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Staff Actions Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['activity_today'] ?? 0) ?></div>
        </div>
    </div>

    <div class="audit-kpi-card">
        <div class="audit-kpi-icon green">
            <i class="fas fa-right-to-bracket"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Login Events Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['logins_today'] ?? 0) ?></div>
        </div>
    </div>

    <div class="audit-kpi-card">
        <div class="audit-kpi-icon rose">
            <i class="fas fa-triangle-exclamation"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Security Alerts Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['login_failures'] ?? 0) ?></div>
        </div>
    </div>
</div>
