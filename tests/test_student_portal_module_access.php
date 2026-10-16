<?php

function portal_access_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$routes = [
    'student_overview.php' => 'overview',
    'student_subjects_view.php' => 'subjects',
    'student_timetables.php' => 'timetable',
    'student_attendance.php' => 'attendance',
    'student_fees_view.php' => 'fees',
    'student_scan.php' => 'scan',
    'student_performance.php' => 'performance',
    'student_homework.php' => 'homework',
    'student_quizzes.php' => 'quizzes',
    'student_quiz_review.php' => 'quizzes',
    'take_quiz.php' => 'quizzes',
    'student_library.php' => 'library',
    'student_online_classes.php' => 'online_classes',
    'student_announcements.php' => 'announcements',
    'student_profile.php' => 'profile',
    'student_attendance_ajax.php' => 'scan',
];

foreach ($routes as $file => $module) {
    $source = file_get_contents($root . '/student_management/' . $file);
    portal_access_assert(is_string($source), 'Could not read ' . $file);
    portal_access_assert(
        str_contains($source, "requireStudentPortalModuleEnabled('{$module}'"),
        $file . ' does not enforce its student portal module switch.'
    );
}

$sidebar = file_get_contents($root . '/student_management/views/student_portal/sidebar.php');
$shell = file_get_contents($root . '/student_management/assets/js/student_portal_shell.js');
$schema = file_get_contents($root . '/install/schema.sql');
portal_access_assert(substr_count((string)$sidebar, 'isStudentPortalModuleEnabled(') === 13, 'Sidebar does not gate all 13 student modules.');
portal_access_assert(str_contains((string)$shell, 'ENABLED_PORTAL_MODULES.has(accessModule)'), 'Portal SPA router does not enforce enabled student modules.');
portal_access_assert(str_contains((string)$schema, '`student_portal_modules` text DEFAULT NULL'), 'Fresh-install schema lacks student portal module settings.');

echo "Student portal module access checks passed.\n";
