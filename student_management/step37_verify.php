<?php
/**
 * Step 37 Verification Suite — Homework Review & Grading Controller (homework_review.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full HomeworkService delegation, session lock view extraction,
 * PHP syntax lint, rate limiting, security gates, CSV export, and protected certified modules.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(60);

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $desc, bool $cond, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($cond) {
        $passed++;
        $results[] = "[PASS] $desc" . ($detail ? " — $detail" : '');
    } else {
        $failed++;
        $results[] = "[FAIL] $desc" . ($detail ? " — $detail" : '');
    }
}

$BASE = __DIR__;
$phpBinary = PHP_BINARY;
if (empty($phpBinary) || !file_exists($phpBinary) || basename($phpBinary) === 'php-cgi.exe') {
    if (file_exists('c:/xampp/php/php.exe')) {
        $phpBinary = 'c:/xampp/php/php.exe';
    } elseif (file_exists('C:\\xampp\\php\\php.exe')) {
        $phpBinary = 'C:\\xampp\\php\\php.exe';
    } else {
        $phpBinary = 'php';
    }
}

echo "=== STEP 37: HOMEWORK REVIEW POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/homework_review.php";
$serviceFile     = dirname($BASE) . '/includes/HomeworkService.php';
$reviewView      = "$BASE/views/homework/submission_review.php";
$modalsView      = "$BASE/views/homework/review_modals.php";
$sessionLockView = "$BASE/views/homework/session_restricted_card.php";
$cssFile         = "$BASE/assets/css/homework_review.css";
$jsFile          = "$BASE/assets/js/homework_review.js";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$lockCode    = file_exists($sessionLockView) ? file_get_contents($sessionLockView) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: homework_review.php exists", file_exists($targetFile), 'Target homework review controller');
assertTest("F01: includes/HomeworkService.php exists", file_exists($serviceFile), 'HomeworkService domain service');
assertTest("F01: views/homework/submission_review.php exists", file_exists($reviewView), 'Submission review partial');
assertTest("F01: views/homework/review_modals.php exists", file_exists($modalsView), 'Review modals partial');
assertTest("F01: views/homework/session_restricted_card.php exists", file_exists($sessionLockView), 'Session lock card partial');
assertTest("F01: assets/css/homework_review.css exists", file_exists($cssFile), 'CSS stylesheet');
assertTest("F01: assets/js/homework_review.js exists", file_exists($jsFile), 'JavaScript module');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Service Delegation
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Service Delegation ---\n";
$lineCount = substr_count($content, "\n") + 1;

assertTest("F02: homework_review.php reduced below 125 lines", $lineCount <= 125, "Actual: $lineCount lines (was 277)");
assertTest("F02: Controller delegates grading actions to HomeworkService::handleGradingAction", strpos($content, "->handleGradingAction(") !== false, 'handleGradingAction delegated');
assertTest("F02: Controller delegates CSV export to HomeworkService::exportSubmissionsCsv", strpos($content, "->exportSubmissionsCsv(") !== false, 'exportSubmissionsCsv delegated');
assertTest("F02: Controller delegates PDF formatting to HomeworkService::formatSubmissionsPdfData", strpos($content, "->formatSubmissionsPdfData(") !== false, 'formatSubmissionsPdfData delegated');
assertTest("F02: Session restricted partial included in controller", strpos($content, "session_restricted_card.php") !== false, 'session_restricted_card partial included');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile      => 'homework_review.php',
    $serviceFile     => 'includes/HomeworkService.php',
    $reviewView      => 'views/homework/submission_review.php',
    $modalsView      => 'views/homework/review_modals.php',
    $sessionLockView => 'views/homework/session_restricted_card.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Security & Access Control Gates
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security & Access Control Gates ---\n";
assertTest("F04: User login required gate", strpos($content, "empty(\$_SESSION['user_id'])") !== false, 'Login redirect');
assertTest("F04: Student role block and redirect", strpos($content, "'student'") !== false && strpos($content, "student_portal.php") !== false, 'Student role gate');
assertTest("F04: Institution approval gate requireInstitutionApproval()", strpos($content, 'requireInstitutionApproval($conn') !== false, 'Institution gate');
assertTest("F04: Homework ID parameter validation", strpos($content, "\$hw_id = intval(\$_GET['id'] ?? 0)") !== false, 'ID validation');
assertTest("F04: Permission check for homework module", strpos($content, "!checkPermission('homework')") !== false, 'Homework permission check');
assertTest("F04: Technology/program restriction check", strpos($content, "\$is_restricted_role && \$user_tech_id > 0 && intval(\$hw['technology_id']) !== \$user_tech_id") !== false, 'Technology scope check');
assertTest("F04: Creator / Administrator check", strpos($content, "!\$is_admin && intval(\$hw['created_by']) !== \$user_id") !== false, 'Creator authorization check');
assertTest("F04: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF check');

// ─────────────────────────────────────────────────────────────
// F05 — Service Layer Method Declarations
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Layer Method Declarations ---\n";
assertTest("F05: Method exportSubmissionsCsv declared in HomeworkService", strpos($serviceCode, 'function exportSubmissionsCsv(') !== false, 'exportSubmissionsCsv declared');
assertTest("F05: Method formatSubmissionsPdfData declared in HomeworkService", strpos($serviceCode, 'function formatSubmissionsPdfData(') !== false, 'formatSubmissionsPdfData declared');
assertTest("F05: Method handleGradingAction declared in HomeworkService", strpos($serviceCode, 'function handleGradingAction(') !== false, 'handleGradingAction declared');
assertTest("F05: Rate limiting in handleGradingAction", strpos($serviceCode, "'grade_homework'") !== false && strpos($serviceCode, "'bulk_grade_homework'") !== false, 'Rate limit keys');
assertTest("F05: CSV formula injection protection in exportSubmissionsCsv", strpos($serviceCode, "preg_match('/^[=\\+\\-@]/', (string)\$v)") !== false, 'CSV formula protection');

// ─────────────────────────────────────────────────────────────
// F06 — Academic Session Restriction Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F06: Academic Session Restriction Contracts ---\n";
assertTest("F06: Session mismatch lock check in controller", strpos($content, "\$active_session_id > 0 && !empty(\$hw['session_id']) && intval(\$hw['session_id']) !== \$active_session_id") !== false, 'Session mismatch check');
assertTest("F06: Academic Session Restricted in session_restricted_card.php", strpos($lockCode, 'Academic Session Restricted') !== false, 'Session lock card partial');

// ─────────────────────────────────────────────────────────────
// F07 — View Partials & Client Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F07: View Partials & Client Invariants ---\n";
assertTest("F07: Includes submission_review.php partial", strpos($content, "include('views/homework/submission_review.php')") !== false, 'submission_review view');
assertTest("F07: Includes review_modals.php partial", strpos($content, "include('views/homework/review_modals.php')") !== false, 'review_modals view');
assertTest("F07: Calls window.initHomeworkReview", strpos($content, 'window.initHomeworkReview({') !== false, 'initHomeworkReview caller');
assertTest("F07: Passes submissionsPdfData to client", strpos($content, 'submissionsPdfData:') !== false, 'PDF payload passed');

// ─────────────────────────────────────────────────────────────
// F08 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F08: Frontend Consumers Invariants ---\n";
assertTest("F08: homework_review.js consumes homework_review.php", file_exists($jsFile) && strpos(file_get_contents($jsFile), 'homework_review.php') !== false, 'homework_review.js caller');
$tablePartial = "$BASE/views/homework/table.php";
assertTest("F08: views/homework/table.php links to homework_review.php", file_exists($tablePartial) && strpos(file_get_contents($tablePartial), 'homework_review.php') !== false, 'table.php link');

// ─────────────────────────────────────────────────────────────
// F09 — Protected Certified Modules (Steps 19–36)
// ─────────────────────────────────────────────────────────────
echo "--- F09: Protected Certified Modules ---\n";
$protectedFiles = [
    "$BASE/print_bulk_challans.php"              => 'Bulk Print Challans Controller (Step 36)',
    "$BASE/views/fees/bulk_challans_print_layout.php" => 'Bulk Challans Print Layout (Step 36)',
    "$BASE/api/global_search.php"               => 'Global Search API (Step 35)',
    "$BASE/library_report_export.php"           => 'Library Report Export (Step 34)',
    "$BASE/system_backups.php"                  => 'System Backups Controller (Step 33)',
    "$BASE/performance_export.php"              => 'Performance Export Engine (Step 32)',
    "$BASE/settings/role_management.php"        => 'Role Management Controller (Step 31)',
    "$BASE/settings/save_role_ajax.php"         => 'Save Role AJAX (Step 31)',
    "$BASE/session_manager_ajax.php"             => 'Session Manager AJAX (Step 30)',
    "$BASE/performance_ajax.php"                => 'Performance AJAX Dispatcher (Step 29)',
    "$BASE/settings/module_management.php"      => 'Module Management Controller (Step 28)',
    "$BASE/attendance_ajax.php"                 => 'Attendance AJAX Dispatcher (Step 27)',
    "$BASE/staff_library.php"                   => 'Staff Library Portal (Step 26)',
    "$BASE/fees.php"                            => 'Fees Controller (Step 25)',
    "$BASE/fee_reports.php"                     => 'Fee Reports Controller (Step 24)',
    "$BASE/student_admissions.php"              => 'Student Admissions Controller (Step 20)',
    "$BASE/students.php"                        => 'Students Directory Controller (Step 19)',
    dirname($BASE) . '/includes/FeeService.php'       => 'FeeService Domain Service (Step 25 & 36)',
    dirname($BASE) . '/includes/GlobalSearchService.php'=> 'GlobalSearchService Domain Service (Step 35)',
    dirname($BASE) . '/includes/LibraryService.php'    => 'LibraryService Domain Service (Step 26 & 34)',
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29 & 32)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F09: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 37 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 37 Certified)" : "❌ FAILURES DETECTED") . "\n";
echo "=============================================================\n";

if ($failed > 0) {
    echo "\nFailed tests:\n";
    foreach ($results as $r) {
        if (strpos($r, '[FAIL]') === 0) {
            echo "  $r\n";
        }
    }
    exit(1);
}
exit(0);
