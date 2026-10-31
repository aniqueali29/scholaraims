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
$studentModal = (string)file_get_contents($root . '/student_management/views/students/modals/edit_student_modal.php');
$accessModal = (string)file_get_contents($root . '/student_management/views/settings/staff/access_modal.php');

granularNavigationAssert(
    str_contains($sidebar, "checkPermission('admission_students')"),
    'Admission Students navigation supports its own permission'
);
granularNavigationAssert(
    str_contains($sidebar, "checkPermission('exam_students')")
        && str_contains($students, "checkPermission('exam_students')")
        && str_contains($students, "\$can_manage_examination_students = \$can_view_examination_students && checkPermission('exam_students_manage');"),
    'Registration & Examination Students requires read permission and adds write permission for full access'
);
granularNavigationAssert(
    str_contains($students, "\$is_examination_context = \$students_context === 'examination';")
        && str_contains($students, "\$can_edit_student_profile = !\$is_examination_context || \$can_manage_examination_students;")
        && str_contains($students, "!\$can_edit_student_profile")
        && str_contains($studentModal, 'Read-only access: you can inspect this record, but no changes can be saved.'),
    'Registration & Examination Students read-only mode opens the modal but blocks writes server-side'
);
granularNavigationAssert(
    str_contains($students, "\$fetch_action === 'sbte_bulk_forward'")
        && str_contains($students, '!$can_manage_examination_students')
        && !str_contains($students, 'save_bulk_performance'),
    'Registration & Examination Students bulk SBTE dispatch requires write access and bulk marks are retired'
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
        && !str_contains($accessModal, 'Student data scope:'),
    'Restricted staff scope guidance remains on the student results page without cluttering the access modal'
);

echo "Granular navigation permission checks passed.\n";
