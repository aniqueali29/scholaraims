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
    <!-- Breadcrumb -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center text-muted small mb-2">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2 text-muted homework-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
                <i class="fas fa-chevron-right mx-2 text-muted homework-breadcrumb-icon"></i> Assignments
            </div>
        </div>
    </div>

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

<script src="assets/js/student_homework.js?v=<?php echo getAssetVersion(); ?>"></script>
