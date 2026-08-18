<?php
/**
 * ScholarAIMS - STEP 66 VERIFICATION SUITE
 * Target: auth/new_password.php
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
echo "  SCHOLARAIMS STEP 66 VERIFICATION SUITE\n";
echo "  Target: auth/new_password.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/new_password.php';
$layoutFile = $baseDir . '/views/new_password_layout.php';
$serviceFile = $rootDir . '/includes/AuthService.php';
$baselineDoc = $baseDir . '/new_password_step66_baseline.md';

assertTest('F01', 'auth/new_password.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'auth/views/new_password_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/AuthService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'auth/new_password_step66_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'auth/new_password.php line count <= 60 lines', $lineCount <= 60, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to new_password_layout.php', strpos($controllerCode, 'new_password_layout.php') !== false, 'new_password_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in auth/new_password.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session State Verification ─────────────────────────
echo "\n--- F05: Security & Session State Verification ---\n";
assertTest('F05', 'Requires reset_email in session', strpos($controllerCode, "\$_SESSION['reset_email']") !== false, 'reset_email check');
assertTest('F05', 'Requires verified OTP state', strpos($controllerCode, "\$_SESSION['otp_verified']") !== false, 'otp_verified check');
assertTest('F05', 'Enforces CSRF token check', strpos($controllerCode, 'verifyCSRFToken') !== false, 'verifyCSRFToken check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: AuthService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AuthService::resetPassword method', strpos($controllerCode, 'resetPassword') !== false, 'resetPassword call');
assertTest('F06', 'Contains resetPassword in AuthService.php', strpos($serviceCode, 'resetPassword') !== false, 'resetPassword definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders password reset form', strpos($layoutCode, '<form') !== false, 'reset form');
assertTest('F07', 'Renders confirm_password input field', strpos($layoutCode, 'name="confirm_password"') !== false, 'confirm_password input');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 66 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
