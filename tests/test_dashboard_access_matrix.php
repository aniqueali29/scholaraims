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
    'active_session_id' => 1
];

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

assertCondition(count($viewsAdmin) === 4, "Admin has all 4 dashboard views allowed");
assertCondition(in_array('institution_admin', $viewsAdmin, true), "Admin has Executive view");
assertCondition(in_array('faculty', $viewsAdmin, true), "Admin has Faculty view");
assertCondition(in_array('finance', $viewsAdmin, true), "Admin has Finance view");
assertCondition(in_array('admissions', $viewsAdmin, true), "Admin has Admissions view");
assertCondition($capsAdmin['dashboard_view'] === 'institution_admin', "Admin default view is Executive");

// TEST 2: Pure Finance User (e.g. HOD Finance / Accountant)
echo "\n[2. FINANCE-ONLY ACCESS]\n";
$financeSession = [
    'user_id' => 201,
    'role' => 'accountant',
    'permissions' => ['finance', 'fee_invoices'],
    'institution_id' => 1
];
$_SESSION = $financeSession;
$capsFinance = DashboardService::resolveDashboardCapabilities($financeSession, $inst);
$viewsFinance = array_keys($capsFinance['allowed_views']);

assertCondition(count($viewsFinance) === 1, "Finance user has exactly 1 allowed view");
assertCondition($viewsFinance[0] === 'finance', "Finance user view is 'finance'");
assertCondition($capsFinance['dashboard_view'] === 'finance', "Finance user default view is 'finance'");
assertCondition(!isset($capsFinance['allowed_views']['institution_admin']), "Executive view hidden from Finance user");
assertCondition(!isset($capsFinance['allowed_views']['faculty']), "Faculty view hidden from Finance user");
assertCondition(!isset($capsFinance['allowed_views']['admissions']), "Admissions view hidden from Finance user");

// TEST 3: Pure Admissions User (e.g. Admissions Officer / Operator)
echo "\n[3. ADMISSIONS-ONLY ACCESS]\n";
$admissionsSession = [
    'user_id' => 301,
    'role' => 'operator',
    'permissions' => ['registration_records', 'registration_form'],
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
    'permissions' => ['homework', 'quizzes', 'attendance'],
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
    'permissions' => ['finance', 'fee_invoices', 'registration_records', 'registration_form'],
    'institution_id' => 1
];
$_SESSION = $dualSession;
$capsDual = DashboardService::resolveDashboardCapabilities($dualSession, $inst);
$viewsDual = array_keys($capsDual['allowed_views']);

assertCondition(count($viewsDual) === 2, "Dual-access user has exactly 2 allowed views");
assertCondition(in_array('finance', $viewsDual, true), "Dual-access user has Finance view");
assertCondition(in_array('admissions', $viewsDual, true), "Dual-access user has Admissions view");
assertCondition(!in_array('faculty', $viewsDual, true), "Faculty view hidden from dual-access user");
assertCondition(!in_array('institution_admin', $viewsDual, true), "Executive view hidden from dual-access user");

// TEST 6: Fail-Closed URL Switcher Validation Simulation
echo "\n[6. FAIL-CLOSED TAMPERING VALIDATION]\n";
$testCaps = $capsFinance; // Finance only user
$tamperedView = 'institution_admin';

// Simulate controller check:
if (!empty($tamperedView)) {
    if (isset($testCaps['allowed_views'][$tamperedView])) {
        $testCaps['dashboard_view'] = $tamperedView;
    }
}
assertCondition($testCaps['dashboard_view'] === 'finance', "Unauthorized 'institution_admin' request rejected; remains 'finance'");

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

echo "\n=================================================================\n";
echo " RESULT: {$testsPassed} / {$testsRun} PASSED\n";
echo "=================================================================\n";

if ($testsPassed === $testsRun) {
    exit(0);
} else {
    exit(1);
}
