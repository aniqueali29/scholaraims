<?php
/**
 * ScholarAIMS - STEP 133 VERIFICATION SUITE
 * Target: auth/signup.php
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
echo "  SCHOLARAIMS STEP 133 VERIFICATION SUITE\n";
echo "  Target: auth/signup.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$authFile = $baseDir . '/signup.php';
$baselineDoc = $baseDir . '/signup_step133_baseline.md';

assertTest('F01', 'signup.php exists', file_exists($authFile), $authFile);
assertTest('F01', 'signup_step133_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F02: Tool SQL Inspection ---\n";
$authCode = file_get_contents($authFile);
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $authCode);
assertTest('F02', 'Zero direct CRUD SQL queries in signup.php', !$hasRawSql, 'CRUD SQL check');

// ── F03: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F03: PHP Syntax Checks ---\n";
$outLines = [];
$exitCode = -1;
exec("\"{$phpBinary}\" -l \"" . realpath($authFile) . "\" 2>&1", $outLines, $exitCode);
$lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
assertTest('F03', "PHP syntax OK: " . basename($authFile), $exitCode === 0, $lastLine);

// ── F04: Redirect Invariants ───────────────────────────────────────────
echo "\n--- F04: Redirect Invariants ---\n";
assertTest('F04', 'Redirects cleanly to login.php', strpos($authCode, 'Location: login.php') !== false, 'login redirect');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 133 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
