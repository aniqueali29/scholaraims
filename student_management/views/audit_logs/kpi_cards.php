<?php
/**
 * View Partial: Audit Logs KPI Cards
 * 
 * Variables expected:
 * - $stats: array ['admin_today' => ?int, 'activity_today' => ?int, 'student_today' => ?int, 'login_failures' => ?int]
 */
?>
<div class="audit-kpi-grid">
    <?php if (isset($stats['admin_today']) && $stats['admin_today'] !== null): ?>
    <div class="audit-kpi-card">
        <div class="audit-kpi-icon indigo">
            <i class="fas fa-user-shield"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Admin Actions Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['admin_today']) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (isset($stats['activity_today']) && $stats['activity_today'] !== null): ?>
    <div class="audit-kpi-card">
        <div class="audit-kpi-icon blue">
            <i class="fas fa-users-gear"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Staff Actions Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['activity_today']) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (isset($stats['student_today']) && $stats['student_today'] !== null): ?>
    <div class="audit-kpi-card">
        <div class="audit-kpi-icon green">
            <i class="fas fa-user-graduate"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Student Actions Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['student_today']) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (isset($stats['login_failures']) && $stats['login_failures'] !== null): ?>
    <div class="audit-kpi-card">
        <div class="audit-kpi-icon rose">
            <i class="fas fa-triangle-exclamation"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Failed Logins Today</div>
            <div class="audit-kpi-value"><?= number_format($stats['login_failures']) ?></div>
        </div>
    </div>
    <?php endif; ?>
</div>
