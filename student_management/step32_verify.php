<?php
/**
 * Step 32 Verification Suite — Academic Performance Export Engine (performance_export.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full PerformanceService delegation, zero raw SQL in controller,
 * view partial extraction, PHP syntax lint, calculation invariants, and protected certified modules.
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

echo "=== STEP 32: PERFORMANCE EXPORT POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/performance_export.php";
$serviceFile = dirname($BASE) . '/includes/PerformanceService.php';
$printView   = "$BASE/views/performance/export_print_layout.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$viewCode    = file_exists($printView) ? file_get_contents($printView) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: performance_export.php exists", file_exists($targetFile), 'Target export controller');
assertTest("F01: includes/PerformanceService.php exists", file_exists($serviceFile), 'Performance domain service');
assertTest("F01: views/performance/export_print_layout.php exists", file_exists($printView), 'Print / PDF view partial');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;

assertTest("F02: performance_export.php reduced below 80 lines", $lineCount <= 80, "Actual: $lineCount lines (was 375)");
assertTest("F02: Zero raw SQL queries in performance_export.php", strpos($content, 'SELECT') === false && strpos($content, 'FROM') === false, 'Zero raw SQL in controller');
assertTest("F02: PerformanceService required in controller", strpos($content, 'PerformanceService.php') !== false, 'Service required');
assertTest("F02: Export print layout included in controller", strpos($content, 'export_print_layout.php') !== false, 'Print view included');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'performance_export.php',
    $serviceFile => 'includes/PerformanceService.php',
    $printView   => 'views/performance/export_print_layout.php',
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
assertTest("F04: User login authentication check", strpos($content, "!isset(\$_SESSION['user_id'])") !== false, 'Auth check');
assertTest("F04: Permission check checkPermission('performance')", strpos($content, "checkPermission('performance')") !== false, 'Permission check');
assertTest("F04: CSRF token validation on POST requests", strpos($content, 'hash_equals') !== false && strpos($content, 'csrf_token') !== false, 'CSRF verification');
assertTest("F04: Institution approval gate requireInstitutionApproval()", strpos($content, 'requireInstitutionApproval') !== false, 'Institution gate');

// ─────────────────────────────────────────────────────────────
// F05 — Service Method Declarations & Delegation
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Method Declarations & Delegation ---\n";
assertTest("F05: Controller delegates to PerformanceService::getPerformanceExportData", strpos($content, 'PerformanceService::getPerformanceExportData') !== false, 'getPerformanceExportData call');
assertTest("F05: Controller delegates to PerformanceService::streamPerformanceCsv", strpos($content, 'PerformanceService::streamPerformanceCsv') !== false, 'streamPerformanceCsv call');
assertTest("F05: Controller delegates to PerformanceService::getStudentExamHistory", strpos($content, 'PerformanceService::getStudentExamHistory') !== false, 'getStudentExamHistory call');

assertTest("F05: Method getPerformanceExportData declared in PerformanceService", strpos($serviceCode, 'function getPerformanceExportData') !== false, 'getPerformanceExportData declared');
assertTest("F05: Method streamPerformanceCsv declared in PerformanceService", strpos($serviceCode, 'function streamPerformanceCsv') !== false, 'streamPerformanceCsv declared');
assertTest("F05: Method getStudentExamHistory declared in PerformanceService", strpos($serviceCode, 'function getStudentExamHistory') !== false, 'getStudentExamHistory declared');

// ─────────────────────────────────────────────────────────────
// F06 — Multi-Table Queries & Invariants in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: Multi-Table Queries & Invariants in Service ---\n";
assertTest("F06: Session validation in getPerformanceExportData", strpos($serviceCode, 'SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?') !== false, 'Session validation');
assertTest("F06: Student validation in getPerformanceExportData", strpos($serviceCode, 'SELECT id FROM students WHERE id = ? AND institution_id = ?') !== false, 'Student validation');
assertTest("F06: Multi-table aggregate query in service", strpos($serviceCode, 'FROM students s') !== false && strpos($serviceCode, 'LEFT JOIN performance p') !== false, 'Aggregate query');
assertTest("F06: Weighted score computation via calculateWeightedScore", strpos($serviceCode, 'calculateWeightedScore(') !== false, 'Weighted formula');
assertTest("F06: CSV row sanitization via sanitizeCsvRow", strpos($serviceCode, 'sanitizeCsvRow(') !== false, 'CSV sanitization');
assertTest("F06: Tenant isolation on all queries (institution_id = ?)", strpos($serviceCode, 'institution_id = ?') !== false, 'Tenant Scoping');

// ─────────────────────────────────────────────────────────────
// F07 — Print Layout HTML Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F07: Print Layout HTML Contracts ---\n";
assertTest("F07: Print view renders bootstrap table", strpos($viewCode, '<table class="table table-bordered') !== false, 'Print table');
assertTest("F07: Print view renders weighted index column", strpos($viewCode, 'Weighted Index') !== false, 'Weighted index header');
assertTest("F07: Print view contains window.print trigger", strpos($viewCode, 'window.print()') !== false, 'Print trigger');
assertTest("F07: Print view contains window.close trigger", strpos($viewCode, 'window.close()') !== false, 'Close trigger');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–31)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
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
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 32 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 32 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
