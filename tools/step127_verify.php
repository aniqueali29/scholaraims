<?php
/**
 * ScholarAIMS - STEP 127 VERIFICATION SUITE
 * Target: tools/package_release.php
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
echo "  SCHOLARAIMS STEP 127 VERIFICATION SUITE\n";
echo "  Target: tools/package_release.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$toolFile = $baseDir . '/package_release.php';
$baselineDoc = $baseDir . '/package_release_step127_baseline.md';

assertTest('F01', 'package_release.php exists', file_exists($toolFile), $toolFile);
assertTest('F01', 'package_release_step127_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F02: Tool SQL Inspection ---\n";
$toolCode = file_get_contents($toolFile);
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $toolCode);
assertTest('F02', 'Zero direct CRUD SQL queries in package_release.php', !$hasRawSql, 'CRUD SQL check');

// ── F03: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F03: PHP Syntax Checks ---\n";
$outLines = [];
$exitCode = -1;
exec("\"{$phpBinary}\" -l \"" . realpath($toolFile) . "\" 2>&1", $outLines, $exitCode);
$lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
assertTest('F03', "PHP syntax OK: " . basename($toolFile), $exitCode === 0, $lastLine);

// ── F04: Exclusion Rules & Security Invariants ─────────────────────────
echo "\n--- F04: Exclusion Rules & Security Invariants ---\n";
assertTest('F04', 'Excludes .env sensitive file from release archive', strpos($toolCode, "'^\.env$'") !== false, '.env exclusion');
assertTest('F04', 'Excludes .slbackup sensitive files from release archive', strpos($toolCode, "'^storage\/backups\/.*\.slbackup$'") !== false, 'slbackup exclusion');
assertTest('F04', 'Excludes scratch directory from release archive', strpos($toolCode, "'^scratch'") !== false, 'scratch exclusion');
assertTest('F04', 'Includes .env.example template', strpos($toolCode, '.env.example') !== false, '.env.example check');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 127 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
