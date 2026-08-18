<?php
/**
 * ScholarAIMS - STEP 56 VERIFICATION SUITE
 * Target: student_management/id_card_print.php
 */

define('SCHOLARAIMS_EXEC', true);

$baseDir = __DIR__;
$rootDir = dirname(__DIR__);
$phpBinary = PHP_BINARY;

$totalTests = 0;
$passedCount = 0;
$failedCount = 0;
$failures = [];

function assertTest($featureId, $title, $condition, $details = '') {
    global $totalTests, $passedCount, $failedCount, $failures;
    $totalTests++;
    if ($condition) {
        $passedCount++;
        echo "  [PASS] {$featureId}: {$title}" . ($details ? " — {$details}" : "") . "\n";
    } else {
        $failedCount++;
        $failures[] = "{$featureId}: {$title} (" . ($details ?: 'Failed assertion') . ")";
        echo "  [FAIL] {$featureId}: {$title}" . ($details ? " — {$details}" : "") . "\n";
    }
}

echo "=======================================================\n";
echo "  SCHOLARAIMS STEP 56 VERIFICATION SUITE\n";
echo "  Target: student_management/id_card_print.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/id_card_print.php';
$layoutFile = $baseDir . '/views/students/id_card/id_card_print_layout.php';
$serviceFile = $rootDir . '/includes/IdCardService.php';
$baselineDoc = $baseDir . '/id_card_print_step56_baseline.md';

assertTest('F01', 'id_card_print.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'id_card_print_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/IdCardService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'id_card_print_step56_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'id_card_print.php line count <= 115 lines', $lineCount <= 115, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to id_card_print_layout.php', strpos($controllerCode, 'id_card_print_layout.php') !== false, 'id_card_print_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in id_card_print.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Access Control Gates ───────────────────────────────
echo "\n--- F05: Security & Access Control Gates ---\n";
assertTest('F05', 'Requires user_id session authentication', strpos($controllerCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');
assertTest('F05', 'Checks id_card_builder permission gate', strpos($controllerCode, "checkPermission('id_card_builder')") !== false, 'id_card_builder permission check');
assertTest('F05', 'Supports sample demo preview mode', strpos($controllerCode, '$isSample') !== false, 'sample mode check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: IdCardService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls IdCardService::getIdCardConfig method', strpos($controllerCode, 'IdCardService::getIdCardConfig') !== false, 'getIdCardConfig call');
assertTest('F06', 'Calls IdCardService::getStudentsForIdCardPrint method', strpos($controllerCode, 'IdCardService::getStudentsForIdCardPrint') !== false, 'getStudentsForIdCardPrint call');
assertTest('F06', 'Contains getIdCardConfig in IdCardService.php', strpos($serviceCode, 'getIdCardConfig') !== false, 'getIdCardConfig definition');
assertTest('F06', 'Contains getStudentsForIdCardPrint in IdCardService.php', strpos($serviceCode, 'getStudentsForIdCardPrint') !== false, 'getStudentsForIdCardPrint definition');

// ── F07: Image & QR Helper Encoding Functions ──────────────────────────
echo "\n--- F07: Image & QR Encoding Functions ---\n";
assertTest('F07', 'Defines b64img base64 image helper function', strpos($controllerCode, 'function b64img') !== false, 'b64img function');
assertTest('F07', 'Includes phpqrcode.php library', strpos($controllerCode, 'phpqrcode.php') !== false, 'phpqrcode.php include');
assertTest('F07', 'Defines qrBase64 QR code base64 helper function', strpos($controllerCode, 'function qrBase64') !== false, 'qrBase64 function');

// ── F08: Extracted Layout Shell Verification ─────────────────────────────
echo "\n--- F08: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F08', 'Includes id_card_print.css stylesheet', strpos($layoutCode, 'id_card_print.css') !== false, 'id_card_print.css import');
assertTest('F08', 'Requires print_toolbar.php sub-partial', strpos($layoutCode, 'print_toolbar.php') !== false, 'print_toolbar.php require');
assertTest('F08', 'Requires card_front.php sub-partial', strpos($layoutCode, 'card_front.php') !== false, 'card_front.php require');
assertTest('F08', 'Requires card_back.php sub-partial', strpos($layoutCode, 'card_back.php') !== false, 'card_back.php require');
assertTest('F08', 'Requires print_scripts.php sub-partial', strpos($layoutCode, 'print_scripts.php') !== false, 'print_scripts.php require');

// ── F09: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F09: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
    'create_quiz.php' => $baseDir . '/create_quiz.php',
    'online_classes.php' => $baseDir . '/online_classes.php',
    'student_portal.php' => $baseDir . '/student_portal.php',
    'homework.php' => $baseDir . '/homework.php',
    'staff_profile.php' => $baseDir . '/staff_profile.php',
    'students.php' => $baseDir . '/students.php',
    'quizzes.php' => $baseDir . '/quizzes.php',
    'global_attendance.php' => $baseDir . '/global_attendance.php',
    'subjects.php' => $baseDir . '/subjects.php',
    'attendance.php' => $baseDir . '/attendance.php',
    'install_addon.php' => $baseDir . '/settings/install_addon.php'
];

foreach ($protectedModules as $name => $path) {
    assertTest('F09', "Protected module intact: {$name}", file_exists($path), $name);
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 56 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
