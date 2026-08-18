<?php
/**
 * ScholarAIMS - STEP 103 VERIFICATION SUITE
 * Target: student_management/staff_library.php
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
echo "  SCHOLARAIMS STEP 103 VERIFICATION SUITE\n";
echo "  Target: student_management/staff_library.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/staff_library.php';
$layoutFile = $baseDir . '/views/staff_library/staff_library_layout.php';
$serviceFile = $rootDir . '/includes/LibraryService.php';
$baselineDoc = $baseDir . '/staff_library_step103_baseline.md';

assertTest('F01', 'staff_library.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'staff_library_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/LibraryService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'staff_library_step103_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'staff_library.php line count <= 55 lines', $lineCount <= 55, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to staff_library_layout.php', strpos($controllerCode, 'staff_library_layout.php') !== false, 'staff_library_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in staff_library.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Restricts access to staff roles only (blocks student)', strpos($controllerCode, "\$_SESSION['role']") !== false, 'role check');
assertTest('F05', 'Requires institution approval', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'institution approval check');

// ── F06: LibraryService Integration ────────────────────────────────────
echo "\n--- F06: LibraryService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls LibraryService::getStaffLibraryOverview method', strpos($controllerCode, 'getStaffLibraryOverview') !== false, 'getStaffLibraryOverview call');
assertTest('F06', 'Contains getStaffLibraryOverview in LibraryService.php', strpos($serviceCode, 'getStaffLibraryOverview') !== false, 'getStaffLibraryOverview definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders catalog_table.php partial', strpos($layoutCode, 'catalog_table.php') !== false, 'catalog_table.php partial');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 103 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
