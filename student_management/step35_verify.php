<?php
/**
 * Step 35 Verification Suite — Global Real-time Search API Engine (api/global_search.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full GlobalSearchService delegation, zero raw SQL in controller,
 * service encapsulation, PHP syntax lint, query safety, JSON output shapes, and protected certified modules.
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

echo "=== STEP 35: GLOBAL SEARCH API POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/api/global_search.php";
$serviceFile = dirname($BASE) . '/includes/GlobalSearchService.php';

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: api/global_search.php exists", file_exists($targetFile), 'Target search API controller');
assertTest("F01: includes/GlobalSearchService.php exists", file_exists($serviceFile), 'GlobalSearchService domain service');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;

assertTest("F02: api/global_search.php reduced below 50 lines", $lineCount <= 50, "Actual: $lineCount lines (was 354)");
assertTest("F02: Zero raw SQL queries in api/global_search.php", strpos($content, 'SELECT') === false && strpos($content, 'FROM') === false, 'Zero raw SQL in controller');
assertTest("F02: GlobalSearchService required in controller", strpos($content, 'GlobalSearchService.php') !== false, 'Service required');
assertTest("F02: Controller delegates to GlobalSearchService::search", strpos($content, 'GlobalSearchService::search(') !== false, 'Service search delegated');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'api/global_search.php',
    $serviceFile => 'includes/GlobalSearchService.php',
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
assertTest("F04: User login required gate in controller", strpos($content, "!isset(\$_SESSION['user_id'])") !== false, 'Unauthorized check');
assertTest("F04: Student role forbidden gate in controller", strpos($content, "(\$_SESSION['role'] ?? '') === 'student'") !== false, 'Student forbidden check');
assertTest("F04: Minimum query length check (>= 2 chars)", strpos($content, "strlen(\$rawQuery) < 2") !== false, 'Min query length');
assertTest("F04: Domain search capability gates in service", strpos($serviceCode, '$can_search_students') !== false && strpos($serviceCode, '$can_search_staff') !== false && strpos($serviceCode, '$can_search_finance') !== false && strpos($serviceCode, '$can_search_sms') !== false, 'Domain capability checks');

// ─────────────────────────────────────────────────────────────
// F05 — Intent Detection & Navigation Dictionary in Service
// ─────────────────────────────────────────────────────────────
echo "--- F05: Intent Detection & Navigation Dictionary in Service ---\n";
assertTest("F05: Method detectIntent declared in GlobalSearchService", strpos($serviceCode, 'function detectIntent(') !== false, 'detectIntent declared');
assertTest("F05: Fee intent synonyms present in service", strpos($serviceCode, "'fee' => ['fees', 'fee', 'invoice', 'pay', 'billing', 'challan']") !== false, 'Fee intent');
assertTest("F05: Attendance intent synonyms present in service", strpos($serviceCode, "'attendance' => ['attendance', 'absent', 'present', 'att']") !== false, 'Attendance intent');
assertTest("F05: Performance intent synonyms present in service", strpos($serviceCode, "'performance' => ['performance', 'marks', 'grades', 'result', 'report']") !== false, 'Performance intent');
assertTest("F05: Communication intent synonyms present in service", strpos($serviceCode, "'communication' => ['sms', 'message', 'text', 'whatsapp', 'logs', 'communication', 'alert']") !== false, 'SMS intent');
assertTest("F05: Static module catalog declared in service", strpos($serviceCode, 'function getModules()') !== false, 'getModules declared');
assertTest("F05: Module feature toggle filter (isModuleEnabled)", strpos($serviceCode, 'isModuleEnabled($mod[\'key\'], $institution)') !== false, 'isModuleEnabled check');

// ─────────────────────────────────────────────────────────────
// F06 — Technology Isolation & Scoping in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: Technology Isolation & Scoping in Service ---\n";
assertTest("F06: Method getUserTechnologyIds declared in GlobalSearchService", strpos($serviceCode, 'function getUserTechnologyIds(') !== false, 'getUserTechnologyIds declared');
assertTest("F06: user_technologies prepared query in service", strpos($serviceCode, 'SELECT technology_id FROM user_technologies WHERE user_id = ?') !== false, 'user_technologies query');
assertTest("F06: Session technology fallback in service", strpos($serviceCode, "\$_SESSION['technology_id']") !== false, 'Session tech fallback');

// ─────────────────────────────────────────────────────────────
// F07 — Multi-Domain Database Search Queries in Service
// ─────────────────────────────────────────────────────────────
echo "--- F07: Multi-Domain Database Search Queries in Service ---\n";
assertTest("F07: Method searchStudents declared in GlobalSearchService", strpos($serviceCode, 'function searchStudents(') !== false, 'searchStudents declared');
assertTest("F07: Student multi-field search query in service", strpos($serviceCode, 'FROM students WHERE (name LIKE ? OR roll_no LIKE ? OR parent_phone LIKE ? OR email LIKE ?)') !== false, 'Students query');
assertTest("F07: Method searchStaff declared in GlobalSearchService", strpos($serviceCode, 'function searchStaff(') !== false, 'searchStaff declared');
assertTest("F07: Staff search query in service", strpos($serviceCode, 'FROM users WHERE institution_id = ? AND (name LIKE ? OR username LIKE ? OR phone LIKE ? OR email LIKE ?)') !== false, 'Staff query');
assertTest("F07: Method searchInvoices declared in GlobalSearchService", strpos($serviceCode, 'function searchInvoices(') !== false, 'searchInvoices declared');
assertTest("F07: Invoice search query in service", strpos($serviceCode, 'FROM fee_invoices i JOIN students s ON i.student_id = s.id') !== false, 'Invoice query');
assertTest("F07: Method searchSms declared in GlobalSearchService", strpos($serviceCode, 'function searchSms(') !== false, 'searchSms declared');
assertTest("F07: SMS queue search subquery in service", strpos($serviceCode, 'FROM sms_queue s1') !== false && strpos($serviceCode, 'SELECT MAX(id) as max_id') !== false, 'SMS query');

// ─────────────────────────────────────────────────────────────
// F08 — Output Buffering & JSON Contract
// ─────────────────────────────────────────────────────────────
echo "--- F08: Output Buffering & JSON Contract ---\n";
assertTest("F08: Output buffering ob_start / ob_end_clean in controller", strpos($content, 'ob_start()') !== false && strpos($content, 'ob_end_clean()') !== false, 'Buffer management');
assertTest("F08: JSON content type header sent in controller", strpos($content, "header('Content-Type: application/json')") !== false, 'Content type JSON');
assertTest("F08: json_encode output format in controller", strpos($content, 'json_encode($results)') !== false, 'json_encode output');

// ─────────────────────────────────────────────────────────────
// F09 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F09: Frontend Consumers Invariants ---\n";
$paletteFile   = "$BASE/assets/js/app_command_palette.js";
$messengerFile = "$BASE/assets/js/app_messenger.js";
$smsReportFile = "$BASE/assets/js/sms_report.js";

assertTest("F09: app_command_palette.js consumes api/global_search.php", file_exists($paletteFile) && strpos(file_get_contents($paletteFile), 'global_search.php') !== false, 'Palette consumer');
assertTest("F09: app_messenger.js consumes api/global_search.php", file_exists($messengerFile) && strpos(file_get_contents($messengerFile), 'global_search.php') !== false, 'Messenger consumer');
assertTest("F09: sms_report.js consumes api/global_search.php", file_exists($smsReportFile) && strpos(file_get_contents($smsReportFile), 'global_search.php') !== false, 'SMS report consumer');

// ─────────────────────────────────────────────────────────────
// F10 — Protected Certified Modules (Steps 19–34)
// ─────────────────────────────────────────────────────────────
echo "--- F10: Protected Certified Modules ---\n";
$protectedFiles = [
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
    dirname($BASE) . '/includes/LibraryService.php'    => 'LibraryService Domain Service (Step 26 & 34)',
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29 & 32)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F10: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 35 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 35 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
