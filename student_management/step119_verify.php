<?php
/**
 * ScholarAIMS - STEP 119 VERIFICATION SUITE
 * Target: student_management/sms_worker.php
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
echo "  SCHOLARAIMS STEP 119 VERIFICATION SUITE\n";
echo "  Target: student_management/sms_worker.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/sms_worker.php';
$serviceFile = $rootDir . '/includes/SmsService.php';
$baselineDoc = $baseDir . '/sms_worker_step119_baseline.md';

assertTest('F01', 'sms_worker.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/SmsService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'sms_worker_step119_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'sms_worker.php line count <= 105 lines', $lineCount <= 105, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in sms_worker.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Dual Execution Mode Gates ──────────────────────────
echo "\n--- F05: Security & Dual Execution Mode Gates ---\n";
assertTest('F05', 'Supports CLI execution detection', strpos($controllerCode, 'php_sapi_name') !== false, 'CLI check');
assertTest('F05', 'Enforces CSRF token check on POST actions', strpos($controllerCode, 'hash_equals') !== false, 'CSRF check');
assertTest('F05', 'Enforces sms_monitoring or attendance permission checks', strpos($controllerCode, 'sms_monitoring') !== false, 'permission check');

// ── F06: SmsService Integration ────────────────────────────────────────
echo "\n--- F06: SmsService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls SmsService::getInstitutionSettings method', strpos($controllerCode, 'getInstitutionSettings') !== false, 'getInstitutionSettings call');
assertTest('F06', 'Calls SmsService::processSmsQueue method', strpos($controllerCode, 'processSmsQueue') !== false, 'processSmsQueue call');
assertTest('F06', 'Calls SmsService::getQueueStats method', strpos($controllerCode, 'getQueueStats') !== false, 'getQueueStats call');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 119 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
