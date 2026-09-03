<?php
/**
 * View Partial: Academic Departments Analytics KPI Dashboard
 * 
 * Variables expected:
 * - $departments: array
 * - $total_techs: int
 * - $staff_users: array
 */
if (!defined('CSP_NONCE')) exit;
?>
<div class="perf-kpi-row dept-kpi-row mb-3 mb-md-4" id="departments-stats-container">

    <!-- KPI 1: Active Departments -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-primary-light, #eff6ff); color: var(--perf-primary, #4f46e5);">
                <i class="fas fa-university"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Active Departments</h6>
                <div class="perf-kpi-context">
                    <i class="fas fa-building text-muted"></i> Established faculties
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-primary"><?php echo count($departments); ?></div>
    </div>

    <!-- KPI 2: Technologies / Programs -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-success-light, #ecfdf5); color: var(--perf-success, #059669);">
                <i class="fas fa-layer-group"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Technologies / Programs</h6>
                <div class="perf-kpi-context text-success">
                    <i class="fas fa-graduation-cap"></i> Academic curricula
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-success"><?php echo (int)$total_techs; ?></div>
    </div>

    <!-- KPI 3: Assigned Leadership -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-warning-light, #fffbeb); color: var(--perf-warning, #d97706);">
                <i class="fas fa-user-tie"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Assigned Leadership</h6>
                <div class="perf-kpi-context text-warning">
                    <i class="fas fa-user-check"></i> Department heads
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-warning"><?php echo count($staff_users); ?></div>
    </div>

    <!-- KPI 4: Department Attendance Average -->
    <div class="perf-kpi-card">
        <div class="perf-kpi-main">
            <div class="perf-kpi-icon" style="background: var(--perf-info-light, #f0fdfa); color: var(--perf-info, #0d9488);">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="perf-kpi-details">
                <h6 class="perf-kpi-title">Attendance Average</h6>
                <div class="perf-kpi-context text-info">
                    <i class="fas fa-user-check"></i> Overall student rate
                </div>
            </div>
        </div>
        <div class="perf-kpi-value text-info"><?php echo number_format((float)($dept_attendance_avg ?? 0), 1); ?>%</div>
    </div>

</div>


