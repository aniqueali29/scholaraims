<?php
/**
 * ScholarAIMS - STEP 65 VERIFICATION SUITE
 * Target: auth/setup_2fa.php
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
echo "  SCHOLARAIMS STEP 65 VERIFICATION SUITE\n";
echo "  Target: auth/setup_2fa.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/setup_2fa.php';
$layoutFile = $baseDir . '/views/setup_2fa_layout.php';
$serviceFile = $rootDir . '/includes/AuthService.php';
$baselineDoc = $baseDir . '/setup_2fa_step65_baseline.md';

assertTest('F01', 'auth/setup_2fa.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'auth/views/setup_2fa_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/AuthService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'auth/setup_2fa_step65_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'auth/setup_2fa.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to setup_2fa_layout.php', strpos($controllerCode, 'setup_2fa_layout.php') !== false, 'setup_2fa_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in auth/setup_2fa.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Requires user_id session authentication', strpos($controllerCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Enforces CSRF token check', strpos($controllerCode, 'verifyCSRFToken') !== false, 'verifyCSRFToken check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: AuthService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AuthService::get2FAStatus method', strpos($controllerCode, 'get2FAStatus') !== false, 'get2FAStatus call');
assertTest('F06', 'Calls AuthService::toggle2FA method', strpos($controllerCode, 'toggle2FA') !== false, 'toggle2FA call');
assertTest('F06', 'Contains toggle2FA in AuthService.php', strpos($serviceCode, 'toggle2FA') !== false, 'toggle2FA definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders QR Code image', strpos($layoutCode, '<img') !== false, 'QR Code image');
assertTest('F07', 'Renders TOTP code input field', strpos($layoutCode, 'name="code"') !== false, 'code input');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 65 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
