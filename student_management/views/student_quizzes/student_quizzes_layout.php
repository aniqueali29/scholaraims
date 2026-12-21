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
            <?php
$portalTitle = 'Quizzes';
$portalDescription = 'See available quizzes and review previous attempts.';
include __DIR__ . '/../student_portal/page_heading.php';
?>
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
