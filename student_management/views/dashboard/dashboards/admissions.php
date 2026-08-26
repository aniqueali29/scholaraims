<?php
/**
 * View Composition: Admissions & Registration Dashboard (Phase 4)
 * Purpose-built workstation focused exclusively on admissions pipeline, applications, applicant queue & admit cards.
 */
?>
<!-- Admissions 4-Column KPI Cards (Phase 4 MVP) -->
<?php include(__DIR__ . '/../admissions_kpi_cards.php'); ?>

<!-- Row 1: Admissions Quick Actions (Left) & Applications by Program (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div class="db-card" style="margin-bottom: 0; height: 100%;">
        <?php include(__DIR__ . '/../admissions_quick_actions.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../admissions_program_breakdown.php'); ?>
    </div>
</div>

<!-- Row 2: Pipeline Funnel (Left) & Admit Cards & Portal Status (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../admissions_pipeline.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../admissions_admit_card_summary.php'); ?>
    </div>
</div>

<!-- Row 3: Pending Applicant Review Queue (Full Width Workstation Table) -->
<div style="margin-bottom: 1.25rem;">
    <?php include(__DIR__ . '/../admissions_review_queue.php'); ?>
</div>
