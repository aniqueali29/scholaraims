<?php
/**
 * Step 42 Verification Suite — Institutional Timetable Controller (timetables.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (110 lines, was 208 lines), zero raw SQL,
 * view layout extraction (views/timetables/timetable_layout.php),
 * complete TimetableService delegation (getTimetableDashboardData + 7 AJAX actions),
 * PHP syntax lint, security gates, DOM/JS invariants, and protected certified modules (Steps 19–41).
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

echo "=== STEP 42: TIMETABLES CONTROLLER POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/timetables.php";
$serviceFile     = dirname($BASE) . '/includes/TimetableService.php';
$layoutPartial   = "$BASE/views/timetables/timetable_layout.php";
$jsFile          = "$BASE/assets/js/timetables.js";
$cssFile         = "$BASE/assets/css/timetables.css";
$filterPartial   = "$BASE/views/timetables/filters.php";
$availPartial    = "$BASE/views/timetables/availability_view.php";
$gridPartial     = "$BASE/views/timetables/grid_view.php";
$modalsPartial   = "$BASE/views/timetables/modals.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($layoutPartial) ? file_get_contents($layoutPartial) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: timetables.php exists", file_exists($targetFile), 'Target Timetables controller');
assertTest("F01: includes/TimetableService.php exists", file_exists($serviceFile), 'TimetableService domain service');
assertTest("F01: views/timetables/timetable_layout.php exists", file_exists($layoutPartial), 'Extracted layout partial');
assertTest("F01: assets/js/timetables.js exists", file_exists($jsFile), 'Client timetable script');
assertTest("F01: assets/css/timetables.css exists", file_exists($cssFile), 'Timetable stylesheet');
assertTest("F01: views/timetables/filters.php exists", file_exists($filterPartial), 'Filter partial');
assertTest("F01: views/timetables/availability_view.php exists", file_exists($availPartial), 'Availability view partial');
assertTest("F01: views/timetables/grid_view.php exists", file_exists($gridPartial), 'Grid view partial');
assertTest("F01: views/timetables/modals.php exists", file_exists($modalsPartial), 'Modals partial');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: timetables.php reduced to <= 115 lines", $lineCount <= 115, "Actual: $lineCount lines (was 208)");
assertTest("F02: Zero raw SQL queries in controller", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');
assertTest("F02: Controller delegates view rendering to timetable_layout.php", strpos($content, "include(__DIR__ . '/views/timetables/timetable_layout.php');") !== false, 'Layout delegated');
assertTest("F02: Controller delegates data preparation to getTimetableDashboardData", strpos($content, 'getTimetableDashboardData(') !== false, 'getTimetableDashboardData delegated');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile    => 'timetables.php',
    $serviceFile   => 'includes/TimetableService.php',
    $layoutPartial => 'views/timetables/timetable_layout.php',
    $filterPartial => 'views/timetables/filters.php',
    $availPartial  => 'views/timetables/availability_view.php',
    $gridPartial   => 'views/timetables/grid_view.php',
    $modalsPartial => 'views/timetables/modals.php',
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
assertTest("F04: Institution approval check requireInstitutionApproval", strpos($content, 'requireInstitutionApproval($conn') !== false, 'Institution check');
assertTest("F04: Permission check checkPermission('timetable')", strpos($content, "checkPermission('timetable')") !== false, 'Permission check');
assertTest("F04: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF check');

// ─────────────────────────────────────────────────────────────
// F05 — Service Delegation for All AJAX Actions
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Delegation for All AJAX Actions ---\n";
$actionMethods = [
    'get_sections'      => 'getSectionsForClass',
    'check_conflicts'   => 'checkSlotConflicts',
    'save_slot'         => 'saveSlot',
    'delete_slot'       => 'deleteSlot',
    'duplicate_slot'    => 'duplicateSlot',
    'copy_timetable'    => 'copyTimetable',
    'update_slot_drop'  => 'updateSlotDayOnDrop',
];
foreach ($actionMethods as $action => $method) {
    assertTest("F05: Action '$action' delegates to TimetableService::$method", strpos($content, "\$timetableService->$method(") !== false, "Method $method");
}

// ─────────────────────────────────────────────────────────────
// F06 — Service Layer Method Declarations
// ─────────────────────────────────────────────────────────────
echo "--- F06: Service Layer Method Declarations ---\n";
$serviceMethods = [
    'getTimetableDashboardData',
    'getFilterOptions',
    'getSectionsForClass',
    'checkSlotConflicts',
    'saveSlot',
    'deleteSlot',
    'duplicateSlot',
    'copyTimetable',
    'updateSlotDayOnDrop',
    'getAvailabilityHeatmap',
    'getClassTimetable',
    'getTeacherTimetable',
    'getPrintTimetableData'
];
foreach ($serviceMethods as $sm) {
    assertTest("F06: TimetableService declares function $sm()", strpos($serviceCode, "function $sm(") !== false, "Service method $sm");
}

// ─────────────────────────────────────────────────────────────
// F07 — View Layout DOM & JavaScript Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F07: View Layout DOM & JavaScript Invariants ---\n";
assertTest("F07: Layout includes filter partial", strpos($layoutCode, "include(__DIR__ . '/filters.php');") !== false, 'Filter partial in layout');
assertTest("F07: Layout includes availability & grid views conditionally", strpos($layoutCode, "include(__DIR__ . '/availability_view.php');") !== false && strpos($layoutCode, "include(__DIR__ . '/grid_view.php');") !== false, 'Conditional grid views');
assertTest("F07: Layout includes modals partial", strpos($layoutCode, "include(__DIR__ . '/modals.php');") !== false, 'Modals partial in layout');
assertTest("F07: Layout defines window.TIMETABLE_CONFIG with CSP nonce", strpos($layoutCode, 'window.TIMETABLE_CONFIG =') !== false && strpos($layoutCode, 'CSP_NONCE') !== false, 'TIMETABLE_CONFIG with nonce');
assertTest("F07: Layout loads assets/js/timetables.js", strpos($layoutCode, 'assets/js/timetables.js') !== false, 'timetables.js load');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–41)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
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
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 42 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 42 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
