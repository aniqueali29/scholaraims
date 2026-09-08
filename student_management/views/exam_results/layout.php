<?php
/**
 * Main Layout for Exam & Sessional Marks Module
 */
?>
<link rel="stylesheet" href="assets/css/exam_results.css?v=<?php echo htmlspecialchars($app_version ?? '4.3.0'); ?>">

<div class="container-fluid exam-results-container py-4">
    <!-- Header -->
    <?php require __DIR__ . '/header.php'; ?>

    <!-- KPI Metrics Cards -->
    <?php require __DIR__ . '/stats_kpi.php'; ?>

    <!-- Filter Bar -->
    <?php require __DIR__ . '/filter_bar.php'; ?>

    <!-- Marks Table -->
    <?php require __DIR__ . '/marks_table.php'; ?>
</div>

<!-- Modals -->
<?php require __DIR__ . '/policy_modal.php'; ?>
<?php require __DIR__ . '/withhold_modal.php'; ?>

<script src="assets/js/exam_results.js?v=<?php echo htmlspecialchars($app_version ?? '4.3.0'); ?>"></script>
