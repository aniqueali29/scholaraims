<?php
/**
 * ScholarAIMS - STEP 117 VERIFICATION SUITE
 * Target: student_management/student_overview.php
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
echo "  SCHOLARAIMS STEP 117 VERIFICATION SUITE\n";
echo "  Target: student_management/student_overview.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_overview.php';
$serviceFile = $rootDir . '/includes/StudentPortalService.php';
$baselineDoc = $baseDir . '/student_overview_step117_baseline.md';

assertTest('F01', 'student_overview.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/StudentPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_overview_step117_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_overview.php line count <= 60 lines', $lineCount <= 60, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_overview.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Student Identity Gates ─────────────────────────────
echo "\n--- F05: Security & Student Identity Gates ---\n";
assertTest('F05', 'Enforces getStudentIdForSession validation', strpos($controllerCode, 'getStudentIdForSession') !== false, 'student session check');

// ── F06: StudentPortalService Integration ──────────────────────────────
echo "\n--- F06: StudentPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls StudentPortalService::getStudentProfile method', strpos($controllerCode, 'getStudentProfile') !== false, 'getStudentProfile call');
assertTest('F06', 'Calls StudentPortalService::getStudentOverviewData method', strpos($controllerCode, 'getStudentOverviewData') !== false, 'getStudentOverviewData call');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 117 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
