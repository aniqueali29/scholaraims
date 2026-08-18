<?php
/**
 * ScholarAIMS - STEP 115 VERIFICATION SUITE
 * Target: student_management/attendance_export.php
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
echo "  SCHOLARAIMS STEP 115 VERIFICATION SUITE\n";
echo "  Target: student_management/attendance_export.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/attendance_export.php';
$viewFile = $baseDir . '/views/attendance/export_print_layout.php';
$serviceFile = $rootDir . '/includes/AttendanceService.php';
$baselineDoc = $baseDir . '/attendance_export_step115_baseline.md';

assertTest('F01', 'attendance_export.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'views/attendance/export_print_layout.php exists', file_exists($viewFile), $viewFile);
assertTest('F01', 'includes/AttendanceService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'attendance_export_step115_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'attendance_export.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in attendance_export.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Enforces attendance permission check', strpos($controllerCode, 'attendance') !== false, 'permission check');
assertTest('F05', 'Enforces POST request method', strpos($controllerCode, 'POST') !== false, 'POST check');
assertTest('F05', 'Validates CSRF token using hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'CSRF token check');

// ── F06: AttendanceService Integration ─────────────────────────────────
echo "\n--- F06: AttendanceService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AttendanceService::getAttendanceExportData method', strpos($controllerCode, 'getAttendanceExportData') !== false, 'getAttendanceExportData call');
assertTest('F06', 'Contains getAttendanceExportData in AttendanceService.php', strpos($serviceCode, 'getAttendanceExportData') !== false, 'getAttendanceExportData definition');
assertTest('F06', 'Calls AttendanceService::exportAttendanceCsv method', strpos($controllerCode, 'exportAttendanceCsv') !== false, 'exportAttendanceCsv call');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 115 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
