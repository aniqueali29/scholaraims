<?php
/**
 * View Composition: Faculty / Teacher Dashboard (Phase 2)
 * Purpose-built workstation focused exclusively on classroom teaching, grading, and assessments.
 */
?>
<!-- Faculty 4-Column Key Metrics Grid Partial (Phase 2 MVP) -->
<?php include(__DIR__ . '/../teacher_kpi_cards.php'); ?>

<!-- Row 1: Faculty Quick Actions (Left) & Homework Review Queue (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div class="db-card" style="margin-bottom: 0; height: 100%;">
        <?php include(__DIR__ . '/../teacher_quick_actions.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../teacher_homework_queue.php'); ?>
    </div>
</div>

<!-- Row 2: Today's Teaching Schedule (Left) & Active Quizzes (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../teacher_schedule.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../teacher_quiz_activity.php'); ?>
    </div>
</div>
