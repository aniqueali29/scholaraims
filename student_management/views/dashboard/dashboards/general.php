<?php
/**
 * View Composition: General / Fallback Staff Dashboard
 */
?>
<!-- 4-Column Key Metrics Grid Partial -->
<?php include(__DIR__ . '/../kpi_cards.php'); ?>

<!-- Main 2-Column Workstation Grid -->
<div class="grid-main">
    <!-- Left Column: Quick Actions & Notices -->
    <div>
        <div class="db-card" style="margin-bottom:1.25rem">
            <?php include(__DIR__ . '/../quick_actions.php'); ?>
            <?php include(__DIR__ . '/../notice_board.php'); ?>
        </div>
    </div>

    <!-- Right Column: Live Activity Pulse -->
    <div>
        <?php include(__DIR__ . '/../activity_pulse.php'); ?>
    </div>
</div>
