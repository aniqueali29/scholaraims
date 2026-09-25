<?php

$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$academicStart = strpos($sidebar, 'id="submenu-academic"');
$admissionStart = strpos($sidebar, 'id="submenu-admission"');
$studentsLinks = substr_count($sidebar, 'data-module="students.php"');
$academicStudentsLink = strpos($sidebar, 'data-module="students.php"', $academicStart);
$admissionStudentsLink = strpos($sidebar, 'data-module="students.php"', $admissionStart);

if ($academicStart === false || $admissionStart === false
    || $academicStudentsLink === false || $academicStudentsLink > $admissionStart
    || $admissionStudentsLink === false
    || $studentsLinks !== 2
    || strpos($sidebar, '$can_see_admission_directory = $can_see_students;') === false) {
    fwrite(STDERR, "FAIL: Students directory is not available under both Academic and Admission sidebar groups.\n");
    exit(1);
}

echo "Academic and Admission Students sidebar navigation check passed.\n";
