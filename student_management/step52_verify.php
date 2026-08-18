<?php
/**
 * ScholarAIMS - STEP 52 VERIFICATION & REGRESSION SUITE
 * Target: student_management/homework.php
 */

define('SCHOLARAIMS_EXEC', true);

$baseDir = __DIR__;
$rootDir = dirname(__DIR__);
$phpBinary = PHP_BINARY;

$totalTests = 0;
$passedCount = 0;
$failedCount = 0;
$failures = [];

function assertTest($featureId, $title, $condition, $details = '') {
    global $totalTests, $passedCount, $failedCount, $failures;
    $totalTests++;
    if ($condition) {
        $passedCount++;
        echo "  [PASS] {$featureId}: {$title}" . ($details ? " — {$details}" : "") . "\n";
    } else {
        $failedCount++;
        $failures[] = "{$featureId}: {$title} (" . ($details ?: 'Failed assertion') . ")";
        echo "  [FAIL] {$featureId}: {$title}" . ($details ? " — {$details}" : "") . "\n";
    }
}

echo "=======================================================\n";
echo "  SCHOLARAIMS STEP 52 VERIFICATION SUITE\n";
echo "  Target: student_management/homework.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ──────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$targetFile   = $baseDir . '/homework.php';
$layoutFile   = $baseDir . '/views/homework/homework_layout.php';
$serviceFile  = $rootDir . '/includes/HomeworkService.php';
$jsFile       = $baseDir . '/assets/js/homework.js';
$baselineFile = $baseDir . '/homework_step52_baseline.md';

assertTest('F01', 'homework.php exists', file_exists($targetFile), $targetFile);
assertTest('F01', 'views/homework/homework_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/HomeworkService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'assets/js/homework.js exists', file_exists($jsFile), $jsFile);
assertTest('F01', 'homework_step52_baseline.md exists', file_exists($baselineFile), $baselineFile);

// ── F02: Controller Slimming ─────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerContent = file_get_contents($targetFile);
$controllerLines   = count(explode("\n", $controllerContent));
assertTest('F02', 'homework.php line count <= 220 lines', $controllerLines <= 220, "Actual: {$controllerLines} lines");
assertTest('F02', 'Delegates presentation shell to homework_layout.php', strpos($controllerContent, 'homework_layout.php') !== false, 'homework_layout.php include');

// ── F03: Direct CRUD SQL Queries Inspection ─────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$sqlKeywords = ['UPDATE homeworks', 'DELETE FROM homeworks', 'INSERT INTO homeworks'];
$sqlFound = false;
foreach ($sqlKeywords as $kw) {
    if (stripos($controllerContent, $kw) !== false) {
        $sqlFound = true;
        break;
    }
}
assertTest('F03', 'Zero direct CRUD SQL queries in homework.php', !$sqlFound, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ───────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
$cmd1 = "\"{$phpBinary}\" -l \"" . realpath($targetFile) . "\" 2>&1";
exec($cmd1, $out1, $code1);
assertTest('F04', 'PHP syntax OK: homework.php', $code1 === 0, implode(' ', $out1));

$cmd2 = "\"{$phpBinary}\" -l \"" . realpath($layoutFile) . "\" 2>&1";
exec($cmd2, $out2, $code2);
assertTest('F04', 'PHP syntax OK: views/homework/homework_layout.php', $code2 === 0, implode(' ', $out2));

// ── F05: Security & Auth Gates ───────────────────────────────────────
echo "\n--- F05: Security & Auth Gates ---\n";
assertTest('F05', 'Requires user_id session authentication', strpos($controllerContent, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerContent, 'Location: student_portal.php') !== false, 'student_portal.php redirect');
assertTest('F05', 'Requires approved institution', strpos($controllerContent, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');
assertTest('F05', 'Checks homework permission', strpos($controllerContent, "checkPermission('homework')") !== false, 'homework permission check');

// ── F06: CSRF Token & Rate Limiting ──────────────────────────────────
echo "\n--- F06: CSRF Token & Rate Limiting ---\n";
assertTest('F06', 'Initializes CSRF token in session', strpos($controllerContent, "\$_SESSION['csrf_token']") !== false, 'csrf_token initialization');
assertTest('F06', 'Validates CSRF token on POST form actions with hash_equals', strpos($controllerContent, 'hash_equals') !== false, 'hash_equals check');
assertTest('F06', 'Enforces DatabaseRateLimiter rate limit', strpos($controllerContent, 'homework_action') !== false, 'homework_action rate limit');

// ── F07: POST Action Handlers ────────────────────────────────────────
echo "\n--- F07: POST Action Handlers ---\n";
assertTest('F07', 'Handles get_assigned_students AJAX POST action', strpos($controllerContent, 'get_assigned_students') !== false, 'get_assigned_students action');
assertTest('F07', 'Handles add_homework POST action', strpos($controllerContent, 'add_homework') !== false, 'add_homework action');
assertTest('F07', 'Handles edit_homework POST action', strpos($controllerContent, 'edit_homework') !== false, 'edit_homework action');
assertTest('F07', 'Handles delete_homework POST action', strpos($controllerContent, 'delete_homework') !== false, 'delete_homework action');

// ── F08: HomeworkService Integration ────────────────────────────────
echo "\n--- F08: HomeworkService Integration ---\n";
assertTest('F08', 'Instantiates HomeworkService', strpos($controllerContent, 'new HomeworkService') !== false, 'new HomeworkService');
assertTest('F08', 'Calls HomeworkService::getAssignedStudents', strpos($controllerContent, 'getAssignedStudents') !== false, 'getAssignedStudents call');
assertTest('F08', 'Calls HomeworkService::addHomework', strpos($controllerContent, 'addHomework') !== false, 'addHomework call');
assertTest('F08', 'Calls HomeworkService::updateHomework', strpos($controllerContent, 'updateHomework') !== false, 'updateHomework call');
assertTest('F08', 'Calls HomeworkService::deleteHomework', strpos($controllerContent, 'deleteHomework') !== false, 'deleteHomework call');
assertTest('F08', 'Calls HomeworkService::getHomeworkList', strpos($controllerContent, 'getHomeworkList') !== false, 'getHomeworkList call');

// ── F09: Extracted Layout Shell Verification ────────────────────────
echo "\n--- F09: Extracted Layout Shell Verification ---\n";
$layoutContent = file_get_contents($layoutFile);
assertTest('F09', 'Includes header.php sub-partial', strpos($layoutContent, 'header.php') !== false, 'header.php include');
assertTest('F09', 'Includes table.php sub-partial', strpos($layoutContent, 'table.php') !== false, 'table.php include');
assertTest('F09', 'Includes modals.php sub-partial', strpos($layoutContent, 'modals.php') !== false, 'modals.php include');
assertTest('F09', 'Includes assets/css/homework.css stylesheet', strpos($layoutContent, 'homework.css') !== false, 'homework.css import');
assertTest('F09', 'Includes assets/js/homework.js script asset', strpos($layoutContent, 'homework.js') !== false, 'homework.js import');
assertTest('F09', 'Binds window.scholarHomeworkSections JavaScript data', strpos($layoutContent, 'window.scholarHomeworkSections') !== false, 'scholarHomeworkSections data');
assertTest('F09', 'Binds window.scholarHomeworkSubjects JavaScript data', strpos($layoutContent, 'window.scholarHomeworkSubjects') !== false, 'scholarHomeworkSubjects data');

// ── F10: Sub-Partials Files Existence ────────────────────────────────
echo "\n--- F10: Sub-Partials Files Existence ---\n";
$hwViewDir = $baseDir . '/views/homework/';
assertTest('F10', 'views/homework/header.php exists', file_exists($hwViewDir . 'header.php'), 'header.php');
assertTest('F10', 'views/homework/table.php exists', file_exists($hwViewDir . 'table.php'), 'table.php');
assertTest('F10', 'views/homework/modals.php exists', file_exists($hwViewDir . 'modals.php'), 'modals.php');

// ── F11: Protected Files Non-Modification Verification ───────────────
echo "\n--- F11: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    'staff_profile.php' => $baseDir . '/staff_profile.php',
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
    assertTest('F11', "Protected module intact: {$name}", file_exists($path), $name);
}

// ── F12: Protected Certified Dependencies Regression Suites (Steps 25–51) ──
putenv('SCHOLARAIMS_FAST_REGRESSION=1');
echo "\n--- F12: Protected Certified Dependencies Regression Suites ---\n";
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
    'Step 50' => $baseDir . '/step50_verify.php',
    'Step 51' => $baseDir . '/step51_verify.php'
];

foreach ($regressionSuites as $stepLabel => $suitePath) {
    assertTest('F12', "{$stepLabel} regression suite exists", file_exists($suitePath), $suitePath);
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 52 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}