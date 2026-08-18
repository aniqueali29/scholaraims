<?php
/**
 * ScholarAIMS - STEP 58 VERIFICATION SUITE
 * Target: student_management/student_performance_view.php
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
echo "  SCHOLARAIMS STEP 58 VERIFICATION SUITE\n";
echo "  Target: student_management/student_performance_view.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_performance_view.php';
$layoutFile = $baseDir . '/views/student_performance_view/student_performance_layout.php';
$serviceFile = $rootDir . '/includes/PerformanceService.php';
$baselineDoc = $baseDir . '/student_performance_view_step58_baseline.md';

assertTest('F01', 'student_performance_view.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'student_performance_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/PerformanceService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_performance_view_step58_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_performance_view.php line count <= 100 lines', $lineCount <= 100, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_performance_layout.php', strpos($controllerCode, 'student_performance_layout.php') !== false, 'student_performance_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_performance_view.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Access Control Gates ───────────────────────────────
echo "\n--- F05: Security & Access Control Gates ---\n";
assertTest('F05', 'Requires user_id session authentication', strpos($controllerCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');
assertTest('F05', 'Checks performance permission gate', strpos($controllerCode, "checkPermission('performance')") !== false, 'checkPermission check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: PerformanceService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls PerformanceService::resolveStudentId method', strpos($controllerCode, 'PerformanceService::resolveStudentId') !== false, 'resolveStudentId call');
assertTest('F06', 'Calls PerformanceService::getStudentPerformanceDossier method', strpos($controllerCode, 'PerformanceService::getStudentPerformanceDossier') !== false, 'getStudentPerformanceDossier call');
assertTest('F06', 'Contains resolveStudentId in PerformanceService.php', strpos($serviceCode, 'resolveStudentId') !== false, 'resolveStudentId definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Includes student_performance_view.css stylesheet', strpos($layoutCode, 'student_performance_view.css') !== false, 'student_performance_view.css import');
assertTest('F07', 'Includes header_card.php sub-partial', strpos($layoutCode, 'header_card.php') !== false, 'header_card.php include');
assertTest('F07', 'Includes kpis.php sub-partial', strpos($layoutCode, 'kpis.php') !== false, 'kpis.php include');
assertTest('F07', 'Includes charts.php sub-partial', strpos($layoutCode, 'charts.php') !== false, 'charts.php include');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 58 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
