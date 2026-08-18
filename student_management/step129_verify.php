<?php
/**
 * ScholarAIMS - STEP 129 VERIFICATION SUITE
 * Target: student_management/create_library_schema.php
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
echo "  SCHOLARAIMS STEP 129 VERIFICATION SUITE\n";
echo "  Target: student_management/create_library_schema.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$toolFile = $baseDir . '/create_library_schema.php';
$baselineDoc = $baseDir . '/create_library_schema_step129_baseline.md';

assertTest('F01', 'create_library_schema.php exists', file_exists($toolFile), $toolFile);
assertTest('F01', 'create_library_schema_step129_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F02: Tool SQL Inspection ---\n";
$toolCode = file_get_contents($toolFile);
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $toolCode);
assertTest('F02', 'Zero direct CRUD SQL queries in create_library_schema.php', !$hasRawSql, 'CRUD SQL check');

// ── F03: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F03: PHP Syntax Checks ---\n";
$outLines = [];
$exitCode = -1;
exec("\"{$phpBinary}\" -l \"" . realpath($toolFile) . "\" 2>&1", $outLines, $exitCode);
$lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
assertTest('F03', "PHP syntax OK: " . basename($toolFile), $exitCode === 0, $lastLine);

// ── F04: Security & Execution Gates ────────────────────────────────────
echo "\n--- F04: Security & Execution Gates ---\n";
assertTest('F04', 'Enforces strict CLI-only execution gate', strpos($toolCode, "php_sapi_name() !== 'cli'") !== false, 'CLI check');
assertTest('F04', 'Calls MigrationRunner::run method', strpos($toolCode, 'MigrationRunner::run') !== false, 'MigrationRunner check');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 129 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
