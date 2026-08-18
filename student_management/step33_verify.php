<?php
/**
 * Step 33 Verification Suite — System Backups & Disaster Recovery Engine (system_backups.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full BackupService delegation, zero raw SQL in controller,
 * PHP syntax lint, OTP security challenge invariants, and protected certified modules.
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

echo "=== STEP 33: SYSTEM BACKUPS POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile     = "$BASE/system_backups.php";
$serviceFile    = dirname($BASE) . '/includes/BackupService.php';
$engineFile     = dirname($BASE) . '/includes/BackupEngine.php';
$helperFile     = dirname($BASE) . '/includes/BackupHelper.php';
$gdriveFile     = dirname($BASE) . '/includes/GoogleDriveAdapter.php';
$cssFile        = "$BASE/assets/css/system_backups.css";
$jsFile         = "$BASE/assets/js/system_backups.js";
$headerPartial  = "$BASE/views/settings/backups/backup_header.php";
$bannerPartial  = "$BASE/views/settings/backups/backup_banner.php";
$cardsPartial   = "$BASE/views/settings/backups/backup_cards.php";
$tablePartial   = "$BASE/views/settings/backups/backup_table.php";
$modalsPartial  = "$BASE/views/settings/backups/backup_modals.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: system_backups.php exists", file_exists($targetFile), 'Target backup controller');
assertTest("F01: includes/BackupService.php exists", file_exists($serviceFile), 'Backup domain service');
assertTest("F01: includes/BackupEngine.php exists", file_exists($engineFile), 'Backup engine');
assertTest("F01: includes/BackupHelper.php exists", file_exists($helperFile), 'Backup helper');
assertTest("F01: includes/GoogleDriveAdapter.php exists", file_exists($gdriveFile), 'Google drive adapter');
assertTest("F01: assets/css/system_backups.css exists", file_exists($cssFile), 'CSS stylesheet');
assertTest("F01: assets/js/system_backups.js exists", file_exists($jsFile), 'JS controller');
assertTest("F01: views/settings/backups/backup_header.php exists", file_exists($headerPartial), 'Header partial');
assertTest("F01: views/settings/backups/backup_banner.php exists", file_exists($bannerPartial), 'Banner partial');
assertTest("F01: views/settings/backups/backup_cards.php exists", file_exists($cardsPartial), 'Cards partial');
assertTest("F01: views/settings/backups/backup_table.php exists", file_exists($tablePartial), 'Table partial');
assertTest("F01: views/settings/backups/backup_modals.php exists", file_exists($modalsPartial), 'Modals partial');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;

assertTest("F02: system_backups.php reduced below 85 lines", $lineCount <= 85, "Actual: $lineCount lines (was 382)");
assertTest("F02: Zero raw SQL queries in system_backups.php", strpos($content, 'SELECT') === false && strpos($content, 'UPDATE') === false && strpos($content, 'DELETE') === false, 'Zero raw SQL in controller');
assertTest("F02: BackupService required in controller", strpos($content, 'BackupService.php') !== false, 'Service required');
assertTest("F02: Controller delegates action handling to BackupService::handleAction", strpos($content, 'BackupService::handleAction') !== false, 'Action delegation');
assertTest("F02: Controller delegates overview data to BackupService::getBackupOverviewData", strpos($content, 'BackupService::getBackupOverviewData') !== false, 'Overview delegation');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile    => 'system_backups.php',
    $serviceFile   => 'includes/BackupService.php',
    $engineFile    => 'includes/BackupEngine.php',
    $helperFile    => 'includes/BackupHelper.php',
    $headerPartial => 'views/settings/backups/backup_header.php',
    $bannerPartial => 'views/settings/backups/backup_banner.php',
    $cardsPartial  => 'views/settings/backups/backup_cards.php',
    $tablePartial  => 'views/settings/backups/backup_table.php',
    $modalsPartial => 'views/settings/backups/backup_modals.php',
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
assertTest("F04: Admin role restriction (institution_admin, super_admin)", strpos($content, "['institution_admin', 'super_admin']") !== false, 'Role gate');
assertTest("F04: CSRF token generation in controller", strpos($content, 'csrf_token') !== false, 'CSRF generation');

// ─────────────────────────────────────────────────────────────
// F05 — BackupService Methods & Logic Encapsulation
// ─────────────────────────────────────────────────────────────
echo "--- F05: BackupService Methods & Logic Encapsulation ---\n";
assertTest("F05: Method handleAction declared in BackupService", strpos($serviceCode, 'function handleAction') !== false, 'handleAction declared');
assertTest("F05: Method requireValidRestoreOtp declared in BackupService", strpos($serviceCode, 'function requireValidRestoreOtp') !== false, 'requireValidRestoreOtp declared');
assertTest("F05: Method sendRestoreOtp declared in BackupService", strpos($serviceCode, 'function sendRestoreOtp') !== false, 'sendRestoreOtp declared');
assertTest("F05: Method saveGdriveCredentials declared in BackupService", strpos($serviceCode, 'function saveGdriveCredentials') !== false, 'saveGdriveCredentials declared');
assertTest("F05: Method deleteBackupArchive declared in BackupService", strpos($serviceCode, 'function deleteBackupArchive') !== false, 'deleteBackupArchive declared');
assertTest("F05: Method saveBackupSettings declared in BackupService", strpos($serviceCode, 'function saveBackupSettings') !== false, 'saveBackupSettings declared');
assertTest("F05: Method getBackupOverviewData declared in BackupService", strpos($serviceCode, 'function getBackupOverviewData') !== false, 'getBackupOverviewData declared');
assertTest("F05: Method backupPctClass declared in BackupService", strpos($serviceCode, 'function backupPctClass') !== false, 'backupPctClass declared');

// ─────────────────────────────────────────────────────────────
// F06 — Complete Action Routing in BackupService
// ─────────────────────────────────────────────────────────────
echo "--- F06: Complete Action Routing in BackupService ---\n";
assertTest("F06: Action 'download' handled in Service", strpos($serviceCode, "\$action === 'download'") !== false, 'Action: download');
assertTest("F06: Action 'connect_gdrive' handled in Service", strpos($serviceCode, "\$action === 'connect_gdrive'") !== false, 'Action: connect_gdrive');
assertTest("F06: Action 'save_gdrive_credentials' handled in Service", strpos($serviceCode, "\$action === 'save_gdrive_credentials'") !== false, 'Action: save_gdrive_credentials');
assertTest("F06: Action 'gdrive_callback' handled in Service", strpos($serviceCode, "\$action === 'gdrive_callback'") !== false, 'Action: gdrive_callback');
assertTest("F06: Action 'disconnect_gdrive' handled in Service", strpos($serviceCode, "\$action === 'disconnect_gdrive'") !== false, 'Action: disconnect_gdrive');
assertTest("F06: Action 'run_backup' handled in Service", strpos($serviceCode, "\$action === 'run_backup'") !== false, 'Action: run_backup');
assertTest("F06: Action 'delete_backup' handled in Service", strpos($serviceCode, "\$action === 'delete_backup'") !== false, 'Action: delete_backup');
assertTest("F06: Action 'send_restore_otp' handled in Service", strpos($serviceCode, "\$action === 'send_restore_otp'") !== false, 'Action: send_restore_otp');
assertTest("F06: Action 'restore_backup' handled in Service", strpos($serviceCode, "\$action === 'restore_backup'") !== false, 'Action: restore_backup');
assertTest("F06: Action 'save_settings' handled in Service", strpos($serviceCode, "\$action === 'save_settings'") !== false, 'Action: save_settings');

// ─────────────────────────────────────────────────────────────
// F07 — Restore OTP & Challenge Invariants in Service
// ─────────────────────────────────────────────────────────────
echo "--- F07: Restore OTP & Challenge Invariants in Service ---\n";
assertTest("F07: Restore OTP rate limiting (60s cooldown)", strpos($serviceCode, 'time() - $lastSent < 60') !== false, 'OTP cooldown');
assertTest("F07: Restore OTP password_hash storage in session", strpos($serviceCode, "password_hash(\$otp, PASSWORD_DEFAULT)") !== false, 'OTP password_hash');
assertTest("F07: Restore OTP expiry validation (300s TTL)", strpos($serviceCode, "time() > (int)\$state['expires']") !== false, 'OTP expiry');
assertTest("F07: Restore OTP max 3 attempts enforcement", strpos($serviceCode, "attempts'] ?? 0) >= 3") !== false, 'Max 3 attempts');
assertTest("F07: Restore OTP password_verify check", strpos($serviceCode, 'password_verify($otp, $state[\'hash\'])') !== false, 'password_verify check');

// ─────────────────────────────────────────────────────────────
// F08 — Database Query Contracts in Service
// ─────────────────────────────────────────────────────────────
echo "--- F08: Database Query Contracts in Service ---\n";
assertTest("F08: GDrive client credentials update query in Service", strpos($serviceCode, "UPDATE backup_settings SET gdrive_client_id = ?, gdrive_client_secret = ? WHERE id = 1") !== false, 'Credentials query');
assertTest("F08: GDrive cloud file mapping query in deleteBackupArchive", strpos($serviceCode, "SELECT drive_file_id FROM backup_jobs WHERE file_path = ? OR file_path LIKE ?") !== false, 'Cloud mapping query');
assertTest("F08: Backup job log deletion query in deleteBackupArchive", strpos($serviceCode, "DELETE FROM backup_jobs WHERE file_path = ? OR file_path LIKE ?") !== false, 'Delete job log');
assertTest("F08: Backup schedule settings update query in Service", strpos($serviceCode, "UPDATE backup_settings SET preferred_time = ?, retention_daily = ?, enabled = ? WHERE id = 1") !== false, 'Settings update query');

// ─────────────────────────────────────────────────────────────
// F09 — Cursor Pagination & Storage Quota in Service
// ─────────────────────────────────────────────────────────────
echo "--- F09: Cursor Pagination & Storage Quota in Service ---\n";
assertTest("F09: SeekPaginator cursor pagination for Archives tab", strpos($serviceCode, "SeekPaginator::fetch(\$conn, 'backup_jobs', 'id', \$archiveLastId") !== false, 'Archive pagination');
assertTest("F09: SeekPaginator cursor pagination for Audit Logs tab", strpos($serviceCode, "SeekPaginator::fetch(\$conn, 'backup_jobs', 'id', \$auditLastId") !== false, 'Audit pagination');
assertTest("F09: Storage quota calculation logic in Service", strpos($serviceCode, '$quotaPercent =') !== false, 'Quota calculation');
assertTest("F09: Health indicator protection check in Service", strpos($serviceCode, '$isProtected =') !== false, 'Health indicator');

// ─────────────────────────────────────────────────────────────
// F10 — Protected Certified Modules (Steps 19–32)
// ─────────────────────────────────────────────────────────────
echo "--- F10: Protected Certified Modules ---\n";
$protectedFiles = [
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
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F10: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 33 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 33 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
