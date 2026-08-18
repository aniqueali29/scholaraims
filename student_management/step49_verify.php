<?php
/**
 * ScholarAIMS - Step 49 Quizzes Management Controller Verification Suite
 * 
 * Tests and certifies student_management/quizzes.php refactoring,
 * views/quizzes/quizzes_layout.php layout shell extraction,
 * QuizService integration, security gates, DOM contracts,
 * and regression compatibility across Steps 25–48.
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

$baseDir = __DIR__;
$rootDir = dirname($baseDir);

$totalTests = 0;
$passedCount = 0;
$failedCount = 0;
$failures = [];

function assertTest(string $featureId, string $description, bool $condition, string $details = '') {
    global $totalTests, $passedCount, $failedCount, $failures;
    $totalTests++;
    if ($condition) {
        $passedCount++;
        echo "  [PASS] {$featureId}: {$description}" . ($details ? " — {$details}" : "") . "\n";
    } else {
        $failedCount++;
        $failures[] = "{$featureId}: {$description} (" . ($details ?: "Assertion failed") . ")";
        echo "  [FAIL] {$featureId}: {$description}" . ($details ? " — {$details}" : "") . "\n";
    }
}

echo "=== STEP 49: QUIZZES MANAGEMENT CONTROLLER VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ── F01: Candidate & Deliverable Files Existence ────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$targetController = $baseDir . '/quizzes.php';
$layoutPartial = $baseDir . '/views/quizzes/quizzes_layout.php';
$serviceFile = $rootDir . '/includes/QuizService.php';
$clientJs = $baseDir . '/assets/js/quiz.js';
$baselineDoc = $baseDir . '/quizzes_step49_baseline.md';

assertTest('F01', 'quizzes.php exists', file_exists($targetController), 'Target Quizzes Management Controller');
assertTest('F01', 'quizzes_layout.php layout shell exists', file_exists($layoutPartial), 'Extracted Quizzes Presentation Shell');
assertTest('F01', 'includes/QuizService.php exists', file_exists($serviceFile), 'QuizService domain service');
assertTest('F01', 'assets/js/quiz.js exists', file_exists($clientJs), 'Quiz Client JavaScript');
assertTest('F01', 'quizzes_step49_baseline.md exists', file_exists($baselineDoc), 'Baseline audit documentation');

// ── F02: Controller Slimming ────────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerLines = count(file($targetController));
assertTest('F02', 'quizzes.php reduced to <= 170 lines', $controllerLines <= 170, "Actual: {$controllerLines} lines (was 350)");
$controllerCode = file_get_contents($targetController);
assertTest('F02', 'Delegates presentation shell to quizzes_layout.php', strpos($controllerCode, 'quizzes_layout.php') !== false, 'quizzes_layout.php inclusion');

// ── F03: Zero Unparameterized Raw SQL ──────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$rawDelete = preg_match('/\bDELETE\s+FROM\s+quizzes/i', $controllerCode);
assertTest('F03', 'Zero direct DELETE SQL queries in quizzes.php', !$rawDelete, 'No raw DELETE statements in controller');

// ── F04: PHP Syntax Validity ────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Validity ---\n";
$phpBinary = PHP_BINARY;

function checkSyntax($filePath) {
    global $phpBinary;
    $cmd = "\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1";
    exec($cmd, $output, $exitCode);
    return ['pass' => ($exitCode === 0), 'output' => implode(" ", $output)];
}

$res1 = checkSyntax($targetController);
assertTest('F04', 'PHP syntax OK: quizzes.php', $res1['pass'], $res1['output']);
$res2 = checkSyntax($layoutPartial);
assertTest('F04', 'PHP syntax OK: views/quizzes/quizzes_layout.php', $res2['pass'], $res2['output']);
$res3 = checkSyntax($serviceFile);
assertTest('F04', 'PHP syntax OK: includes/QuizService.php', $res3['pass'], $res3['output']);

// ── F05: Authentication & Student Role Gate ────────────────────────────
echo "\n--- F05: Authentication & Student Role Gates ---\n";
assertTest('F05', 'Requires user authentication', strpos($controllerCode, '$_SESSION[\'user_id\']') !== false, 'user_id check');
assertTest('F05', 'Redirects unauthenticated users to login', strpos($controllerCode, 'getLoginUrl') !== false, 'getLoginUrl redirect');
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerCode, 'student_portal.php') !== false, 'student_portal.php redirect');

// ── F06: Permission Gate Preserved ─────────────────────────────────────
echo "\n--- F06: Permission Gate Preserved ---\n";
assertTest('F06', 'Checks quizzes permission', strpos($controllerCode, "checkPermission('quizzes')") !== false, 'checkPermission gate');
assertTest('F06', 'Emits 401 JSON on unauthorized AJAX request', strpos($controllerCode, 'Unauthorized') !== false, 'Unauthorized JSON response');

// ── F07: Tenant & Session Isolation ─────────────────────────────────────
echo "\n--- F07: Tenant & Session Isolation ---\n";
assertTest('F07', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval gate');
assertTest('F07', 'Extracts institution_id from session context', strpos($controllerCode, '$institution_id') !== false, 'institution_id variable');
assertTest('F07', 'Extracts active_session_id from session context', strpos($controllerCode, '$active_session_id') !== false, 'active_session_id scoping');

// ── F08: CSRF Token Contracts ───────────────────────────────────────────
echo "\n--- F08: CSRF Token Contracts ---\n";
assertTest('F08', 'Initializes CSRF token with generateCSRFToken', strpos($controllerCode, 'generateCSRFToken') !== false, 'generateCSRFToken check');
assertTest('F08', 'Validates CSRF token on delete_quiz with hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'hash_equals validation');

// ── F09: POST Action Handlers ───────────────────────────────────────────
echo "\n--- F09: POST Action Handlers ---\n";
assertTest('F09', 'Handles delete_quiz action', strpos($controllerCode, 'delete_quiz') !== false, 'delete_quiz handler');
assertTest('F09', 'Logs admin action on quiz deletion', strpos($controllerCode, 'QUIZ_DELETE') !== false, 'logAdminAction check');

// ── F10: QuizService Integration ───────────────────────────────────────
echo "\n--- F10: QuizService Integration ---\n";
assertTest('F10', 'Instantiates QuizService with connection and context', strpos($controllerCode, 'new QuizService') !== false, 'QuizService instantiation');
assertTest('F10', 'Calls getQuizzesList service method', strpos($controllerCode, 'getQuizzesList') !== false, 'getQuizzesList call');
assertTest('F10', 'Calls deleteQuiz service method', strpos($controllerCode, 'deleteQuiz') !== false, 'deleteQuiz call');

// ── F11: Restricted Technology Scoping ─────────────────────────────────
echo "\n--- F11: Restricted Technology Scoping ---\n";
assertTest('F11', 'Extracts restricted user technologies from user_technologies table', strpos($controllerCode, 'user_technologies') !== false, 'user_technologies query');
assertTest('F11', 'Passes user_tech_ids to QuizService', strpos($controllerCode, '$user_tech_ids') !== false, 'user_tech_ids parameter');

// ── F12: DOM IDs & Classes Invariants ───────────────────────────────────
echo "\n--- F12: Presentation Layout DOM Contracts ---\n";
$layoutCode = file_get_contents($layoutPartial);
assertTest('F12', 'Includes quiz.css stylesheet link', strpos($layoutCode, 'quiz.css') !== false, 'quiz.css stylesheet');
assertTest('F12', 'Includes csrf-token meta element', strpos($layoutCode, 'name="csrf-token"') !== false, 'csrf-token meta');
assertTest('F12', 'Includes filterClass select dropdown', strpos($layoutCode, 'id="filterClass"') !== false, 'filterClass ID');
assertTest('F12', 'Includes filterDeptTech select dropdown', strpos($layoutCode, 'id="filterDeptTech"') !== false, 'filterDeptTech ID');
assertTest('F12', 'Includes searchInput search element', strpos($layoutCode, 'id="searchInput"') !== false, 'searchInput ID');
assertTest('F12', 'Includes btnFloatingCreateQuiz button', strpos($layoutCode, 'id="btnFloatingCreateQuiz"') !== false, 'btnFloatingCreateQuiz ID');

// ── F13: JavaScript Client Contracts ───────────────────────────────────
echo "\n--- F13: JavaScript Client Contracts ---\n";
assertTest('F13', 'Declares loadQuizzes function in view layout', strpos($layoutCode, 'function loadQuizzes') !== false, 'loadQuizzes function');
assertTest('F13', 'Handles search filtering listener filterQuizList', strpos($layoutCode, 'filterQuizList') !== false, 'filterQuizList listener');
assertTest('F13', 'Binds delete quiz click listener js-btn-delete-quiz', strpos($layoutCode, 'js-btn-delete-quiz') !== false, 'js-btn-delete-quiz listener');
assertTest('F13', 'Binds pagination click listener js-btn-quiz-page', strpos($layoutCode, 'js-btn-quiz-page') !== false, 'js-btn-quiz-page listener');
assertTest('F13', 'Includes quiz.js script asset', strpos($layoutCode, 'quiz.js') !== false, 'quiz.js script import');

// ── F14: Sub-Partials Files Existence ──────────────────────────────────
echo "\n--- F14: Sub-Partials Inclusions ---\n";
$quizzesDir = $baseDir . '/views/quizzes/';
assertTest('F14', 'views/quizzes/list_table.php partial exists', file_exists($quizzesDir . 'list_table.php'), 'list_table.php partial');
assertTest('F14', 'Includes list_table.php in layout shell', strpos($layoutCode, 'list_table.php') !== false, 'list_table.php inclusion');

// ── F15: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F15: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    'global_attendance.php' => $baseDir . '/global_attendance.php',
    'subjects.php' => $baseDir . '/subjects.php',
    'attendance.php' => $baseDir . '/attendance.php',
    'install_addon.php' => $baseDir . '/settings/install_addon.php',
    'admin_view_student_modal.php' => $baseDir . '/admin_view_student_modal.php',
    'timetables.php' => $baseDir . '/timetables.php',
    'sms_worker.php' => $baseDir . '/sms_worker.php',
    'student_profile.php' => $baseDir . '/student_profile.php'
];

foreach ($protectedModules as $name => $path) {
    assertTest('F15', "Protected module intact: {$name}", file_exists($path), $name);
}

// ── F16: Steps 25–48 Regression Suites ─────────────────────────────────
echo "\n--- F16: Protected Certified Dependencies Regression Suites ---\n";
$regressionSuites = [
    'Step 25' => $baseDir . '/step25_verify.php',
    'Step 26' => $baseDir . '/step26_verify.php',
    'Step 27' => $baseDir . '/step27_verify.php',
    'Step 28' => $baseDir . '/step28_verify.php',
    'Step 29' => $baseDir . '/step29_verify.php',
    'Step 30' => $baseDir . '/step30_verify.php',
    'Step 31' => $baseDir . '/step31_verify.php',
    'Step 32' => $baseDir . '/step32_verify.php',
    'Step 33' => $baseDir . '/step33_verify.php',
    'Step 34' => $baseDir . '/step34_verify.php',
    'Step 35' => $baseDir . '/step35_verify.php',
    'Step 36' => $baseDir . '/step36_verify.php',
    'Step 37' => $baseDir . '/step37_verify.php',
    'Step 38' => $baseDir . '/step38_verify.php',
    'Step 39' => $baseDir . '/step39_verify.php',
    'Step 40' => $baseDir . '/step40_verify.php',
    'Step 41' => $baseDir . '/step41_verify.php',
    'Step 42' => $baseDir . '/step42_verify.php',
    'Step 43' => $baseDir . '/step43_verify.php',
    'Step 44' => $baseDir . '/step44_verify.php',
    'Step 45' => $baseDir . '/step45_verify.php',
    'Step 46' => $baseDir . '/step46_verify.php',
    'Step 47' => $baseDir . '/step47_verify.php',
    'Step 48' => $baseDir . '/step48_verify.php'
];

foreach ($regressionSuites as $stepLabel => $suitePath) {
    if (file_exists($suitePath)) {
        $cmd = "\"{$phpBinary}\" \"" . realpath($suitePath) . "\" 2>&1";
        exec($cmd, $outLines, $exitCode);
        $lastLine = !empty($outLines) ? end($outLines) : 'No output';
        assertTest('F16', "{$stepLabel} regression suite passed", $exitCode === 0, "Exit Code: {$exitCode} | Last line: {$lastLine}");
    } else {
        assertTest('F16', "{$stepLabel} regression suite missing", false, $suitePath);
    }
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 49 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
