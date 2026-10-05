<?php

$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$navigationJs = file_get_contents(__DIR__ . '/../student_management/assets/js/app_navigation.js');
$academicStart = strpos($sidebar, 'id="submenu-academic"');
$admissionStart = strpos($sidebar, 'id="submenu-admission"');
$studentsLinks = substr_count($sidebar, 'data-module="students.php?context=');
$academicStudentsLink = strpos($sidebar, 'data-module="students.php?context=academic"', $academicStart);
$admissionStudentsLink = strpos($sidebar, 'data-module="students.php?context=admission"', $admissionStart);

if ($academicStart === false || $admissionStart === false
    || $academicStudentsLink === false || $academicStudentsLink > $admissionStart
    || $admissionStudentsLink === false
    || $studentsLinks !== 2
    || strpos($sidebar, '$can_see_admission_directory = $can_see_students && checkPermission(\'admission_lifecycle\');') === false
    || strpos($sidebar, "checkPermission('admission_lifecycle')") === false) {
    fwrite(STDERR, "FAIL: Students directory is not available under both Academic and Admission sidebar groups.\n");
    exit(1);
}

if (strpos($studentsJs, '&group=') === false
    || strpos($studentsJs, "?.group || document.getElementById('studentsContext')?.value || 'academic'") === false
    || strpos($studentsJs, "params.append('context', contextVal)") === false
    || strpos($navigationJs, "params.get('group')") === false
    || strpos($navigationJs, "['academic', 'admission'].includes(requestedGroup)") === false) {
    fwrite(STDERR, "FAIL: Student detail navigation does not preserve Academic/Admission sidebar context.\n");
    exit(1);
}

echo "Academic and Admission Students sidebar navigation check passed.\n";
