<?php
/**
 * Step 139 Verification Suite — includes/app_context.php
 */

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || !is_dir($rootDir)) {
    $rootDir = 'c:/xampp/htdocs/scholaraims';
}

$file = $rootDir . '/includes/app_context.php';
$baseline = $rootDir . '/includes/step139_baseline.md';

$passes = 0;
$total = 0;

function assertCheck($desc, $cond) {
    global $passes, $total;
    $total++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$desc}\n";
    } else {
        echo "  [FAIL] {$desc}\n";
    }
}

echo "=== STEP 139 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. File existence
assertCheck("app_context.php exists", file_exists($file));
assertCheck("step139_baseline.md exists", file_exists($baseline));

// 2. Syntax Check
$syntaxCheck = shell_exec("php -l \"{$file}\" 2>&1");
assertCheck("PHP syntax OK: app_context.php", strpos($syntaxCheck, 'No syntax errors detected') !== false);

$code = file_get_contents($file);

// 3. Core Context Functions
assertCheck("Function is_all_time_view exists", strpos($code, 'function is_all_time_view') !== false);
assertCheck("Function getEffectiveSessionId exists", strpos($code, 'function getEffectiveSessionId') !== false);
assertCheck("Function getInstitutionActiveSession exists", strpos($code, 'function getInstitutionActiveSession') !== false);
assertCheck("Function checkPermission exists", strpos($code, 'function checkPermission') !== false);
assertCheck("Function logAdminAction exists", strpos($code, 'function logAdminAction') !== false);

// 4. Centralized JSON and CSRF helpers
assertCheck("Function jsonResponse exists", strpos($code, 'function jsonResponse') !== false);
assertCheck("Function jsonError exists", strpos($code, 'function jsonError') !== false);
assertCheck("Function verifyCsrfToken exists", strpos($code, 'function verifyCsrfToken') !== false);
assertCheck("Function requireCsrfToken exists", strpos($code, 'function requireCsrfToken') !== false);
assertCheck("Function formatBytes exists", strpos($code, 'function formatBytes') !== false);

// 5. Constant-time security check
assertCheck("Constant-time hash_equals check in verifyCsrfToken", strpos($code, 'hash_equals($sessionToken, (string)$checkToken)') !== false);

echo "\n--- SUMMARY ---\n";
echo "Passed: {$passes} / {$total} assertions\n";

if ($passes === $total) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 139 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo ">>> VERIFICATION FAILED ❌ <<<\n";
    exit(1);
}
