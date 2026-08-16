<?php
/**
 * Executive Dashboard - Attendance Telemetry Charts Partial
 */
?>
<div class="chart-grid">
    <div>
        <div class="section-header">
            <h5 class="section-title">Weekly Attendance</h5>
            <span style="font-size:.7rem;font-weight:700;padding:.3rem .85rem;border-radius:999px;background:var(--primary-light);color:var(--primary)">Last 7 Days</span>
        </div>
        <div class="chart-wrap"><canvas id="attendanceChart"></canvas></div>
    </div>
    <div>
        <div class="section-header"><h5 class="section-title">Today's Pulse</h5></div>
        <div style="height:220px;position:relative"><canvas id="attendancePulseChart"></canvas></div>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot" style="background:#28a745"></span>Present</span>
            <span class="legend-item"><span class="legend-dot" style="background:#dc3545"></span>Absent</span>
            <span class="legend-item"><span class="legend-dot" style="background:#ffc107"></span>Late</span>
        </div>
    </div>
</div>
