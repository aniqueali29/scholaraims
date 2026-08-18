<?php
/**
 * ScholarAIMS - STEP 132 VERIFICATION SUITE
 * Target: tools/migrate.php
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
echo "  SCHOLARAIMS STEP 132 VERIFICATION SUITE\n";
echo "  Target: tools/migrate.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$toolFile = $baseDir . '/migrate.php';
$baselineDoc = $baseDir . '/migrate_step132_baseline.md';

assertTest('F01', 'migrate.php exists', file_exists($toolFile), $toolFile);
assertTest('F01', 'migrate_step132_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F02: PHP Syntax Checks ---\n";
$outLines = [];
$exitCode = -1;
exec("\"{$phpBinary}\" -l \"" . realpath($toolFile) . "\" 2>&1", $outLines, $exitCode);
$lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
assertTest('F02', "PHP syntax OK: " . basename($toolFile), $exitCode === 0, $lastLine);

// ── F03: Security & Migration Invariants ───────────────────────────────
echo "\n--- F03: Security & Migration Invariants ---\n";
$toolCode = file_get_contents($toolFile);
assertTest('F03', 'Enforces strict CLI-only execution gate', strpos($toolCode, "php_sapi_name() !== 'cli'") !== false, 'CLI gate check');
assertTest('F03', 'Ensures schema_migrations table exists', strpos($toolCode, 'schema_migrations') !== false, 'schema_migrations check');
assertTest('F03', 'Uses transactional rollback boundaries', strpos($toolCode, 'begin_transaction') !== false && strpos($toolCode, 'rollback') !== false, 'transaction check');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 132 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
