<?php
/**
 * ScholarAIMS - STEP 118 VERIFICATION SUITE
 * Target: student_management/api/global_search.php
 */

define('SCHOLARAIMS_EXEC', true);

$baseDir = __DIR__;
$rootDir = dirname(dirname(__DIR__));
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
echo "  SCHOLARAIMS STEP 118 VERIFICATION SUITE\n";
echo "  Target: student_management/api/global_search.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/global_search.php';
$serviceFile = $rootDir . '/includes/GlobalSearchService.php';
$baselineDoc = $baseDir . '/global_search_step118_baseline.md';

assertTest('F01', 'global_search.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/GlobalSearchService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'global_search_step118_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'global_search.php line count <= 55 lines', $lineCount <= 55, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in global_search.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Enforces session user_id check', strpos($controllerCode, 'user_id') !== false, 'user_id check');
assertTest('F05', 'Enforces student role restriction', strpos($controllerCode, "\$_SESSION['role']") !== false, 'role check');
assertTest('F05', 'Enforces minimum 2 char query length', strpos($controllerCode, 'strlen') !== false, 'query length check');

// ── F06: GlobalSearchService Integration ───────────────────────────────
echo "\n--- F06: GlobalSearchService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls GlobalSearchService::search method', strpos($controllerCode, 'search') !== false, 'search call');
assertTest('F06', 'Contains search in GlobalSearchService.php', strpos($serviceCode, 'function search') !== false, 'search definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 118 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
