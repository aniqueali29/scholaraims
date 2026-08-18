<?php
/**
 * ScholarAIMS - Student Quizzes View Presentation Layout Shell
 * Extracted View Partial (Step 63)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-quizzes-page">
    <div class="row">
        <div class="col-12">
            <!-- Breadcrumb -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="d-flex align-items-center text-muted small mb-2">
                        <i class="fas fa-home me-2"></i> Home 
                        <i class="fas fa-chevron-right mx-2 text-muted quiz-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
                        <i class="fas fa-chevron-right mx-2 text-muted quiz-breadcrumb-icon"></i> Quizzes
                    </div>
                </div>
            </div>

            <!-- Tab Headers -->
            <?php include __DIR__ . '/tabs.php'; ?>

            <!-- Tab Panes -->
            <div class="tab-content" id="quizTabsContent">
                <!-- Available Quizzes Pane -->
                <div class="tab-pane fade show active" id="available-pane" role="tabpanel">
                    <?php include __DIR__ . '/available_table.php'; ?>
                </div>

                <!-- Completed Quizzes History Pane -->
                <div class="tab-pane fade" id="history-pane" role="tabpanel">
                    <?php include __DIR__ . '/history_table.php'; ?>
                </div>
            </div>
        </div>
    </div>
</div>
