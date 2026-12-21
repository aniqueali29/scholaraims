<?php
/**
 * ScholarAIMS - Student Attendance History Presentation Layout Shell
 * Extracted View Partial (Step 104)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-attendance-page">
    <!-- Header & Type Switcher -->
    <?php include __DIR__ . '/header_switcher.php'; ?>

    <!-- Stat Cards -->
    <?php include __DIR__ . '/stats.php'; ?>

    <!-- Progress Indicator -->
    <?php if (!empty($attData['total_rows'])) include __DIR__ . '/progress.php'; ?>

    <!-- History Table -->
    <?php include __DIR__ . '/table.php'; ?>
</div>

<script src="assets/js/student_attendance.js"></script>
