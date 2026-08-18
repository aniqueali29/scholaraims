<?php
/**
 * ScholarAIMS - STEP 59 VERIFICATION SUITE
 * Target: student_management/student_announcements.php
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
echo "  SCHOLARAIMS STEP 59 VERIFICATION SUITE\n";
echo "  Target: student_management/student_announcements.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_announcements.php';
$layoutFile = $baseDir . '/views/student_portal/student_announcements_layout.php';
$serviceFile = $rootDir . '/includes/StudentPortalService.php';
$baselineDoc = $baseDir . '/student_announcements_step59_baseline.md';

assertTest('F01', 'student_announcements.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'student_announcements_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/StudentPortalService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_announcements_step59_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_announcements.php line count <= 35 lines', $lineCount <= 35, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_announcements_layout.php', strpos($controllerCode, 'student_announcements_layout.php') !== false, 'student_announcements_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_announcements.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Session Context Gates ──────────────────────────────
echo "\n--- F05: Security & Session Context Gates ---\n";
assertTest('F05', 'Requires institution_id in session', strpos($controllerCode, "\$_SESSION['institution_id']") !== false, 'institution_id check');
assertTest('F05', 'Resolves student_id for session context', strpos($controllerCode, 'getStudentIdForSession') !== false, 'getStudentIdForSession check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: StudentPortalService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls StudentPortalService::getStudentPortalAnnouncements method', strpos($controllerCode, 'StudentPortalService::getStudentPortalAnnouncements') !== false, 'getStudentPortalAnnouncements call');
assertTest('F06', 'Contains getStudentPortalAnnouncements in StudentPortalService.php', strpos($serviceCode, 'getStudentPortalAnnouncements') !== false, 'getStudentPortalAnnouncements definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Defines getRelativeTime helper function', strpos($layoutCode, 'getRelativeTime') !== false, 'getRelativeTime helper');
assertTest('F07', 'Defines getAudienceBadge helper function', strpos($layoutCode, 'getAudienceBadge') !== false, 'getAudienceBadge helper');
assertTest('F07', 'Renders announcements cards container', strpos($layoutCode, 'announcement-card') !== false, 'announcements cards');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 59 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
