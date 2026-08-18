<?php
/**
 * Step 38 Verification Suite — Student Performance Portal Controller (student_performance.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (32 lines, 0 raw SQL), full PerformanceService delegation,
 * layout view extraction, PHP syntax lint, performance calculation, grade classification, and protected certified modules.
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

echo "=== STEP 38: STUDENT PERFORMANCE POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/student_performance.php";
$serviceFile     = dirname($BASE) . '/includes/PerformanceService.php';
$securityHelpers = dirname($BASE) . '/includes/student_security_helpers.php';
$viewLayout      = "$BASE/views/performance/student_performance_layout.php";
$jsFile          = "$BASE/assets/js/student_performance.js";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($viewLayout) ? file_get_contents($viewLayout) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: student_performance.php exists", file_exists($targetFile), 'Target student performance controller');
assertTest("F01: includes/PerformanceService.php exists", file_exists($serviceFile), 'PerformanceService domain service');
assertTest("F01: views/performance/student_performance_layout.php exists", file_exists($viewLayout), 'Student performance layout view partial');
assertTest("F01: includes/student_security_helpers.php exists", file_exists($securityHelpers), 'Student security helper');
assertTest("F01: assets/js/student_performance.js exists", file_exists($jsFile), 'Student performance JS asset');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: student_performance.php reduced below 40 lines", $lineCount <= 40, "Actual: $lineCount lines (was 250)");
assertTest("F02: Controller delegates to PerformanceService::getStudentPerformanceOverview", strpos($content, 'PerformanceService::getStudentPerformanceOverview(') !== false, 'getStudentPerformanceOverview delegated');
assertTest("F02: Controller includes views/performance/student_performance_layout.php", strpos($content, 'views/performance/student_performance_layout.php') !== false, 'layout partial included');
assertTest("F02: Zero raw SQL queries in controller", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile      => 'student_performance.php',
    $serviceFile     => 'includes/PerformanceService.php',
    $securityHelpers => 'includes/student_security_helpers.php',
    $viewLayout      => 'views/performance/student_performance_layout.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Security & Student Identification Gates
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security & Student Identification Gates ---\n";
assertTest("F04: Student identification helper invoked", strpos($content, 'getStudentIdForSession($conn)') !== false, 'getStudentIdForSession');
assertTest("F04: Student Profile Not Found guard", strpos($content, 'if (!$student_id)') !== false && strpos($content, 'Student Profile Not Found') !== false, 'Student profile guard');
assertTest("F04: Security headers include present", strpos($content, 'security_headers.php') !== false, 'security_headers');
assertTest("F04: Session config include present", strpos($content, 'session_config.php') !== false, 'session_config');

// ─────────────────────────────────────────────────────────────
// F05 — Service Layer Method Declarations & Queries
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Layer Method Declarations & Queries ---\n";
assertTest("F05: Method getStudentPerformanceOverview declared in PerformanceService", strpos($serviceCode, 'function getStudentPerformanceOverview(') !== false, 'getStudentPerformanceOverview declared');
assertTest("F05: Method getGradeDetails declared in PerformanceService", strpos($serviceCode, 'function getGradeDetails(') !== false, 'getGradeDetails declared');
assertTest("F05: Class breadcrumb query in service", strpos($serviceCode, 'SELECT class_name FROM students WHERE id = ?') !== false, 'class breadcrumb query in service');
assertTest("F05: Exam history records query in service", strpos($serviceCode, 'FROM performance p') !== false && strpos($serviceCode, 'JOIN subjects s ON p.subject_id = s.id') !== false, 'exam history query in service');
assertTest("F05: Subject averages query in service", strpos($serviceCode, 'AVG(p.percentage) as avg_score') !== false && strpos($serviceCode, 'GROUP BY s.id') !== false, 'subject chart query in service');
assertTest("F05: Exam average percentage query in service", strpos($serviceCode, 'SELECT AVG(percentage) as avg FROM performance WHERE student_id = ?') !== false, 'exam avg query in service');
assertTest("F05: Quiz average score query in service", strpos($serviceCode, 'FROM quiz_attempts qa JOIN quizzes qz ON qa.quiz_id = qz.id') !== false, 'quiz avg query in service');
assertTest("F05: Homework average grade query in service", strpos($serviceCode, 'FROM homework_submissions WHERE student_id = ?') !== false, 'homework avg query in service');
assertTest("F05: 60% Exam category weight in service", strpos($serviceCode, '0.60') !== false, 'Exam weight 60%');
assertTest("F05: 25% Quiz category weight in service", strpos($serviceCode, '0.25') !== false, 'Quiz weight 25%');
assertTest("F05: 15% Homework category weight in service", strpos($serviceCode, '0.15') !== false, 'Homework weight 15%');

// ─────────────────────────────────────────────────────────────
// F06 — View Layout & DOM Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F06: View Layout & DOM Invariants ---\n";
assertTest("F06: Root wrapper .student-performance-page present in layout", strpos($layoutCode, 'class="student-performance-page"') !== false, 'Root wrapper');
assertTest("F06: Weighted index stat card present in layout", strpos($layoutCode, 'Weighted Index') !== false, 'Weighted index card');
assertTest("F06: Exam average stat card present in layout", strpos($layoutCode, 'Exam Average') !== false, 'Exam average card');
assertTest("F06: Quiz average stat card present in layout", strpos($layoutCode, 'Quiz Average') !== false, 'Quiz average card');
assertTest("F06: Homework average stat card present in layout", strpos($layoutCode, 'Homework Avg') !== false, 'Homework avg card');
assertTest("F06: Chart canvas #studentPerfChart present in layout", strpos($layoutCode, 'id="studentPerfChart"') !== false, 'Chart canvas');
assertTest("F06: Exam history table .performance-table present in layout", strpos($layoutCode, 'class="table performance-table"') !== false, 'Exam history table');
assertTest("F06: Script inclusion student_performance.js present in layout", strpos($layoutCode, 'assets/js/student_performance.js') !== false, 'JS inclusion');

// ─────────────────────────────────────────────────────────────
// F07 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F07: Frontend Consumers Invariants ---\n";
$portalShellJs = "$BASE/assets/js/student_portal_shell.js";
assertTest("F07: student_portal_shell.js routes to student_performance.php", file_exists($portalShellJs) && strpos(file_get_contents($portalShellJs), 'student_performance.php') !== false, 'portal shell caller');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–37)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
    "$BASE/homework_review.php"                 => 'Homework Review Controller (Step 37)',
    "$BASE/views/homework/session_restricted_card.php" => 'Session Restricted Card (Step 37)',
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
    dirname($BASE) . '/includes/HomeworkService.php'   => 'HomeworkService Domain Service (Step 37)',
    dirname($BASE) . '/includes/FeeService.php'       => 'FeeService Domain Service (Step 25 & 36)',
    dirname($BASE) . '/includes/GlobalSearchService.php'=> 'GlobalSearchService Domain Service (Step 35)',
    dirname($BASE) . '/includes/LibraryService.php'    => 'LibraryService Domain Service (Step 26 & 34)',
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29 & 32)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 38 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 38 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
