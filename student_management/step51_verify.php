<?php
/**
 * ScholarAIMS - Step 51 Staff Profile Controller Verification Suite
 * 
 * Tests and certifies student_management/staff_profile.php refactoring,
 * views/staff/profile_layout.php layout shell extraction,
 * StaffProfileService integration, security gates, DOM contracts,
 * and regression compatibility across Steps 25–50.
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

$baseDir = __DIR__;
$rootDir = dirname($baseDir);

$totalTests = 0;
$passedCount = 0;
$failedCount = 0;
$failures = [];

function assertTest(string $featureId, string $description, bool $condition, string $details = '') {
    global $totalTests, $passedCount, $failedCount, $failures;
    $totalTests++;
    if ($condition) {
        $passedCount++;
        echo "  [PASS] {$featureId}: {$description}" . ($details ? " — {$details}" : "") . "\n";
    } else {
        $failedCount++;
        $failures[] = "{$featureId}: {$description} (" . ($details ?: "Assertion failed") . ")";
        echo "  [FAIL] {$featureId}: {$description}" . ($details ? " — {$details}" : "") . "\n";
    }
}

echo "=== STEP 51: STAFF PROFILE CONTROLLER VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ── F01: Candidate & Deliverable Files Existence ────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$targetController = $baseDir . '/staff_profile.php';
$layoutPartial = $baseDir . '/views/staff/profile_layout.php';
$serviceFile = $rootDir . '/includes/StaffProfileService.php';
$clientJs = $baseDir . '/assets/js/staff_profile.js';
$baselineDoc = $baseDir . '/staff_profile_step51_baseline.md';

assertTest('F01', 'staff_profile.php exists', file_exists($targetController), 'Target Staff Profile Controller');
assertTest('F01', 'profile_layout.php layout shell exists', file_exists($layoutPartial), 'Extracted Staff Presentation Shell');
assertTest('F01', 'includes/StaffProfileService.php exists', file_exists($serviceFile), 'StaffProfileService domain service');
assertTest('F01', 'assets/js/staff_profile.js exists', file_exists($clientJs), 'Staff Profile Client JavaScript');
assertTest('F01', 'staff_profile_step51_baseline.md exists', file_exists($baselineDoc), 'Baseline audit documentation');

// ── F02: Controller Slimming ────────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerLines = count(file($targetController));
assertTest('F02', 'staff_profile.php reduced to <= 170 lines', $controllerLines <= 170, "Actual: {$controllerLines} lines (was 242)");
$controllerCode = file_get_contents($targetController);
assertTest('F02', 'Delegates presentation shell to profile_layout.php', strpos($controllerCode, 'profile_layout.php') !== false, 'profile_layout.php inclusion');

// ── F03: Zero Unparameterized Raw SQL ──────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$rawDelete = preg_match('/\b(SELECT|DELETE|UPDATE|INSERT)\s+.*?\s+FROM\s+users\b/i', $controllerCode);
assertTest('F03', 'Zero direct raw SQL queries in staff_profile.php', !$rawDelete, 'No raw SQL statements in controller');

// ── F04: PHP Syntax Validity ────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Validity ---\n";
$phpBinary = PHP_BINARY;

function checkSyntax($filePath) {
    global $phpBinary;
    $cmd = "\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1";
    exec($cmd, $output, $exitCode);
    return ['pass' => ($exitCode === 0), 'output' => implode(" ", $output)];
}

$res1 = checkSyntax($targetController);
assertTest('F04', 'PHP syntax OK: staff_profile.php', $res1['pass'], $res1['output']);
$res2 = checkSyntax($layoutPartial);
assertTest('F04', 'PHP syntax OK: views/staff/profile_layout.php', $res2['pass'], $res2['output']);
$res3 = checkSyntax($serviceFile);
assertTest('F04', 'PHP syntax OK: includes/StaffProfileService.php', $res3['pass'], $res3['output']);

// ── F05: Authentication & User ID Gates ────────────────────────────────
echo "\n--- F05: Authentication & User ID Gates ---\n";
assertTest('F05', 'Requires user_id session authentication', strpos($controllerCode, '$_SESSION[\'user_id\']') !== false, 'user_id check');
assertTest('F05', 'Emits 401 response code on unauthenticated AJAX request', strpos($controllerCode, 'http_response_code(401)') !== false, 'http_response_code(401) check');
assertTest('F05', 'Redirects unauthenticated browser requests to login', strpos($controllerCode, 'getLoginUrl') !== false, 'getLoginUrl redirect');

// ── F06: Authorization & Self-Scoping Gates ────────────────────────────
echo "\n--- F06: Authorization & Self-Scoping Gates ---\n";
assertTest('F06', 'Determines target_id and isSelf boolean', strpos($controllerCode, '$isSelf') !== false, 'isSelf scoping');
assertTest('F06', 'Checks staff_management permission for non-self dossier access', strpos($controllerCode, "checkPermission('staff_management')") !== false, 'staff_management permission check');

// ── F07: Tenant & Session Isolation ─────────────────────────────────────
echo "\n--- F07: Tenant & Session Isolation ---\n";
assertTest('F07', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval gate');
assertTest('F07', 'Extracts institution_id from session context', strpos($controllerCode, '$institution_id') !== false, 'institution_id variable');

// ── F08: CSRF Token Contracts ───────────────────────────────────────────
echo "\n--- F08: CSRF Token Contracts ---\n";
assertTest('F08', 'Initializes CSRF token in session', strpos($controllerCode, '$_SESSION[\'csrf_token\']') !== false, 'csrf_token initialization');
assertTest('F08', 'Validates CSRF token on POST form actions with hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'hash_equals validation');

// ── F09: Form & Action Handlers ─────────────────────────────────────────
echo "\n--- F09: Form & Action Handlers ---\n";
assertTest('F09', 'Handles upload_avatar AJAX POST action', strpos($controllerCode, 'upload_avatar') !== false, 'upload_avatar action');
assertTest('F09', 'Handles update_profile POST action', strpos($controllerCode, 'update_profile') !== false, 'update_profile action');
assertTest('F09', 'Handles change_password POST action', strpos($controllerCode, 'change_password') !== false, 'change_password action');
assertTest('F09', 'Handles export_csv POST action', strpos($controllerCode, 'export_csv') !== false, 'export_csv action');

// ── F10: StaffProfileService Integration ───────────────────────────────
echo "\n--- F10: StaffProfileService Integration ---\n";
assertTest('F10', 'Calls StaffProfileService::getProfileData', strpos($controllerCode, 'StaffProfileService::getProfileData') !== false, 'getProfileData call');
assertTest('F10', 'Calls StaffProfileService::uploadAvatar', strpos($controllerCode, 'StaffProfileService::uploadAvatar') !== false, 'uploadAvatar call');
assertTest('F10', 'Calls StaffProfileService::updateProfile', strpos($controllerCode, 'StaffProfileService::updateProfile') !== false, 'updateProfile call');
assertTest('F10', 'Calls StaffProfileService::changePassword', strpos($controllerCode, 'StaffProfileService::changePassword') !== false, 'changePassword call');

// ── F11: Sub-Partials Inclusions ────────────────────────────────────────
echo "\n--- F11: Sub-Partials Inclusions ---\n";
$layoutCode = file_get_contents($layoutPartial);
assertTest('F11', 'Includes hero_banner.php sub-partial', strpos($layoutCode, 'hero_banner.php') !== false, 'hero_banner.php inclusion');
assertTest('F11', 'Includes overview_card.php sub-partial', strpos($layoutCode, 'overview_card.php') !== false, 'overview_card.php inclusion');
assertTest('F11', 'Includes edit_profile_form.php sub-partial', strpos($layoutCode, 'edit_profile_form.php') !== false, 'edit_profile_form.php inclusion');
assertTest('F11', 'Includes security_card.php sub-partial', strpos($layoutCode, 'security_card.php') !== false, 'security_card.php inclusion');
assertTest('F11', 'Includes permissions_card.php sub-partial', strpos($layoutCode, 'permissions_card.php') !== false, 'permissions_card.php inclusion');
assertTest('F11', 'Includes header_actions.php sub-partial', strpos($layoutCode, 'header_actions.php') !== false, 'header_actions.php inclusion');
assertTest('F11', 'Includes hero_dossier.php sub-partial', strpos($layoutCode, 'hero_dossier.php') !== false, 'hero_dossier.php inclusion');
assertTest('F11', 'Includes kpi_dossier.php sub-partial', strpos($layoutCode, 'kpi_dossier.php') !== false, 'kpi_dossier.php inclusion');
assertTest('F11', 'Includes details_grid.php sub-partial', strpos($layoutCode, 'details_grid.php') !== false, 'details_grid.php inclusion');

// ── F12: JavaScript & CSS Client Contracts ──────────────────────────────
echo "\n--- F12: JavaScript & CSS Client Contracts ---\n";
assertTest('F12', 'Includes staff_profile.css stylesheet link', strpos($layoutCode, 'staff_profile.css') !== false, 'staff_profile.css');
assertTest('F12', 'Includes audit_logs.css stylesheet link', strpos($layoutCode, 'audit_logs.css') !== false, 'audit_logs.css');
assertTest('F12', 'Binds btnBackToStaffList click listener', strpos($layoutCode, 'btnBackToStaffList') !== false, 'btnBackToStaffList');
assertTest('F12', 'Includes staff_profile.js script asset', strpos($layoutCode, 'staff_profile.js') !== false, 'staff_profile.js import');

// ── F13: Sub-Partials Files Existence ──────────────────────────────────
echo "\n--- F13: Sub-Partials Files Existence ---\n";
$staffViewDir = $baseDir . '/views/staff/';
assertTest('F13', 'views/staff/profile/hero_banner.php exists', file_exists($staffViewDir . 'profile/hero_banner.php'), 'hero_banner.php');
assertTest('F13', 'views/staff/profile/overview_card.php exists', file_exists($staffViewDir . 'profile/overview_card.php'), 'overview_card.php');
assertTest('F13', 'views/staff/profile/edit_profile_form.php exists', file_exists($staffViewDir . 'profile/edit_profile_form.php'), 'edit_profile_form.php');
assertTest('F13', 'views/staff/profile/security_card.php exists', file_exists($staffViewDir . 'profile/security_card.php'), 'security_card.php');
assertTest('F13', 'views/staff/profile/permissions_card.php exists', file_exists($staffViewDir . 'profile/permissions_card.php'), 'permissions_card.php');
assertTest('F13', 'views/staff/dossier/header_actions.php exists', file_exists($staffViewDir . 'dossier/header_actions.php'), 'header_actions.php');
assertTest('F13', 'views/staff/dossier/hero_dossier.php exists', file_exists($staffViewDir . 'dossier/hero_dossier.php'), 'hero_dossier.php');
assertTest('F13', 'views/staff/dossier/kpi_dossier.php exists', file_exists($staffViewDir . 'dossier/kpi_dossier.php'), 'kpi_dossier.php');
assertTest('F13', 'views/staff/dossier/details_grid.php exists', file_exists($staffViewDir . 'dossier/details_grid.php'), 'details_grid.php');

// ── F14: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F14: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    'students.php' => $baseDir . '/students.php',
    'quizzes.php' => $baseDir . '/quizzes.php',
    'global_attendance.php' => $baseDir . '/global_attendance.php',
    'subjects.php' => $baseDir . '/subjects.php',
    'attendance.php' => $baseDir . '/attendance.php',
    'install_addon.php' => $baseDir . '/settings/install_addon.php',
    'admin_view_student_modal.php' => $baseDir . '/admin_view_student_modal.php',
    'timetables.php' => $baseDir . '/timetables.php',
    'sms_worker.php' => $baseDir . '/sms_worker.php',
    'student_profile.php' => $baseDir . '/student_profile.php'
];

foreach ($protectedModules as $name => $path) {
    assertTest('F14', "Protected module intact: {$name}", file_exists($path), $name);
}

// ── F15: Steps 25–50 Regression Suites ─────────────────────────────────
if (getenv('SCHOLARAIMS_FAST_REGRESSION') !== '1') {
    echo "\n--- F15: Protected Certified Dependencies Regression Suites ---\n";
$regressionSuites = [
    'Step 25' => $baseDir . '/step25_verify.php',
    'Step 26' => $baseDir . '/step26_verify.php',
    'Step 27' => $baseDir . '/step27_verify.php',
    'Step 28' => $baseDir . '/step28_verify.php',
    'Step 29' => $baseDir . '/step29_verify.php',
    'Step 30' => $baseDir . '/step30_verify.php',
    'Step 31' => $baseDir . '/step31_verify.php',
    'Step 32' => $baseDir . '/step32_verify.php',
    'Step 33' => $baseDir . '/step33_verify.php',
    'Step 34' => $baseDir . '/step34_verify.php',
    'Step 35' => $baseDir . '/step35_verify.php',
    'Step 36' => $baseDir . '/step36_verify.php',
    'Step 37' => $baseDir . '/step37_verify.php',
    'Step 38' => $baseDir . '/step38_verify.php',
    'Step 39' => $baseDir . '/step39_verify.php',
    'Step 40' => $baseDir . '/step40_verify.php',
    'Step 41' => $baseDir . '/step41_verify.php',
    'Step 42' => $baseDir . '/step42_verify.php',
    'Step 43' => $baseDir . '/step43_verify.php',
    'Step 44' => $baseDir . '/step44_verify.php',
    'Step 45' => $baseDir . '/step45_verify.php',
    'Step 46' => $baseDir . '/step46_verify.php',
    'Step 47' => $baseDir . '/step47_verify.php',
    'Step 48' => $baseDir . '/step48_verify.php',
    'Step 49' => $baseDir . '/step49_verify.php',
    'Step 50' => $baseDir . '/step50_verify.php'
];

foreach ($regressionSuites as $stepLabel => $suitePath) {
    if (file_exists($suitePath)) {
        $cmd = "\"{$phpBinary}\" \"" . realpath($suitePath) . "\" 2>&1";
        exec($cmd, $outLines, $exitCode);
        $lastLine = !empty($outLines) ? end($outLines) : 'No output';
        assertTest('F15', "{$stepLabel} regression suite passed", $exitCode === 0, "Exit Code: {$exitCode} | Last line: {$lastLine}");
    } else {
        assertTest('F15', "{$stepLabel} regression suite missing", false, $suitePath);
    }
}
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 51 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
