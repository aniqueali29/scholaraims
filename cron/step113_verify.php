<?php
/**
 * ScholarAIMS - STEP 113 VERIFICATION SUITE
 * Target: cron/library_reminders.php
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
echo "  SCHOLARAIMS STEP 113 VERIFICATION SUITE\n";
echo "  Target: cron/library_reminders.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/library_reminders.php';
$serviceFile = $rootDir . '/includes/LibraryService.php';
$baselineDoc = $baseDir . '/library_reminders_step113_baseline.md';

assertTest('F01', 'library_reminders.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/LibraryService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'library_reminders_step113_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'library_reminders.php line count <= 30 lines', $lineCount <= 30, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in library_reminders.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & CLI Execution Gates ────────────────────────────────
echo "\n--- F05: Security & CLI Execution Gates ---\n";
assertTest('F05', 'Enforces CLI or secure token gate', strpos($controllerCode, 'php_sapi_name') !== false, 'CLI / token check');

// ── F06: LibraryService Integration ────────────────────────────────────
echo "\n--- F06: LibraryService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls LibraryService::processOverdueReminders method', strpos($controllerCode, 'processOverdueReminders') !== false, 'processOverdueReminders call');
assertTest('F06', 'Contains processOverdueReminders in LibraryService.php', strpos($serviceCode, 'processOverdueReminders') !== false, 'processOverdueReminders definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 113 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
