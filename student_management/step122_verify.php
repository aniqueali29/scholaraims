<?php
/**
 * ScholarAIMS - STEP 122 VERIFICATION SUITE
 * Target: student_management/library_report_export.php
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
echo "  SCHOLARAIMS STEP 122 VERIFICATION SUITE\n";
echo "  Target: student_management/library_report_export.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/library_report_export.php';
$viewFile = $baseDir . '/views/library/report_print_layout.php';
$serviceFile = $rootDir . '/includes/LibraryService.php';
$baselineDoc = $baseDir . '/library_report_export_step122_baseline.md';

assertTest('F01', 'library_report_export.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'views/library/report_print_layout.php exists', file_exists($viewFile), $viewFile);
assertTest('F01', 'includes/LibraryService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'library_report_export_step122_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'library_report_export.php line count <= 45 lines', $lineCount <= 45, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in library_report_export.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $viewFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & CSRF Gates ─────────────────────────────────────────
echo "\n--- F05: Security & CSRF Gates ---\n";
assertTest('F05', 'Enforces library permission or Admin role check', strpos($controllerCode, 'checkPermission') !== false, 'permission check');
assertTest('F05', 'Enforces POST request method', strpos($controllerCode, 'POST') !== false, 'POST check');
assertTest('F05', 'Validates CSRF token using hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'CSRF token check');

// ── F06: LibraryService Integration ────────────────────────────────────
echo "\n--- F06: LibraryService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls LibraryService::getAnalyticalReportData method', strpos($controllerCode, 'getAnalyticalReportData') !== false, 'getAnalyticalReportData call');
assertTest('F06', 'Contains getAnalyticalReportData in LibraryService.php', strpos($serviceCode, 'getAnalyticalReportData') !== false, 'getAnalyticalReportData definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 122 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
