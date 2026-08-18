<?php
/**
 * ScholarAIMS - STEP 102 VERIFICATION SUITE
 * Target: student_management/settings/save_role_ajax.php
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
echo "  SCHOLARAIMS STEP 102 VERIFICATION SUITE\n";
echo "  Target: student_management/settings/save_role_ajax.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/save_role_ajax.php';
$serviceFile = $rootDir . '/includes/RoleService.php';
$baselineDoc = $baseDir . '/save_role_ajax_step102_baseline.md';

assertTest('F01', 'save_role_ajax.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/RoleService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'save_role_ajax_step102_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'save_role_ajax.php line count <= 80 lines', $lineCount <= 80, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in save_role_ajax.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Restricts access to super_admin or institution_admin', strpos($controllerCode, 'institution_admin') !== false, 'role gate check');
assertTest('F05', 'Enforces CSRF token check on mutation actions', strpos($controllerCode, 'hash_equals') !== false, 'CSRF check');

// ── F06: RoleService Integration ───────────────────────────────────────
echo "\n--- F06: RoleService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls RoleService::createRole method', strpos($controllerCode, 'createRole') !== false, 'createRole call');
assertTest('F06', 'Calls RoleService::updatePermissions method', strpos($controllerCode, 'updatePermissions') !== false, 'updatePermissions call');
assertTest('F06', 'Calls RoleService::deleteRole method', strpos($controllerCode, 'deleteRole') !== false, 'deleteRole call');
assertTest('F06', 'Calls RoleService::getRoleForEdit method', strpos($controllerCode, 'getRoleForEdit') !== false, 'getRoleForEdit call');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 102 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
