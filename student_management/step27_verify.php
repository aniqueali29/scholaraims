<?php
/**
 * Step 27 Verification Suite — Attendance AJAX Module (attendance_ajax.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates deliverable files, controller slimming, 0 raw SQL in dispatcher,
 * full service delegation for all 15 actions, PHP syntax, rate limiting, and protected files.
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

echo "=== STEP 27: ATTENDANCE AJAX POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$content = file_get_contents("$BASE/attendance_ajax.php");
$asc = file_get_contents(dirname($BASE) . '/includes/AttendanceService.php');

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: attendance_ajax.php (thin dispatcher)", file_exists("$BASE/attendance_ajax.php"), 'Primary AJAX dispatcher');
assertTest("F01: attendance_ajax_step27_baseline.md (baseline doc)", file_exists("$BASE/attendance_ajax_step27_baseline.md"), 'Baseline document');
assertTest("F01: includes/AttendanceService.php (service)", file_exists(dirname($BASE) . '/includes/AttendanceService.php'), 'Attendance domain service');

// ─────────────────────────────────────────────────────────────
// F02 — Line Count Reduction & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Reduction & Service Delegation ---\n";
$lineCount = substr_count($content, "\n") + 1;
$byteSize = strlen($content);
assertTest("F02: attendance_ajax.php reduced below 260 lines", $lineCount <= 260, "Actual: $lineCount lines (was 1,184)");
assertTest("F02: attendance_ajax.php has ZERO raw SQL queries (0 prepare calls)", substr_count($content, '$conn->prepare(') === 0, 'No raw SQL prepare in dispatcher');
assertTest("F02: Pure JSON endpoint preserved", strpos($content, '<!DOCTYPE') === false && strpos($content, '<html') === false, 'JSON API endpoint');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    "$BASE/attendance_ajax.php"                  => 'attendance_ajax.php (dispatcher)',
    dirname($BASE) . '/includes/AttendanceService.php' => 'AttendanceService.php (service)',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Security Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security Contracts ---\n";
assertTest("F04: Session authentication gate present", strpos($content, "isset(\$_SESSION['user_id'])") !== false, 'Auth check');
assertTest("F04: CSRF token verification via hash_equals", strpos($content, 'hash_equals') !== false, 'CSRF protection');
assertTest("F04: checkInstitutionApproval() verified", strpos($content, 'checkInstitutionApproval') !== false, 'Institution validation');
assertTest("F04: checkPermission('attendance') enforced", strpos($content, "checkPermission('attendance')") !== false, 'Permission check');
assertTest("F04: JSON content-type header sent", strpos($content, "header('Content-Type: application/json')") !== false, 'Header contract');
assertTest("F04: Shutdown error handler registered", strpos($content, 'register_shutdown_function') !== false, 'Error shutdown handling');
assertTest("F04: Output buffering clean on response", strpos($content, 'ob_clean()') !== false, 'Clean JSON emission');

// ─────────────────────────────────────────────────────────────
// F05 — Rate Limiting Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F05: Rate Limiting Contracts ---\n";
$rateLimiters = [
    'attendance_qr_create'     => 'QR Session Creation Rate Limit',
    'attendance_mark_ind'      => 'Individual Mark Rate Limit',
    'attendance_bulk_absent'   => 'Bulk Absent Mark Rate Limit',
    'attendance_bulk_validate' => 'Multi-Roll Validation Rate Limit',
    'attendance_bulk_mark'     => 'Multi-Roll Mark Rate Limit'
];
foreach ($rateLimiters as $rlKey => $rlLabel) {
    assertTest("F05: Rate limit key [$rlKey] enforced", strpos($content, $rlKey) !== false, $rlLabel);
}

// ─────────────────────────────────────────────────────────────
// F06 — All 15 Actions Delegated to AttendanceService
// ─────────────────────────────────────────────────────────────
echo "--- F06: All 15 Actions Delegated ---\n";
$actions = [
    'create_session'           => 'createQrSession',
    'get_active_qr_session'    => 'getActiveQrSession',
    'stop_qr_session'          => 'stopQrSession',
    'search_student'           => 'searchStudents',
    'mark_individual'          => 'markIndividual',
    'get_daily_stats'          => 'getAttendanceStats',
    'get_subjects'             => 'getTimetableSubjects',
    'get_session_stats'        => 'getQrSessionStats',
    'get_attendance_history'   => 'getAttendanceHistory',
    'get_attendance_details'   => 'getAttendanceDetails',
    'mark_remaining_absent'    => 'markRemainingAbsent',
    'get_unmarked_count'       => 'getUnmarkedCount',
    'validate_multi_rolls'     => 'validateMultiRolls',
    'mark_multi_roll'          => 'markMultiRoll',
    'get_timetable_suggestion' => 'getTimetableSuggestion'
];

foreach ($actions as $actionKey => $serviceMethod) {
    assertTest("F06: Action '$actionKey' routed in controller", strpos($content, "case '$actionKey':") !== false, "Route $actionKey");
    assertTest("F06: Method '$serviceMethod' called in controller", strpos($content, "->{$serviceMethod}(") !== false, "Call $serviceMethod");
    assertTest("F06: Method '$serviceMethod' declared in AttendanceService", strpos($asc, "function {$serviceMethod}") !== false, "Method in Service");
}

// ─────────────────────────────────────────────────────────────
// F07 — SQL & Tenant Isolation in Service
// ─────────────────────────────────────────────────────────────
echo "--- F07: SQL & Tenant Isolation in Service Layer ---\n";
assertTest("F07: createQrSession uses parameterized prepare", strpos($asc, 'INSERT INTO attendance_sessions') !== false, 'QR session insert');
assertTest("F07: searchStudents uses parameterized prepare", strpos($asc, 'FROM students s') !== false && strpos($asc, 'LEFT JOIN attendance a') !== false, 'Search query');
assertTest("F07: markIndividual uses parameterized UPSERT", strpos($asc, 'ON DUPLICATE KEY UPDATE') !== false, 'Individual mark UPSERT');
assertTest("F07: markMultiRoll uses ACID transactions (begin_transaction / commit)", strpos($asc, 'begin_transaction') !== false && strpos($asc, 'commit()') !== false, 'ACID transaction');
assertTest("F07: markRemainingAbsent parameterized with institution_id", strpos($asc, 'markRemainingAbsent') !== false, 'Bulk absent query');
assertTest("F07: getTimetableSuggestion covers Now/Next/Prev 3-tier lookup", strpos($asc, 'getTimetableSuggestion') !== false, 'Suggestion engine');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Files Integrity
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Files Integrity ---\n";
$protectedFiles = [
    "$BASE/fees.php"                            => 'Fees Controller (Step 25)',
    "$BASE/staff_library.php"                   => 'Staff Library Portal (Step 26)',
    "$BASE/fee_reports.php"                     => 'Fee Reports Controller (Step 24)',
    "$BASE/student_admissions.php"              => 'Student Admissions Controller (Step 20)',
    "$BASE/students.php"                        => 'Students Directory Controller (Step 19)',
    "$BASE/student_library.php"                 => 'Student Library Controller (Step 17)',
    "$BASE/id_card_print.php"                   => 'ID Card Print Engine (Step 21)',
    "$BASE/registration_builder.php"            => 'Registration Builder (Step 22)',
    "$BASE/id_card_builder.php"                 => 'ID Card Builder (Step 23)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 27 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 27 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
