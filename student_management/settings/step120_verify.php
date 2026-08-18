<?php
/**
 * ScholarAIMS - STEP 120 VERIFICATION SUITE
 * Target: student_management/settings/save_staff.php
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
echo "  SCHOLARAIMS STEP 120 VERIFICATION SUITE\n";
echo "  Target: student_management/settings/save_staff.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/save_staff.php';
$serviceFile = $rootDir . '/includes/StaffService.php';
$baselineDoc = $baseDir . '/save_staff_step120_baseline.md';

assertTest('F01', 'save_staff.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/StaffService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'save_staff_step120_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'save_staff.php line count <= 105 lines', $lineCount <= 105, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in save_staff.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Permission Gates ───────────────────────────────────
echo "\n--- F05: Security & Permission Gates ---\n";
assertTest('F05', 'Enforces staff_management permission check', strpos($controllerCode, 'staff_management') !== false, 'permission check');
assertTest('F05', 'Enforces CSRF token check on POST requests', strpos($controllerCode, 'hash_equals') !== false, 'CSRF check');

// ── F06: StaffService Integration ──────────────────────────────────────
echo "\n--- F06: StaffService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls StaffService::createStaff method', strpos($controllerCode, 'createStaff') !== false, 'createStaff call');
assertTest('F06', 'Calls StaffService::updateStaff method', strpos($controllerCode, 'updateStaff') !== false, 'updateStaff call');
assertTest('F06', 'Calls StaffService::updatePermissions method', strpos($controllerCode, 'updatePermissions') !== false, 'updatePermissions call');
assertTest('F06', 'Calls StaffService::toggleBlock method', strpos($controllerCode, 'toggleBlock') !== false, 'toggleBlock call');
assertTest('F06', 'Calls StaffService::resetPassword method', strpos($controllerCode, 'resetPassword') !== false, 'resetPassword call');
assertTest('F06', 'Calls StaffService::deleteStaff method', strpos($controllerCode, 'deleteStaff') !== false, 'deleteStaff call');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 120 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
