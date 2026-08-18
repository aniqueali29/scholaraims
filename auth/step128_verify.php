<?php
/**
 * ScholarAIMS - STEP 128 VERIFICATION SUITE
 * Target: auth/captcha_gen.php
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
echo "  SCHOLARAIMS STEP 128 VERIFICATION SUITE\n";
echo "  Target: auth/captcha_gen.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$authFile = $baseDir . '/captcha_gen.php';
$baselineDoc = $baseDir . '/captcha_gen_step128_baseline.md';

assertTest('F01', 'captcha_gen.php exists', file_exists($authFile), $authFile);
assertTest('F01', 'captcha_gen_step128_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F02: Tool SQL Inspection ---\n";
$authCode = file_get_contents($authFile);
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $authCode);
assertTest('F02', 'Zero direct CRUD SQL queries in captcha_gen.php', !$hasRawSql, 'CRUD SQL check');

// ── F03: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F03: PHP Syntax Checks ---\n";
$outLines = [];
$exitCode = -1;
exec("\"{$phpBinary}\" -l \"" . realpath($authFile) . "\" 2>&1", $outLines, $exitCode);
$lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
assertTest('F03', "PHP syntax OK: " . basename($authFile), $exitCode === 0, $lastLine);

// ── F04: Session & Header Security Invariants ──────────────────────────
echo "\n--- F04: Session & Header Security Invariants ---\n";
assertTest('F04', 'Includes session_config.php', strpos($authCode, 'session_config.php') !== false, 'session config');
assertTest('F04', 'Sets image/svg+xml MIME type', strpos($authCode, 'image/svg+xml') !== false, 'SVG header');
assertTest('F04', 'Enforces strict anti-caching headers (no-store, must-revalidate)', strpos($authCode, 'no-cache, no-store, must-revalidate') !== false, 'cache control');
assertTest('F04', 'Stores answer in $_SESSION[captcha_answer]', strpos($authCode, "\$_SESSION['captcha_answer']") !== false, 'session binding');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 128 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
