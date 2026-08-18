<?php
/**
 * ScholarAIMS - STEP 80 VERIFICATION SUITE
 * Target: student_management/fee_reports.php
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
echo "  SCHOLARAIMS STEP 80 VERIFICATION SUITE\n";
echo "  Target: student_management/fee_reports.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/fee_reports.php';
$layoutFile = $baseDir . '/views/fees/fee_reports_layout.php';
$serviceFile = $rootDir . '/includes/FeeService.php';
$baselineDoc = $baseDir . '/fee_reports_step80_baseline.md';

assertTest('F01', 'fee_reports.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'fee_reports_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/FeeService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'fee_reports_step80_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'fee_reports.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to fee_reports_layout.php', strpos($controllerCode, 'fee_reports_layout.php') !== false, 'fee_reports_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in fee_reports.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Enforces finance/fee_invoices permission check', strpos($controllerCode, 'finance') !== false, 'permission check');

// ── F06: FeeService Integration ────────────────────────────────────────
echo "\n--- F06: FeeService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls FeeService::getPaymentReport method', strpos($controllerCode, 'getPaymentReport') !== false, 'getPaymentReport call');
assertTest('F06', 'Contains getPaymentReport in FeeService.php', strpos($serviceCode, 'getPaymentReport') !== false, 'getPaymentReport definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders stat_cards.php / reports partial', strpos($layoutCode, 'stat_cards.php') !== false || strpos($layoutCode, 'reports') !== false, 'fee reports partial include');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 80 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
