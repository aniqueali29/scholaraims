<?php
/**
 * ScholarAIMS - STEP 78 VERIFICATION SUITE
 * Target: student_management/mark_attendance_qr.php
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
echo "  SCHOLARAIMS STEP 78 VERIFICATION SUITE\n";
echo "  Target: student_management/mark_attendance_qr.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/mark_attendance_qr.php';
$layoutFile = $baseDir . '/views/attendance/mark_qr_layout.php';
$serviceFile = $rootDir . '/includes/AttendanceService.php';
$baselineDoc = $baseDir . '/mark_attendance_qr_step78_baseline.md';

assertTest('F01', 'mark_attendance_qr.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'mark_qr_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/AttendanceService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'mark_attendance_qr_step78_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'mark_attendance_qr.php line count <= 55 lines', $lineCount <= 55, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to mark_qr_layout.php', strpos($controllerCode, 'mark_qr_layout.php') !== false, 'mark_qr_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in mark_attendance_qr.php', !$hasRawSql, 'CRUD SQL check');

// ── F04: PHP Syntax Checks ─────────────────────────────────────────────
echo "\n--- F04: PHP Syntax Checks ---\n";
foreach ([$controllerFile, $layoutFile, $serviceFile] as $filePath) {
    $outLines = [];
    $exitCode = -1;
    exec("\"{$phpBinary}\" -l \"" . realpath($filePath) . "\" 2>&1", $outLines, $exitCode);
    $lastLine = !empty($outLines) ? trim(implode(' ', $outLines)) : 'No output';
    assertTest('F04', "PHP syntax OK: " . basename($filePath), $exitCode === 0, $lastLine);
}

// ── F05: Security & Role Gates ─────────────────────────────────────────
echo "\n--- F05: Security & Role Gates ---\n";
assertTest('F05', 'Requires student role session', strpos($controllerCode, "\$_SESSION['role'] !== 'student'") !== false, 'student role check');
assertTest('F05', 'Validates QR token format', strpos($controllerCode, 'preg_match') !== false, 'token format check');

// ── F06: Service Integration ───────────────────────────────────────────
echo "\n--- F06: AttendanceService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls AttendanceService::markQRAttendance method', strpos($controllerCode, 'markQRAttendance') !== false, 'markQRAttendance call');
assertTest('F06', 'Contains markQRAttendance in AttendanceService.php', strpos($serviceCode, 'markQRAttendance') !== false, 'markQRAttendance definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders scan result card', strpos($layoutCode, 'result-card') !== false, 'result-card');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 78 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
