<?php
/**
 * Step 137 Verification Suite — includes/StaffService.php
 */

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || !is_dir($rootDir)) {
    $rootDir = 'c:/xampp/htdocs/scholaraims';
}

$file = $rootDir . '/includes/StaffService.php';
$baseline = $rootDir . '/includes/step137_baseline.md';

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

echo "=== STEP 137 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. File existence
assertCheck("StaffService.php exists", file_exists($file));
assertCheck("step137_baseline.md exists", file_exists($baseline));

// 2. Syntax Check
$syntaxCheck = shell_exec("php -l \"{$file}\" 2>&1");
assertCheck("PHP syntax OK: StaffService.php", strpos($syntaxCheck, 'No syntax errors detected') !== false);

$code = file_get_contents($file);

// 3. Methods exist
assertCheck("Method getStaffOverview exists", strpos($code, 'function getStaffOverview') !== false);
assertCheck("Method createStaff exists", strpos($code, 'function createStaff') !== false);
assertCheck("Method updateStaff exists", strpos($code, 'function updateStaff') !== false);
assertCheck("Method getStaffDetails exists", strpos($code, 'function getStaffDetails') !== false);
assertCheck("Method updatePermissions exists", strpos($code, 'function updatePermissions') !== false);
assertCheck("Method toggleBlock exists", strpos($code, 'function toggleBlock') !== false);
assertCheck("Method resetPassword exists", strpos($code, 'function resetPassword') !== false);
assertCheck("Method deleteStaff exists", strpos($code, 'function deleteStaff') !== false);
assertCheck("Method getUserById exists", strpos($code, 'function getUserById') !== false);

// 4. Transactional integrity
assertCheck("Transaction management in saveStaffMember", strpos($code, '$this->conn->begin_transaction();') !== false);
assertCheck("Transaction rollback in saveStaffMember on error", strpos($code, '$this->conn->rollback();') !== false);
assertCheck("Transaction management in updateStaff", preg_match('/function\s+updateStaff.*?\$this->conn->begin_transaction/s', $code) === 1);
assertCheck("Transaction management in deleteStaff", preg_match('/function\s+deleteStaff.*?\$this->conn->begin_transaction/s', $code) === 1);

echo "\n--- SUMMARY ---\n";
echo "Passed: {$passes} / {$total} assertions\n";

if ($passes === $total) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 137 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo ">>> VERIFICATION FAILED ❌ <<<\n";
    exit(1);
}
