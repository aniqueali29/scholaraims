<?php
/**
 * Step 41 Verification Suite — SMS Queue Worker (sms_worker.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates worker slimming (100 lines, 0 raw SQL), full SmsService delegation,
 * gateway dispatch contracts, credential decryption, queue state transitions,
 * PHP syntax lint, dual CLI/web execution modes, and protected certified modules (Steps 19–40).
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

echo "=== STEP 41: SMS QUEUE WORKER POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile     = "$BASE/sms_worker.php";
$serviceFile    = dirname($BASE) . '/includes/SmsService.php';
$smsHelperFile  = dirname($BASE) . '/includes/sms_helper.php';
$secHelperFile  = dirname($BASE) . '/includes/SecurityHelper.php';
$workerJs       = "$BASE/assets/js/app_sms_worker.js";
$debugJs        = "$BASE/assets/js/sms_debug.js";
$kioskJs        = "$BASE/assets/js/kiosk.js";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: sms_worker.php exists", file_exists($targetFile), 'Target SMS queue worker');
assertTest("F01: includes/SmsService.php exists", file_exists($serviceFile), 'SmsService domain service');
assertTest("F01: includes/sms_helper.php exists", file_exists($smsHelperFile), 'SMS gateway helper functions');
assertTest("F01: includes/SecurityHelper.php exists", file_exists($secHelperFile), 'SecurityHelper crypto tool');
assertTest("F01: assets/js/app_sms_worker.js exists", file_exists($workerJs), 'Frontend worker background caller');
assertTest("F01: assets/js/sms_debug.js exists", file_exists($debugJs), 'SMS debug console caller');
assertTest("F01: assets/js/kiosk.js exists", file_exists($kioskJs), 'Kiosk attendance SMS caller');

// ─────────────────────────────────────────────────────────────
// F02 — Worker Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Worker Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: sms_worker.php reduced below 105 lines", $lineCount <= 105, "Actual: $lineCount lines (was 236)");
assertTest("F02: Worker delegates to SmsService::getInstitutionSettings", strpos($content, 'SmsService::getInstitutionSettings(') !== false, 'getInstitutionSettings delegated');
assertTest("F02: Worker delegates to SmsService::processSmsQueue", strpos($content, 'SmsService::processSmsQueue(') !== false, 'processSmsQueue delegated');
assertTest("F02: Worker delegates to SmsService::getQueueStats", strpos($content, 'SmsService::getQueueStats(') !== false, 'getQueueStats delegated');
assertTest("F02: Zero raw SQL queries in worker", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in worker');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile    => 'sms_worker.php',
    $serviceFile   => 'includes/SmsService.php',
    $smsHelperFile => 'includes/sms_helper.php',
    $secHelperFile => 'includes/SecurityHelper.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Execution Mode & Environment Detection
// ─────────────────────────────────────────────────────────────
echo "--- F04: Execution Mode & Environment Detection ---\n";
assertTest("F04: CLI execution mode detection present", strpos($content, "php_sapi_name() === 'cli'") !== false, 'CLI detection');
assertTest("F04: AJAX / Web POST detection present", strpos($content, "HTTP_X_REQUESTED_WITH") !== false, 'AJAX detection');
assertTest("F04: CLI argv action fallback present", strpos($content, "\$argv[1] ?? 'process_sms_queue'") !== false, 'CLI argv action');

// ─────────────────────────────────────────────────────────────
// F05 — Security & Access Control Gates
// ─────────────────────────────────────────────────────────────
echo "--- F05: Security & Access Control Gates ---\n";
assertTest("F05: Web authentication check (!isset(\$_SESSION['user_id']))", strpos($content, "!isset(\$_SESSION['user_id'])") !== false, 'Web auth gate');
assertTest("F05: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF check');
assertTest("F05: Institution approval check requireInstitutionApproval", strpos($content, 'requireInstitutionApproval($conn') !== false, 'Institution approval');
assertTest("F05: Permission check (sms_monitoring or attendance)", strpos($content, "checkPermission('sms_monitoring')") !== false && strpos($content, "checkPermission('attendance')") !== false, 'Permission checks');

// ─────────────────────────────────────────────────────────────
// F06 — Service Layer Method Declarations & SQL Ownership
// ─────────────────────────────────────────────────────────────
echo "--- F06: Service Layer Method Declarations & SQL Ownership ---\n";
assertTest("F06: Method getInstitutionSettings declared in SmsService", strpos($serviceCode, 'function getInstitutionSettings(') !== false, 'getInstitutionSettings declared');
assertTest("F06: Method processSmsQueue declared in SmsService", strpos($serviceCode, 'function processSmsQueue(') !== false, 'processSmsQueue declared');
assertTest("F06: Method getQueueStats declared in SmsService", strpos($serviceCode, 'function getQueueStats(') !== false, 'getQueueStats declared');
assertTest("F06: Pending queue select query in service", strpos($serviceCode, "FROM sms_queue WHERE institution_id = ? AND status = 'pending'") !== false, 'Pending select in service');
assertTest("F06: Sent update query with attempts in service", strpos($serviceCode, "UPDATE sms_queue SET status = 'sent'") !== false, 'Sent update in service');
assertTest("F06: Failed update query with error message in service", strpos($serviceCode, "UPDATE sms_queue SET status = 'failed'") !== false, 'Failed update in service');
assertTest("F06: Attendance SMS log insert query in service", strpos($serviceCode, "INSERT INTO global_attendance_sms_logs") !== false, 'Log insert in service');
assertTest("F06: Queue stats aggregation query in service", strpos($serviceCode, "SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END)") !== false, 'Stats aggregation in service');

// ─────────────────────────────────────────────────────────────
// F07 — Gateway Dispatch & Credential Decryption in Service
// ─────────────────────────────────────────────────────────────
echo "--- F07: Gateway Dispatch & Credential Decryption in Service ---\n";
assertTest("F07: Twilio dispatch handler in service", strpos($serviceCode, 'sendTwilioSMS(') !== false, 'Twilio gateway in service');
assertTest("F07: AISMS dispatch with SecurityHelper decryption in service", strpos($serviceCode, 'sendAiSMS(') !== false && strpos($serviceCode, 'SecurityHelper::decrypt($settings[\'aisms_secret\'])') !== false, 'AISMS gateway in service');
assertTest("F07: Telerivet dispatch with SecurityHelper decryption in service", strpos($serviceCode, 'sendTelerivetSMS(') !== false && strpos($serviceCode, 'SecurityHelper::decrypt($settings[\'telerivet_api_key\'])') !== false, 'Telerivet gateway in service');
assertTest("F07: SMSGate dispatch with SecurityHelper decryption in service", strpos($serviceCode, 'sendSmsGateApp(') !== false && strpos($serviceCode, 'SecurityHelper::decrypt($settings[\'smsgate_password\'])') !== false, 'SMSGate gateway in service');

// ─────────────────────────────────────────────────────────────
// F08 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F08: Frontend Consumers Invariants ---\n";
assertTest("F08: app_sms_worker.js targets sms_worker.php", file_exists($workerJs) && strpos(file_get_contents($workerJs), 'sms_worker.php') !== false, 'app_sms_worker.js caller');
assertTest("F08: sms_debug.js targets sms_worker.php", file_exists($debugJs) && strpos(file_get_contents($debugJs), 'sms_worker.php') !== false, 'sms_debug.js caller');
assertTest("F08: kiosk.js targets sms_worker.php", file_exists($kioskJs) && strpos(file_get_contents($kioskJs), 'sms_worker.php') !== false, 'kiosk.js caller');

// ─────────────────────────────────────────────────────────────
// F09 — Protected Certified Modules (Steps 19–40)
// ─────────────────────────────────────────────────────────────
echo "--- F09: Protected Certified Modules ---\n";
$protectedFiles = [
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
    assertTest("F09: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 41 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 41 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
