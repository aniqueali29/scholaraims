<?php
/**
 * Step 135 Verification Suite — includes/GoogleDriveAdapter.php
 */

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || !is_dir($rootDir)) {
    $rootDir = 'c:/xampp/htdocs/scholaraims';
}

$file = $rootDir . '/includes/GoogleDriveAdapter.php';
$baseline = $rootDir . '/includes/step135_baseline.md';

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

echo "=== STEP 135 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. File existence
assertCheck("GoogleDriveAdapter.php exists", file_exists($file));
assertCheck("step135_baseline.md exists", file_exists($baseline));

// 2. Syntax Check
$syntaxCheck = shell_exec("php -l \"{$file}\" 2>&1");
assertCheck("PHP syntax OK: GoogleDriveAdapter.php", strpos($syntaxCheck, 'No syntax errors detected') !== false);

$code = file_get_contents($file);

// 3. Methods exist
assertCheck("Method isConnected exists", strpos($code, 'function isConnected') !== false);
assertCheck("Method getCredentials exists", strpos($code, 'function getCredentials') !== false);
assertCheck("Method getAuthUrl exists", strpos($code, 'function getAuthUrl') !== false);
assertCheck("Method handleCallback exists", strpos($code, 'function handleCallback') !== false);
assertCheck("Method getAccessToken exists", strpos($code, 'function getAccessToken') !== false);
assertCheck("Method uploadFileResumable exists", strpos($code, 'function uploadFileResumable') !== false);
assertCheck("Method downloadFile exists", strpos($code, 'function downloadFile') !== false);
assertCheck("Method syncCloudFileIds exists", strpos($code, 'function syncCloudFileIds') !== false);
assertCheck("Method disconnect exists", strpos($code, 'function disconnect') !== false);

// 4. Optimization inspection
assertCheck("Prepared statement hoisted before files loop in syncCloudFileIds", preg_match('/\$stmt\s*=\s*\$conn->prepare\(.*?foreach\s*\(\$files\s+as\s+\$file\)/s', $code) === 1);

// 5. Security state check
assertCheck("OAuth state CSRF validation with hash_equals", strpos($code, 'hash_equals($_SESSION[\'gdrive_oauth_state\'], $state)') !== false);

echo "\n--- SUMMARY ---\n";
echo "Passed: {$passes} / {$total} assertions\n";

if ($passes === $total) {
    echo ">>> VERIFICATION SUCCESSFUL — STEP 135 IS CERTIFIED ✅ <<<\n";
    exit(0);
} else {
    echo ">>> VERIFICATION FAILED ❌ <<<\n";
    exit(1);
}
