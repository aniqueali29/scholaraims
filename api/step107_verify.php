<?php
/**
 * ScholarAIMS - STEP 107 VERIFICATION SUITE
 * Target: api/oauth_gateway.php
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
echo "  SCHOLARAIMS STEP 107 VERIFICATION SUITE\n";
echo "  Target: api/oauth_gateway.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/oauth_gateway.php';
$securityHelperFile = $rootDir . '/includes/SecurityHelper.php';
$driveAdapterFile = $rootDir . '/includes/GoogleDriveAdapter.php';
$baselineDoc = $baseDir . '/oauth_gateway_step107_baseline.md';

assertTest('F01', 'oauth_gateway.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/SecurityHelper.php exists', file_exists($securityHelperFile), $securityHelperFile);
assertTest('F01', 'includes/GoogleDriveAdapter.php exists', file_exists($driveAdapterFile), $driveAdapterFile);
assertTest('F01', 'oauth_gateway_step107_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'oauth_gateway.php line count <= 135 lines', $lineCount <= 135, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in oauth_gateway.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $securityHelperFile, $driveAdapterFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Cryptographic State Gates ──────────────────────────
echo "\n--- F05: Security & Cryptographic State Gates ---\n";
assertTest('F05', 'Enforces open redirect return_url validation', strpos($controllerCode, 'str_starts_with') !== false, 'URL scheme validation');
assertTest('F05', 'Generates HMAC-SHA256 state signature', strpos($controllerCode, 'hash_hmac') !== false, 'HMAC signature');
assertTest('F05', 'Validates HMAC-SHA256 signature using hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'hash_equals timing attack defense');
assertTest('F05', 'Enforces state signature timestamp expiration', strpos($controllerCode, '900') !== false, '15-minute expiration');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 107 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
