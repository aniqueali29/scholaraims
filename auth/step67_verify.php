<?php
/**
 * ScholarAIMS - STEP 67 VERIFICATION SUITE
 * Target: auth/reset_pass.php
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
echo "  SCHOLARAIMS STEP 67 VERIFICATION SUITE\n";
echo "  Target: auth/reset_pass.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/reset_pass.php';
$layoutFile = $baseDir . '/views/reset_pass_layout.php';
$serviceFile = $rootDir . '/includes/AuthService.php';
$baselineDoc = $baseDir . '/reset_pass_step67_baseline.md';

assertTest('F01', 'auth/reset_pass.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'auth/views/reset_pass_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/AuthService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'auth/reset_pass_step67_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'auth/reset_pass.php line count <= 55 lines', $lineCount <= 55, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to reset_pass_layout.php', strpos($controllerCode, 'reset_pass_layout.php') !== false, 'reset_pass_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in auth/reset_pass.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & CSRF Token Gates ───────────────────────────────────
echo "\n--- F05: Security & CSRF Token Gates ---\n";
assertTest('F05', 'Enforces CSRF token check', strpos($controllerCode, 'verifyCSRFToken') !== false, 'verifyCSRFToken check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: AuthService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AuthService::requestPasswordResetOTP method', strpos($controllerCode, 'requestPasswordResetOTP') !== false, 'requestPasswordResetOTP call');
assertTest('F06', 'Contains requestPasswordResetOTP in AuthService.php', strpos($serviceCode, 'requestPasswordResetOTP') !== false, 'requestPasswordResetOTP definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders password reset request form', strpos($layoutCode, '<form') !== false, 'reset form');
assertTest('F07', 'Renders email input field', strpos($layoutCode, 'name="email"') !== false, 'email input');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 67 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
