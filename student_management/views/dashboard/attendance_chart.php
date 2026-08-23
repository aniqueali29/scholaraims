<?php
/**
 * Executive Dashboard - Attendance Analytics & Charts Partial
 */
?>
<div class="db-card-header d-flex justify-content-between align-items-center mb-2">
    <div class="db-card-title">
        <i class="fas fa-chart-area text-info me-2"></i>
        Weekly Attendance &amp; Today's Pulse
    </div>
    <span class="badge bg-light text-muted fw-semibold" style="font-size:0.75rem;padding:0.35rem 0.65rem;border-radius:6px;border:1px solid rgba(0,0,0,0.06);">
        <i class="far fa-calendar-alt me-1 text-primary"></i><?php echo date('D, M j'); ?>
    </span>
</div>
<div class="charts-row">
    <div class="chart-box-main">
        <canvas id="attendanceChart"></canvas>
    </div>
    <div class="chart-box-pulse">
        <div style="position:relative;width:150px;height:150px;display:flex;align-items:center;justify-content:center;">
            <canvas id="attendancePulseChart"></canvas>
            <div class="pulse-center-stat" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center;pointer-events:none;">
                <div id="pulse_percentage" style="font-size:1.2rem;font-weight:700;color:var(--text-main,#1e293b);line-height:1;"><?php echo htmlspecialchars($att_stats['percentage'] ?? '0%'); ?></div>
                <div style="font-size:0.62rem;color:var(--text-muted,#64748b);text-transform:uppercase;font-weight:600;margin-top:3px;letter-spacing:0.04em;">Presence</div>
            </div>
        </div>
        <div class="pulse-legend d-flex gap-2 justify-content-center mt-2" style="font-size:0.72rem;font-weight:600;">
            <span class="text-success" title="Present"><i class="fas fa-circle" style="font-size:7px;vertical-align:middle;margin-right:2px;"></i> Pres: <span id="pulse_pres_count"><?php echo (int)($att_stats['present'] ?? 0); ?></span></span>
            <span class="text-danger" title="Absent"><i class="fas fa-circle" style="font-size:7px;vertical-align:middle;margin-right:2px;"></i> Abs: <span id="pulse_abs_count"><?php echo (int)($att_stats['absent'] ?? 0); ?></span></span>
            <span class="text-warning" title="Late"><i class="fas fa-circle" style="font-size:7px;vertical-align:middle;margin-right:2px;"></i> Late: <span id="pulse_late_count"><?php echo (int)($att_stats['late'] ?? 0); ?></span></span>
        </div>
    </div>
</div>

