<?php

require_once __DIR__ . '/../includes/RolePermissionCatalog.php';
require_once __DIR__ . '/../includes/ModuleService.php';

function permissionCoverageAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$root = dirname(__DIR__);
$catalog = RolePermissionCatalog::MODULES;
$parents = ModuleService::getParentModuleMap();
foreach (array_merge(['dashboard_examinations'], RolePermissionCatalog::CATEGORIES['Registration & Examinations']) as $grant) {
    permissionCoverageAssert(($parents[$grant] ?? $grant) === 'exam_results', "Registration & Examinations controls $grant");
}
permissionCoverageAssert(
    (ModuleService::getParentModuleMap()['roll_number_settings'] ?? null) === 'core_setup',
    'Roll Number Settings follows Core School Setup'
);
$pagePermissions = [
    'attendance_records', 'attendance_scanning', 'attendance_scan_records',
    'student_exit_authorizations_view',
    'fee_management', 'expense_management', 'fee_reports', 'accounting_daybook', 'finance_settings', 'finance_help',
    'library_analytics', 'library_books', 'library_transactions', 'library_audit', 'staff_library',
    'communication_logs', 'roll_number_settings', 'exam_students', 'exam_students_manage', 'exam_results',
];

foreach ($pagePermissions as $permission) {
    permissionCoverageAssert(isset($catalog[$permission]), "Catalog exposes {$permission}");
}

$requiredChecks = [
    'student_management/online_classes.php' => ['online_classes'],
    'student_management/attendance_records.php' => ['attendance_records'],
    'student_management/global_attendance.php' => ['attendance_scanning', 'attendance_scan_records'],
    'student_management/global_attendance_records.php' => ['attendance_scan_records'],
    'student_management/student_exit_authorizations.php' => [
        'student_exit_authorizations_view',
        'student_exit_authorizations_create',
        'student_exit_authorizations_revoke',
        'student_exit_authorizations_recurring',
    ],
    'student_management/fees.php' => ['fee_management'],
    'student_management/expense_management.php' => ['expense_management'],
    'student_management/fee_reports.php' => ['fee_reports'],
    'student_management/daybook.php' => ['accounting_daybook'],
    'student_management/finance_settings.php' => ['finance_settings'],
    'student_management/finance_help.php' => ['finance_help'],
    'student_management/roll_number_settings.php' => ['roll_number_settings'],
    'student_management/students.php' => ['exam_students', 'exam_students_manage'],
    'student_management/library_books.php' => ['library_books'],
    'student_management/library_transactions.php' => ['library_transactions'],
    'student_management/library_audit.php' => ['library_audit'],
    'student_management/staff_library.php' => ['staff_library'],
    'student_management/sms_report.php' => ['communication_logs'],
];

foreach ($requiredChecks as $relativePath => $permissions) {
    $content = (string)file_get_contents($root . '/' . $relativePath);
    foreach ($permissions as $permission) {
        permissionCoverageAssert(
            str_contains($content, "checkPermission('{$permission}')"),
            "{$relativePath} enforces {$permission}"
        );
    }
}

$sidebar = (string)file_get_contents($root . '/student_management/views/layout/sidebar.php');
foreach ($pagePermissions as $permission) {
    if ($permission === 'exam_results') {
        $navigation = file_get_contents($root . '/includes/ExaminationNavigation.php');
        permissionCoverageAssert(str_contains($navigation, "checkPermission('exam_results')"),
            'Academic Policies checks the examination results grant for managed workflows');
        continue;
    }
    if ($permission === 'exam_students_manage') {
        continue;
    }
    permissionCoverageAssert(
        str_contains($sidebar, "checkPermission('{$permission}')"),
        "Sidebar evaluates {$permission}"
    );
}

$examFiles = $sidebar . (string)file_get_contents($root . '/student_management/roll_number_settings.php');
permissionCoverageAssert(!str_contains($sidebar, 'exam_results.php'), 'Retired result editor absent from sidebar');
permissionCoverageAssert(
    str_contains((string)file_get_contents($root . '/student_management/examination_dashboard.php'),
        "\$canUseExamResults = checkPermission('exam_results');"),
    'Historical result totals require the examination results permission'
);
permissionCoverageAssert(
    !str_contains($examFiles, "checkPermission('student_management')"),
    'Undefined student_management permission is removed'
);

$preview = (string)file_get_contents($root . '/student_management/preview.php');
foreach (['admission_intake', 'admission_reports', 'fee_reports', 'attendance_records', 'attendance_scan_records'] as $permission) {
    permissionCoverageAssert(
        str_contains($preview, "checkPermission('{$permission}')"),
        "Preview/export authorization accepts {$permission}"
    );
}

$admissionActions = (string)file_get_contents($root . '/student_management/views/dashboard/admissions_quick_actions.php');
foreach (['admission_intake', 'admission_collect_fees', 'admission_reports'] as $permission) {
    permissionCoverageAssert(
        str_contains($admissionActions, "checkPermission('{$permission}')"),
        "Admissions dashboard shortcut accepts {$permission}"
    );
}

echo "Sidebar permission coverage checks passed.\n";
