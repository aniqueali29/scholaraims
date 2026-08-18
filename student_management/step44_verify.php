<?php
/**
 * Step 44 Verification Suite — Addon Installer (settings/install_addon.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (36 lines, was 206 lines), zero raw SQL,
 * complete ModuleService delegation (installAddon, isSafeAddonEntry),
 * PHP syntax lint, security gates, path traversal & extension filtering,
 * HMAC digital signature validation, and protected certified modules (Steps 19–43).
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

echo "=== STEP 44: ADDON INSTALLER POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/settings/install_addon.php";
$serviceFile     = dirname($BASE) . '/includes/ModuleService.php';
$jsClient        = "$BASE/assets/js/module_management.js";
$removeAddon     = "$BASE/settings/remove_addon.php";
$saveModules     = "$BASE/settings/save_modules.php";
$moduleMain      = "$BASE/settings/module_management.php";
$premiumPartial  = "$BASE/views/settings/modules/premium_addons.php";
$addonsDir       = "$BASE/addons";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$jsCode      = file_exists($jsClient) ? file_get_contents($jsClient) : '';
$premiumCode = file_exists($premiumPartial) ? file_get_contents($premiumPartial) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: settings/install_addon.php exists", file_exists($targetFile), 'Target Addon Installer controller');
assertTest("F01: includes/ModuleService.php exists", file_exists($serviceFile), 'ModuleService domain service');
assertTest("F01: assets/js/module_management.js exists", file_exists($jsClient), 'Client module management script');
assertTest("F01: settings/remove_addon.php exists", file_exists($removeAddon), 'Remove addon controller');
assertTest("F01: settings/save_modules.php exists", file_exists($saveModules), 'Save modules controller');
assertTest("F01: settings/module_management.php exists", file_exists($moduleMain), 'Module management view controller');
assertTest("F01: views/settings/modules/premium_addons.php exists", file_exists($premiumPartial), 'Premium addons view partial');
assertTest("F01: student_management/addons directory exists", is_dir($addonsDir), 'Addons storage directory');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
$byteSize  = strlen($content);

assertTest("F02: install_addon.php reduced to <= 45 lines", $lineCount <= 45, "Actual: $lineCount lines (was 206)");
assertTest("F02: Zero raw SQL queries in controller", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');
assertTest("F02: Controller delegates installation to ModuleService::installAddon", strpos($content, '->installAddon($institution_id, $file, $userEmail)') !== false, 'installAddon delegated');
assertTest("F02: ModuleService included in controller", strpos($content, 'require_once(\'../../includes/ModuleService.php\');') !== false, 'ModuleService require');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile     => 'settings/install_addon.php',
    $serviceFile    => 'includes/ModuleService.php',
    $removeAddon    => 'settings/remove_addon.php',
    $saveModules    => 'settings/save_modules.php',
    $moduleMain     => 'settings/module_management.php',
    $premiumPartial => 'views/settings/modules/premium_addons.php',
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
assertTest("F04: Permission check checkPermission('module_management')", strpos($content, "checkPermission('module_management')") !== false, 'Permission check');
assertTest("F04: Institution approval check requireInstitutionApproval", strpos($content, 'requireInstitutionApproval($conn') !== false, 'Institution check');
assertTest("F04: JSON Content-Type header set", strpos($content, "header('Content-Type: application/json');") !== false, 'Content-Type header');
assertTest("F04: Error suppression defined (SUPPRESS_ERROR_HANDLER)", strpos($content, "define('SUPPRESS_ERROR_HANDLER', true);") !== false, 'Suppress error handler');

// ─────────────────────────────────────────────────────────────
// F05 — CSRF Token Validation
// ─────────────────────────────────────────────────────────────
echo "--- F05: CSRF Token Validation ---\n";
assertTest("F05: CSRF token checked with hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\']') !== false, 'CSRF verification');
assertTest("F05: CSRF rejection returns HTTP 403", strpos($content, 'http_response_code(403);') !== false, 'CSRF 403 rejection');

// ─────────────────────────────────────────────────────────────
// F06 — ZIP Archive & File Upload Validation in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: ZIP Archive & File Upload Validation in Service ---\n";
assertTest("F06: ModuleService verifies upload error (UPLOAD_ERR_OK)", strpos($serviceCode, 'UPLOAD_ERR_OK') !== false, 'Upload error check');
assertTest("F06: ModuleService enforces .zip file extension", strpos($serviceCode, "strtolower(\$info['extension'] ?? '') !== 'zip'") !== false, 'ZIP extension check');
assertTest("F06: ModuleService caps upload file size at 10MB", strpos($serviceCode, '10 * 1024 * 1024') !== false, '10MB upload limit');
assertTest("F06: ModuleService caps zip entry count at 200 files", strpos($serviceCode, '$zip->numFiles > 200') !== false, '200 files entry limit');
assertTest("F06: ModuleService caps decompressed volume at 50MB (zip bomb protection)", strpos($serviceCode, '50 * 1024 * 1024') !== false, '50MB decompressed limit');

// ─────────────────────────────────────────────────────────────
// F07 — Path Traversal & Safe Entry Verification
// ─────────────────────────────────────────────────────────────
echo "--- F07: Path Traversal & Safe Entry Verification ---\n";
assertTest("F07: ModuleService declares isSafeAddonEntry() method", strpos($serviceCode, 'function isSafeAddonEntry(') !== false, 'isSafeAddonEntry method');
assertTest("F07: Null byte rejection in isSafeAddonEntry", strpos($serviceCode, 'strpos($filename, "\0") !== false') !== false, 'Null byte check');
assertTest("F07: Directory traversal ('..') rejection in isSafeAddonEntry", strpos($serviceCode, "\$part === '..'") !== false, 'Dot-dot traversal check');
assertTest("F07: Absolute path and Windows drive rejection in isSafeAddonEntry", strpos($serviceCode, "preg_match('/^[a-zA-Z]:\//', \$normalized)") !== false, 'Drive letter check');

// Functional testing of isSafeAddonEntry
require_once $serviceFile;
assertTest("F07: Unit Test: isSafeAddonEntry rejects '../malicious.png'", ModuleService::isSafeAddonEntry('../malicious.png') === false, 'Traversal rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects '/absolute/path.png'", ModuleService::isSafeAddonEntry('/absolute/path.png') === false, 'Root path rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'C:/windows/path.png'", ModuleService::isSafeAddonEntry('C:/windows/path.png') === false, 'Windows drive rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.php'", ModuleService::isSafeAddonEntry('payload.php') === false, 'PHP extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.phtml'", ModuleService::isSafeAddonEntry('payload.phtml') === false, 'phtml extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.phar'", ModuleService::isSafeAddonEntry('payload.phar') === false, 'phar extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.exe'", ModuleService::isSafeAddonEntry('payload.exe') === false, 'exe extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.sh'", ModuleService::isSafeAddonEntry('payload.sh') === false, 'sh extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.bat'", ModuleService::isSafeAddonEntry('payload.bat') === false, 'bat extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry rejects 'payload.js'", ModuleService::isSafeAddonEntry('payload.js') === false, 'js extension rejected');
assertTest("F07: Unit Test: isSafeAddonEntry accepts 'assets/styles.css'", ModuleService::isSafeAddonEntry('assets/styles.css') === true, 'Safe CSS accepted');
assertTest("F07: Unit Test: isSafeAddonEntry accepts 'images/icon.png'", ModuleService::isSafeAddonEntry('images/icon.png') === true, 'Safe image accepted');
assertTest("F07: Unit Test: isSafeAddonEntry accepts 'scholaraims_addon.json'", ModuleService::isSafeAddonEntry('scholaraims_addon.json') === true, 'Manifest accepted');

// ─────────────────────────────────────────────────────────────
// F08 — Digital Signature & HMAC Verification
// ─────────────────────────────────────────────────────────────
echo "--- F08: Digital Signature & HMAC Verification ---\n";
assertTest("F08: Manifest file presence checked (scholaraims_addon.json)", strpos($serviceCode, 'scholaraims_addon.json') !== false, 'Manifest file check');
assertTest("F08: ADDON_SIGNING_SECRET loaded from environment", strpos($serviceCode, 'ADDON_SIGNING_SECRET') !== false, 'Signing secret env check');
assertTest("F08: HMAC-SHA256 signature calculated", strpos($serviceCode, "hash_hmac('sha256'") !== false, 'HMAC-SHA256 computation');
assertTest("F08: Signature verified via timing-attack safe hash_equals", strpos($serviceCode, 'hash_equals($expectedSig, $providedSig)') !== false, 'hash_equals signature check');
assertTest("F08: Tenant isolation verified on manifest institution_id", strpos($serviceCode, '(int)$instId !== (int)$institutionId') !== false, 'Institution ID check');

// ─────────────────────────────────────────────────────────────
// F09 — Malware Sanitization & Filesystem Safety
// ─────────────────────────────────────────────────────────────
echo "--- F09: Malware Sanitization & Filesystem Safety ---\n";
assertTest("F09: sanitizeAddonDirectory method declared", strpos($serviceCode, 'function sanitizeAddonDirectory(') !== false, 'Sanitization method');
assertTest("F09: recursiveCopy method declared", strpos($serviceCode, 'function recursiveCopy(') !== false, 'Recursive copy method');
assertTest("F09: Temporary directory cleaned up via recursiveRemoveDir", strpos($serviceCode, 'self::recursiveRemoveDir($extractTemp);') !== false, 'Temp cleanup');

// ─────────────────────────────────────────────────────────────
// F10 — Database Activation & Audit Logging
// ─────────────────────────────────────────────────────────────
echo "--- F10: Database Activation & Audit Logging ---\n";
assertTest("F10: Prepared statement for has_pro_sms_addon update", strpos($serviceCode, 'UPDATE institutions SET has_pro_sms_addon = 1 WHERE id = ?') !== false, 'Prepared update query');
assertTest("F10: Session cache invalidated upon addon activation", strpos($serviceCode, 'unset($_SESSION[\'institution_cache\']);') !== false, 'Cache invalidation');
assertTest("F10: Standardized audit trail log (ADDON_INSTALL)", strpos($serviceCode, 'logAdminAction($this->conn, $institutionId, $userEmail, "ADDON_INSTALL"') !== false, 'Audit logging');

// ─────────────────────────────────────────────────────────────
// F11 — ModuleService Method Declarations
// ─────────────────────────────────────────────────────────────
echo "--- F11: ModuleService Method Declarations ---\n";
$requiredMethods = [
    'getModuleCatalog'       => '13-module catalog',
    'getParentModuleMap'     => 'Sub-module parent mapping',
    'getAllowedModuleSlugs'  => 'Whitelist of slugs',
    'getEnabledModules'      => 'Parse enabled modules',
    'updateEnabledModules'   => 'Update and persist modules',
    'removeAddon'            => 'Remove addon package',
    'installAddon'           => 'Install and verify addon package',
    'isSafeAddonEntry'       => 'Validate zip archive entry',
];
foreach ($requiredMethods as $method => $desc) {
    assertTest("F11: ModuleService::$method() exists", method_exists('ModuleService', $method), $desc);
}

// ─────────────────────────────────────────────────────────────
// F12 — Response JSON Contract
// ─────────────────────────────────────────────────────────────
echo "--- F12: Response JSON Contract ---\n";
assertTest("F12: Controller sets dynamic http_response_code", strpos($content, 'http_response_code($result[\'code\']') !== false, 'Dynamic response code');
assertTest("F12: Controller returns json_encode(\$result)", strpos($content, 'echo json_encode($result);') !== false, 'JSON response output');

// ─────────────────────────────────────────────────────────────
// F13 — Frontend JS Consumer Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F13: Frontend JS Consumer Invariants ---\n";
assertTest("F13: module_management.js calls settings/install_addon.php", strpos($jsCode, 'settings/install_addon.php') !== false, 'JS endpoint URL');
assertTest("F13: module_management.js sends addon_zip field in FormData", strpos($jsCode, "formData.append('addon_zip', file)") !== false, 'FormData addon_zip key');
assertTest("F13: module_management.js sends csrf_token in FormData", strpos($jsCode, "formData.append('csrf_token', csrfToken)") !== false, 'FormData csrf_token key');
assertTest("F13: module_management.js handles success response and reloads", strpos($jsCode, 'if (data.success)') !== false, 'JS success handler');

// ─────────────────────────────────────────────────────────────
// F14 — Protected Certified Modules (Steps 19–43)
// ─────────────────────────────────────────────────────────────
echo "--- F14: Protected Certified Modules ---\n";
$protectedFiles = [
    "$BASE/admin_view_student_modal.php"         => 'Admin Student Modal Controller (Step 43)',
    "$BASE/views/students/profile_modal/modal_layout.php" => 'Admin Student Modal Layout (Step 43)',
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
    dirname($BASE) . '/includes/StudentService.php'   => 'StudentService Domain Service (Step 43)',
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
    assertTest("F14: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 44 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 44 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
