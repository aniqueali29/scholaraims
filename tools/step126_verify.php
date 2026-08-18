<?php
/**
 * ScholarAIMS - STEP 126 VERIFICATION SUITE
 * Target: tools/rotate_app_key.php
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
echo "  SCHOLARAIMS STEP 126 VERIFICATION SUITE\n";
echo "  Target: tools/rotate_app_key.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$toolFile = $baseDir . '/rotate_app_key.php';
$baselineDoc = $baseDir . '/rotate_app_key_step126_baseline.md';

assertTest('F01', 'rotate_app_key.php exists', file_exists($toolFile), $toolFile);
assertTest('F01', 'rotate_app_key_step126_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F02: Tool SQL Inspection ---\n";
$toolCode = file_get_contents($toolFile);
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $toolCode);
assertTest('F02', 'Zero direct CRUD SQL queries in rotate_app_key.php', !$hasRawSql, 'CRUD SQL check');

// ── F03: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F03: PHP Syntax Checks ---\n";
$outLines = [];
$exitCode = -1;
exec("\"{$phpBinary}\" -l \"" . realpath($toolFile) . "\" 2>&1", $outLines, $exitCode);
$lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
assertTest('F03', "PHP syntax OK: " . basename($toolFile), $exitCode === 0, $lastLine);

// ── F04: Security & Cryptographic Invariants ───────────────────────────
echo "\n--- F04: Security & Cryptographic Invariants ---\n";
assertTest('F04', 'Enforces strict CLI-only execution gate (PHP_SAPI !== cli)', strpos($toolCode, "PHP_SAPI !== 'cli'") !== false, 'CLI check');
assertTest('F04', 'Uses CSPRNG random_bytes(32) for key generation', strpos($toolCode, 'random_bytes(32)') !== false, 'CSPRNG check');
assertTest('F04', 'Uses hash_equals for HMAC signature comparisons', strpos($toolCode, 'hash_equals') !== false, 'timing attack protection');
assertTest('F04', 'Uses aes-256-cbc for encryption & decryption', strpos($toolCode, 'aes-256-cbc') !== false, 'cipher check');

// ── F05: Secrecy & Output Sanitization ─────────────────────────────────
echo "\n--- F05: Secrecy & Output Sanitization ---\n";
assertTest('F05', 'Does not echo raw secret keys in output statements', strpos($toolCode, 'echo $newKey') === false && strpos($toolCode, 'echo $oldKey') === false, 'no key leak');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 126 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
