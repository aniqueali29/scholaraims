<?php
/**
 * Step 30 Verification Suite — Academic Session Manager AJAX (session_manager_ajax.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full SessionService delegation, transaction safety,
 * rate limiting, PHP syntax lint, security gates, action routing, and protected certified modules.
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

echo "=== STEP 30: SESSION MANAGER AJAX POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/session_manager_ajax.php";
$serviceFile = dirname($BASE) . '/includes/SessionService.php';
$clientFile  = dirname($BASE) . '/includes/layout/session_manager.php';
$appContext  = dirname($BASE) . '/includes/app_context.php';

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$clientCode  = file_exists($clientFile) ? file_get_contents($clientFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: session_manager_ajax.php (thin dispatcher)", file_exists($targetFile), 'Target AJAX controller');
assertTest("F01: includes/SessionService.php (domain service)", file_exists($serviceFile), 'Session domain service');
assertTest("F01: includes/layout/session_manager.php (client modal & JS)", file_exists($clientFile), 'Session modal & client JS');
assertTest("F01: includes/app_context.php (effective session helpers)", file_exists($appContext), 'Effective session helper functions');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Service Delegation
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Service Delegation ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: session_manager_ajax.php reduced below 105 lines", $lineCount <= 105, "Actual: $lineCount lines (was 393)");
assertTest("F02: Zero raw action SQL in session_manager_ajax.php", strpos($content, 'academic_sessions') === false && strpos($content, 'begin_transaction') === false, 'Zero action SQL in dispatcher');
assertTest("F02: Pure JSON API endpoint preserved", strpos($content, '<!DOCTYPE') === false && strpos($content, '<html') === false, 'Pure JSON endpoint');
assertTest("F02: SessionService required in dispatcher", strpos($content, 'SessionService.php') !== false, 'Service loaded');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'session_manager_ajax.php (dispatcher)',
    $serviceFile => 'SessionService.php (service)',
    $appContext  => 'includes/app_context.php (helpers)',
    $clientFile  => 'includes/layout/session_manager.php (view & JS)',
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
assertTest("F04: Session login authentication check", strpos($content, "empty(\$_SESSION['user_id'])") !== false, 'Auth check');
assertTest("F04: Email verification in session check", strpos($content, "empty(\$_SESSION['email'])") !== false, 'Email check');
assertTest("F04: Student role profile verification", strpos($content, "\$user_role === 'student'") !== false, 'Student gate');
assertTest("F04: CSRF token validation on POST requests", strpos($content, 'hash_equals') !== false && strpos($content, 'csrf_token') !== false, 'CSRF verification');
assertTest("F04: Institution resolution from users table", strpos($content, "SELECT institution_id FROM users WHERE id = ?") !== false, 'Institution lookup');

// ─────────────────────────────────────────────────────────────
// F05 — Service Method Declarations & Action Routing
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Method Declarations & Action Routing ---\n";
assertTest("F05: Action get_all_sessions routed to SessionService::getAllSessions", strpos($content, 'SessionService::getAllSessions') !== false, 'getAllSessions routed');
assertTest("F05: Action create_session routed to SessionService::createSession", strpos($content, 'SessionService::createSession') !== false, 'createSession routed');
assertTest("F05: Action switch_session routed to SessionService::switchSession", strpos($content, 'SessionService::switchSession') !== false, 'switchSession routed');
assertTest("F05: Action activate_session routed to SessionService::activateSession", strpos($content, 'SessionService::activateSession') !== false, 'activateSession routed');
assertTest("F05: Action send_delete_otp routed to SessionService::sendDeleteOtp", strpos($content, 'SessionService::sendDeleteOtp') !== false, 'sendDeleteOtp routed');
assertTest("F05: Action delete_session routed to SessionService::deleteSession", strpos($content, 'SessionService::deleteSession') !== false, 'deleteSession routed');

assertTest("F05: Method getAllSessions declared in SessionService", strpos($serviceCode, 'function getAllSessions') !== false, 'getAllSessions declared');
assertTest("F05: Method createSession declared in SessionService", strpos($serviceCode, 'function createSession') !== false, 'createSession declared');
assertTest("F05: Method switchSession declared in SessionService", strpos($serviceCode, 'function switchSession') !== false, 'switchSession declared');
assertTest("F05: Method activateSession declared in SessionService", strpos($serviceCode, 'function activateSession') !== false, 'activateSession declared');
assertTest("F05: Method sendDeleteOtp declared in SessionService", strpos($serviceCode, 'function sendDeleteOtp') !== false, 'sendDeleteOtp declared');
assertTest("F05: Method deleteSession declared in SessionService", strpos($serviceCode, 'function deleteSession') !== false, 'deleteSession declared');

// ─────────────────────────────────────────────────────────────
// F06 — Transaction Safety & Cascade Purge in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: Transaction Safety & Cascade Purge in Service ---\n";
assertTest("F06: activateSession uses database transactions", strpos($serviceCode, '$conn->begin_transaction()') !== false, 'Transaction in service');
assertTest("F06: activateSession deactivates existing sessions", strpos($serviceCode, "UPDATE academic_sessions SET is_active = 0 WHERE institution_id = ?") !== false, 'Deactivate in service');
assertTest("F06: activateSession sets target session active", strpos($serviceCode, "UPDATE academic_sessions SET is_active = 1 WHERE id = ? AND institution_id = ?") !== false, 'Activate in service');
assertTest("F06: deleteSession cascade deletes performance data", strpos($serviceCode, "DELETE FROM performance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)") !== false, 'Performance cascade');
assertTest("F06: deleteSession cascade deletes attendance data", strpos($serviceCode, "DELETE FROM attendance WHERE student_id IN (SELECT id FROM students WHERE session_id = ?)") !== false, 'Attendance cascade');
assertTest("F06: deleteSession cascade deletes homework & quizzes", strpos($serviceCode, "DELETE FROM homework WHERE session_id = ?") !== false && strpos($serviceCode, "DELETE FROM quizzes WHERE session_id = ?") !== false, 'LMS cascade');
assertTest("F06: deleteSession cascade deletes students", strpos($serviceCode, "DELETE FROM students WHERE session_id = ?") !== false, 'Students cascade');
assertTest("F06: deleteSession deletes academic session record", strpos($serviceCode, "DELETE FROM academic_sessions WHERE id = ?") !== false, 'Session delete');
assertTest("F06: Transactions use commit & rollback handlers", strpos($serviceCode, '$conn->commit()') !== false && strpos($serviceCode, '$conn->rollback()') !== false, 'Commit & rollback');

// ─────────────────────────────────────────────────────────────
// F07 — Rate Limiting & OTP Security in Service
// ─────────────────────────────────────────────────────────────
echo "--- F07: Rate Limiting & OTP Security in Service ---\n";
assertTest("F07: Dual rate limiter in sendDeleteOtp", strpos($serviceCode, 'DatabaseRateLimiter') !== false && strpos($serviceCode, 'session_delete_otp') !== false, 'OTP send rate limit');
assertTest("F07: Rate limiter in deleteSession (otp_verify_fail)", strpos($serviceCode, 'otp_verify_fail') !== false, 'OTP verify rate limit');
assertTest("F07: Constant-time hash comparison for OTP", strpos($serviceCode, 'hash_equals((string)$otpData[\'code\'], $otpInput)') !== false, 'hash_equals OTP');
assertTest("F07: Active session delete prevention (is_active == 1 check)", strpos($serviceCode, "is_active'] === 1") !== false, 'Active delete guard');
assertTest("F07: Admin action logging on delete and activate", strpos($serviceCode, "logAdminAction") !== false, 'Audit logging');

// ─────────────────────────────────────────────────────────────
// F08 — Client JavaScript Consumer Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F08: Client JavaScript Invariants ---\n";
assertTest("F08: Client loads sessions with get_all_sessions", strpos($clientCode, "fd.append('action', 'get_all_sessions')") !== false, 'JS get_all_sessions');
assertTest("F08: Client switches session with switch_session", strpos($clientCode, "fd.append('action', 'switch_session')") !== false, 'JS switch_session');
assertTest("F08: Client creates session with create_session", strpos($clientCode, "fd.append('action', 'create_session')") !== false, 'JS create_session');
assertTest("F08: Client requests OTP with send_delete_otp", strpos($clientCode, "fd.append('action', 'send_delete_otp')") !== false, 'JS send_delete_otp');
assertTest("F08: Client deletes session with delete_session", strpos($clientCode, "fd.append('action', 'delete_session')") !== false, 'JS delete_session');
assertTest("F08: Client activates session with activate_session", strpos($clientCode, "fd.append('action', 'activate_session')") !== false, 'JS activate_session');

// ─────────────────────────────────────────────────────────────
// F09 — Protected Files Integrity (Steps 24–29)
// ─────────────────────────────────────────────────────────────
echo "--- F09: Protected Files Integrity ---\n";
$protectedFiles = [
    "$BASE/performance_ajax.php"                => 'Performance AJAX Dispatcher (Step 29)',
    "$BASE/settings/module_management.php"      => 'Module Management Controller (Step 28)',
    "$BASE/attendance_ajax.php"                 => 'Attendance AJAX Dispatcher (Step 27)',
    "$BASE/staff_library.php"                   => 'Staff Library Portal (Step 26)',
    "$BASE/fees.php"                            => 'Fees Controller (Step 25)',
    "$BASE/fee_reports.php"                     => 'Fee Reports Controller (Step 24)',
    "$BASE/student_admissions.php"              => 'Student Admissions Controller (Step 20)',
    "$BASE/students.php"                        => 'Students Directory Controller (Step 19)',
    "$BASE/student_library.php"                 => 'Student Library Controller (Step 17)',
    "$BASE/id_card_print.php"                   => 'ID Card Print Engine (Step 21)',
    "$BASE/registration_builder.php"            => 'Registration Builder (Step 22)',
    "$BASE/id_card_builder.php"                 => 'ID Card Builder (Step 23)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F09: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 30 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 30 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
