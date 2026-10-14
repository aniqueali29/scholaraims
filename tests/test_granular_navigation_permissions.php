<?php

function granularNavigationAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$root = dirname(__DIR__);
$sidebar = (string)file_get_contents($root . '/student_management/views/layout/sidebar.php');
$reports = (string)file_get_contents($root . '/student_management/admission_reports.php');
$rollNumbers = (string)file_get_contents($root . '/student_management/roll_number_settings.php');
$students = (string)file_get_contents($root . '/student_management/students.php');
$studentTable = (string)file_get_contents($root . '/student_management/views/students/student_table.php');
$accessModal = (string)file_get_contents($root . '/student_management/views/settings/staff/access_modal.php');

granularNavigationAssert(
    str_contains($sidebar, "checkPermission('admission_students')"),
    'Admission Students navigation supports its own permission'
);
granularNavigationAssert(
    str_contains($students, "checkPermission('admission_students')")
        && str_contains($students, '$can_view_requested_students'),
    'Students controller enforces the directory permission for the requested context'
);
granularNavigationAssert(
    str_contains($sidebar, '$can_see_admission_vouchers = checkPermission(\'admission_intake\');'),
    'Admission Intake navigation requires its own permission'
);
granularNavigationAssert(
    str_contains($sidebar, '$can_see_admission_collect = checkPermission(\'admission_collect_fees\');'),
    'Admission fee collection navigation requires its own permission'
);
granularNavigationAssert(
    str_contains($sidebar, '$can_see_admission_reports = checkPermission(\'admission_reports\');'),
    'Admission Reports navigation requires its own permission'
);
granularNavigationAssert(
    str_contains($sidebar, '$can_see_roll_numbers = checkPermission(\'roll_number_settings\');'),
    'Roll Number Settings navigation requires its own permission'
);
granularNavigationAssert(
    str_contains($reports, '$canViewAdmissionReports = checkPermission(\'admission_reports\');'),
    'Admission Reports controller enforces the same dedicated permission'
);
granularNavigationAssert(
    str_contains($rollNumbers, '$can_manage = checkPermission(\'roll_number_settings\');'),
    'Roll Number Settings controller enforces the same dedicated permission'
);
granularNavigationAssert(
    str_contains($students, '$student_scope_missing = $student_scope_restricted && empty($user_tech_ids);')
        && str_contains($studentTable, 'No program access assigned')
        && str_contains($accessModal, 'Student data scope:'),
    'Restricted staff without program assignments receive an actionable scope explanation'
);

echo "Granular navigation permission checks passed.\n";
