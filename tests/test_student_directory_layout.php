<?php

$filters = file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');
$rows = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php');
$script = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$styles = file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');

$checks = [
    strpos($filters, 'js-student-layout-toggle') === false,
    strpos($rows, 'id="studentsListHeader"') !== false,
    strpos($rows, 'id="studentsGrid" data-layout="card"') !== false,
    strpos($script, 'window.setStudentLayout') !== false,
    strpos($script, "window.matchMedia('(max-width: 767px)')") !== false,
    strpos($script, "mobileStudentLayout.matches ? 'card' : 'list'") !== false,
    strpos($script, "mobileStudentLayout.addEventListener?.('change'") !== false,
    strpos($script, 'localStorage.setItem(\'scholaraims.students.layout\'') === false,
    strpos($script, "window.SAUrls.appPath('print-id-cards')") !== false,
    strpos($script, "['ids', String(studentId)]") !== false,
    strpos($styles, '#studentsGrid.student-list-view .student-card') !== false,
    strpos($styles, '.student-actions { grid-row: 1; }') !== false,
    preg_match('/#studentsGrid\.student-list-view \.student-badges\s*\{[^}]*display:\s*contents/s', $styles) === 1,
    strpos($rows, 'class="student-session-cell"') !== false,
    strpos($rows, 'class="student-contact-cell"') !== false,
    strpos($styles, 'border-radius: 0;') !== false,
];

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "FAIL: Responsive student card/table layout is incomplete.\n");
    exit(1);
}

echo "Responsive student card/table layout check passed.\n";
