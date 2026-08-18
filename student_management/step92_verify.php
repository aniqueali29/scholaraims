<?php
/**
 * ScholarAIMS - STEP 92 VERIFICATION SUITE
 * Target: student_management/api/view_homework_file.php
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
echo "  SCHOLARAIMS STEP 92 VERIFICATION SUITE\n";
echo "  Target: student_management/api/view_homework_file.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/api/view_homework_file.php';
$serviceFile = $rootDir . '/includes/HomeworkService.php';
$baselineDoc = $baseDir . '/api/view_homework_file_step92_baseline.md';

assertTest('F01', 'api/view_homework_file.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'includes/HomeworkService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'api/view_homework_file_step92_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'api/view_homework_file.php line count <= 35 lines', $lineCount <= 35, "Actual: {$lineCount} lines");

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in api/view_homework_file.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Requires user_id session authentication', strpos($controllerCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Checks institution approval', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');

// ── F06: HomeworkService Integration ──────────────────────────────────
echo "\n--- F06: HomeworkService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls HomeworkService::serveHomeworkFile method', strpos($controllerCode, 'serveHomeworkFile') !== false, 'serveHomeworkFile call');
assertTest('F06', 'Contains serveHomeworkFile in HomeworkService.php', strpos($serviceCode, 'serveHomeworkFile') !== false, 'serveHomeworkFile definition');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 92 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
