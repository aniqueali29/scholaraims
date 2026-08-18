<?php
/**
 * ScholarAIMS - STEP 57 VERIFICATION SUITE
 * Target: student_management/student_fees_view.php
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
echo "  SCHOLARAIMS STEP 57 VERIFICATION SUITE\n";
echo "  Target: student_management/student_fees_view.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_fees_view.php';
$layoutFile = $baseDir . '/views/student_portal/student_fees_layout.php';
$serviceFile = $rootDir . '/includes/FeeService.php';
$baselineDoc = $baseDir . '/student_fees_view_step57_baseline.md';

assertTest('F01', 'student_fees_view.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'student_fees_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/FeeService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_fees_view_step57_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_fees_view.php line count <= 45 lines', $lineCount <= 45, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_fees_layout.php', strpos($controllerCode, 'student_fees_layout.php') !== false, 'student_fees_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_fees_view.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Access Control Gates ───────────────────────────────
echo "\n--- F05: Security & Access Control Gates ---\n";
assertTest('F05', 'Requires user_id session authentication', strpos($controllerCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Requires approved institution', strpos($controllerCode, 'checkInstitutionApproval') !== false, 'checkInstitutionApproval check');
assertTest('F05', 'Resolves student_id for session context', strpos($controllerCode, 'getStudentIdForSession') !== false, 'getStudentIdForSession check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: FeeService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls FeeService::getStudentPortalInvoices method', strpos($controllerCode, 'FeeService::getStudentPortalInvoices') !== false, 'getStudentPortalInvoices call');
assertTest('F06', 'Contains getStudentPortalInvoices in FeeService.php', strpos($serviceCode, 'getStudentPortalInvoices') !== false, 'getStudentPortalInvoices definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders fee invoices table', strpos($layoutCode, 'table-custom') !== false, 'fee table');
assertTest('F07', 'Renders print_challan.php form action button', strpos($layoutCode, 'print_challan.php') !== false, 'print_challan form');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 57 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
