<?php
/**
 * View Partial: Teacher / Faculty Quick Actions Grid (Phase 2 MVP)
 *
 * All module targets use real SPA-routable module filenames found under
 * student_management/. Routing is via data-dashboard-module handled by
 * dashboard_home.js openDashboardModule() → loadModule() SPA call.
 */
$actions = [];
if (!empty($capabilities['can_attendance'])) {
    $actions[] = ['module' => 'attendance.php', 'label' => 'Attendance', 'icon' => 'fa-calendar-check', 'background' => 'rgba(37,99,235,0.1)', 'color' => '#2563eb', 'title' => 'Mark daily subject attendance for your assigned classes'];
}
if (!empty($capabilities['can_homework'])) {
    $actions[] = ['module' => 'homework.php', 'label' => 'Homework', 'icon' => 'fa-book-open', 'background' => 'rgba(245,158,11,0.1)', 'color' => '#f59e0b', 'title' => 'Create and assign new homework tasks to students'];
    $actions[] = ['module' => 'homework_review.php', 'label' => 'Grade HW', 'icon' => 'fa-tasks', 'background' => 'rgba(16,185,129,0.1)', 'color' => '#10b981', 'title' => 'Review and grade pending homework submissions'];
}
if (!empty($capabilities['can_quizzes'])) {
    $actions[] = ['module' => 'quizzes.php', 'label' => 'Quizzes', 'icon' => 'fa-brain', 'background' => 'rgba(139,92,246,0.1)', 'color' => '#8b5cf6', 'title' => 'Create, manage, and view quiz assessments'];
}
if (!empty($capabilities['can_online_classes'])) {
    $actions[] = ['module' => 'online_classes.php', 'label' => 'Live Class', 'icon' => 'fa-video', 'background' => 'rgba(6,182,212,0.1)', 'color' => '#06b6d4', 'title' => 'Schedule or launch virtual / live classroom sessions'];
}
if (!empty($capabilities['can_performance'])) {
    $actions[] = ['module' => 'performance.php', 'label' => 'Performance', 'icon' => 'fa-chart-line', 'background' => 'rgba(236,72,153,0.1)', 'color' => '#ec4899', 'title' => 'View student academic progress and grading reports'];
}
?>
<div class="quick-actions-wrap" id="teacher-quick-actions">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Faculty Quick Actions
        </div>
    </div>
    <div class="actions-grid">
        <?php foreach ($actions as $action): ?>
            <button type="button"
                    data-dashboard-module="<?= htmlspecialchars($action['module'], ENT_QUOTES, 'UTF-8') ?>"
                    class="action-btn quick-action-btn qa-btn"
                    title="<?= htmlspecialchars($action['title'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="quick-action-icon" style="background:<?= $action['background'] ?>;color:<?= $action['color'] ?>;">
                    <i class="fas <?= htmlspecialchars($action['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                </div>
                <span class="quick-action-label qa-label"><?= htmlspecialchars($action['label'], ENT_QUOTES, 'UTF-8') ?></span>
            </button>
        <?php endforeach; ?>
        <?php if (empty($actions)): ?>
            <div class="text-muted small py-3">No module quick actions are assigned to this account.</div>
        <?php endif; ?>
    </div>
</div>
