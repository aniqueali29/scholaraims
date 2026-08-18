<?php
/**
 * ScholarAIMS - STEP 95 VERIFICATION SUITE
 * Target: student_management/student_profile.php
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
echo "  SCHOLARAIMS STEP 95 VERIFICATION SUITE\n";
echo "  Target: student_management/student_profile.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_profile.php';
$layoutFile = $baseDir . '/views/student_profile/profile_form_layout.php';
$serviceFile = $rootDir . '/includes/StudentPortalService.php';
$baselineDoc = $baseDir . '/student_profile_step95_baseline.md';

assertTest('F01', 'student_profile.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'profile_form_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/StudentPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_profile_step95_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_profile.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to profile_form_layout.php', strpos($controllerCode, 'profile_form_layout.php') !== false, 'profile_form_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_profile.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Validates student session via getStudentIdForSession', strpos($controllerCode, 'getStudentIdForSession') !== false, 'getStudentIdForSession check');
assertTest('F05', 'Enforces CSRF token check on POST actions', strpos($controllerCode, 'hash_equals') !== false, 'CSRF check');

// ── F06: StudentPortalService Integration ──────────────────────────────
echo "\n--- F06: StudentPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls StudentPortalService::getStudentProfile method', strpos($controllerCode, 'getStudentProfile') !== false, 'getStudentProfile call');
assertTest('F06', 'Calls StudentPortalService::getStudentAvatarUrl method', strpos($controllerCode, 'getStudentAvatarUrl') !== false, 'getStudentAvatarUrl call');
assertTest('F06', 'Contains getStudentProfile in StudentPortalService.php', strpos($serviceCode, 'getStudentProfile') !== false, 'getStudentProfile definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 95 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
