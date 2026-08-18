<?php
/**
 * ScholarAIMS - STEP 85 VERIFICATION SUITE
 * Target: registration-portal/api/register.php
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
echo "  SCHOLARAIMS STEP 85 VERIFICATION SUITE\n";
echo "  Target: registration-portal/api/register.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/register.php';
$serviceFile = $rootDir . '/includes/RegistrationPortalService.php';
$baselineDoc = $baseDir . '/register_step85_baseline.md';

assertTest('F01', 'registration-portal/api/register.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/RegistrationPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'register_step85_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'register.php line count <= 45 lines', $lineCount <= 45, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in register.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Protection Gates ───────────────────────────────────
echo "\n--- F05: Security & Protection Gates ---\n";
assertTest('F05', 'Enforces DatabaseRateLimiter check', strpos($controllerCode, 'DatabaseRateLimiter') !== false, 'rate limiter check');
assertTest('F05', 'Enforces CSRF token check', strpos($controllerCode, 'csrf_token') !== false, 'CSRF check');

// ── F06: RegistrationPortalService Integration ─────────────────────────
echo "\n--- F06: RegistrationPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls RegistrationPortalService::submitRegistrationForm method', strpos($controllerCode, 'submitRegistrationForm') !== false, 'submitRegistrationForm call');
assertTest('F06', 'Contains submitRegistrationForm in RegistrationPortalService.php', strpos($serviceCode, 'submitRegistrationForm') !== false, 'submitRegistrationForm definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 85 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
