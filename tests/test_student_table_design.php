<?php

$table = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php');
$styles = file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');
$script = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$service = file_get_contents(__DIR__ . '/../includes/StudentService.php');

$checks = [
    str_contains($table, 'class="students-table-toolbar"'),
    str_contains($table, 'id="selectAllTable"'),
    str_contains($table, '<span>Roll No.</span>'),
    str_contains($table, '<span>Status</span>'),
    str_contains($table, '<span>Session</span>'),
    str_contains($table, '<span>Contact</span>'),
    str_contains($table, 'class="student-demographics"'),
    str_contains($table, 'class="student-session-cell"'),
    str_contains($table, 'class="student-contact-cell"'),
    str_contains($styles, 'grid-template-columns: 32px 48px'),
    str_contains($styles, '.student-results-wrap.is-list-view .students-pagination-wrap'),
    substr_count($script, "document.getElementById('selectAllTable')") >= 1,
    str_contains($script, "e.target.id === 'selectAllTable'"),
    substr_count($service, 'AS admission_session_id') >= 2,
];

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "FAIL: Enhanced student table structure or select-all wiring is incomplete.\n");
    exit(1);
}

echo "Enhanced student table design check passed.\n";
