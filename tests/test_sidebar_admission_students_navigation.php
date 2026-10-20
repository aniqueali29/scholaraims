<?php

$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$navigationJs = file_get_contents(__DIR__ . '/../student_management/assets/js/app_navigation.js');
$academicStart = strpos($sidebar, 'id="submenu-academic"');
$admissionStart = strpos($sidebar, 'id="submenu-admission"');
$examinationStart = strpos($sidebar, 'id="submenu-identity"');
$studentsLinks = substr_count($sidebar, 'data-module="students.php?context=');
$academicStudentsLink = strpos($sidebar, 'data-module="students.php?context=academic"', $academicStart);
$admissionStudentsLink = strpos($sidebar, 'data-module="students.php?context=admission"', $admissionStart);
$examinationStudentsLink = strpos($sidebar, 'data-module="students.php?context=examination"', $examinationStart);

if ($academicStart === false || $admissionStart === false || $examinationStart === false
    || $academicStudentsLink === false || $academicStudentsLink > $admissionStart
    || $admissionStudentsLink === false
    || $examinationStudentsLink === false
    || $studentsLinks !== 3
    || strpos($sidebar, "checkPermission('admission_students')") === false
    || strpos($sidebar, "\$can_see_students && checkPermission('admission_lifecycle')") === false) {
    fwrite(STDERR, "FAIL: Students directory is not available under Academic, Admission, and Registration & Examination sidebar groups.\n");
    exit(1);
}

if (strpos($studentsJs, '&group=') === false
    || strpos($studentsJs, "?.group || document.getElementById('studentsContext')?.value || 'academic'") === false
    || strpos($studentsJs, "params.append('context', contextVal)") === false
    || strpos($navigationJs, "params.get('group')") === false
    || strpos($navigationJs, "['academic', 'admission', 'identity'].includes(requestedGroup)") === false
    || strpos($navigationJs, "requestedContext === 'examination'") === false) {
    fwrite(STDERR, "FAIL: Student detail navigation does not preserve Academic/Admission/Examination sidebar context.\n");
    exit(1);
}

echo "Academic, Admission, and Examination Students sidebar navigation check passed.\n";
