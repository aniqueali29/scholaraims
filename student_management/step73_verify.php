<?php
/**
 * ScholarAIMS - STEP 73 VERIFICATION SUITE
 * Target: student_management/print_salary.php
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
echo "  SCHOLARAIMS STEP 73 VERIFICATION SUITE\n";
echo "  Target: student_management/print_salary.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/print_salary.php';
$layoutFile = $baseDir . '/views/staff/print_salary_layout.php';
$serviceFile = $rootDir . '/includes/StaffService.php';
$baselineDoc = $baseDir . '/print_salary_step73_baseline.md';

assertTest('F01', 'print_salary.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'print_salary_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/StaffService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'print_salary_step73_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'print_salary.php line count <= 50 lines', $lineCount <= 50, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to print_salary_layout.php', strpos($controllerCode, 'print_salary_layout.php') !== false, 'print_salary_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in print_salary.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Permission Gates ───────────────────────────────────
echo "\n--- F05: Security & Permission Gates ---\n";
assertTest('F05', 'Enforces staff_management permission check', strpos($controllerCode, 'staff_management') !== false, 'permission check');
assertTest('F05', 'Enforces CSRF token check', strpos($controllerCode, 'hash_equals') !== false, 'CSRF check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: StaffService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls StaffService::getSalarySlipData method', strpos($controllerCode, 'getSalarySlipData') !== false, 'getSalarySlipData call');
assertTest('F06', 'Contains getSalarySlipData in StaffService.php', strpos($serviceCode, 'getSalarySlipData') !== false, 'getSalarySlipData definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders receipt card container', strpos($layoutCode, 'receipt-card') !== false, 'receipt card');
assertTest('F07', 'Renders net salary section', strpos($layoutCode, 'net-amount') !== false, 'net amount section');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 73 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
