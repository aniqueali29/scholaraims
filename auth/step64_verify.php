<?php
/**
 * ScholarAIMS - STEP 64 VERIFICATION SUITE
 * Target: auth/login.php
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
echo "  SCHOLARAIMS STEP 64 VERIFICATION SUITE\n";
echo "  Target: auth/login.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/login.php';
$layoutFile = $baseDir . '/views/login_layout.php';
$serviceFile = $rootDir . '/includes/AuthService.php';
$baselineDoc = $baseDir . '/login_step64_baseline.md';

assertTest('F01', 'auth/login.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'auth/views/login_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/AuthService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'auth/login_step64_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'auth/login.php line count <= 100 lines', $lineCount <= 100, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to login_layout.php', strpos($controllerCode, 'login_layout.php') !== false, 'login_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in auth/login.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Fixation Protection ────────────────────────
echo "\n--- F05: Security & Session Fixation Protection ---\n";
assertTest('F05', 'Enforces CSRF token check', strpos($controllerCode, 'verifyCSRFToken') !== false, 'verifyCSRFToken check');
assertTest('F05', 'Regenerates session ID on login success', strpos($controllerCode, 'session_regenerate_id') !== false, 'session_regenerate_id check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: AuthService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AuthService::attemptLogin method', strpos($controllerCode, 'attemptLogin') !== false, 'attemptLogin call');
assertTest('F06', 'Contains attemptLogin in AuthService.php', strpos($serviceCode, 'attemptLogin') !== false, 'attemptLogin definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders login form', strpos($layoutCode, '<form') !== false, 'login form');
assertTest('F07', 'Renders CAPTCHA verification field', strpos($layoutCode, 'captcha_gen.php') !== false, 'captcha field');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 64 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
