<?php
/**
 * ScholarAIMS - STEP 74 VERIFICATION SUITE
 * Target: student_management/student_quiz_review.php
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
echo "  SCHOLARAIMS STEP 74 VERIFICATION SUITE\n";
echo "  Target: student_management/student_quiz_review.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_quiz_review.php';
$layoutFile = $baseDir . '/views/quizzes/quiz_review_layout.php';
$serviceFile = $rootDir . '/includes/QuizService.php';
$baselineDoc = $baseDir . '/student_quiz_review_step74_baseline.md';

assertTest('F01', 'student_quiz_review.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'quiz_review_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/QuizService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_quiz_review_step74_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_quiz_review.php line count <= 55 lines', $lineCount <= 55, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to quiz_review_layout.php', strpos($controllerCode, 'quiz_review_layout.php') !== false, 'quiz_review_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_quiz_review.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Student Context Gates ──────────────────────────────
echo "\n--- F05: Security & Student Context Gates ---\n";
assertTest('F05', 'Requires student_id session resolution', strpos($controllerCode, 'getStudentIdForSession') !== false, 'student_id check');
assertTest('F05', 'Validates attempt_id GET parameter', strpos($controllerCode, "\$_GET['attempt_id']") !== false, 'attempt_id check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: QuizService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls QuizService::getStudentAttemptReview method', strpos($controllerCode, 'getStudentAttemptReview') !== false, 'getStudentAttemptReview call');
assertTest('F06', 'Contains getStudentAttemptReview in QuizService.php', strpos($serviceCode, 'getStudentAttemptReview') !== false, 'getStudentAttemptReview definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders quiz review container', strpos($layoutCode, 'student-quiz-review-page') !== false, 'quiz review container');
assertTest('F07', 'Renders question breakdown card', strpos($layoutCode, 'Question Breakdown') !== false, 'question breakdown card');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 74 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
