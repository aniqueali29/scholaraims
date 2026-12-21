<div class="row g-3 mb-4">
<?php
$subjectAttendance = ($overview['attendance_type'] ?? 'daily') === 'subject';
$stats = [
    ['attendance', $subjectAttendance ? 'student_attendance.php?type=subject' : 'student_attendance.php', 'fingerprint', 'i-att', $subjectAttendance ? 'Subject Attendance' : 'Daily Attendance', !empty($overview['attendance_total']) ? $overview['attendance_percentage'] . '%' : '—'],
    ['fees', 'student_fees_view.php', 'wallet', 'i-fee', 'Outstanding Fee', INST_CURRENCY_SYMBOL . ' ' . number_format($overview['fee_pending'] ?? 0)],
    ['homework', 'student_homework.php', 'book-open', 'i-quiz', 'Pending Assignments', count($overview['pending_assignments'] ?? []) . ' ' . (count($overview['pending_assignments'] ?? []) === 1 ? 'Task' : 'Tasks')],
    ['quizzes', 'student_quizzes.php', 'brain', 'i-quiz', 'Available Quizzes', ($overview['available_quiz_count'] ?? 0) . ' ' . (($overview['available_quiz_count'] ?? 0) === 1 ? 'Quiz' : 'Quizzes')],
    ['online_classes', 'student_online_classes.php', 'video', 'i-video', "Today's Classes", count($overview['online_classes'] ?? []) . ' Live'],
];
foreach ($stats as [$accessModule, $module, $icon, $iconClass, $label, $value]):
    if (!isStudentPortalModuleEnabled($accessModule, $institution)) continue;
?>
    <div class="col-md-3"><div class="s-card js-btn-load-module" data-module="<?php echo $module; ?>">
        <div class="s-icon <?php echo $iconClass; ?>"><i class="fas fa-<?php echo $icon; ?>"></i></div>
        <div><div class="s-label"><?php echo $label; ?></div><div class="s-value"><?php echo htmlspecialchars((string)$value); ?></div></div>
    </div></div>
<?php endforeach; ?>
</div>
