<?php
/**
 * ScholarAIMS - STEP 108 VERIFICATION SUITE
 * Target: registration-portal/api/get_config.php
 */

define('SCHOLARAIMS_EXEC', true);

$baseDir = __DIR__;
$rootDir = dirname(dirname(__DIR__));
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
echo "  SCHOLARAIMS STEP 108 VERIFICATION SUITE\n";
echo "  Target: registration-portal/api/get_config.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/get_config.php';
$serviceFile = $rootDir . '/includes/RegistrationPortalService.php';
$baselineDoc = $baseDir . '/get_config_step108_baseline.md';

assertTest('F01', 'get_config.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/RegistrationPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'get_config_step108_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'get_config.php line count <= 40 lines', $lineCount <= 40, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in get_config.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Headers Gates ──────────────────────────────────────
echo "\n--- F05: Security & Headers Gates ---\n";
assertTest('F05', 'Sets application/json content type', strpos($controllerCode, 'application/json') !== false, 'Content-Type header');
assertTest('F05', 'Sets no-cache headers for dynamic form state', strpos($controllerCode, 'Cache-Control') !== false, 'Cache-Control header');

// ── F06: RegistrationPortalService Integration ─────────────────────────
echo "\n--- F06: RegistrationPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls RegistrationPortalService::getPortalConfig method', strpos($controllerCode, 'getPortalConfig') !== false, 'getPortalConfig call');
assertTest('F06', 'Contains getPortalConfig in RegistrationPortalService.php', strpos($serviceCode, 'getPortalConfig') !== false, 'getPortalConfig definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 108 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
