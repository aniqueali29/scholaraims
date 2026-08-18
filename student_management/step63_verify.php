<?php
/**
 * ScholarAIMS - STEP 63 VERIFICATION SUITE
 * Target: student_management/student_quizzes.php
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
echo "  SCHOLARAIMS STEP 63 VERIFICATION SUITE\n";
echo "  Target: student_management/student_quizzes.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_quizzes.php';
$layoutFile = $baseDir . '/views/student_quizzes/student_quizzes_layout.php';
$serviceFile = $rootDir . '/includes/QuizService.php';
$baselineDoc = $baseDir . '/student_quizzes_step63_baseline.md';

assertTest('F01', 'student_quizzes.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'student_quizzes_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/QuizService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_quizzes_step63_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_quizzes.php line count <= 50 lines', $lineCount <= 50, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_quizzes_layout.php', strpos($controllerCode, 'student_quizzes_layout.php') !== false, 'student_quizzes_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_quizzes.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Role Gates ─────────────────────────────────────────
echo "\n--- F05: Security & Role Gates ---\n";
assertTest('F05', 'Requires student role or demo session', strpos($controllerCode, "\$_SESSION['role']") !== false, 'role check');
assertTest('F05', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');
assertTest('F05', 'Resolves student_id for session context', strpos($controllerCode, 'getStudentIdForSession') !== false, 'getStudentIdForSession check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: QuizService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls QuizService::getStudentPortalQuizzesData method', strpos($controllerCode, 'getStudentPortalQuizzesData') !== false, 'getStudentPortalQuizzesData call');
assertTest('F06', 'Contains getStudentPortalQuizzesData in QuizService.php', strpos($serviceCode, 'getStudentPortalQuizzesData') !== false, 'getStudentPortalQuizzesData definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Includes tabs.php sub-partial', strpos($layoutCode, 'tabs.php') !== false, 'tabs.php include');
assertTest('F07', 'Includes available_table.php sub-partial', strpos($layoutCode, 'available_table.php') !== false, 'available_table.php include');
assertTest('F07', 'Includes history_table.php sub-partial', strpos($layoutCode, 'history_table.php') !== false, 'history_table.php include');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 63 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
