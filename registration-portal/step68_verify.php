<?php
/**
 * ScholarAIMS - STEP 68 VERIFICATION SUITE
 * Target: registration-portal/print_admit_card.php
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
echo "  SCHOLARAIMS STEP 68 VERIFICATION SUITE\n";
echo "  Target: registration-portal/print_admit_card.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/print_admit_card.php';
$layoutFile = $baseDir . '/views/print_admit_card_layout.php';
$serviceFile = $rootDir . '/includes/RegistrationPortalService.php';
$baselineDoc = $baseDir . '/print_admit_card_step68_baseline.md';

assertTest('F01', 'registration-portal/print_admit_card.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'registration-portal/views/print_admit_card_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/RegistrationPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'registration-portal/print_admit_card_step68_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'registration-portal/print_admit_card.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to print_admit_card_layout.php', strpos($controllerCode, 'print_admit_card_layout.php') !== false, 'print_admit_card_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in registration-portal/print_admit_card.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Reference ID Gates ─────────────────────────────────
echo "\n--- F05: Security & Reference ID Gates ---\n";
assertTest('F05', 'Requires ref_id parameter', strpos($controllerCode, "\$_GET['ref_id']") !== false, 'ref_id check');
assertTest('F05', 'Validates PREVIEW mode security access', strpos($controllerCode, "refId === 'PREVIEW'") !== false, 'PREVIEW mode check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: RegistrationPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls RegistrationPortalService::getAdmitCardData method', strpos($controllerCode, 'getAdmitCardData') !== false, 'getAdmitCardData call');
assertTest('F06', 'Contains getAdmitCardData in RegistrationPortalService.php', strpos($serviceCode, 'getAdmitCardData') !== false, 'getAdmitCardData definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders rejected application container', strpos($layoutCode, 'rejected-container') !== false, 'rejected container');
assertTest('F07', 'Renders admit card table', strpos($layoutCode, 'admit-table') !== false, 'admit table');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 68 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
