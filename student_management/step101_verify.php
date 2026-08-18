<?php
/**
 * ScholarAIMS - STEP 101 VERIFICATION SUITE
 * Target: student_management/student_online_classes.php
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
echo "  SCHOLARAIMS STEP 101 VERIFICATION SUITE\n";
echo "  Target: student_management/student_online_classes.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_online_classes.php';
$layoutFile = $baseDir . '/views/student_online_classes/student_online_classes_layout.php';
$serviceFile = $rootDir . '/includes/OnlineClassService.php';
$baselineDoc = $baseDir . '/student_online_classes_step101_baseline.md';

assertTest('F01', 'student_online_classes.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'student_online_classes_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/OnlineClassService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_online_classes_step101_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_online_classes.php line count <= 40 lines', $lineCount <= 40, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_online_classes_layout.php', strpos($controllerCode, 'student_online_classes_layout.php') !== false, 'student_online_classes_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_online_classes.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Validates student ID for session', strpos($controllerCode, 'getStudentIdForSession') !== false, 'getStudentIdForSession check');

// ── F06: OnlineClassService Integration ────────────────────────────────
echo "\n--- F06: OnlineClassService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls OnlineClassService::getStudentPortalClasses method', strpos($controllerCode, 'getStudentPortalClasses') !== false, 'getStudentPortalClasses call');
assertTest('F06', 'Contains getStudentPortalClasses in OnlineClassService.php', strpos($serviceCode, 'getStudentPortalClasses') !== false, 'getStudentPortalClasses definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders table.php partial', strpos($layoutCode, 'table.php') !== false, 'table.php partial');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 101 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
