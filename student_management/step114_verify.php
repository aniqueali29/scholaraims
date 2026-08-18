<?php
/**
 * ScholarAIMS - STEP 114 VERIFICATION SUITE
 * Target: student_management/admin_view_student_modal.php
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
echo "  SCHOLARAIMS STEP 114 VERIFICATION SUITE\n";
echo "  Target: student_management/admin_view_student_modal.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/admin_view_student_modal.php';
$viewFile = $baseDir . '/views/students/profile_modal/modal_layout.php';
$serviceFile = $rootDir . '/includes/StudentService.php';
$baselineDoc = $baseDir . '/admin_view_student_modal_step114_baseline.md';

assertTest('F01', 'admin_view_student_modal.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'views/students/profile_modal/modal_layout.php exists', file_exists($viewFile), $viewFile);
assertTest('F01', 'includes/StudentService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'admin_view_student_modal_step114_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Metric Verification ────────────────────────────────
echo "\n--- F02: Controller Metric Verification ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'admin_view_student_modal.php line count <= 70 lines', $lineCount <= 70, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in admin_view_student_modal.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $viewFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Enforces session user_id check', strpos($controllerCode, 'user_id') !== false, 'user_id check');
assertTest('F05', 'Enforces students permission check', strpos($controllerCode, 'checkPermission') !== false, 'permission check');

// ── F06: StudentService Integration ────────────────────────────────────
echo "\n--- F06: StudentService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls StudentService::getStudent360Profile method', strpos($controllerCode, 'getStudent360Profile') !== false, 'getStudent360Profile call');
assertTest('F06', 'Contains getStudent360Profile in StudentService.php', strpos($serviceCode, 'getStudent360Profile') !== false, 'getStudent360Profile definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 114 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
