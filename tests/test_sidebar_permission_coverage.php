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
permissionCoverageAssert(
    !isset(ModuleService::getParentModuleMap()['exam_students'])
        && !isset(ModuleService::getParentModuleMap()['exam_students_manage']),
    'Registration students access is independent of the Exam & Sessional Marks module'
);
permissionCoverageAssert(
    (ModuleService::getParentModuleMap()['roll_number_settings'] ?? null) === 'admit_cards',
    'Roll Number Settings follows the Admit Card Designer module'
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
    'student_management/exam_results.php' => ['exam_results'],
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
    if ($permission === 'exam_students_manage') {
        continue;
    }
    permissionCoverageAssert(
        str_contains($sidebar, "checkPermission('{$permission}')"),
        "Sidebar evaluates {$permission}"
    );
}

$examFiles = $sidebar
    . (string)file_get_contents($root . '/student_management/exam_results.php')
    . (string)file_get_contents($root . '/student_management/exam_results_ajax.php')
    . (string)file_get_contents($root . '/student_management/roll_number_settings.php');
foreach ([
    'student_management/exam_results.php' => '$can_manage',
    'student_management/exam_results_ajax.php' => '$canManage',
    'student_management/examination_dashboard.php' => '$canUseExamResults',
    'student_management/views/layout/sidebar.php' => '$can_see_exam_results',
] as $path => $flag) {
    permissionCoverageAssert(
        str_contains((string)file_get_contents($root . '/' . $path), $flag . " = checkPermission('exam_results');"),
        "{$path} requires the explicit Exam & Sessional Marks grant"
    );
}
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
