<?php
/**
 * Step 40 Verification Suite — Student Profile Controller (student_profile.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (63 lines, 0 raw SQL), full StudentPortalService delegation,
 * profile form layout view extraction, PHP syntax lint, CSRF token validation,
 * dynamic avatar resolution ladder, and protected certified modules (Steps 19–39).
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

echo "=== STEP 40: STUDENT PROFILE POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/student_profile.php";
$serviceFile = dirname($BASE) . '/includes/StudentPortalService.php';
$viewLayout  = "$BASE/views/student_profile/profile_form_layout.php";
$jsCaller    = "$BASE/assets/js/student_profile.js";
$shellJs     = "$BASE/assets/js/student_portal_shell.js";
$navbarView  = "$BASE/views/student_portal/navbar.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($viewLayout) ? file_get_contents($viewLayout) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: student_profile.php exists", file_exists($targetFile), 'Target student profile controller');
assertTest("F01: includes/StudentPortalService.php exists", file_exists($serviceFile), 'StudentPortalService domain service');
assertTest("F01: views/student_profile/profile_form_layout.php exists", file_exists($viewLayout), 'Student profile form layout partial');
assertTest("F01: assets/js/student_profile.js exists", file_exists($jsCaller), 'Frontend student profile JS');
assertTest("F01: assets/js/student_portal_shell.js exists", file_exists($shellJs), 'Student portal shell JS router');
assertTest("F01: views/student_portal/navbar.php exists", file_exists($navbarView), 'Student portal navbar');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: student_profile.php reduced below 65 lines", $lineCount <= 65, "Actual: $lineCount lines (was 249)");
assertTest("F02: Controller delegates to StudentPortalService::getStudentProfile", strpos($content, '->getStudentProfile(') !== false, 'getStudentProfile delegated');
assertTest("F02: Controller delegates to StudentPortalService::handleStudentProfileUpdate", strpos($content, '->handleStudentProfileUpdate(') !== false, 'handleStudentProfileUpdate delegated');
assertTest("F02: Controller delegates to StudentPortalService::getStudentAvatarUrl", strpos($content, '->getStudentAvatarUrl(') !== false, 'getStudentAvatarUrl delegated');
assertTest("F02: Controller includes views/student_profile/profile_form_layout.php", strpos($content, 'views/student_profile/profile_form_layout.php') !== false, 'layout partial included');
assertTest("F02: Zero raw SQL queries in controller", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'student_profile.php',
    $serviceFile => 'includes/StudentPortalService.php',
    $viewLayout  => 'views/student_profile/profile_form_layout.php',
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
assertTest("F04: Student session helper gate getStudentIdForSession()", strpos($content, 'getStudentIdForSession($conn)') !== false, 'Student session helper');
assertTest("F04: Student ID access denied gate", strpos($content, 'Access Denied: Student Profile Not Found.') !== false, 'Student not found check');
assertTest("F04: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF check');
assertTest("F04: AJAX CSRF error handling present", strpos($content, "isset(\$_GET['ajax'])") !== false && strpos($content, 'Security Check Failed (CSRF)') !== false, 'AJAX CSRF JSON return');

// ─────────────────────────────────────────────────────────────
// F05 — Service Layer Method Declarations & Queries
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Layer Method Declarations & Queries ---\n";
assertTest("F05: Method getStudentProfile declared in StudentPortalService", strpos($serviceCode, 'function getStudentProfile(') !== false, 'getStudentProfile declared');
assertTest("F05: Method handleStudentProfileUpdate declared in StudentPortalService", strpos($serviceCode, 'function handleStudentProfileUpdate(') !== false, 'handleStudentProfileUpdate declared');
assertTest("F05: Method getStudentAvatarUrl declared in StudentPortalService", strpos($serviceCode, 'function getStudentAvatarUrl(') !== false, 'getStudentAvatarUrl declared');
assertTest("F05: User email JOIN in getStudentProfile query", strpos($serviceCode, 'LEFT JOIN users u ON s.username = u.username') !== false, 'User email join in service');
assertTest("F05: Tenant isolation in handleStudentProfileUpdate query", strpos($serviceCode, 'WHERE id = ? AND institution_id = ?') !== false, 'Tenant isolation in update query');

// ─────────────────────────────────────────────────────────────
// F06 — View Partial Layout & DOM Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F06: View Partial Layout & DOM Invariants ---\n";
assertTest("F06: Root wrapper class .student-profile-page in layout", strpos($layoutCode, 'class="student-profile-page"') !== false, 'Root wrapper');
assertTest("F06: Form ID #formStudentProfile in layout", strpos($layoutCode, 'id="formStudentProfile"') !== false, 'Profile form ID');
assertTest("F06: Hidden action update_profile in layout", strpos($layoutCode, 'name="action" value="update_profile"') !== false, 'Hidden action');
assertTest("F06: Toast notification element in layout", strpos($layoutCode, 'class="student-profile-toast') !== false, 'Toast container');
assertTest("F06: Script inclusion in layout", strpos($layoutCode, 'src="assets/js/student_profile.js"') !== false, 'Script tag');

// ─────────────────────────────────────────────────────────────
// F07 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F07: Frontend Consumers Invariants ---\n";
assertTest("F07: student_portal_shell.js routes to student_profile.php", file_exists($shellJs) && strpos(file_get_contents($shellJs), 'student_profile.php') !== false, 'Shell router');
assertTest("F07: navbar.php links to #student_profile.php", file_exists($navbarView) && strpos(file_get_contents($navbarView), '#student_profile.php') !== false, 'Navbar link');
assertTest("F07: student_profile.js submits to student_profile.php?ajax=1", file_exists($jsCaller) && strpos(file_get_contents($jsCaller), 'student_profile.php?ajax=1') !== false, 'Profile JS fetch caller');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–39)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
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
echo "STEP 40 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 40 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
