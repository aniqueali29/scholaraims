<?php
/**
 * View Composition: Institution Executive / Admin Dashboard (Phase 1)
 */
?>
<details class="executive-details">
    <summary>Assessments, system information, messaging and attendance watchlist</summary>
    <?php include __DIR__ . '/../kpi_cards.php'; ?>
    <?php include __DIR__ . '/../financial_kpis.php'; ?>
</details>

<!-- Row 1: Quick Actions (Left) & Live Activity Pulse (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div class="db-card" style="margin-bottom: 0; height: 100%;">
        <?php include(__DIR__ . '/../quick_actions.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../activity_pulse.php'); ?>
    </div>
</div>

<!-- Row 2: Attendance Trends (Left) & System Overview (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div class="db-card" style="margin-bottom: 0; height: 100%;">
        <?php include(__DIR__ . '/../attendance_chart.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../system_overview.php'); ?>
    </div>
</div>

<!-- Row 3: Notice Board (Left) & Need Help Support Box (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div class="db-card" style="margin-bottom: 0; height: 100%;">
        <?php include(__DIR__ . '/../notice_board.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../support_box.php'); ?>
    </div>
</div>
