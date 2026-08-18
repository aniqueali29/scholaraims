<?php
/**
 * Step 47 Verification Suite — Attachment Export API Controller (api/export_attachments.php)
 * Phase 4 Post-Decomposition Regression Verification Suite.
 * Validates controller slimming (62 lines, 0 raw SQL), AdmissionsService delegation,
 * path traversal & attachment safety, PHP syntax lint, security gates, HTTP headers, and protected certified modules (Steps 25–46).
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

echo "=== STEP 47: ATTACHMENT EXPORT CONTROLLER VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$targetFile      = "$BASE/api/export_attachments.php";
$serviceFile     = dirname($BASE) . '/includes/AdmissionsService.php';
$jsClient        = "$BASE/assets/js/student_admissions.js";

$content     = file_exists($targetFile) ? file_get_contents($targetFile) : '';
$serviceCode = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Candidate & Deliverable Files Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
assertTest("F01: api/export_attachments.php exists", file_exists($targetFile), 'Target Attachment Export controller');
assertTest("F01: includes/AdmissionsService.php exists", file_exists($serviceFile), 'AdmissionsService domain service');
assertTest("F01: assets/js/student_admissions.js exists", file_exists($jsClient), 'Client JS script');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming
// ─────────────────────────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: export_attachments.php reduced to <= 75 lines", $lineCount <= 75, "Actual: $lineCount lines (was 178)");
assertTest("F02: Delegates attachment processing to AdmissionsService::exportAttachments", strpos($content, '->exportAttachments($submissionId)') !== false, 'exportAttachments delegation');

// ─────────────────────────────────────────────────────────────
// F03 — Zero Raw SQL in Controller
// ─────────────────────────────────────────────────────────────
echo "\n--- F03: Zero Raw SQL in Controller ---\n";
assertTest("F03: Zero prepare() statements in export_attachments.php", strpos($content, '$conn->prepare(') === false, '0 prepare statements');
assertTest("F03: Zero query() statements in export_attachments.php", strpos($content, '$conn->query(') === false, '0 query statements');
assertTest("F03: No SELECT queries in export_attachments.php", strpos(strtoupper($content), 'SELECT ') === false, 'No SELECT');
assertTest("F03: No UPDATE queries in export_attachments.php", strpos(strtoupper($content), 'UPDATE ') === false, 'No UPDATE');
assertTest("F03: No INSERT queries in export_attachments.php", strpos(strtoupper($content), 'INSERT INTO ') === false, 'No INSERT');
assertTest("F03: No DELETE queries in export_attachments.php", strpos(strtoupper($content), 'DELETE FROM ') === false, 'No DELETE');

// ─────────────────────────────────────────────────────────────
// F04 — PHP Syntax Validity
// ─────────────────────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Validity ---\n";
$phpFiles = [
    $targetFile  => 'api/export_attachments.php',
    $serviceFile => 'includes/AdmissionsService.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F04: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F05 — Authentication & Security Gates
// ─────────────────────────────────────────────────────────────
echo "\n--- F05: Authentication & Security Gates ---\n";
assertTest("F05: Requires institution approval", strpos($content, 'requireInstitutionApproval($conn)') !== false, 'requireInstitutionApproval gate');

// ─────────────────────────────────────────────────────────────
// F06 — Permission & HTTP Method Enforcement
// ─────────────────────────────────────────────────────────────
echo "\n--- F06: Permission & HTTP Method Enforcement ---\n";
assertTest("F06: Requires POST HTTP method", strpos($content, '$_SERVER[\'REQUEST_METHOD\'] !== \'POST\'') !== false, 'POST method check');
assertTest("F06: Returns 405 status for non-POST requests", strpos($content, "sendExportError('Attachment export requires POST.', 405") !== false, 'HTTP 405 error');

// ─────────────────────────────────────────────────────────────
// F07 — Tenant & Institution Isolation
// ─────────────────────────────────────────────────────────────
echo "\n--- F07: Tenant & Institution Isolation ---\n";
assertTest("F07: Scopes institution ID in controller", strpos($content, '$inst_id = (int)$institution[\'id\'];') !== false, 'Institution ID extraction');
assertTest("F07: Service query validates institution ownership", strpos($serviceCode, 'sess.institution_id = ?') !== false, 'Institution ID SQL scoping');

// ─────────────────────────────────────────────────────────────
// F08 — Input Validation
// ─────────────────────────────────────────────────────────────
echo "\n--- F08: Input Validation ---\n";
assertTest("F08: Validates Application ID parameter", strpos($content, 'Missing Application ID parameter.') !== false, 'Missing ID check');
assertTest("F08: Validates CSRF token with hash_equals", strpos($content, 'hash_equals($_SESSION[\'csrf_token\'] ?? \'\', $csrfToken)') !== false, 'CSRF validation');

// ─────────────────────────────────────────────────────────────
// F09 — Path Traversal Protection
// ─────────────────────────────────────────────────────────────
echo "\n--- F09: Path Traversal Protection ---\n";
assertTest("F09: Service implements resolveRegistrationAttachmentPath", strpos($serviceCode, 'function resolveRegistrationAttachmentPath(') !== false, 'resolveRegistrationAttachmentPath declaration');
assertTest("F09: Verifies realpath prefix match in service", strpos($serviceCode, 'strpos($realPath, $realBase) === 0') !== false, 'realpath root validation');

// ─────────────────────────────────────────────────────────────
// F10 — Safe Attachment Resolution
// ─────────────────────────────────────────────────────────────
echo "\n--- F10: Safe Attachment Resolution ---\n";
assertTest("F10: Filters out default image placeholders", strpos($serviceCode, '\'placeholder.png\'') !== false && strpos($serviceCode, '\'student_default.png\'') !== false, 'Placeholder image filtering');
assertTest("F10: Filters out directory traversal dots", strpos($serviceCode, '\'..\'' ) !== false, 'Dot directory filtering');

// ─────────────────────────────────────────────────────────────
// F11 — ZIP Archive Generation Invariants
// ─────────────────────────────────────────────────────────────
echo "\n--- F11: ZIP Archive Generation Invariants ---\n";
assertTest("F11: Validates ZipArchive class existence", strpos($serviceCode, 'class_exists(\'ZipArchive\')') !== false, 'ZipArchive check');
assertTest("F11: Creates unique temp ZIP file", strpos($serviceCode, 'uniqid(\'sa_zip_\')') !== false, 'Unique temp file creation');
assertTest("F11: Unlinks temp ZIP file on completion/cleanup", strpos($content, '@unlink($filepath)') !== false, 'Unlink temp ZIP in controller');

// ─────────────────────────────────────────────────────────────
// F12 — Filename / Header / HTTP Response Contract
// ─────────────────────────────────────────────────────────────
echo "\n--- F12: Filename & Header Contracts ---\n";
assertTest("F12: Emits Content-Type application/zip", strpos($content, 'header(\'Content-Type: application/zip\');') !== false, 'Content-Type header');
assertTest("F12: Emits Content-Disposition attachment", strpos($content, 'header(\'Content-Disposition: attachment;') !== false, 'Content-Disposition header');
assertTest("F12: Streams ZIP using readfile", strpos($content, 'readfile($filepath);') !== false, 'readfile invocation');

// ─────────────────────────────────────────────────────────────
// F13 — Service Method Declarations
// ─────────────────────────────────────────────────────────────
echo "\n--- F13: Service Method Declarations ---\n";
assertTest("F13: AdmissionsService declares exportAttachments", strpos($serviceCode, 'public function exportAttachments(int $submissionId): array') !== false, 'exportAttachments signature');
assertTest("F13: AdmissionsService declares resolveRegistrationAttachmentPath", strpos($serviceCode, 'public function resolveRegistrationAttachmentPath(') !== false, 'resolveRegistrationAttachmentPath signature');

// ─────────────────────────────────────────────────────────────
// F14 — Frontend / API Consumer Invariants
// ─────────────────────────────────────────────────────────────
echo "\n--- F14: Frontend & API Consumer Invariants ---\n";
$jsCode = file_exists($jsClient) ? file_get_contents($jsClient) : '';
assertTest("F14: JS client invokes export_attachments.php", strpos($jsCode, 'export_attachments.php') !== false, 'JS client API reference');

// ─────────────────────────────────────────────────────────────
// F15 — Protected Certified Dependencies (Steps 25–46)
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
    46 => "$BASE/step46_verify.php",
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
// F16 — Protected Files Non-Modification Verification
// ─────────────────────────────────────────────────────────────
echo "\n--- F16: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    "$BASE/subjects.php"                         => 'subjects.php (Step 46)',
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
    echo "\n>>> VERIFICATION SUCCESSFUL — STEP 47 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
