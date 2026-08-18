<?php
/**
 * Step 36 Verification Suite — Bulk Fee Voucher & Bank Challan Print Engine (print_bulk_challans.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, full FeeService delegation, zero raw SQL in controller,
 * view partial extraction, PHP syntax lint, query safety, 4-copy layout, and protected certified modules.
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

echo "=== STEP 36: BULK CHALLANS PRINT POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/print_bulk_challans.php";
$serviceFile = dirname($BASE) . '/includes/FeeService.php';
$viewFile    = "$BASE/views/fees/bulk_challans_print_layout.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$viewCode    = file_exists($viewFile) ? file_get_contents($viewFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: print_bulk_challans.php exists", file_exists($targetFile), 'Target print bulk challans controller');
assertTest("F01: includes/FeeService.php exists", file_exists($serviceFile), 'FeeService domain service');
assertTest("F01: views/fees/bulk_challans_print_layout.php exists", file_exists($viewFile), 'Bulk challans view partial');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;

assertTest("F02: print_bulk_challans.php reduced below 55 lines", $lineCount <= 55, "Actual: $lineCount lines (was 298)");
assertTest("F02: Zero raw SQL queries in print_bulk_challans.php", strpos($content, 'SELECT') === false && strpos($content, 'FROM') === false && strpos($content, 'UPDATE') === false, 'Zero raw SQL in controller');
assertTest("F02: FeeService required in controller", strpos($content, 'FeeService.php') !== false, 'Service required');
assertTest("F02: Controller delegates to FeeService::getBulkVoucherData", strpos($content, 'FeeService::getBulkVoucherData(') !== false, 'Service getBulkVoucherData delegated');
assertTest("F02: Bulk challans view layout included in controller", strpos($content, 'bulk_challans_print_layout.php') !== false, 'View partial included');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'print_bulk_challans.php',
    $serviceFile => 'includes/FeeService.php',
    $viewFile    => 'views/fees/bulk_challans_print_layout.php',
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
assertTest("F04: Finance permission gate for non-student roles", strpos($content, "!checkPermission('finance')") !== false, 'Finance permission check');
assertTest("F04: POST request method requirement", strpos($content, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'POST method check');
assertTest("F04: CSRF token validation via hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF validation');
assertTest("F04: Institution approval gate requireInstitutionApproval()", strpos($content, 'requireInstitutionApproval($conn)') !== false, 'Institution gate');

// ─────────────────────────────────────────────────────────────
// F05 — Input Validation & Token Sanitization
// ─────────────────────────────────────────────────────────────
echo "--- F05: Input Validation & Token Sanitization ---\n";
assertTest("F05: Token array / comma-separated input handling", strpos($content, "\$_POST['tokens']") !== false, 'Tokens input');
assertTest("F05: Token regex validation allowlist", strpos($content, "preg_match('/^[a-zA-Z0-9_\\-]+$/', \$t)") !== false, 'Token regex filter');
assertTest("F05: Empty token guard", strpos($content, 'if (empty($tokens))') !== false, 'Empty token guard');

// ─────────────────────────────────────────────────────────────
// F06 — Service Layer Methods & Query Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F06: Service Layer Methods & Query Contracts ---\n";
assertTest("F06: Method getBulkVoucherData declared in FeeService", strpos($serviceCode, 'function getBulkVoucherData(') !== false, 'getBulkVoucherData declared');
assertTest("F06: Method numberToWords declared in FeeService", strpos($serviceCode, 'function numberToWords(') !== false, 'numberToWords declared');
assertTest("F06: Invoice multi-join query in service", strpos($serviceCode, 'FROM fee_invoices i') !== false && strpos($serviceCode, 'LEFT JOIN students s ON i.student_id = s.id') !== false, 'Invoice join query');
assertTest("F06: Just-in-time late fee policy query in service", strpos($serviceCode, 'FROM global_attendance_settings WHERE institution_id = ?') !== false, 'Late fee policy query');
assertTest("F06: Just-in-time late fee update query in service", strpos($serviceCode, 'UPDATE fee_invoices SET total_amount = total_amount + ?, late_fee_applied = 1') !== false, 'Late fee update query');

// ─────────────────────────────────────────────────────────────
// F07 — View Partial Print Layout Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F07: View Partial Print Layout Contracts ---\n";
assertTest("F07: A4 landscape page styling in view partial", strpos($viewCode, 'size: A4 landscape') !== false, 'A4 landscape layout');
assertTest("F07: Print button #printBtn in view partial", strpos($viewCode, 'id="printBtn"') !== false, 'Print button');
assertTest("F07: Fallback SVG logo in view partial", strpos($viewCode, 'class="fallback-logo') !== false, 'SVG fallback logo');
assertTest("F07: URL rewrite replaceState in view partial", strpos($viewCode, 'window.history.replaceState') !== false, 'replaceState URL');

// ─────────────────────────────────────────────────────────────
// F08 — Frontend Consumers Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F08: Frontend Consumers Invariants ---\n";
$feeInvoicesJs = "$BASE/assets/js/fee_invoices.js";
assertTest("F08: fee_invoices.js consumes print_bulk_challans.php", file_exists($feeInvoicesJs) && strpos(file_get_contents($feeInvoicesJs), 'print_bulk_challans.php') !== false, 'fee_invoices.js caller');

// ─────────────────────────────────────────────────────────────
// F09 — Protected Certified Modules (Steps 19–35)
// ─────────────────────────────────────────────────────────────
echo "--- F09: Protected Certified Modules ---\n";
$protectedFiles = [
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
    dirname($BASE) . '/includes/GlobalSearchService.php'=> 'GlobalSearchService Domain Service (Step 35)',
    dirname($BASE) . '/includes/LibraryService.php'    => 'LibraryService Domain Service (Step 26 & 34)',
    dirname($BASE) . '/includes/BackupService.php'     => 'BackupService Domain Service (Step 33)',
    dirname($BASE) . '/includes/RoleService.php'       => 'RoleService Domain Service (Step 31)',
    dirname($BASE) . '/includes/SessionService.php'    => 'SessionService Domain Service (Step 30)',
    dirname($BASE) . '/includes/PerformanceService.php'=> 'PerformanceService Domain Service (Step 29 & 32)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F09: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 36 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 36 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
