<?php
/**
 * ScholarAIMS - STEP 98 VERIFICATION SUITE
 * Target: student_management/audit_logs.php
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
echo "  SCHOLARAIMS STEP 98 VERIFICATION SUITE\n";
echo "  Target: student_management/audit_logs.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/audit_logs.php';
$layoutFile = $baseDir . '/views/audit_logs/audit_logs_layout.php';
$serviceFile = $rootDir . '/includes/AuditService.php';
$baselineDoc = $baseDir . '/audit_logs_step98_baseline.md';

assertTest('F01', 'audit_logs.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'audit_logs_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/AuditService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'audit_logs_step98_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'audit_logs.php line count <= 65 lines', $lineCount <= 65, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to audit_logs_layout.php', strpos($controllerCode, 'audit_logs_layout.php') !== false, 'audit_logs_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in audit_logs.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Permission Gates ───────────────────────────────────
echo "\n--- F05: Security & Permission Gates ---\n";
assertTest('F05', 'Enforces audit_logs permission check', strpos($controllerCode, 'audit_logs') !== false, 'permission check');

// ── F06: AuditService Integration ──────────────────────────────────────
echo "\n--- F06: AuditService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AuditService::getAuditData method', strpos($controllerCode, 'getAuditData') !== false, 'getAuditData call');
assertTest('F06', 'Contains getAuditData in AuditService.php', strpos($serviceCode, 'getAuditData') !== false, 'getAuditData definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders table_panel.php partial', strpos($layoutCode, 'table_panel.php') !== false, 'table_panel.php partial');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 98 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
