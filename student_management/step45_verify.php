<?php
/**
 * Step 45 Verification Suite — Attendance Controller (attendance.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (130 lines, 0 raw SQL), presentation shell extraction
 * to views/attendance/attendance_layout.php, complete AttendanceService delegation,
 * PHP syntax lint, security gates, CSRF contracts, DOM invariants, and protected certified modules (Steps 25–44).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(180);

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $desc, bool $cond, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($cond) {
        $passed++;
        $msg = "[PASS] $desc" . ($detail ? " — $detail" : '');
        $results[] = $msg;
        echo "  $msg\n";
    } else {
        $failed++;
        $msg = "[FAIL] $desc" . ($detail ? " — $detail" : '');
        $results[] = $msg;
        echo "  $msg\n";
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

echo "=== STEP 45: ATTENDANCE CONTROLLER VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/attendance.php";
$serviceFile     = dirname($BASE) . '/includes/AttendanceService.php';
$layoutPartial   = "$BASE/views/attendance/attendance_layout.php";
$headerNav       = "$BASE/views/attendance/subject/header_nav.php";
$manualMode      = "$BASE/views/attendance/subject/manual_mode.php";
$individualMode  = "$BASE/views/attendance/subject/individual_mode.php";
$qrMode          = "$BASE/views/attendance/subject/qr_mode.php";
$summarySidebar  = "$BASE/views/attendance/subject/summary_sidebar.php";
$modalsPartial   = "$BASE/views/attendance/subject/modals.php";
$jsClient        = "$BASE/assets/js/attendance.js";
$cssStyle        = "$BASE/assets/css/attendance.css";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($layoutPartial) ? file_get_contents($layoutPartial) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: attendance.php exists", file_exists($targetFile), 'Target Attendance controller');
assertTest("F01: includes/AttendanceService.php exists", file_exists($serviceFile), 'AttendanceService domain service');
assertTest("F01: views/attendance/attendance_layout.php exists", file_exists($layoutPartial), 'Presentation layout shell partial');
assertTest("F01: views/attendance/subject/header_nav.php exists", file_exists($headerNav), 'Header navigation partial');
assertTest("F01: views/attendance/subject/manual_mode.php exists", file_exists($manualMode), 'Manual mode partial');
assertTest("F01: views/attendance/subject/individual_mode.php exists", file_exists($individualMode), 'Individual mode partial');
assertTest("F01: views/attendance/subject/qr_mode.php exists", file_exists($qrMode), 'QR mode partial');
assertTest("F01: views/attendance/subject/summary_sidebar.php exists", file_exists($summarySidebar), 'Summary sidebar partial');
assertTest("F01: views/attendance/subject/modals.php exists", file_exists($modalsPartial), 'Modals partial');
assertTest("F01: assets/js/attendance.js exists", file_exists($jsClient), 'Client JS script');
assertTest("F01: assets/css/attendance.css exists", file_exists($cssStyle), 'Stylesheet');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "\n--- F02: Controller Slimming & Zero Raw SQL ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: attendance.php reduced to <= 135 lines", $lineCount <= 135, "Actual: $lineCount lines (was 185)");
assertTest("F02: Zero raw SQL queries in attendance.php", strpos($content, '$conn->prepare(') === false && strpos($content, '$conn->query(') === false, '0 raw SQL in controller');
assertTest("F02: Delegates view rendering to views/attendance/attendance_layout.php", strpos($content, 'views/attendance/attendance_layout.php') !== false, 'View layout inclusion');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "\n--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $targetFile    => 'attendance.php',
    $serviceFile   => 'includes/AttendanceService.php',
    $layoutPartial => 'views/attendance/attendance_layout.php',
    $headerNav     => 'views/attendance/subject/header_nav.php',
    $manualMode    => 'views/attendance/subject/manual_mode.php',
    $individualMode=> 'views/attendance/subject/individual_mode.php',
    $qrMode        => 'views/attendance/subject/qr_mode.php',
    $summarySidebar=> 'views/attendance/subject/summary_sidebar.php',
    $modalsPartial => 'views/attendance/subject/modals.php'
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Execution Paths Validation
// ─────────────────────────────────────────────────────────────
echo "\n--- F04: Execution Paths Validation ---\n";
assertTest("F04: Handles GET non-AJAX app shell redirect", strpos($content, 'header("Location: index.php?module=attendance.php");') !== false, 'Non-AJAX redirect contract');
assertTest("F04: Handles POST mark_attendance action", strpos($content, '$action === \'mark_attendance\'') !== false, 'mark_attendance action handler');

// ─────────────────────────────────────────────────────────────
// F05 — Authentication & Session Gates
// ─────────────────────────────────────────────────────────────
echo "\n--- F05: Authentication & Session Gates ---\n";
assertTest("F05: Checks user_id session gate", strpos($content, 'isset($_SESSION[\'user_id\'])') !== false, 'User auth gate');
assertTest("F05: Redirects student role to student portal", strpos($content, 'student_portal.php') !== false, 'Student portal redirect gate');

// ─────────────────────────────────────────────────────────────
// F06 — Permission Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F06: Permission Contracts ---\n";
assertTest("F06: Enforces checkPermission('attendance')", strpos($content, "checkPermission('attendance')") !== false, 'Module permission check');

// ─────────────────────────────────────────────────────────────
// F07 — CSRF Token Validation
// ─────────────────────────────────────────────────────────────
echo "\n--- F07: CSRF Token Validation ---\n";
assertTest("F07: Initializes CSRF token in session", strpos($content, '$_SESSION[\'csrf_token\']') !== false, 'CSRF initialization');
assertTest("F07: Validates CSRF token with hash_equals", strpos($content, 'hash_equals($csrf_token, $_POST[\'csrf_token\'])') !== false, 'CSRF hash_equals check');

// ─────────────────────────────────────────────────────────────
// F08 — Institution & Tenant Isolation
// ─────────────────────────────────────────────────────────────
echo "\n--- F08: Institution & Tenant Isolation ---\n";
assertTest("F08: Requires institution approval", strpos($content, "requireInstitutionApproval(\$conn, 'institution_register.php')") !== false, 'Institution approval check');
assertTest("F08: Scopes institution_id and active_session_id", strpos($content, '$institution_id = (int)$institution[\'id\'];') !== false, 'Tenant & session scoping');

// ─────────────────────────────────────────────────────────────
// F09 — AttendanceService Ownership
// ─────────────────────────────────────────────────────────────
echo "\n--- F09: AttendanceService Ownership ---\n";
assertTest("F09: Instantiates AttendanceService", strpos($content, 'new AttendanceService(') !== false, 'AttendanceService instantiation');
assertTest("F09: Calls markAttendanceBatch", strpos($content, '->markAttendanceBatch(') !== false, 'markAttendanceBatch call');
assertTest("F09: Calls getTechnologies", strpos($content, '->getTechnologies()') !== false, 'getTechnologies call');
assertTest("F09: Calls getClasses", strpos($content, '->getClasses()') !== false, 'getClasses call');
assertTest("F09: Calls getSections", strpos($content, '->getSections()') !== false, 'getSections call');
assertTest("F09: Calls getSubjectsForClass", strpos($content, '->getSubjectsForClass(') !== false, 'getSubjectsForClass call');
assertTest("F09: Calls getStudentsForAttendance", strpos($content, '->getStudentsForAttendance(') !== false, 'getStudentsForAttendance call');
assertTest("F09: Calls getAttendanceStats", strpos($content, '->getAttendanceStats(') !== false, 'getAttendanceStats call');

// ─────────────────────────────────────────────────────────────
// F10 — Zero Raw SQL in Controller
// ─────────────────────────────────────────────────────────────
echo "\n--- F10: Zero Raw SQL in Controller ---\n";
assertTest("F10: No SELECT statements in attendance.php", strpos(strtoupper($content), 'SELECT ') === false, 'No SELECT query');
assertTest("F10: No UPDATE statements in attendance.php", strpos(strtoupper($content), 'UPDATE ') === false, 'No UPDATE query');
assertTest("F10: No INSERT statements in attendance.php", strpos(strtoupper($content), 'INSERT INTO ') === false, 'No INSERT query');
assertTest("F10: No DELETE statements in attendance.php", strpos(strtoupper($content), 'DELETE FROM ') === false, 'No DELETE query');

// ─────────────────────────────────────────────────────────────
// F11 — View Layout DOM Invariants
// ─────────────────────────────────────────────────────────────
echo "\n--- F11: View Layout DOM Invariants ---\n";
assertTest("F11: Layout includes attendanceTabs UL", strpos($layoutCode, 'id="attendanceTabs"') !== false, 'Tabs UL element');
assertTest("F11: Layout includes manual-mode tab", strpos($layoutCode, 'id="manual-tab"') !== false, 'Manual mode tab button');
assertTest("F11: Layout includes individual-mode tab", strpos($layoutCode, 'id="individual-tab"') !== false, 'Individual mode tab button');
assertTest("F11: Layout includes qr-mode tab", strpos($layoutCode, 'id="qr-tab"') !== false, 'QR mode tab button');
assertTest("F11: Layout includes header_nav partial", strpos($layoutCode, '/subject/header_nav.php') !== false, 'header_nav partial inclusion');
assertTest("F11: Layout includes manual_mode partial", strpos($layoutCode, '/subject/manual_mode.php') !== false, 'manual_mode partial inclusion');
assertTest("F11: Layout includes individual_mode partial", strpos($layoutCode, '/subject/individual_mode.php') !== false, 'individual_mode partial inclusion');
assertTest("F11: Layout includes qr_mode partial", strpos($layoutCode, '/subject/qr_mode.php') !== false, 'qr_mode partial inclusion');
assertTest("F11: Layout includes summary_sidebar partial", strpos($layoutCode, '/subject/summary_sidebar.php') !== false, 'summary_sidebar partial inclusion');
assertTest("F11: Layout includes modals partial", strpos($layoutCode, '/subject/modals.php') !== false, 'modals partial inclusion');

// ─────────────────────────────────────────────────────────────
// F12 — Form & Filter Inputs
// ─────────────────────────────────────────────────────────────
echo "\n--- F12: Form & Filter Inputs ---\n";
assertTest("F12: Parses selected_date GET filter", strpos($content, '$selected_date = $_GET[\'date\']') !== false, 'Date filter parsing');
assertTest("F12: Parses class_filter GET filter", strpos($content, '$class_filter = trim($_GET[\'class\']') !== false, 'Class filter parsing');
assertTest("F12: Parses section_filter GET filter", strpos($content, '$section_filter = trim($_GET[\'section\']') !== false, 'Section filter parsing');
assertTest("F12: Parses subject_filter GET filter", strpos($content, '$subject_filter = intval($_GET[\'subject\']') !== false, 'Subject filter parsing');
assertTest("F12: Parses technology_filter GET filter", strpos($content, '$technology_filter = intval($_GET[\'technology\']') !== false, 'Technology filter parsing');

// ─────────────────────────────────────────────────────────────
// F13 — JavaScript Consumer Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F13: JavaScript Consumer Contracts ---\n";
assertTest("F13: Layout embeds csrf-token meta tag", strpos($layoutCode, '<meta name="csrf-token"') !== false, 'CSRF meta tag');
assertTest("F13: Layout imports attendance.js script", strpos($layoutCode, 'src="assets/js/attendance.js') !== false, 'attendance.js script import');
assertTest("F13: Layout imports qrcode.min.js script", strpos($layoutCode, 'qrcode.min.js') !== false, 'qrcode.min.js script import');

// ─────────────────────────────────────────────────────────────
// F14 — Response & Error Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F14: Response & Error Contracts ---\n";
assertTest("F14: Returns JSON response for AJAX POST mark_attendance", strpos($content, 'echo json_encode([') !== false, 'JSON response format');
assertTest("F14: Validates date format and future date restriction", strpos($content, 'Cannot mark attendance for future dates') !== false, 'Future date validation');

// ─────────────────────────────────────────────────────────────
// F15 — Protected Certified Dependencies (Steps 25–44)
// ─────────────────────────────────────────────────────────────
echo "\n--- F15: Protected Certified Dependencies Regression Suites ---\n";
$suiteFiles = [
    25 => "$BASE/step25_verify.php",
    26 => "$BASE/step26_verify.php",
    27 => "$BASE/step27_verify.php",
    28 => "$BASE/step28_verify.php",
    29 => "$BASE/step29_verify.php",
    30 => "$BASE/step30_verify.php",
    31 => "$BASE/step31_verify.php",
    32 => "$BASE/step32_verify.php",
    33 => "$BASE/step33_verify.php",
    34 => "$BASE/step34_verify.php",
    35 => "$BASE/step35_verify.php",
    36 => "$BASE/step36_verify.php",
    37 => "$BASE/step37_verify.php",
    38 => "$BASE/step38_verify.php",
    39 => "$BASE/step39_verify.php",
    40 => "$BASE/step40_verify.php",
    41 => "$BASE/step41_verify.php",
    42 => "$BASE/step42_verify.php",
    43 => "$BASE/step43_verify.php",
    44 => "$BASE/step44_verify.php",
];

$allRegressionsPassed = true;
foreach ($suiteFiles as $stepNum => $suitePath) {
    if (!file_exists($suitePath)) {
        assertTest("F15: Step $stepNum suite exists", false, "Missing $suitePath");
        $allRegressionsPassed = false;
        continue;
    }
    $output = []; $exitCode = 0;
    exec("\"$phpBinary\" \"$suitePath\" 2>&1", $output, $exitCode);
    $lastLine = end($output);
    $isOk = ($exitCode === 0);
    assertTest("F15: Step $stepNum regression suite passed", $isOk, "Exit Code: $exitCode | Last line: " . substr($lastLine, 0, 80));
    if (!$isOk) $allRegressionsPassed = false;
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: " . ($passed + $failed) . " | Passed: $passed | Failed: $failed\n";
echo "=======================================================\n";

if ($failed > 0) {
    echo "\nFailed tests:\n";
    foreach ($results as $r) {
        if (strpos($r, '[FAIL]') === 0) {
            echo "  $r\n";
        }
    }
}

if ($failed === 0) {
    echo "\n>>> VERIFICATION SUCCESSFUL — STEP 45 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
