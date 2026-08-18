<?php
/**
 * Step 39 Verification Suite — Attendance Export Engine (attendance_export.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (63 lines, 0 raw SQL), full AttendanceService delegation,
 * printable HTML layout view extraction, PHP syntax lint, CSV streaming with formula protection,
 * print toolbar contracts, and protected certified modules (Steps 19–38).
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

echo "=== STEP 39: ATTENDANCE EXPORT POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/attendance_export.php";
$serviceFile = dirname($BASE) . '/includes/AttendanceService.php';
$viewLayout  = "$BASE/views/attendance/export_print_layout.php";
$jsCaller    = "$BASE/assets/js/attendance_records.js";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($viewLayout) ? file_get_contents($viewLayout) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: attendance_export.php exists", file_exists($targetFile), 'Target attendance export controller');
assertTest("F01: includes/AttendanceService.php exists", file_exists($serviceFile), 'AttendanceService domain service');
assertTest("F01: views/attendance/export_print_layout.php exists", file_exists($viewLayout), 'Attendance print layout partial');
assertTest("F01: assets/js/attendance_records.js exists", file_exists($jsCaller), 'Frontend attendance records JS');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: attendance_export.php reduced below 65 lines", $lineCount <= 65, "Actual: $lineCount lines (was 246)");
assertTest("F02: Controller delegates to AttendanceService::getAttendanceExportData", strpos($content, '->getAttendanceExportData(') !== false, 'getAttendanceExportData delegated');
assertTest("F02: Controller delegates to AttendanceService::exportAttendanceCsv", strpos($content, '->exportAttendanceCsv(') !== false, 'exportAttendanceCsv delegated');
assertTest("F02: Controller includes views/attendance/export_print_layout.php", strpos($content, 'views/attendance/export_print_layout.php') !== false, 'layout partial included');
assertTest("F02: Zero raw SQL queries in controller", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'attendance_export.php',
    $serviceFile => 'includes/AttendanceService.php',
    $viewLayout  => 'views/attendance/export_print_layout.php',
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
assertTest("F04: Authentication check present (user_id & email)", strpos($content, "empty(\$_SESSION['user_id']) || empty(\$_SESSION['email'])") !== false, 'Auth check');
assertTest("F04: Institution approval gate requireInstitutionApproval()", strpos($content, 'requireInstitutionApproval($conn') !== false, 'Institution approval');
assertTest("F04: Permission check for attendance module", strpos($content, "!checkPermission('attendance')") !== false, 'Permission check');
assertTest("F04: HTTP POST method enforcement", strpos($content, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'POST method check');
assertTest("F04: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF check');
assertTest("F04: Format validation (csv or pdf only)", strpos($content, "!in_array(\$format, ['csv', 'pdf'], true)") !== false, 'Format whitelist');

// ─────────────────────────────────────────────────────────────
// F05 — Service Layer Method Declarations & Queries
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Layer Method Declarations & Queries ---\n";
assertTest("F05: Method getAttendanceExportData declared in AttendanceService", strpos($serviceCode, 'function getAttendanceExportData(') !== false, 'getAttendanceExportData declared');
assertTest("F05: Method exportAttendanceCsv declared in AttendanceService", strpos($serviceCode, 'function exportAttendanceCsv(') !== false, 'exportAttendanceCsv declared');
assertTest("F05: Method sanitizeExportCell declared in AttendanceService", strpos($serviceCode, 'function sanitizeExportCell(') !== false, 'sanitizeExportCell declared');
assertTest("F05: Dynamic attendance export query in service", strpos($serviceCode, 'FROM attendance a') !== false && strpos($serviceCode, 'JOIN students s ON a.student_id = s.id') !== false, 'Attendance export query in service');
assertTest("F05: Tenant isolation in service query (institution_id)", strpos($serviceCode, 'a.institution_id = ?') !== false, 'Tenant isolation in service');
assertTest("F05: Date range filter in service query", strpos($serviceCode, 'a.date BETWEEN ? AND ?') !== false, 'Date range filter in service');
assertTest("F05: Student header info query in service", strpos($serviceCode, 'SELECT name, roll_no FROM students WHERE id = ?') !== false, 'Student header query in service');
assertTest("F05: Formula injection protection in sanitizeExportCell", strpos($serviceCode, "preg_match('/^[=+\\-@]/', \$value)") !== false, 'Formula sanitization in service');

// ─────────────────────────────────────────────────────────────
// F06 — View Partial Layout & DOM Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F06: View Partial Layout & DOM Invariants ---\n";
assertTest("F06: Printable HTML title present in layout", strpos($layoutCode, 'Attendance Export -') !== false, 'HTML title');
assertTest("F06: Print trigger window.print() present in layout", strpos($layoutCode, 'window.print()') !== false, 'Print trigger');
assertTest("F06: Toolbar buttons data-export-action present in layout", strpos($layoutCode, 'data-export-action="print"') !== false && strpos($layoutCode, 'data-export-action="close"') !== false, 'Toolbar buttons');
assertTest("F06: Data table status badges present in layout", strpos($layoutCode, 'status-present') !== false && strpos($layoutCode, 'status-absent') !== false, 'Status badges');

// ─────────────────────────────────────────────────────────────
// F07 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F07: Frontend Consumers Invariants ---\n";
assertTest("F07: attendance_records.js routes export to attendance_export.php", file_exists($jsCaller) && strpos(file_get_contents($jsCaller), 'attendance_export.php') !== false, 'attendance_records.js caller');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–38)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
    "$BASE/student_performance.php"              => 'Student Performance Controller (Step 38)',
    "$BASE/views/performance/student_performance_layout.php" => 'Student Performance Layout (Step 38)',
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
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29, 32, 38)',
    dirname($BASE) . '/includes/HomeworkService.php'   => 'HomeworkService Domain Service (Step 37)',
    dirname($BASE) . '/includes/FeeService.php'       => 'FeeService Domain Service (Step 25 & 36)',
    dirname($BASE) . '/includes/GlobalSearchService.php'=> 'GlobalSearchService Domain Service (Step 35)',
    dirname($BASE) . '/includes/LibraryService.php'    => 'LibraryService Domain Service (Step 26 & 34)',
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/AttendanceService.php' => 'AttendanceService Domain Service (Step 27)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 39 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 39 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
