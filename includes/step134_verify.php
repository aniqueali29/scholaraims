<?php
/**
 * Step 134 Verification Suite — includes/BackupEngine.php
 */

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || !is_dir($rootDir)) {
    $rootDir = 'c:/xampp/htdocs/scholaraims';
}

$file = $rootDir . '/includes/BackupEngine.php';
$baseline = $rootDir . '/includes/step134_baseline.md';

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

echo "=== STEP 134 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. File existence
assertCheck("BackupEngine.php exists", file_exists($file));
assertCheck("step134_baseline.md exists", file_exists($baseline));

// 2. Syntax Check
$syntaxCheck = shell_exec("php -l \"{$file}\" 2>&1");
assertCheck("PHP syntax OK: BackupEngine.php", strpos($syntaxCheck, 'No syntax errors detected') !== false);

$code = file_get_contents($file);

// 3. Methods exist
assertCheck("Method getSettings exists", strpos($code, 'function getSettings') !== false);
assertCheck("Method smartSchedulerTrigger exists", strpos($code, 'function smartSchedulerTrigger') !== false);
assertCheck("Method executeJob exists", strpos($code, 'function executeJob') !== false);
assertCheck("Method enforceRetentionPolicy exists", strpos($code, 'function enforceRetentionPolicy') !== false);
assertCheck("Method syncLocalBackups exists", strpos($code, 'function syncLocalBackups') !== false);
assertCheck("Method restoreBackup exists", strpos($code, 'function restoreBackup') !== false);

// 4. Batch query & prepared statement parameterization
assertCheck("Batch deletion in enforceRetentionPolicy", strpos($code, 'DELETE FROM backup_jobs WHERE id IN') !== false);
assertCheck("Prepared deletion for zip cleanup in syncLocalBackups", strpos($code, '$delStmt = $conn->prepare("DELETE FROM backup_jobs WHERE file_path = ?")') !== false);
assertCheck("Prepared update for drive_file_id in syncLocalBackups", strpos($code, '$nullDriveStmt = $conn->prepare("UPDATE backup_jobs SET drive_file_id = NULL WHERE id = ?")') !== false);

// 5. Security & HMAC verification integrity
assertCheck("V1 Container header verification intact", strpos($code, 'SA_ENC_V1') !== false);
assertCheck("Constant-time HMAC check hash_equals intact", strpos($code, 'hash_equals($expectedHmac, $hmacTag)') !== false);

echo "\n--- SUMMARY ---\n";
echo "Passed: {$passes} / {$total} assertions\n";

if ($passes === $total) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 134 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo ">>> VERIFICATION FAILED ❌ <<<\n";
    exit(1);
}
