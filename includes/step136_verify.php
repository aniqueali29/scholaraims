<?php
/**
 * Step 136 Verification Suite — includes/HomeworkService.php
 */

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || !is_dir($rootDir)) {
    $rootDir = 'c:/xampp/htdocs/scholaraims';
}

$file = $rootDir . '/includes/HomeworkService.php';
$baseline = $rootDir . '/includes/step136_baseline.md';

$passes = 0;
$total = 0;

function assertCheck($desc, $cond) {
    global $passes, $total;
    $total++;
    if ($cond) {
        $passes++;
        echo "  [PASS] {$desc}\n";
    } else {
        echo "  [FAIL] {$desc}\n";
    }
}

echo "=== STEP 136 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. File existence
assertCheck("HomeworkService.php exists", file_exists($file));
assertCheck("step136_baseline.md exists", file_exists($baseline));

// 2. Syntax Check
$syntaxCheck = shell_exec("php -l \"{$file}\" 2>&1");
assertCheck("PHP syntax OK: HomeworkService.php", strpos($syntaxCheck, 'No syntax errors detected') !== false);

$code = file_get_contents($file);

// 3. Methods exist
assertCheck("Method getClasses exists", strpos($code, 'function getClasses') !== false);
assertCheck("Method getClassSections exists", strpos($code, 'function getClassSections') !== false);
assertCheck("Method getDepartmentsWithPrograms exists", strpos($code, 'function getDepartmentsWithPrograms') !== false);
assertCheck("Method getHomeworkSubmissions exists", strpos($code, 'function getHomeworkSubmissions') !== false);
assertCheck("Method updateSubmissionGrade exists", strpos($code, 'function updateSubmissionGrade') !== false);
assertCheck("Method bulkUpdateSubmissions exists", strpos($code, 'function bulkUpdateSubmissions') !== false);
assertCheck("Method getStudentAssignments exists", strpos($code, 'function getStudentAssignments') !== false);
assertCheck("Method submitStudentAssignment exists", strpos($code, 'function submitStudentAssignment') !== false);
assertCheck("Method exportSubmissionsCsv exists", strpos($code, 'function exportSubmissionsCsv') !== false);

// 4. Transaction and loop optimization in bulkUpdateSubmissions
assertCheck("Statement prepared outside loop in bulkUpdateSubmissions", preg_match('/\$stmt\s*=\s*\$this->conn->prepare\(.*?foreach\s*\(\$student_ids\s+as\s+\$sid\)/s', $code) === 1);
assertCheck("Transaction wrapping in bulkUpdateSubmissions", strpos($code, '$this->conn->begin_transaction()') !== false && strpos($code, '$this->conn->commit()') !== false);

// 5. Security & CSV sanitization
assertCheck("Formula injection protection in exportSubmissionsCsv", strpos($code, "preg_match('/^[=\\+\\-@]/', (string)\$v)") !== false);

echo "\n--- SUMMARY ---\n";
echo "Passed: {$passes} / {$total} assertions\n";

if ($passes === $total) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 136 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo ">>> VERIFICATION FAILED ❌ <<<\n";
    exit(1);
}
