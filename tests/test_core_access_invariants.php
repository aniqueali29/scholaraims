<?php
/** Focused regression checks for shared authorization invariants. */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/DashboardService.php';
require_once __DIR__ . '/../includes/StaffService.php';

function coreAccessAssert(bool $condition, string $message): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        exit(1);
    }
}

$originalSession = $_SESSION ?? [];
$originalInstitution = $GLOBALS['institution'] ?? null;

try {
    $institution = ['id' => 1, 'enabled_modules' => 'students'];
    $GLOBALS['institution'] = $institution;

    $_SESSION = ['role' => 'admin', 'permissions' => []];
    $capabilities = DashboardService::resolveDashboardCapabilities($_SESSION, $institution);
    coreAccessAssert($capabilities['allowed_views'] === [], 'An admin role with an explicit empty permission set fails closed.');

    coreAccessAssert(!hasInstitutionWideAcademicScopeForRole('custom_manager'), 'Custom roles remain academically scoped unless explicitly promoted to an institution-wide role.');
    coreAccessAssert(hasInstitutionWideAcademicScopeForRole('principal'), 'Principal retains institution-wide academic scope.');

    coreAccessAssert(in_array('exam_results', ModuleService::getAllowedModuleSlugs(), true), 'Exam Results can be persisted by module settings.');
    $_SESSION = ['role' => 'staff', 'permissions' => ['admission_lifecycle', 'admission_installment_terms']];
    coreAccessAssert(checkPermission('admission_installment_terms'), 'Assigned admission installment terms permission works without a separate module toggle.');
    $_SESSION = ['role' => 'staff', 'permissions' => ['admission_lifecycle']];
    coreAccessAssert(!checkPermission('admission_installment_terms'), 'Admission installment terms remain unavailable without the explicit grant.');
    $_SESSION = ['role' => 'staff', 'permissions' => ['exam_results']];
    coreAccessAssert(!checkPermission('exam_results'), 'A disabled Exam Results module blocks its assigned permission.');
    $_SESSION = ['role' => 'staff', 'permissions' => ['exam_institution_wide']];
    coreAccessAssert(!hasInstitutionWideExamScope(), 'A disabled Exam Results module blocks institution-wide staff access.');

    foreach ([
        'fee_payment_collect' => 'Finance',
        'attendance_records' => 'Attendance',
        'library_books' => 'Library',
        'communication_logs' => 'Communications',
        'email_administration' => 'Email Center',
        'exam_cycle_manage' => 'Examinations',
    ] as $permission => $label) {
        $_SESSION = ['role' => 'staff', 'permissions' => [$permission]];
        coreAccessAssert(!checkPermission($permission), "A disabled {$label} module blocks its granular permission.");
    }

    $_SESSION = ['role'=>'staff','permissions'=>['all']];
    coreAccessAssert(!checkPermission('exam_cycle_manage'), 'All permissions still respect disabled Exam Results.');
    coreAccessAssert(!checkPermission('exam_students') && !checkPermission('admit_card_builder')
        && !checkPermission('sbte_correction_review'), 'Disabling Registration & Examinations blocks all registration tools.');
    $GLOBALS['institution']['enabled_modules'] = 'students,exam_results';
    $_SESSION['permissions'] = ['students'];
    coreAccessAssert(!checkPermission('exam_students'), 'General student access does not grant Student Registration.');
    $_SESSION['permissions'] = ['exam_students'];
    coreAccessAssert(checkPermission('exam_students') && !checkPermission('exam_students_manage')
        && !checkPermission('sbte_correction_review'), 'Registration viewing does not grant editing or review.');
    $_SESSION['permissions'][] = 'exam_students_manage';
    coreAccessAssert(checkPermission('exam_students_manage') && !checkPermission('exam_results'),
        'Registration editing remains independent of Exam Results.');
    $GLOBALS['institution']['enabled_modules'] = 'students';

    $lifecycleSource = file_get_contents(__DIR__ . '/../student_management/student_lifecycle_ajax.php');
    $profileSource = file_get_contents(__DIR__ . '/../student_management/student_profile.php');
    coreAccessAssert(str_contains($lifecycleSource, 'requireLogin('), 'Lifecycle AJAX uses the canonical login/session guard.');
    coreAccessAssert(str_contains($profileSource, 'requireLogin('), 'Student Profile uses the canonical login/session guard.');

    $_SESSION = ['role' => 'custom_manager', 'permissions' => ['staff_management', 'students']];
    $staffService = new StaffService($conn);
    $sanitize = new ReflectionMethod(StaffService::class, 'sanitizePermissions');
    $sanitize->setAccessible(true);
    $delegated = $sanitize->invoke(
        $staffService,
        ['students', 'fee_payment_reverse', 'audit_dpa_redact'],
        array_keys(StaffService::FULL_MODULES_LIST),
        'custom_manager'
    );
    coreAccessAssert($delegated === 'students', 'Staff managers cannot delegate permissions they do not hold or protected security permissions.');

    $category = StaffService::assignableCategories('super_admin', ['all'])['Registration & Examinations'];
    $saved = $sanitize->invoke($staffService, $category, array_keys(StaffService::FULL_MODULES_LIST), 'super_admin');
    $GLOBALS['institution']['enabled_modules'] = 'exam_results';
    $_SESSION = ['role'=>'staff', 'permissions'=>explode(',', $saved)];
    coreAccessAssert(hasInstitutionWideExamScope() && checkPermission('academic_policy_assign')
        && checkPermission('exam_cycle_manage') && checkPermission('exam_results'),
        'Saving all examination checkboxes includes the institution-wide exam grant.');
    $_SESSION['permissions'] = array_diff($_SESSION['permissions'], ['exam_institution_wide']);
    coreAccessAssert(!hasInstitutionWideExamScope() && checkPermission('academic_policy_approve'),
        'A prior explicit permission list can approve policies without gaining institution-wide scope.');
} finally {
    $_SESSION = $originalSession;
    if ($originalInstitution === null) {
        unset($GLOBALS['institution']);
    } else {
        $GLOBALS['institution'] = $originalInstitution;
    }
}

echo "Core access invariants passed.\n";
