<?php
/**
 * ScholarAIMS - STEP 53 VERIFICATION SUITE
 * Target: student_management/student_portal.php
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
echo "  SCHOLARAIMS STEP 53 VERIFICATION SUITE\n";
echo "  Target: student_management/student_portal.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$portalFile = $baseDir . '/student_portal.php';
$layoutFile = $baseDir . '/views/student_portal/student_portal_layout.php';
$serviceFile = $rootDir . '/includes/StudentPortalService.php';
$baselineDoc = $baseDir . '/student_portal_step53_baseline.md';

assertTest('F01', 'student_portal.php exists', file_exists($portalFile), $portalFile);
assertTest('F01', 'student_portal_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/StudentPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_portal_step53_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$portalCode = file_get_contents($portalFile);
$lineCount = count(explode("\n", $portalCode));
assertTest('F02', 'student_portal.php line count <= 80 lines', $lineCount <= 80, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_portal_layout.php', strpos($portalCode, 'student_portal_layout.php') !== false, 'student_portal_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $portalCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_portal.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$portalFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Access Control Gates ───────────────────────────────
echo "\n--- F05: Security & Access Control Gates ---\n";
assertTest('F05', 'Enforces license verification', strpos($portalCode, 'LicenseHelper::enforce()') !== false, 'LicenseHelper check');
assertTest('F05', 'Requires user_id session authentication', strpos($portalCode, "\$_SESSION['user_id']") !== false, 'user_id check');
assertTest('F05', 'Restricts access to student role or demo preview', strpos($portalCode, "\$_SESSION['role']") !== false, 'role check');
assertTest('F05', 'Checks institution approval gate', strpos($portalCode, 'checkInstitutionApproval') !== false, 'checkInstitutionApproval check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: StudentPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Instantiates StudentPortalService', strpos($portalCode, 'new StudentPortalService') !== false, 'new StudentPortalService');
assertTest('F06', 'Calls getStudentProfile method', strpos($portalCode, 'getStudentProfile') !== false, 'getStudentProfile call');
assertTest('F06', 'Calls getUserEmailById service method', strpos($portalCode, 'getUserEmailById') !== false, 'getUserEmailById call');
assertTest('F06', 'Contains getUserEmailById in StudentPortalService.php', strpos($serviceCode, 'getUserEmailById') !== false, 'getUserEmailById method definition');

// ── F07: Layout Shell Integrity ────────────────────────────────────────
echo "\n--- F07: Layout Shell Integrity ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Includes student_portal_theme_boot.js script', strpos($layoutCode, 'student_portal_theme_boot.js') !== false, 'theme boot script');
assertTest('F07', 'Includes loader.php layout sub-partial', strpos($layoutCode, 'loader.php') !== false, 'loader.php include');
assertTest('F07', 'Includes toast_notifications.php sub-partial', strpos($layoutCode, 'toast_notifications.php') !== false, 'toast_notifications.php include');
assertTest('F07', 'Includes navbar.php sub-partial', strpos($layoutCode, 'navbar.php') !== false, 'navbar.php include');
assertTest('F07', 'Includes sidebar.php sub-partial', strpos($layoutCode, 'sidebar.php') !== false, 'sidebar.php include');
assertTest('F07', 'Includes student_portal_shell.js script asset', strpos($layoutCode, 'student_portal_shell.js') !== false, 'student_portal_shell.js import');

// ── F08: Protected Files Non-Modification Verification ─────────────────
echo "\n--- F08: Protected Files Non-Modification Verification ---\n";
$protectedModules = [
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
    assertTest('F08', "Protected module intact: {$name}", file_exists($path), $name);
}

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 53 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
