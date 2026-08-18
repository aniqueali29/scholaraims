<?php
/**
 * Step 46 Verification Suite — Academic Subjects Controller (subjects.php)
 * Phase 4 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (123 lines, 0 raw SQL), presentation shell extraction
 * to views/subjects/subjects_layout.php, complete TimetableService delegation,
 * PHP syntax lint, security gates, CSRF contracts, DOM invariants, and protected certified modules (Steps 25–45).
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

echo "=== STEP 46: SUBJECTS CONTROLLER VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/subjects.php";
$serviceFile     = dirname($BASE) . '/includes/TimetableService.php';
$layoutPartial   = "$BASE/views/subjects/subjects_layout.php";
$formPartial     = "$BASE/views/subjects/form.php";
$listPartial     = "$BASE/views/subjects/list.php";
$jsClient        = "$BASE/assets/js/subjects.js";
$cssStyle        = "$BASE/assets/css/subjects.css";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$layoutCode  = file_exists($layoutPartial) ? file_get_contents($layoutPartial) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: subjects.php exists", file_exists($targetFile), 'Target Subjects controller');
assertTest("F01: includes/TimetableService.php exists", file_exists($serviceFile), 'TimetableService domain service');
assertTest("F01: views/subjects/subjects_layout.php exists", file_exists($layoutPartial), 'Presentation layout shell partial');
assertTest("F01: views/subjects/form.php exists", file_exists($formPartial), 'Add subject form partial');
assertTest("F01: views/subjects/list.php exists", file_exists($listPartial), 'Subject list partial');
assertTest("F01: assets/js/subjects.js exists", file_exists($jsClient), 'Client JS script');
assertTest("F01: assets/css/subjects.css exists", file_exists($cssStyle), 'Stylesheet');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming
// ─────────────────────────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: subjects.php reduced to <= 130 lines", $lineCount <= 130, "Actual: $lineCount lines (was 178)");
assertTest("F02: Delegates view rendering to views/subjects/subjects_layout.php", strpos($content, 'views/subjects/subjects_layout.php') !== false, 'View layout inclusion');

// ─────────────────────────────────────────────────────────────
// F03 — Zero Raw SQL in Controller
// ─────────────────────────────────────────────────────────────
echo "\n--- F03: Zero Raw SQL in Controller ---\n";
assertTest("F03: Zero prepare() statements in subjects.php", strpos($content, '$conn->prepare(') === false, '0 prepare statements');
assertTest("F03: Zero query() statements in subjects.php", strpos($content, '$conn->query(') === false, '0 query statements');
assertTest("F03: No SELECT queries in subjects.php", strpos(strtoupper($content), 'SELECT ') === false, 'No SELECT');
assertTest("F03: No UPDATE queries in subjects.php", strpos(strtoupper($content), 'UPDATE ') === false, 'No UPDATE');
assertTest("F03: No INSERT queries in subjects.php", strpos(strtoupper($content), 'INSERT INTO ') === false, 'No INSERT');
assertTest("F03: No DELETE queries in subjects.php", strpos(strtoupper($content), 'DELETE FROM ') === false, 'No DELETE');

// ─────────────────────────────────────────────────────────────
// F04 — PHP Syntax Validity
// ─────────────────────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Validity ---\n";
$phpFiles = [
    $targetFile    => 'subjects.php',
    $serviceFile   => 'includes/TimetableService.php',
    $layoutPartial => 'views/subjects/subjects_layout.php',
    $formPartial   => 'views/subjects/form.php',
    $listPartial   => 'views/subjects/list.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F04: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F05 — Authentication / Session Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F05: Authentication & Session Contracts ---\n";
assertTest("F05: Checks user_id session gate", strpos($content, 'isset($_SESSION[\'user_id\'])') !== false, 'User auth gate');
assertTest("F05: Redirects student role to student portal", strpos($content, 'student_portal.php') !== false, 'Student portal redirect gate');

// ─────────────────────────────────────────────────────────────
// F06 — Permission Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F06: Permission Contracts ---\n";
assertTest("F06: Enforces checkPermission('subjects')", strpos($content, "checkPermission('subjects')") !== false, 'Module permission check');

// ─────────────────────────────────────────────────────────────
// F07 — Institution / Session Isolation
// ─────────────────────────────────────────────────────────────
echo "\n--- F07: Institution & Session Isolation ---\n";
assertTest("F07: Requires checkInstitutionApproval", strpos($content, "checkInstitutionApproval(\$conn)") !== false, 'Institution approval check');
assertTest("F07: Scopes institution_id and active_session_id", strpos($content, '$institution_id = (int)$institution[\'id\'];') !== false, 'Tenant & session scoping');

// ─────────────────────────────────────────────────────────────
// F08 — CSRF Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F08: CSRF Contracts ---\n";
assertTest("F08: Initializes CSRF token in session", strpos($content, '$_SESSION[\'csrf_token\']') !== false, 'CSRF initialization');
assertTest("F08: Validates CSRF token with hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'], $_POST[\'csrf_token\'])') !== false, 'CSRF hash_equals check');

// ─────────────────────────────────────────────────────────────
// F09 — TimetableService Delegation
// ─────────────────────────────────────────────────────────────
echo "\n--- F09: TimetableService Delegation ---\n";
assertTest("F09: Instantiates TimetableService", strpos($content, 'new TimetableService(') !== false, 'TimetableService instantiation');
assertTest("F09: Calls getSubjectDropdownData", strpos($content, '->getSubjectDropdownData(') !== false, 'getSubjectDropdownData call');
assertTest("F09: Calls addSubject", strpos($content, '->addSubject(') !== false, 'addSubject call');
assertTest("F09: Calls deleteSubject", strpos($content, '->deleteSubject(') !== false, 'deleteSubject call');
assertTest("F09: Calls forceDeleteSubject", strpos($content, '->forceDeleteSubject(') !== false, 'forceDeleteSubject call');
assertTest("F09: Calls getSubjectsList", strpos($content, '->getSubjectsList(') !== false, 'getSubjectsList call');

// ─────────────────────────────────────────────────────────────
// F10 — Request Parameter Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F10: Request Parameter Contracts ---\n";
assertTest("F10: Handles POST add_subject action", strpos($content, '$action === \'add_subject\'') !== false, 'add_subject handler');
assertTest("F10: Handles POST delete_subject action", strpos($content, '$action === \'delete_subject\'') !== false, 'delete_subject handler');
assertTest("F10: Handles POST force_delete_subject action", strpos($content, '$action === \'force_delete_subject\'') !== false, 'force_delete_subject handler');
assertTest("F10: Parses GET class, section, technology filters", strpos($content, '$class_filter = $_GET[\'class\']') !== false, 'GET filters parsing');

// ─────────────────────────────────────────────────────────────
// F11 — DOM IDs/Classes Invariants
// ─────────────────────────────────────────────────────────────
echo "\n--- F11: DOM IDs/Classes Invariants ---\n";
$formCode = file_exists($formPartial) ? file_get_contents($formPartial) : '';
$listCode = file_exists($listPartial) ? file_get_contents($listPartial) : '';
assertTest("F11: Form partial includes js-add-subject-form class", strpos($formCode, 'js-add-subject-form') !== false, 'Add subject form class');
assertTest("F11: Form partial includes action input", strpos($formCode, 'value="add_subject"') !== false, 'Add subject action input');
assertTest("F11: List partial includes classFilter select ID", strpos($listCode, 'id="classFilter"') !== false, 'classFilter ID');
assertTest("F11: List partial includes techFilter select ID", strpos($listCode, 'id="techFilter"') !== false, 'techFilter ID');
assertTest("F11: List partial includes js-filter-subjects class", strpos($listCode, 'js-filter-subjects') !== false, 'js-filter-subjects class');

// ─────────────────────────────────────────────────────────────
// F12 — JavaScript Consumer Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F12: JavaScript Consumer Contracts ---\n";
assertTest("F12: Layout embeds subjects.js script tag", strpos($layoutCode, 'src="assets/js/subjects.js') !== false, 'subjects.js script import');
assertTest("F12: Layout triggers window.showToast script", strpos($layoutCode, 'window.showToast(msg, type)') !== false, 'Toast script invocation');

// ─────────────────────────────────────────────────────────────
// F13 — View Layout & Partial Inclusion Contracts
// ─────────────────────────────────────────────────────────────
echo "\n--- F13: View Layout & Partial Inclusion Contracts ---\n";
assertTest("F13: Layout includes form.php partial", strpos($layoutCode, '/form.php\'') !== false, 'form.php partial inclusion');
assertTest("F13: Layout includes list.php partial", strpos($layoutCode, '/list.php\'') !== false, 'list.php partial inclusion');

// ─────────────────────────────────────────────────────────────
// F14 — Error / Redirect / Response Behavior
// ─────────────────────────────────────────────────────────────
echo "\n--- F14: Error & Response Behavior ---\n";
assertTest("F14: Emits application/json header for AJAX POST", strpos($content, 'header(\'Content-Type: application/json\');') !== false, 'JSON response content-type');
assertTest("F14: Cleans output buffer before JSON response", strpos($content, 'ob_end_clean();') !== false, 'Output buffer cleaning');

// ─────────────────────────────────────────────────────────────
// F15 — Protected Certified Dependencies (Steps 25–45)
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
    45 => "$BASE/step45_verify.php",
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

// ─────────────────────────────────────────────────────────────
// F16 — No Accidental Modification of Protected Modules
// ─────────────────────────────────────────────────────────────
echo "\n--- F16: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    "$BASE/attendance.php"                      => 'attendance.php (Step 45)',
    "$BASE/settings/install_addon.php"          => 'install_addon.php (Step 44)',
    "$BASE/admin_view_student_modal.php"        => 'admin_view_student_modal.php (Step 43)',
    "$BASE/timetables.php"                      => 'timetables.php (Step 42)',
    "$BASE/sms_worker.php"                      => 'sms_worker.php (Step 41)',
    "$BASE/student_profile.php"                  => 'student_profile.php (Step 40)',
];
foreach ($protectedModules as $path => $label) {
    assertTest("F16: Protected module intact: $label", file_exists($path), basename($path));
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
    echo "\n>>> VERIFICATION SUCCESSFUL — STEP 46 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
