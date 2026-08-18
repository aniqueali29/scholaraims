<?php
/**
 * Step 43 Verification Suite — Admin Student Modal (admin_view_student_modal.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (57 lines, was 207 lines), zero raw SQL,
 * view layout extraction (views/students/profile_modal/modal_layout.php),
 * complete StudentService delegation (getStudent360Profile),
 * PHP syntax lint, security gates, DOM/Chart.js invariants, and protected certified modules (Steps 19–42).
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

echo "=== STEP 43: ADMIN STUDENT MODAL POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/admin_view_student_modal.php";
$serviceFile     = dirname($BASE) . '/includes/StudentService.php';
$studentsJs      = "$BASE/assets/js/students.js";
$modalDir        = "$BASE/views/students/profile_modal";
$layoutPartial   = "$modalDir/modal_layout.php";
$headerSummary   = "$modalDir/header_summary.php";
$tabOverview     = "$modalDir/tab_overview.php";
$tabAttendance   = "$modalDir/tab_attendance.php";
$tabPerformance  = "$modalDir/tab_performance.php";
$tabHomework     = "$modalDir/tab_homework.php";
$tabFees         = "$modalDir/tab_fees.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($layoutPartial) ? file_get_contents($layoutPartial) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: admin_view_student_modal.php exists", file_exists($targetFile), 'Target Student Modal controller');
assertTest("F01: includes/StudentService.php exists", file_exists($serviceFile), 'StudentService domain service');
assertTest("F01: profile_modal/modal_layout.php exists", file_exists($layoutPartial), 'Extracted modal layout');
assertTest("F01: assets/js/students.js exists", file_exists($studentsJs), 'Client students script');
assertTest("F01: profile_modal/header_summary.php exists", file_exists($headerSummary), 'Header summary partial');
assertTest("F01: profile_modal/tab_overview.php exists", file_exists($tabOverview), 'Overview tab partial');
assertTest("F01: profile_modal/tab_attendance.php exists", file_exists($tabAttendance), 'Attendance tab partial');
assertTest("F01: profile_modal/tab_performance.php exists", file_exists($tabPerformance), 'Performance tab partial');
assertTest("F01: profile_modal/tab_homework.php exists", file_exists($tabHomework), 'Homework tab partial');
assertTest("F01: profile_modal/tab_fees.php exists", file_exists($tabFees), 'Fees tab partial');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
$byteSize  = strlen($content);

assertTest("F02: admin_view_student_modal.php reduced to <= 65 lines", $lineCount <= 65, "Actual: $lineCount lines (was 207)");
assertTest("F02: Zero raw SQL queries in controller", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');
assertTest("F02: Controller delegates layout rendering to modal_layout.php", strpos($content, "require __DIR__ . '/views/students/profile_modal/modal_layout.php';") !== false, 'Layout delegated');
assertTest("F02: Controller delegates data aggregation to StudentService::getStudent360Profile", strpos($content, '->getStudent360Profile($student_id)') !== false, 'getStudent360Profile delegated');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile     => 'admin_view_student_modal.php',
    $serviceFile    => 'includes/StudentService.php',
    $layoutPartial  => 'profile_modal/modal_layout.php',
    $headerSummary  => 'profile_modal/header_summary.php',
    $tabOverview    => 'profile_modal/tab_overview.php',
    $tabAttendance  => 'profile_modal/tab_attendance.php',
    $tabPerformance => 'profile_modal/tab_performance.php',
    $tabHomework    => 'profile_modal/tab_homework.php',
    $tabFees        => 'profile_modal/tab_fees.php',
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
assertTest("F04: Authentication session check (!isset(\$_SESSION['user_id']))", strpos($content, "!isset(\$_SESSION['user_id'])") !== false, 'Auth check');
assertTest("F04: Permission check checkPermission('students')", strpos($content, "checkPermission('students')") !== false, 'Permission check');
assertTest("F04: Institution approval check requireInstitutionApproval", strpos($content, 'requireInstitutionApproval($conn') !== false, 'Institution check');
assertTest("F04: Student ID parameter check (\$student_id <= 0)", strpos($content, '$student_id <= 0') !== false, 'Student ID check');
assertTest("F04: Anti-caching headers configured", strpos($content, 'no-store, no-cache, must-revalidate') !== false, 'No-cache headers');

// ─────────────────────────────────────────────────────────────
// F05 — Service Layer Method Declarations
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Layer Method Declarations ---\n";
assertTest("F05: StudentService declares getStudent360Profile()", strpos($serviceCode, 'function getStudent360Profile(') !== false, 'getStudent360Profile method');

// ─────────────────────────────────────────────────────────────
// F06 — View Layout DOM, Charts & JavaScript Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F06: View Layout DOM, Charts & JavaScript Contracts ---\n";
assertTest("F06: Layout includes header summary partial", strpos($layoutCode, "require __DIR__ . '/header_summary.php';") !== false, 'Header summary require');
assertTest("F06: Layout includes overview tab partial", strpos($layoutCode, "require __DIR__ . '/tab_overview.php';") !== false, 'Overview tab require');
assertTest("F06: Layout includes attendance tab partial", strpos($layoutCode, "require __DIR__ . '/tab_attendance.php';") !== false, 'Attendance tab require');
assertTest("F06: Layout includes performance tab partial", strpos($layoutCode, "require __DIR__ . '/tab_performance.php';") !== false, 'Performance tab require');
assertTest("F06: Layout includes homework & fees tab partials", strpos($layoutCode, "require __DIR__ . '/tab_homework.php';") !== false && strpos($layoutCode, "require __DIR__ . '/tab_fees.php';") !== false, 'Homework & fees tabs');
assertTest("F06: Layout initializes attendanceChart_v2 doughnut chart", strpos($layoutCode, 'attendanceChart_v2') !== false, 'Attendance doughnut chart');
assertTest("F06: Layout initializes performanceChart_v2 bar chart", strpos($layoutCode, 'performanceChart_v2') !== false, 'Performance bar chart');
assertTest("F06: Print trigger attribute data-student-modal-action=\"print\"", strpos($layoutCode, 'data-student-modal-action="print"') !== false, 'Print button trigger');
assertTest("F06: CSP nonce on style and script tags in layout", strpos($layoutCode, 'CSP_NONCE') !== false, 'CSP Nonce');

// ─────────────────────────────────────────────────────────────
// F07 — Protected Certified Modules (Steps 19–42)
// ─────────────────────────────────────────────────────────────
echo "--- F07: Protected Certified Modules ---\n";
$protectedFiles = [
    "$BASE/timetables.php"                      => 'Timetables Controller (Step 42)',
    "$BASE/views/timetables/timetable_layout.php" => 'Timetable Layout (Step 42)',
    "$BASE/sms_worker.php"                      => 'SMS Queue Worker (Step 41)',
    "$BASE/student_profile.php"                 => 'Student Profile Controller (Step 40)',
    "$BASE/views/student_profile/profile_form_layout.php" => 'Student Profile Form Layout (Step 40)',
    "$BASE/attendance_export.php"               => 'Attendance Export Controller (Step 39)',
    "$BASE/views/attendance/export_print_layout.php" => 'Attendance Export Print Layout (Step 39)',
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
    dirname($BASE) . '/includes/TimetableService.php' => 'TimetableService Domain Service (Step 42)',
    dirname($BASE) . '/includes/SmsService.php'       => 'SmsService Domain Service (Step 41)',
    dirname($BASE) . '/includes/StudentPortalService.php'=> 'StudentPortalService Domain Service (Step 40)',
    dirname($BASE) . '/includes/AttendanceService.php' => 'AttendanceService Domain Service (Step 27 & 39)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29, 32, 38)',
    dirname($BASE) . '/includes/HomeworkService.php'   => 'HomeworkService Domain Service (Step 37)',
    dirname($BASE) . '/includes/FeeService.php'       => 'FeeService Domain Service (Step 25 & 36)',
    dirname($BASE) . '/includes/GlobalSearchService.php'=> 'GlobalSearchService Domain Service (Step 35)',
    dirname($BASE) . '/includes/LibraryService.php'    => 'LibraryService Domain Service (Step 26 & 34)',
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F07: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 43 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 43 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
