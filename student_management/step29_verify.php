<?php
/**
 * Step 29 Verification Suite — Performance AJAX Module (performance_ajax.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming, zero raw SQL in dispatcher, full service delegation (PerformanceService),
 * PHP syntax lint, security gates, action routing, and protected certified modules.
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

echo "=== STEP 29: PERFORMANCE AJAX POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile  = "$BASE/performance_ajax.php";
$serviceFile = dirname($BASE) . '/includes/PerformanceService.php';
$jsFile      = "$BASE/assets/js/performance.js";
$viewFile    = "$BASE/performance.php";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$jsCode      = file_exists($jsFile) ? file_get_contents($jsFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: performance_ajax.php (thin dispatcher)", file_exists($targetFile), 'Target AJAX controller');
assertTest("F01: includes/PerformanceService.php (service)", file_exists($serviceFile), 'Performance domain service');
assertTest("F01: assets/js/performance.js (client controller)", file_exists($jsFile), 'Consumer JS controller');
assertTest("F01: performance.php (main view)", file_exists($viewFile), 'Main performance page');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: performance_ajax.php reduced below 85 lines", $lineCount <= 85, "Actual: $lineCount lines (was 409)");
assertTest("F02: Zero raw SQL queries in performance_ajax.php", strpos($content, '$conn->query(') === false && strpos($content, '$conn->prepare(') === false, 'Zero SQL in dispatcher');
assertTest("F02: Pure JSON API endpoint preserved", strpos($content, '<!DOCTYPE') === false && strpos($content, '<html') === false, 'Pure JSON endpoint');
assertTest("F02: PerformanceService required in dispatcher", strpos($content, 'PerformanceService.php') !== false, 'Service loaded');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile  => 'performance_ajax.php (dispatcher)',
    $serviceFile => 'PerformanceService.php (service)',
    $viewFile    => 'performance.php (view)',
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
assertTest("F04: Session login authentication gate present", strpos($content, "empty(\$_SESSION['user_id'])") !== false, 'Auth gate');
assertTest("F04: Student role exclusion gate present", strpos($content, "\$_SESSION['role'] ?? '') === 'student'") !== false, 'Role gate');
assertTest("F04: checkInstitutionApproval() verified", strpos($content, 'checkInstitutionApproval') !== false, 'Institution validation');
assertTest("F04: CSRF token verification via hash_equals", strpos($content, 'hash_equals') !== false, 'CSRF protection');
assertTest("F04: checkPermission('performance') enforced", strpos($content, "checkPermission('performance')") !== false, 'Permission check');
assertTest("F04: JSON Content-Type header set", strpos($content, "header('Content-Type: application/json')") !== false, 'Header contract');
assertTest("F04: Timezone synchronization present", strpos($content, 'date_default_timezone_set') !== false, 'Timezone sync');

// ─────────────────────────────────────────────────────────────
// F05 — Service Delegation for All Actions
// ─────────────────────────────────────────────────────────────
echo "--- F05: Service Delegation for All Actions ---\n";
assertTest("F05: Action 'get_performance_history' routed to PerformanceService", strpos($content, 'PerformanceService::getPerformanceHistory') !== false, 'History delegated');
assertTest("F05: Action 'get_session_filters' routed to PerformanceService", strpos($content, 'PerformanceService::getSessionFilters') !== false, 'Filters delegated');
assertTest("F05: Method getPerformanceHistory() declared in PerformanceService", strpos($serviceCode, 'function getPerformanceHistory') !== false, 'Service history method');
assertTest("F05: Method getSessionFilters() declared in PerformanceService", strpos($serviceCode, 'function getSessionFilters') !== false, 'Service filters method');

// ─────────────────────────────────────────────────────────────
// F06 — Multi-Table Aggregation & Tenant Isolation in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: Multi-Table Aggregation & Tenant Isolation in Service ---\n";
assertTest("F06: Date format validation in PerformanceService", strpos($serviceCode, "preg_match('/^\\d{4}-\\d{2}-\\d{2}\$/'") !== false, 'Date regex in service');
assertTest("F06: Multi-table aggregate query in PerformanceService", strpos($serviceCode, "FROM students s") !== false && strpos($serviceCode, "LEFT JOIN performance p") !== false, 'Aggregate query in service');
assertTest("F06: calculateWeightedScore called in PerformanceService", strpos($serviceCode, 'calculateWeightedScore(') !== false, 'Weighted scoring in service');
assertTest("F06: Unique exams count query in PerformanceService", strpos($serviceCode, "COUNT(DISTINCT p.exam_date, p.exam_type)") !== false, 'Exams count in service');
assertTest("F06: Session verification in PerformanceService", strpos($serviceCode, "SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?") !== false, 'Session check in service');
assertTest("F06: Student tenant ownership in PerformanceService", strpos($serviceCode, "SELECT id FROM students WHERE id = ? AND institution_id = ?") !== false, 'Student check in service');
assertTest("F06: Cascading technologies query in PerformanceService", strpos($serviceCode, "FROM technologies t") !== false && strpos($serviceCode, "JOIN departments d") !== false, 'Tech query in service');

// ─────────────────────────────────────────────────────────────
// F07 — Client JavaScript Consumer Invariants
// ─────────────────────────────────────────────────────────────
echo "--- F07: Client JavaScript Invariants ---\n";
assertTest("F07: performance.js calls get_session_filters", strpos($jsCode, "fd.append('action', 'get_session_filters')") !== false, 'JS session filters call');
assertTest("F07: performance.js calls get_performance_history", strpos($jsCode, "fd.append('action', 'get_performance_history')") !== false, 'JS history call');
assertTest("F07: performance.js sends CSRF token in payload", strpos($jsCode, "fd.append('csrf_token', getCsrfToken())") !== false, 'JS CSRF');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Files Integrity (Steps 24–28)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Files Integrity ---\n";
$protectedFiles = [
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
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 29 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 29 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
