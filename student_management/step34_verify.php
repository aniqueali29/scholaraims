<?php
/**
 * Step 34 Verification Suite — Library Analytical Report & Export Engine (library_report_export.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full LibraryService delegation, zero raw SQL in controller,
 * view partial extraction, PHP syntax lint, prepared statement query safety, and protected certified modules.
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

echo "=== STEP 34: LIBRARY REPORT EXPORT POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/library_report_export.php";
$serviceFile = dirname($BASE) . '/includes/LibraryService.php';
$printView   = "$BASE/views/library/report_print_layout.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$viewCode    = file_exists($printView) ? file_get_contents($printView) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: library_report_export.php exists", file_exists($targetFile), 'Target export controller');
assertTest("F01: includes/LibraryService.php exists", file_exists($serviceFile), 'Library domain service');
assertTest("F01: views/library/report_print_layout.php exists", file_exists($printView), 'Print / PDF view partial');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;

assertTest("F02: library_report_export.php reduced below 45 lines", $lineCount <= 45, "Actual: $lineCount lines (was 338)");
assertTest("F02: Zero raw SQL queries in library_report_export.php", strpos($content, 'SELECT') === false && strpos($content, 'FROM') === false, 'Zero raw SQL in controller');
assertTest("F02: LibraryService required in controller", strpos($content, 'LibraryService.php') !== false, 'Service required');
assertTest("F02: Export print layout included in controller", strpos($content, 'report_print_layout.php') !== false, 'Print view included');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'library_report_export.php',
    $serviceFile => 'includes/LibraryService.php',
    $printView   => 'views/library/report_print_layout.php',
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
assertTest("F04: User login and role authorization check", strpos($content, "(\$_SESSION['role'] !== 'Admin' && !checkPermission('library'))") !== false, 'Role and permission gate');
assertTest("F04: POST request method requirement", strpos($content, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'POST method check');
assertTest("F04: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF validation');
assertTest("F04: Institution approval gate requireInstitutionApproval()", strpos($content, 'requireInstitutionApproval($conn)') !== false, 'Institution gate');

// ─────────────────────────────────────────────────────────────
// F05 — Service Method Declarations & Delegation
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Method Declarations & Delegation ---\n";
assertTest("F05: Controller delegates to LibraryService::getAnalyticalReportData", strpos($content, 'LibraryService::getAnalyticalReportData') !== false, 'getAnalyticalReportData call');
assertTest("F05: Method getAnalyticalReportData declared in LibraryService", strpos($serviceCode, 'function getAnalyticalReportData') !== false, 'getAnalyticalReportData declared');

// ─────────────────────────────────────────────────────────────
// F06 — Prepared Statement Safety & Query Contracts in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: Prepared Statement Safety & Query Contracts in Service ---\n";
assertTest("F06: Total books prepared query in service", strpos($serviceCode, 'SELECT SUM(total_qty) as t FROM library_books WHERE institution_id = ?') !== false, 'Total books query');
assertTest("F06: Active loans prepared query in service", strpos($serviceCode, "SELECT COUNT(*) as c FROM library_transactions WHERE institution_id = ? AND status = 'issued'") !== false, 'Active loans query');
assertTest("F06: Overdue books prepared query in service", strpos($serviceCode, 't.due_date < ?') !== false || strpos($serviceCode, 'due_date < ?') !== false, 'Overdue books query');
assertTest("F06: Total fines prepared query in service", strpos($serviceCode, 'SELECT SUM(fine_amount + lost_penalty_fee) as f FROM library_transactions WHERE institution_id = ?') !== false, 'Total fines query');
assertTest("F06: Overdue list prepared query with polymorphic borrower join", strpos($serviceCode, 'LEFT JOIN students s') !== false && strpos($serviceCode, 'LEFT JOIN users u') !== false, 'Overdue list query');
assertTest("F06: Top 10 books prepared query in service", strpos($serviceCode, 'ORDER BY borrows DESC') !== false && strpos($serviceCode, 'LIMIT 10') !== false, 'Top books query');
assertTest("F06: Active loans prepared query in service", strpos($serviceCode, 't.due_date >= ?') !== false || strpos($serviceCode, 'due_date >= ?') !== false, 'Active loans query');
assertTest("F06: Recent transactions prepared query in service", strpos($serviceCode, 'ORDER BY t.id DESC') !== false, 'Recent transactions query');


// ─────────────────────────────────────────────────────────────
// F07 — Print Layout HTML & View Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F07: Print Layout HTML & View Contracts ---\n";
assertTest("F07: Document title tag with institution name in view", strpos($viewCode, '<title>Library Analytical Report') !== false, 'Title tag');
assertTest("F07: Print styling in @media print block in view", strpos($viewCode, '@media print') !== false && strpos($viewCode, '.no-print') !== false, 'Print styles');
assertTest("F07: Action controls banner (Print / Close buttons) in view", strpos($viewCode, 'id="btnPrintReport"') !== false && strpos($viewCode, 'id="btnCloseReport"') !== false, 'Action controls');
assertTest("F07: KPI grid boxes rendered in view", strpos($viewCode, '<div class="kpi-grid">') !== false, 'KPI grid');
assertTest("F07: Auto-print and print button event listeners in view", strpos($viewCode, 'window.print()') !== false && strpos($viewCode, 'window.close()') !== false, 'Print JS handlers');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–33)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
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
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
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
echo "STEP 34 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 34 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
