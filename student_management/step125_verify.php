<?php
/**
 * ScholarAIMS - STEP 125 VERIFICATION SUITE
 * Target: student_management/dashboard_home.php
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
echo "  SCHOLARAIMS STEP 125 VERIFICATION SUITE\n";
echo "  Target: student_management/dashboard_home.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/dashboard_home.php';
$viewFile = $baseDir . '/views/dashboard/dashboard_home_layout.php';
$serviceFile = $rootDir . '/includes/DashboardService.php';
$baselineDoc = $baseDir . '/dashboard_home_step125_baseline.md';

assertTest('F01', 'dashboard_home.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'views/dashboard/dashboard_home_layout.php exists', file_exists($viewFile), $viewFile);
assertTest('F01', 'includes/DashboardService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'dashboard_home_step125_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'dashboard_home.php line count <= 60 lines', $lineCount <= 60, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in dashboard_home.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $viewFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Enforces LicenseHelper::enforce() check', strpos($controllerCode, 'LicenseHelper::enforce') !== false, 'license check');
assertTest('F05', 'Enforces session user_id check', strpos($controllerCode, 'user_id') !== false, 'user_id check');
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerCode, 'student_portal.php') !== false, 'student redirect');

// ── F06: DashboardService Integration ──────────────────────────────────
echo "\n--- F06: DashboardService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls DashboardService::getDashboardMetrics method', strpos($controllerCode, 'getDashboardMetrics') !== false, 'getDashboardMetrics call');
assertTest('F06', 'Contains getDashboardMetrics in DashboardService.php', strpos($serviceCode, 'getDashboardMetrics') !== false, 'getDashboardMetrics definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 125 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
