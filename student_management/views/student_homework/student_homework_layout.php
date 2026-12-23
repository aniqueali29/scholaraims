<?php
/**
 * ScholarAIMS - Student Homework Portal Presentation Layout Shell
 * Extracted View Partial (Step 62)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-homework-page">
    <?php
$portalTitle = 'Assignments';
$portalDescription = 'Track deadlines, submit your work and review feedback.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
<!-- Alert Message -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo htmlspecialchars($messageType); ?> alert-dismissible fade show rounded-4" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stat Cards -->
    <?php include __DIR__ . '/stats.php'; ?>

    <!-- Assignment Table -->
    <?php include __DIR__ . '/table.php'; ?>

    <!-- Modals -->
    <?php include __DIR__ . '/modals.php'; ?>
</div>

<script src="assets/js/student_homework.js?v=<?php echo getAssetVersion(); ?>&amp;rev=<?php echo filemtime(__DIR__ . "/../../assets/js/student_homework.js"); ?>"></script>
