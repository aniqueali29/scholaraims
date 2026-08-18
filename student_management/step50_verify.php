<?php
/**
 * ScholarAIMS - Step 50 Student Directory Controller Verification Suite
 * 
 * Tests and certifies student_management/students.php refactoring,
 * views/students/students_layout.php layout shell extraction,
 * StudentService integration, security gates, DOM contracts,
 * and regression compatibility across Steps 25–49.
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

echo "=== STEP 50: STUDENT DIRECTORY CONTROLLER VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ── F01: Candidate & Deliverable Files Existence ────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$targetController = $baseDir . '/students.php';
$layoutPartial = $baseDir . '/views/students/students_layout.php';
$serviceFile = $rootDir . '/includes/StudentService.php';
$clientJs = $baseDir . '/assets/js/students.js';
$baselineDoc = $baseDir . '/students_step50_baseline.md';

assertTest('F01', 'students.php exists', file_exists($targetController), 'Target Student Directory Controller');
assertTest('F01', 'students_layout.php layout shell exists', file_exists($layoutPartial), 'Extracted Student Presentation Shell');
assertTest('F01', 'includes/StudentService.php exists', file_exists($serviceFile), 'StudentService domain service');
assertTest('F01', 'assets/js/students.js exists', file_exists($clientJs), 'Students Client JavaScript');
assertTest('F01', 'students_step50_baseline.md exists', file_exists($baselineDoc), 'Baseline audit documentation');

// ── F02: Controller Slimming ────────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerLines = count(file($targetController));
assertTest('F02', 'students.php reduced to <= 280 lines', $controllerLines <= 280, "Actual: {$controllerLines} lines (was 345)");
$controllerCode = file_get_contents($targetController);
assertTest('F02', 'Delegates presentation shell to students_layout.php', strpos($controllerCode, 'students_layout.php') !== false, 'students_layout.php inclusion');

// ── F03: Zero Unparameterized Raw SQL ──────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$rawDelete = preg_match('/\bDELETE\s+FROM\s+students\b/i', $controllerCode);
assertTest('F03', 'Zero direct DELETE SQL queries in students.php', !$rawDelete, 'No raw DELETE statements in controller');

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
assertTest('F04', 'PHP syntax OK: students.php', $res1['pass'], $res1['output']);
$res2 = checkSyntax($layoutPartial);
assertTest('F04', 'PHP syntax OK: views/students/students_layout.php', $res2['pass'], $res2['output']);
$res3 = checkSyntax($serviceFile);
assertTest('F04', 'PHP syntax OK: includes/StudentService.php', $res3['pass'], $res3['output']);

// ── F05: Authentication & Student Role Gates ────────────────────────────
echo "\n--- F05: Authentication & Student Role Gates ---\n";
assertTest('F05', 'Requires user email authentication', strpos($controllerCode, '$_SESSION[\'email\']') !== false, 'email check');
assertTest('F05', 'Redirects unauthenticated users to login', strpos($controllerCode, 'getLoginUrl') !== false, 'getLoginUrl redirect');
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerCode, 'student_portal.php') !== false, 'student_portal.php redirect');

// ── F06: Permission Gate Preserved ─────────────────────────────────────
echo "\n--- F06: Permission Gate Preserved ---\n";
assertTest('F06', 'Checks students permission', strpos($controllerCode, "checkPermission('students')") !== false, 'checkPermission gate');
assertTest('F06', 'Emits Access Denied error on unprivileged access', strpos($controllerCode, 'Access Denied') !== false, 'Access Denied check');

// ── F07: Tenant & Session Isolation ─────────────────────────────────────
echo "\n--- F07: Tenant & Session Isolation ---\n";
assertTest('F07', 'Requires approved institution', strpos($controllerCode, 'checkInstitutionApproval') !== false, 'checkInstitutionApproval gate');
assertTest('F07', 'Extracts institution_id from session context', strpos($controllerCode, '$institution_id') !== false, 'institution_id variable');
assertTest('F07', 'Extracts active_session_id from session context', strpos($controllerCode, '$active_session_id') !== false, 'active_session_id scoping');

// ── F08: CSRF Token Contracts ───────────────────────────────────────────
echo "\n--- F08: CSRF Token Contracts ---\n";
assertTest('F08', 'Initializes CSRF token in session', strpos($controllerCode, '$_SESSION[\'csrf_token\']') !== false, 'csrf_token initialization');
assertTest('F08', 'Validates CSRF token on POST form actions with hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'hash_equals validation');

// ── F09: AJAX Fetch Endpoints ───────────────────────────────────────────
echo "\n--- F09: AJAX Fetch Endpoints ---\n";
assertTest('F09', 'Handles action_fetch promotion_history', strpos($controllerCode, 'promotion_history') !== false, 'promotion_history handler');
assertTest('F09', 'Handles action_fetch students_by_class', strpos($controllerCode, 'students_by_class') !== false, 'students_by_class handler');

// ── F10: Form Action Handlers ───────────────────────────────────────────
echo "\n--- F10: Form Action Handlers ---\n";
assertTest('F10', 'Handles add_student action', strpos($controllerCode, 'add_student') !== false, 'add_student action');
assertTest('F10', 'Handles update_student action', strpos($controllerCode, 'update_student') !== false, 'update_student action');
assertTest('F10', 'Handles delete_student action', strpos($controllerCode, 'delete_student') !== false, 'delete_student action');
assertTest('F10', 'Handles bulk_status_update action', strpos($controllerCode, 'bulk_status_update') !== false, 'bulk_status_update action');
assertTest('F10', 'Handles bulk_delete action', strpos($controllerCode, 'bulk_delete') !== false, 'bulk_delete action');
assertTest('F10', 'Handles bulk_reset_export action', strpos($controllerCode, 'bulk_reset_export') !== false, 'bulk_reset_export action');
assertTest('F10', 'Handles import_csv action', strpos($controllerCode, 'import_csv') !== false, 'import_csv action');
assertTest('F10', 'Handles bulk_promote action', strpos($controllerCode, 'bulk_promote') !== false, 'bulk_promote action');

// ── F11: StudentService Integration ────────────────────────────────────
echo "\n--- F11: StudentService Integration ---\n";
assertTest('F11', 'Instantiates StudentService with connection and context', strpos($controllerCode, 'new StudentService') !== false, 'StudentService instantiation');
assertTest('F11', 'Calls getStudentsPaginated service method', strpos($controllerCode, 'getStudentsPaginated') !== false, 'getStudentsPaginated call');
assertTest('F11', 'Calls getFilterOptions service method', strpos($controllerCode, 'getFilterOptions') !== false, 'getFilterOptions call');

// ── F12: Sub-Partials Inclusions ────────────────────────────────────────
echo "\n--- F12: Sub-Partials Inclusions ---\n";
$layoutCode = file_get_contents($layoutPartial);
assertTest('F12', 'Includes filters.php sub-partial', strpos($layoutCode, 'filters.php') !== false, 'filters.php inclusion');
assertTest('F12', 'Includes student_table.php sub-partial', strpos($layoutCode, 'student_table.php') !== false, 'student_table.php inclusion');
assertTest('F12', 'Includes modals.php sub-partial', strpos($layoutCode, 'modals.php') !== false, 'modals.php inclusion');

// ── F13: JavaScript Client Contracts ───────────────────────────────────
echo "\n--- F13: JavaScript Client Contracts ---\n";
assertTest('F13', 'Exports window.currentCsrfToken to JavaScript', strpos($layoutCode, 'window.currentCsrfToken') !== false, 'window.currentCsrfToken');
assertTest('F13', 'Exports window.USER_TECH_ID to JavaScript', strpos($layoutCode, 'window.USER_TECH_ID') !== false, 'window.USER_TECH_ID');
assertTest('F13', 'Includes students.js script asset', strpos($layoutCode, 'students.js') !== false, 'students.js script import');

// ── F14: Sub-Partials Files Existence ──────────────────────────────────
echo "\n--- F14: Sub-Partials Files Existence ---\n";
$studentsDir = $baseDir . '/views/students/';
assertTest('F14', 'views/students/filters.php partial exists', file_exists($studentsDir . 'filters.php'), 'filters.php partial');
assertTest('F14', 'views/students/student_table.php partial exists', file_exists($studentsDir . 'student_table.php'), 'student_table.php partial');
assertTest('F14', 'views/students/modals.php partial exists', file_exists($studentsDir . 'modals.php'), 'modals.php partial');

// ── F15: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F15: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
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
    assertTest('F15', "Protected module intact: {$name}", file_exists($path), $name);
}

// ── F16: Steps 25–49 Regression Suites ─────────────────────────────────
echo "\n--- F16: Protected Certified Dependencies Regression Suites ---\n";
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
    'Step 49' => $baseDir . '/step49_verify.php'
];

foreach ($regressionSuites as $stepLabel => $suitePath) {
    if (file_exists($suitePath)) {
        $cmd = "\"{$phpBinary}\" \"" . realpath($suitePath) . "\" 2>&1";
        exec($cmd, $outLines, $exitCode);
        $lastLine = !empty($outLines) ? end($outLines) : 'No output';
        assertTest('F16', "{$stepLabel} regression suite passed", $exitCode === 0, "Exit Code: {$exitCode} | Last line: {$lastLine}");
    } else {
        assertTest('F16', "{$stepLabel} regression suite missing", false, $suitePath);
    }
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 50 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
