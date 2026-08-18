<?php
/**
 * ScholarAIMS - STEP 100 VERIFICATION SUITE
 * Target: student_management/student_library.php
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
echo "  SCHOLARAIMS STEP 100 VERIFICATION SUITE (CENTURY MARK)\n";
echo "  Target: student_management/student_library.php\n";
echo "=======================================================\n\n";

// ── F01: Deliverable Files Existence ───────────────────────────────────
echo "--- F01: Candidate & Deliverable Files Existence ---\n";
$controllerFile = $baseDir . '/student_library.php';
$layoutFile = $baseDir . '/views/student_library/student_library_layout.php';
$serviceFile = $rootDir . '/includes/LibraryService.php';
$baselineDoc = $baseDir . '/student_library_step100_baseline.md';

assertTest('F01', 'student_library.php exists', file_exists($controllerFile), $controllerFile);
assertTest('F01', 'student_library_layout.php layout shell exists', file_exists($layoutFile), $layoutFile);
assertTest('F01', 'includes/LibraryService.php exists', file_exists($serviceFile), $serviceFile);
assertTest('F01', 'student_library_step100_baseline.md exists', file_exists($baselineDoc), $baselineDoc);

// ── F02: Controller Slimming ───────────────────────────────────────────
echo "\n--- F02: Controller Slimming ---\n";
$controllerCode = file_get_contents($controllerFile);
$lineCount = count(explode("\n", $controllerCode));
assertTest('F02', 'student_library.php line count <= 60 lines', $lineCount <= 60, "Actual: {$lineCount} lines");
assertTest('F02', 'Delegates presentation shell to student_library_layout.php', strpos($controllerCode, 'student_library_layout.php') !== false, 'student_library_layout.php include');

// ── F03: Direct SQL Inspection ─────────────────────────────────────────
echo "\n--- F03: Controller SQL Inspection ---\n";
$hasRawSql = preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b\s+.*\bFROM\b/i', $controllerCode);
assertTest('F03', 'Zero direct CRUD SQL queries in student_library.php', !$hasRawSql, 'CRUD SQL check');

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
assertTest('F05', 'Restricts to student role or demo session', strpos($controllerCode, "\$_SESSION['role']") !== false, 'role check');
assertTest('F05', 'Validates student ID for session', strpos($controllerCode, 'getStudentIdForSession') !== false, 'getStudentIdForSession check');
assertTest('F05', 'Enforces CSRF check on book reservation', strpos($controllerCode, 'hash_equals') !== false, 'CSRF check');

// ── F06: LibraryService Integration ────────────────────────────────────
echo "\n--- F06: LibraryService Integration ---\n";
$serviceCode = file_get_contents($serviceFile);
assertTest('F06', 'Calls LibraryService::getStudentLibraryOverview method', strpos($controllerCode, 'getStudentLibraryOverview') !== false, 'getStudentLibraryOverview call');
assertTest('F06', 'Calls LibraryService::reserveBookForStudent method', strpos($controllerCode, 'reserveBookForStudent') !== false, 'reserveBookForStudent call');
assertTest('F06', 'Contains getStudentLibraryOverview in LibraryService.php', strpos($serviceCode, 'getStudentLibraryOverview') !== false, 'getStudentLibraryOverview definition');
assertTest('F06', 'Contains reserveBookForStudent in LibraryService.php', strpos($serviceCode, 'reserveBookForStudent') !== false, 'reserveBookForStudent definition');

// ── F07: Layout Shell Verification ─────────────────────────────────────
echo "\n--- F07: Extracted Layout Shell Verification ---\n";
$layoutCode = file_get_contents($layoutFile);
assertTest('F07', 'Renders catalog_table.php partial', strpos($layoutCode, 'catalog_table.php') !== false, 'catalog_table.php partial');

echo "\n=======================================================\n";
echo "SUMMARY: Total: {$totalTests} | Passed: {$passedCount} | Failed: {$failedCount}\n";
echo "=======================================================\n\n";

if ($failedCount === 0) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 100 IS CERTIFIED ✅ (CENTURY MARK REACHED!) <<<\n";
    exit(0);
} else {
    echo "Failed tests:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "\n>>> VERIFICATION FAILED — FIX ISSUES ABOVE ❌ <<<\n";
    exit(1);
}
