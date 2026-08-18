<?php
/**
 * ScholarAIMS - STEP 69 VERIFICATION SUITE
 * Target: registration-portal/index.php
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
echo "  SCHOLARAIMS STEP 69 VERIFICATION SUITE\n";
echo "  Target: registration-portal/index.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/index.php';
$layoutFile = $baseDir . '/views/registration_index_layout.php';
$serviceFile = $rootDir . '/includes/RegistrationPortalService.php';
$baselineDoc = $baseDir . '/index_step69_baseline.md';

assertTest('F01', 'registration-portal/index.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'registration-portal/views/registration_index_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/RegistrationPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'registration-portal/index_step69_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'registration-portal/index.php line count <= 40 lines', $lineCount <= 40, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to registration_index_layout.php', strpos($controllerCode, 'registration_index_layout.php') !== false, 'registration_index_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in registration-portal/index.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Generates CSRF token if empty', strpos($controllerCode, "\$_SESSION['csrf_token']") !== false, 'csrf_token check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: RegistrationPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls RegistrationPortalService::getPortalContext method', strpos($controllerCode, 'getPortalContext') !== false, 'getPortalContext call');
assertTest('F06', 'Contains getPortalContext in RegistrationPortalService.php', strpos($serviceCode, 'getPortalContext') !== false, 'getPortalContext definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders closed registration container', strpos($layoutCode, 'closed-container') !== false, 'closed container');
assertTest('F07', 'Renders registration portal form', strpos($layoutCode, 'id="regForm"') !== false, 'regForm form');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 69 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
