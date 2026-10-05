<?php
/**
 * View Partial: Academic Programs Analytics KPI Dashboard
 * 
 * Variables expected:
 * - $departments: array
 * - $total_techs: int
 * - $staff_users: array
 */
if (!defined('CSP_NONCE')) exit;
?>
<section class="ec-metrics" id="departments-stats-container">
    <div class="ec-metric kpi-total">
        <div class="ec-kpi-icon-box"><i class="fas fa-university"></i></div>
        <div>
            <strong><?php echo count($departments); ?></strong>
            <span>Active Program Groups</span>
        </div>
    </div>
    <div class="ec-metric kpi-sent">
        <div class="ec-kpi-icon-box"><i class="fas fa-layer-group"></i></div>
        <div>
            <strong><?php echo (int)$total_techs; ?></strong>
            <span>Technologies / Programs</span>
        </div>
    </div>
    <div class="ec-metric kpi-queued">
        <div class="ec-kpi-icon-box"><i class="fas fa-user-tie"></i></div>
        <div>
            <strong><?php echo count($staff_users); ?></strong>
            <span>Assigned Leadership</span>
        </div>
    </div>
    <div class="ec-metric kpi-info">
        <div class="ec-kpi-icon-box"><i class="fas fa-chart-line"></i></div>
        <div>
            <strong><?php echo number_format((float)($dept_attendance_avg ?? 0), 1); ?>%</strong>
            <span>Attendance Average</span>
        </div>
    </div>
</section>


