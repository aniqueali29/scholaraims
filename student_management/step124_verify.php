<?php
/**
 * ScholarAIMS - STEP 124 VERIFICATION SUITE
 * Target: student_management/student_performance.php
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
echo "  SCHOLARAIMS STEP 124 VERIFICATION SUITE\n";
echo "  Target: student_management/student_performance.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_performance.php';
$viewFile = $baseDir . '/views/performance/student_performance_layout.php';
$serviceFile = $rootDir . '/includes/PerformanceService.php';
$baselineDoc = $baseDir . '/student_performance_step124_baseline.md';

assertTest('F01', 'student_performance.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'views/performance/student_performance_layout.php exists', file_exists($viewFile), $viewFile);
assertTest('F01', 'includes/PerformanceService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_performance_step124_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_performance.php line count <= 40 lines', $lineCount <= 40, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_performance.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $viewFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Student Session Gates ──────────────────────────────
echo "\n--- F05: Security & Student Session Gates ---\n";
assertTest('F05', 'Enforces getStudentIdForSession validation', strpos($controllerCode, 'getStudentIdForSession') !== false, 'student session check');

// ── F06: PerformanceService Integration ────────────────────────────────
echo "\n--- F06: PerformanceService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls PerformanceService::getStudentPerformanceOverview method', strpos($controllerCode, 'getStudentPerformanceOverview') !== false, 'getStudentPerformanceOverview call');
assertTest('F06', 'Contains getStudentPerformanceOverview in PerformanceService.php', strpos($serviceCode, 'getStudentPerformanceOverview') !== false, 'getStudentPerformanceOverview definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 124 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
