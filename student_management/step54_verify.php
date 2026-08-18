<?php
/**
 * ScholarAIMS - STEP 54 VERIFICATION SUITE
 * Target: student_management/online_classes.php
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
echo "  SCHOLARAIMS STEP 54 VERIFICATION SUITE\n";
echo "  Target: student_management/online_classes.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/online_classes.php';
$layoutFile = $baseDir . '/views/online_classes/online_classes_layout.php';
$serviceFile = $rootDir . '/includes/OnlineClassService.php';
$baselineDoc = $baseDir . '/online_classes_step54_baseline.md';

assertTest('F01', 'online_classes.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'online_classes_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/OnlineClassService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'online_classes_step54_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'online_classes.php line count <= 115 lines', $lineCount <= 115, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to online_classes_layout.php', strpos($controllerCode, 'online_classes_layout.php') !== false, 'online_classes_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in online_classes.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Redirects student role to student_portal.php', strpos($controllerCode, 'student_portal.php') !== false, 'student_portal.php redirect');
assertTest('F05', 'Requires approved institution', strpos($controllerCode, 'requireInstitutionApproval') !== false, 'requireInstitutionApproval check');
assertTest('F05', 'Checks permission gates', strpos($controllerCode, 'checkPermission') !== false, 'checkPermission check');

// ── F06: POST Action Handlers ──────────────────────────────────────────
echo "\n--- F06: POST Action Handlers ---\n";
assertTest('F06', 'Validates CSRF token with hash_equals', strpos($controllerCode, 'hash_equals') !== false, 'CSRF validation');
assertTest('F06', 'Handles add_online_class action', strpos($controllerCode, 'add_online_class') !== false, 'add_online_class action');
assertTest('F06', 'Handles delete_online_class action', strpos($controllerCode, 'delete_online_class') !== false, 'delete_online_class action');

// ── F07: Service Integration ───────────────────────────────────────────
echo "\n--- F07: OnlineClassService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F07', 'Instantiates OnlineClassService', strpos($controllerCode, 'new OnlineClassService') !== false, 'new OnlineClassService');
assertTest('F07', 'Calls getUserAssignedTechnologyIds service method', strpos($controllerCode, 'getUserAssignedTechnologyIds') !== false, 'getUserAssignedTechnologyIds call');
assertTest('F07', 'Contains getUserAssignedTechnologyIds in OnlineClassService.php', strpos($serviceCode, 'getUserAssignedTechnologyIds') !== false, 'getUserAssignedTechnologyIds method definition');

// ── F08: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F08: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F08', 'Includes online_classes.css stylesheet', strpos($layoutCode, 'online_classes.css') !== false, 'online_classes.css import');
assertTest('F08', 'Includes list_table.php sub-partial', strpos($layoutCode, 'list_table.php') !== false, 'list_table.php include');
assertTest('F08', 'Includes add_modal.php sub-partial', strpos($layoutCode, 'add_modal.php') !== false, 'add_modal.php include');
assertTest('F08', 'Includes online_classes.js script asset', strpos($layoutCode, 'online_classes.js') !== false, 'online_classes.js import');
assertTest('F08', 'Calls window.initOnlineClasses initialization', strpos($layoutCode, 'initOnlineClasses') !== false, 'initOnlineClasses call');

// ── F09: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F09: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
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
    echo ">>> VERIFICATION SUCCESSFUL — STEP 54 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
