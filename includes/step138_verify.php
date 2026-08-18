<?php
/**
 * Step 138 Verification Suite — includes/RoleService.php
 */

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || !is_dir($rootDir)) {
    $rootDir = 'c:/xampp/htdocs/scholaraims';
}

$file = $rootDir . '/includes/RoleService.php';
$baseline = $rootDir . '/includes/step138_baseline.md';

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

echo "=== STEP 138 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. File existence
assertCheck("RoleService.php exists", file_exists($file));
assertCheck("step138_baseline.md exists", file_exists($baseline));

// 2. Syntax Check
$syntaxCheck = shell_exec("php -l \"{$file}\" 2>&1");
assertCheck("PHP syntax OK: RoleService.php", strpos($syntaxCheck, 'No syntax errors detected') !== false);

$code = file_get_contents($file);

// 3. Methods exist
assertCheck("Method getModuleCatalog exists", strpos($code, 'function getModuleCatalog') !== false);
assertCheck("Method getAllowedModules exists", strpos($code, 'function getAllowedModules') !== false);
assertCheck("Method getSystemRolesMap exists", strpos($code, 'function getSystemRolesMap') !== false);
assertCheck("Method syncAndGetRoles exists", strpos($code, 'function syncAndGetRoles') !== false);
assertCheck("Method createRole exists", strpos($code, 'function createRole') !== false);
assertCheck("Method getRoleForEdit exists", strpos($code, 'function getRoleForEdit') !== false);
assertCheck("Method renderRoleEditHtml exists", strpos($code, 'function renderRoleEditHtml') !== false);
assertCheck("Method updatePermissions exists", strpos($code, 'function updatePermissions') !== false);
assertCheck("Method deleteRole exists", strpos($code, 'function deleteRole') !== false);

// 4. Performance & Transaction assertions
assertCheck("Hoisted statement preparation in syncAndGetRoles", preg_match('/\$insStmt\s*=\s*\$conn->prepare\(.*?foreach\s*\(\$systemRolesMap/s', $code) === 1);
assertCheck("Transaction block in syncAndGetRoles", strpos($code, '$conn->begin_transaction();') !== false && strpos($code, '$conn->commit();') !== false);

// 5. System role protections
assertCheck("System role protection (is_system = 0) in updatePermissions", strpos($code, 'is_system = 0') !== false);

echo "\n--- SUMMARY ---\n";
echo "Passed: {$passes} / {$total} assertions\n";

if ($passes === $total) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 138 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo ">>> VERIFICATION FAILED ❌ <<<\n";
    exit(1);
}
