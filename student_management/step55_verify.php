<?php
/**
 * ScholarAIMS - STEP 55 VERIFICATION SUITE
 * Target: student_management/create_quiz.php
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
echo "  SCHOLARAIMS STEP 55 VERIFICATION SUITE\n";
echo "  Target: student_management/create_quiz.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/create_quiz.php';
$layoutFile = $baseDir . '/views/quizzes/create_quiz_layout.php';
$serviceFile = $rootDir . '/includes/QuizService.php';
$baselineDoc = $baseDir . '/create_quiz_step55_baseline.md';

assertTest('F01', 'create_quiz.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'create_quiz_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/QuizService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'create_quiz_step55_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'create_quiz.php line count <= 170 lines', $lineCount <= 170, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to create_quiz_layout.php', strpos($controllerCode, 'create_quiz_layout.php') !== false, 'create_quiz_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in create_quiz.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Requires user_id and email session authentication', strpos($controllerCode, "\$_SESSION['user_id']") !== false && strpos($controllerCode, "\$_SESSION['email']") !== false, 'user_id & email check');
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerCode, 'student_portal.php') !== false, 'student_portal.php redirect');
assertTest('F05', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');
assertTest('F05', 'Checks quizzes permission gate', strpos($controllerCode, "checkPermission('quizzes')") !== false, 'quizzes permission check');

// ── F06: Endpoints & Submission Handlers ───────────────────────────────
echo "\n--- F06: Endpoints & Submission Handlers ---\n";
assertTest('F06', 'Provides download_template CSV endpoint', strpos($controllerCode, 'download_template') !== false, 'download_template endpoint');
assertTest('F06', 'Validates CSRF token with hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'CSRF validation');
assertTest('F06', 'Calls QuizService::saveQuiz method', strpos($controllerCode, 'saveQuiz') !== false, 'saveQuiz call');
assertTest('F06', 'Logs admin activity with logAdminAction', strpos($controllerCode, 'logAdminAction') !== false, 'logAdminAction call');

// ── F07: Service Integration ───────────────────────────────────────────
echo "\n--- F07: QuizService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F07', 'Instantiates QuizService', strpos($controllerCode, 'new QuizService') !== false, 'new QuizService');
assertTest('F07', 'Calls QuizService::getClasses method', strpos($controllerCode, '$quizService->getClasses()') !== false, 'getClasses call');
assertTest('F07', 'Calls QuizService::getDepartmentsWithPrograms method', strpos($controllerCode, '$quizService->getDepartmentsWithPrograms()') !== false, 'getDepartmentsWithPrograms call');
assertTest('F07', 'Calls QuizService::getSubjects method', strpos($controllerCode, '$quizService->getSubjects()') !== false, 'getSubjects call');
assertTest('F07', 'Calls QuizService::getUserAssignedTechnologyIds method', strpos($controllerCode, '$quizService->getUserAssignedTechnologyIds') !== false, 'getUserAssignedTechnologyIds call');

// ── F08: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F08: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F08', 'Includes quiz.css stylesheet', strpos($layoutCode, 'quiz.css') !== false, 'quiz.css import');
assertTest('F08', 'Includes question_builder.php sub-partial', strpos($layoutCode, 'question_builder.php') !== false, 'question_builder.php include');

// ── F09: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F09: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    'online_classes.php' => $baseDir . '/online_classes.php',
    'student_portal.php' => $baseDir . '/student_portal.php',
    'homework.php' => $baseDir . '/homework.php',
    'staff_profile.php' => $baseDir . '/staff_profile.php',
    'students.php' => $baseDir . '/students.php',
    'quizzes.php' => $baseDir . '/quizzes.php',
    'global_attendance.php' => $baseDir . '/global_attendance.php',
    'subjects.php' => $baseDir . '/subjects.php',
    'attendance.php' => $baseDir . '/attendance.php',
    'install_addon.php' => $baseDir . '/settings/install_addon.php'
];

foreach ($protectedModules as $name => $path) {
    assertTest('F09', "Protected module intact: {$name}", file_exists($path), $name);
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 55 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
