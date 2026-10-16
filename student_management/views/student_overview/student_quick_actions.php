<?php
/**
 * Student Portal - Quick Actions Grid Partial
 */
$actions = [
    [
        'access' => 'attendance',
        'icon'   => 'fa-calendar-check',
        'label'  => 'Attendance',
        'module' => 'student_attendance.php',
        'color'  => 'rgba(16,185,129,0.1)',
        'text'   => '#10b981',
        'desc'   => 'Check attendance streak & logs'
    ],
    [
        'access' => 'homework',
        'icon'   => 'fa-book-open',
        'label'  => 'Homework',
        'module' => 'student_homework.php',
        'color'  => 'rgba(245,158,11,0.1)',
        'text'   => '#f59e0b',
        'desc'   => 'View & submit homework tasks'
    ],
    [
        'access' => 'quizzes',
        'icon'   => 'fa-brain',
        'label'  => 'Quizzes',
        'module' => 'student_quizzes.php',
        'color'  => 'rgba(139,92,246,0.1)',
        'text'   => '#8b5cf6',
        'desc'   => 'Take assessments & see results'
    ],
    [
        'access' => 'timetable',
        'icon'   => 'fa-clock',
        'label'  => 'Timetable',
        'module' => 'student_timetables.php',
        'color'  => 'rgba(37,99,235,0.1)',
        'text'   => '#2563eb',
        'desc'   => 'Weekly class lecture schedule'
    ],
    [
        'access' => 'fees',
        'icon'   => 'fa-file-invoice-dollar',
        'label'  => 'Fee Challan',
        'module' => 'student_fees_view.php',
        'color'  => 'rgba(239,68,68,0.1)',
        'text'   => '#ef4444',
        'desc'   => 'View fee status & vouchers'
    ],
    [
        'access' => 'announcements',
        'icon'   => 'fa-bullhorn',
        'label'  => 'Notices',
        'module' => 'student_announcements.php',
        'color'  => 'rgba(14,165,233,0.1)',
        'text'   => '#0ea5e9',
        'desc'   => 'Campus broadcast announcements'
    ],
    [
        'access' => 'online_classes',
        'icon'   => 'fa-video',
        'label'  => 'Live Class',
        'module' => 'student_online_classes.php',
        'color'  => 'rgba(6,182,212,0.1)',
        'text'   => '#06b6d4',
        'desc'   => 'Join scheduled online lectures'
    ],
    [
        'access' => 'profile',
        'icon'   => 'fa-user-circle',
        'label'  => 'Profile',
        'module' => 'student_profile.php',
        'color'  => 'rgba(100,116,139,0.1)',
        'text'   => '#64748b',
        'desc'   => 'Student demographic profile'
    ],
];
?>
<div class="db-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Student Quick Actions
        </div>
    </div>
    <div class="actions-grid">
        <?php foreach ($actions as $action): ?>
            <?php if (!isStudentPortalModuleEnabled($action['access'], $institution)) continue; ?>
            <button type="button"
                    class="action-btn quick-action-btn qa-btn js-btn-load-module"
                    data-module="<?= htmlspecialchars($action['module']) ?>"
                    title="<?= htmlspecialchars($action['desc']) ?>">
                <div class="quick-action-icon" style="background: <?= $action['color'] ?>; color: <?= $action['text'] ?>;">
                    <i class="fas <?= $action['icon'] ?>"></i>
                </div>
                <span class="quick-action-label qa-label"><?= htmlspecialchars($action['label']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>
