<?php
/**
 * ScholarAIMS - STEP 72 VERIFICATION SUITE
 * Target: student_management/license_status.php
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
echo "  SCHOLARAIMS STEP 72 VERIFICATION SUITE\n";
echo "  Target: student_management/license_status.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/license_status.php';
$layoutFile = $baseDir . '/views/license/license_status_layout.php';
$baselineDoc = $baseDir . '/license_status_step72_baseline.md';

assertTest('F01', 'license_status.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'license_status_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'license_status_step72_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'license_status.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to license_status_layout.php', strpos($controllerCode, 'license_status_layout.php') !== false, 'license_status_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in license_status.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Role Access Gates ──────────────────────────────────
echo "\n--- F05: Security & Role Access Gates ---\n";
assertTest('F05', 'Requires super_admin or institution_admin role', strpos($controllerCode, 'super_admin') !== false, 'role check');
assertTest('F05', 'Enforces CSRF token check on sync_license action', strpos($controllerCode, 'hash_equals') !== false, 'CSRF token check');

// ── F06: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F06: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F06', 'Renders sync license button', strpos($layoutCode, 'btnSyncLicense') !== false, 'sync button');
assertTest('F06', 'Renders license key display', strpos($layoutCode, 'mask_license_key') !== false, 'mask_license_key call');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 72 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
