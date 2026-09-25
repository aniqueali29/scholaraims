<?php

$studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$layout = file_get_contents(__DIR__ . '/../student_management/views/students/students_layout.php');

if (strpos($studentsJs, "e.target.closest('.js-btn-lifecycle')") === false
    || strpos($studentsJs, 'window.openLifecycleModal(lifecycleBtn.dataset.studentId, lifecycleBtn.dataset.studentName)') === false
    || strpos($layout, 'filemtime($studentsJsFile)') === false) {
    fwrite(STDERR, "FAIL: Student lifecycle card button is not wired or cache-busted.\n");
    exit(1);
}

echo "Student lifecycle button check passed.\n";
