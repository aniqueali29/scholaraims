<?php
/**
 * ScholarAIMS - STEP 87 VERIFICATION SUITE
 * Target: student_management/index.php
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
echo "  SCHOLARAIMS STEP 87 VERIFICATION SUITE\n";
echo "  Target: student_management/index.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/index.php';
$layoutFile = $baseDir . '/views/layout/app_shell_layout.php';
$serviceFile = $rootDir . '/includes/DashboardService.php';
$baselineDoc = $baseDir . '/index_step87_baseline.md';

assertTest('F01', 'index.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'app_shell_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/DashboardService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'index_step87_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'index.php line count <= 65 lines', $lineCount <= 65, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to app_shell_layout.php', strpos($controllerCode, 'app_shell_layout.php') !== false, 'app_shell_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in index.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Enforces license verification', strpos($controllerCode, 'LicenseHelper::enforce') !== false, 'LicenseHelper check');
assertTest('F05', 'Requires login session', strpos($controllerCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerCode, 'student_portal.php') !== false, 'student role check');

// ── F06: DashboardService Integration ─────────────────────────────────
echo "\n--- F06: DashboardService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls DashboardService::getAppShellData method', strpos($controllerCode, 'getAppShellData') !== false, 'getAppShellData call');
assertTest('F06', 'Contains getAppShellData in DashboardService.php', strpos($serviceCode, 'getAppShellData') !== false, 'getAppShellData definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders app_head.php partial', strpos($layoutCode, 'app_head.php') !== false, 'app_head.php partial');
assertTest('F07', 'Renders module-content container', strpos($layoutCode, 'module-content') !== false, 'module-content container');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 87 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
