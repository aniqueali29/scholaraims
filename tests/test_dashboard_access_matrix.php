<?php
/**
 * ScholarAIMS - Automated Test Suite: Dashboard Access Matrix
 * Verifies role- and permission-based visibility and fail-closed security for:
 * Executive, Faculty, Finance, and Admissions dashboard sections.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/DashboardService.php';

$inst = [
    'id' => 1,
    'name' => 'ScholarAIMS Test Campus',
    'active_session_id' => 1,
    'enabled_modules' => null,
];
$GLOBALS['institution'] = $inst;

$testsRun = 0;
$testsPassed = 0;

function assertCondition(bool $condition, string $testName) {
    global $testsRun, $testsPassed;
    $testsRun++;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$testName}\n";
    } else {
        echo "  [FAIL] {$testName}\n";
    }
}

echo "=================================================================\n";
echo " SCHOLARAIMS DASHBOARD ACCESS MATRIX TEST SUITE\n";
echo "=================================================================\n\n";

// TEST 1: Global Administrator (Full Access)
echo "[1. GLOBAL ADMINISTRATOR ACCESS]\n";
$adminSession = [
    'user_id' => 1,
    'role' => 'admin',
    'permissions' => 'all',
    'institution_id' => 1
];
$_SESSION = $adminSession;
$capsAdmin = DashboardService::resolveDashboardCapabilities($adminSession, $inst);
$viewsAdmin = array_keys($capsAdmin['allowed_views']);

assertCondition(count($viewsAdmin) === 5, "Administrator with all permissions has all 5 dashboard views allowed");
assertCondition(in_array('super_admin', $viewsAdmin, true), "Admin has Executive view");
assertCondition(in_array('faculty', $viewsAdmin, true), "Admin has Faculty view");
assertCondition(in_array('finance', $viewsAdmin, true), "Admin has Finance view");
assertCondition(in_array('admissions', $viewsAdmin, true), "Admin has Admissions view");
assertCondition(in_array('library', $viewsAdmin, true), "Admin has Library view");
assertCondition($capsAdmin['dashboard_view'] === 'super_admin', "Admin default view is Executive");
assertCondition(isset($capsAdmin['dashboard_links']['examinations']), 'Admin sees the Examination Dashboard switcher link');
assertCondition($capsAdmin['dashboard_links']['examinations']['module'] === 'examination_dashboard.php', 'Examination switcher opens the secured dashboard module');

// TEST 2: Pure Finance User (e.g. HOD Finance / Accountant)
echo "\n[2. FINANCE-ONLY ACCESS]\n";
$financeSession = [
    'user_id' => 201,
    'role' => 'accountant',
    'permissions' => ['dashboard_finance', 'finance', 'fee_invoices'],
    'institution_id' => 1
];
$_SESSION = $financeSession;
$capsFinance = DashboardService::resolveDashboardCapabilities($financeSession, $inst);
$viewsFinance = array_keys($capsFinance['allowed_views']);

assertCondition(count($viewsFinance) === 1, "Finance user has exactly 1 allowed view");
assertCondition($viewsFinance[0] === 'finance', "Finance user view is 'finance'");
assertCondition($capsFinance['dashboard_view'] === 'finance', "Finance user default view is 'finance'");
assertCondition(!isset($capsFinance['allowed_views']['super_admin']), "Executive view hidden from Finance user");
assertCondition(!isset($capsFinance['allowed_views']['faculty']), "Faculty view hidden from Finance user");
assertCondition(!isset($capsFinance['allowed_views']['admissions']), "Admissions view hidden from Finance user");

// TEST 3: Pure Admissions User (e.g. Admissions Officer / Operator)
echo "\n[3. ADMISSIONS-ONLY ACCESS]\n";
$admissionsSession = [
    'user_id' => 301,
    'role' => 'admissions_hod',
    'permissions' => ['dashboard_admissions', 'students', 'registration_records', 'admission_lifecycle'],
    'institution_id' => 1
];
$_SESSION = $admissionsSession;
$capsAdmissions = DashboardService::resolveDashboardCapabilities($admissionsSession, $inst);
$viewsAdmissions = array_keys($capsAdmissions['allowed_views']);

assertCondition(count($viewsAdmissions) === 1, "Admissions user has exactly 1 allowed view");
assertCondition($viewsAdmissions[0] === 'admissions', "Admissions user view is 'admissions'");
assertCondition($capsAdmissions['dashboard_view'] === 'admissions', "Admissions user default view is 'admissions'");
assertCondition(!isset($capsAdmissions['allowed_views']['finance']), "Finance view hidden from Admissions user");
assertCondition(!isset($capsAdmissions['allowed_views']['faculty']), "Faculty view hidden from Admissions user");

// TEST 4: Pure Faculty Member (e.g. Teacher)
echo "\n[4. FACULTY-ONLY ACCESS]\n";
$facultySession = [
    'user_id' => 401,
    'role' => 'teacher',
    'permissions' => ['dashboard_faculty', 'homework', 'quizzes', 'attendance'],
    'institution_id' => 1
];
$_SESSION = $facultySession;
$capsFaculty = DashboardService::resolveDashboardCapabilities($facultySession, $inst);
$viewsFaculty = array_keys($capsFaculty['allowed_views']);

assertCondition(count($viewsFaculty) === 1, "Faculty user has exactly 1 allowed view");
assertCondition($viewsFaculty[0] === 'faculty', "Faculty user view is 'faculty'");
assertCondition($capsFaculty['dashboard_view'] === 'faculty', "Faculty user default view is 'faculty'");
assertCondition(!isset($capsFaculty['allowed_views']['finance']), "Finance view hidden from Faculty user");
assertCondition(!isset($capsFaculty['allowed_views']['admissions']), "Admissions view hidden from Faculty user");

// TEST 5: Dual Access User (Finance + Admissions Member / Head)
echo "\n[5. DUAL-ACCESS USER (FINANCE + ADMISSIONS)]\n";
$dualSession = [
    'user_id' => 501,
    'role' => 'staff',
    'permissions' => ['dashboard_finance', 'dashboard_admissions', 'finance', 'fee_invoices', 'registration_records', 'registration_form'],
    'institution_id' => 1
];
$_SESSION = $dualSession;
$capsDual = DashboardService::resolveDashboardCapabilities($dualSession, $inst);
$viewsDual = array_keys($capsDual['allowed_views']);

assertCondition(count($viewsDual) === 2, "Dual-access user has exactly 2 allowed views");
assertCondition(in_array('finance', $viewsDual, true), "Dual-access user has Finance view");
assertCondition(in_array('admissions', $viewsDual, true), "Dual-access user has Admissions view");
assertCondition(!in_array('faculty', $viewsDual, true), "Faculty view hidden from dual-access user");
assertCondition(!in_array('super_admin', $viewsDual, true), "Executive view hidden from dual-access user");

// TEST 6: Fail-Closed URL Switcher Validation Simulation
echo "\n[6. FAIL-CLOSED TAMPERING VALIDATION]\n";
$testCaps = $capsFinance; // Finance only user
$tamperedView = 'super_admin';

// Simulate controller check:
if (!empty($tamperedView)) {
    if (isset($testCaps['allowed_views'][$tamperedView])) {
        $testCaps['dashboard_view'] = $tamperedView;
    }
}
assertCondition($testCaps['dashboard_view'] === 'finance', "Unauthorized 'super_admin' request rejected; remains 'finance'");

$tamperedView2 = 'faculty';
if (!empty($tamperedView2)) {
    if (isset($testCaps['allowed_views'][$tamperedView2])) {
        $testCaps['dashboard_view'] = $tamperedView2;
    }
}
assertCondition($testCaps['dashboard_view'] === 'finance', "Unauthorized 'faculty' request rejected; remains 'finance'");

// Legitimate switch on dual user:
$dualCaps = $capsDual;
$allowedSwitch = 'admissions';
if (isset($dualCaps['allowed_views'][$allowedSwitch])) {
    $dualCaps['dashboard_view'] = $allowedSwitch;
}
assertCondition($dualCaps['dashboard_view'] === 'admissions', "Authorized switch to 'admissions' succeeded for dual-access user");

// TEST 7: Operational permissions never imply dashboard access
echo "\n[7. OPERATIONAL PERMISSIONS DO NOT UNLOCK DASHBOARDS]\n";
$operationsOnlySession = [
    'user_id' => 601,
    'role' => 'custom_operator',
    'permissions' => ['students', 'registration_records', 'admission_lifecycle', 'finance', 'fee_invoices'],
    'institution_id' => 1
];
$_SESSION = $operationsOnlySession;
$operationsOnlyCaps = DashboardService::resolveDashboardCapabilities($operationsOnlySession, $inst);
assertCondition($operationsOnlyCaps['allowed_views'] === [], 'Operational permissions grant no dashboard views');
assertCondition($operationsOnlyCaps['dashboard_view'] === 'none', 'User without a dashboard entitlement fails closed');
assertCondition($operationsOnlyCaps['dashboard_links'] === [], 'Operational permissions do not expose dashboard links');

$examinationsSession = [
    'user_id' => 602,
    'role' => 'coordinator',
    'permissions' => ['dashboard_examinations'],
    'institution_id' => 1
];
$_SESSION = $examinationsSession;
$examinationsCaps = DashboardService::resolveDashboardCapabilities($examinationsSession, $inst);
assertCondition($examinationsCaps['allowed_views'] === [], 'Examination access does not grant a legacy dashboard view');
assertCondition(isset($examinationsCaps['dashboard_links']['examinations']), 'Examination permission exposes its dashboard link');
assertCondition($examinationsCaps['dashboard_view'] === 'none', 'Examination-only access remains fail-closed in the legacy dashboard renderer');

// TEST 8: Academic HOD and Admissions HOD remain separate
echo "\n[8. HOD DOMAIN SEPARATION]\n";
$academicHodSession = [
    'user_id' => 701,
    'role' => 'hod',
    'permissions' => ['dashboard_faculty', 'students', 'attendance', 'registration_records'],
    'institution_id' => 1
];
$_SESSION = $academicHodSession;
$academicHodCaps = DashboardService::resolveDashboardCapabilities($academicHodSession, $inst);
assertCondition(array_keys($academicHodCaps['allowed_views']) === ['faculty'], 'Academic HOD receives Faculty Dashboard only');
assertCondition(!isset($academicHodCaps['allowed_views']['admissions']), 'Academic HOD does not inherit Admissions Dashboard from admission records');

$admissionsHodSession = [
    'user_id' => 702,
    'role' => 'admissions_hod',
    'permissions' => ['dashboard_admissions', 'students', 'admission_lifecycle'],
    'institution_id' => 1
];
$_SESSION = $admissionsHodSession;
$admissionsHodCaps = DashboardService::resolveDashboardCapabilities($admissionsHodSession, $inst);
assertCondition(array_keys($admissionsHodCaps['allowed_views']) === ['admissions'], 'Head of Admissions receives Admissions Dashboard only');
assertCondition($admissionsHodCaps['dashboard_view'] === 'admissions', 'Head of Admissions lands directly on Admissions Dashboard');

// TEST 9: Faculty quick actions mirror effective module permissions
echo "\n[9. FACULTY QUICK ACTION PERMISSION FILTERING]\n";
$restrictedFacultySession = [
    'user_id' => 703,
    'role' => 'hod',
    'permissions' => ['dashboard_faculty', 'attendance'],
    'institution_id' => 1
];
$_SESSION = $restrictedFacultySession;
$restrictedFacultyCaps = DashboardService::resolveDashboardCapabilities($restrictedFacultySession, $inst);
assertCondition($restrictedFacultyCaps['can_attendance'] === true, 'Attendance capability is enabled for restricted Faculty user');
assertCondition($restrictedFacultyCaps['can_homework'] === false, 'Homework capability is disabled when not assigned');
assertCondition($restrictedFacultyCaps['can_quizzes'] === false, 'Quiz capability is disabled when not assigned');
assertCondition($restrictedFacultyCaps['can_online_classes'] === false, 'Online Classes capability is disabled when not assigned');
assertCondition($restrictedFacultyCaps['can_performance'] === false, 'Performance capability is disabled when not assigned');

$capabilities = $restrictedFacultyCaps;
ob_start();
include __DIR__ . '/../student_management/views/dashboard/teacher_quick_actions.php';
$restrictedFacultyActions = ob_get_clean();
assertCondition(str_contains($restrictedFacultyActions, 'data-dashboard-module="attendance.php"'), 'Faculty quick actions show the authorized Attendance icon');
assertCondition(!str_contains($restrictedFacultyActions, 'data-dashboard-module="homework.php"'), 'Faculty quick actions hide unauthorized Homework icon');
assertCondition(!str_contains($restrictedFacultyActions, 'data-dashboard-module="homework_review.php"'), 'Faculty quick actions hide unauthorized Grade Homework icon');
assertCondition(!str_contains($restrictedFacultyActions, 'data-dashboard-module="quizzes.php"'), 'Faculty quick actions hide unauthorized Quizzes icon');
assertCondition(!str_contains($restrictedFacultyActions, 'data-dashboard-module="online_classes.php"'), 'Faculty quick actions hide unauthorized Live Class icon');
assertCondition(!str_contains($restrictedFacultyActions, 'data-dashboard-module="performance.php"'), 'Faculty quick actions hide unauthorized Performance icon');

echo "\n=================================================================\n";
echo " RESULT: {$testsPassed} / {$testsRun} PASSED\n";
echo "=================================================================\n";

if ($testsPassed === $testsRun) {
    exit(0);
} else {
    exit(1);
}
