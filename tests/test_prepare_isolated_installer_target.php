<?php
/**
 * Isolated Target Preparation Runner for ScholarAIMS v4.4.0-rc1 Installer Testing (Phase B)
 */

declare(strict_types=1);

$expectedDir = 'C:\xampp\htdocs\scholaraims_release_installer_440rc1';
$expectedDb = 'scholaraims_release_installer_440rc1';
$zipPath = $argv[1] ?? 'C:\xampp\htdocs\scholaraims\dist\scholaraims-v4.4.0-rc1-production.zip';
$expectedSha256 = isset($argv[2]) ? strtolower(trim($argv[2])) : null;
$actualSha256 = is_file($zipPath) ? strtolower((string)hash_file('sha256', $zipPath)) : '';

echo "=================================================================\n";
echo " SCHOLARAIMS v4.4.0-rc1 ISOLATED INSTALLER TARGET PREPARATION\n";
echo " Target Directory: {$expectedDir}\n";
echo " Target Database:  {$expectedDb}\n";
echo " Archive Path:     {$zipPath}\n";
echo " Checksum:         {$actualSha256}\n";
if ($expectedSha256 !== null) {
    echo " Expected Checksum:{$expectedSha256}\n";
}
echo "=================================================================\n\n";

// 1. Verify Archive Path & Hash
if (!is_file($zipPath)) {
    fwrite(STDERR, "[FATAL ERROR] Archive not found at: {$zipPath}\n");
    exit(1);
}
if ($expectedSha256 !== null && $actualSha256 !== $expectedSha256) {
    fwrite(STDERR, "[FATAL ERROR] Checksum mismatch!\nExpected: {$expectedSha256}\nActual:   {$actualSha256}\n");
    exit(1);
}
echo "[PASS] Package verified at: {$zipPath} (Hash: {$actualSha256})\n";

// 2. Exact Directory Guard
$normalizedExpectedDir = rtrim(str_replace('/', '\\', strtolower($expectedDir)), '\\');

if (file_exists($expectedDir)) {
    $real = realpath($expectedDir);
    if ($real === false) {
        fwrite(STDERR, "[FATAL ERROR] Cannot resolve existing target directory: {$expectedDir}\n");
        exit(1);
    }
    $normalizedReal = rtrim(str_replace('/', '\\', strtolower($real)), '\\');
    if ($normalizedReal !== $normalizedExpectedDir) {
        fwrite(STDERR, "[SAFETY ERROR] Target path resolved elsewhere! Expected: {$normalizedExpectedDir}, Got: {$normalizedReal}\n");
        exit(1);
    }
    if (is_link($expectedDir)) {
        fwrite(STDERR, "[SAFETY ERROR] Target directory is a symlink or junction!\n");
        exit(1);
    }
    echo "[INFO] Existing target directory found at exact path. Removing old contents safely...\n";
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $fileinfo) {
        if ($fileinfo->isDir()) {
            rmdir($fileinfo->getRealPath());
        } else {
            unlink($fileinfo->getRealPath());
        }
    }
    rmdir($real);
}

// Recreate directory
if (!mkdir($expectedDir, 0755, true)) {
    fwrite(STDERR, "[FATAL ERROR] Failed to create target directory: {$expectedDir}\n");
    exit(1);
}
$createdReal = realpath($expectedDir);
$normalizedCreated = rtrim(str_replace('/', '\\', strtolower((string)$createdReal)), '\\');
if ($normalizedCreated !== $normalizedExpectedDir) {
    fwrite(STDERR, "[SAFETY ERROR] Newly created directory does not match expected target: {$normalizedCreated}\n");
    exit(1);
}
echo "[PASS] Isolated target directory created and verified: {$createdReal}\n";

// 3. Exact Database Drop and Recreate Guard
$protectedDbs = ['scholaraims', 'scholaraims_dbs', 'scholaraims_release_test', 'scholaraims_release_test_440rc1', 'information_schema', 'performance_schema', 'mysql', 'sys'];
if (in_array(strtolower($expectedDb), $protectedDbs, true)) {
    fwrite(STDERR, "[SAFETY ERROR] Target database is in protected list!\n");
    exit(1);
}
if (strtolower($expectedDb) !== 'scholaraims_release_installer_440rc1') {
    fwrite(STDERR, "[SAFETY ERROR] Target database name does not strictly equal scholaraims_release_installer_440rc1!\n");
    exit(1);
}

$conn = new mysqli('localhost', 'root', '');
if ($conn->connect_error) {
    fwrite(STDERR, "[FATAL ERROR] Could not connect to MySQL: {$conn->connect_error}\n");
    exit(1);
}

echo "[INFO] Dropping and recreating isolated target database: `{$expectedDb}`...\n";
if (!$conn->query("DROP DATABASE IF EXISTS `{$expectedDb}`")) {
    fwrite(STDERR, "[FATAL ERROR] Failed to drop target database: {$conn->error}\n");
    exit(1);
}
if (!$conn->query("CREATE DATABASE `{$expectedDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    fwrite(STDERR, "[FATAL ERROR] Failed to create target database: {$conn->error}\n");
    exit(1);
}
echo "[PASS] Isolated database `{$expectedDb}` recreated cleanly.\n";

// 4. Archive Extraction & Path Traversal Safety
$zip = new ZipArchive();
if ($zip->open($zipPath) !== true) {
    fwrite(STDERR, "[FATAL ERROR] Could not open zip: {$zipPath}\n");
    exit(1);
}

echo "[INFO] Inspecting zip entries for path traversal...\n";
for ($i = 0; $i < $zip->numFiles; $i++) {
    $stat = $zip->statIndex($i);
    $entryName = $stat['name'];
    if (str_contains($entryName, '..') || str_starts_with($entryName, '/') || str_starts_with($entryName, '\\') || preg_match('/^[a-zA-Z]:/', $entryName)) {
        fwrite(STDERR, "[SAFETY ERROR] Unsafe entry in archive: {$entryName}\n");
        exit(1);
    }
}
echo "[PASS] 0 unsafe or traversing paths found in {$zip->numFiles} archive entries.\n";

echo "[INFO] Extracting archive into {$expectedDir}...\n";
if (!$zip->extractTo($expectedDir)) {
    fwrite(STDERR, "[FATAL ERROR] Failed to extract zip to: {$expectedDir}\n");
    exit(1);
}
$zip->close();
echo "[PASS] Extracted archive successfully.\n";

// 5. Verify Target Initial Pre-Installation State
$envFile = $expectedDir . '/.env';
$lockFile = $expectedDir . '/install/install.lock';
$keyFile = $expectedDir . '/config/license.key';
$installIndex = $expectedDir . '/install/index.php';
$schemaFile = $expectedDir . '/install/schema.sql';

if (file_exists($envFile)) {
    fwrite(STDERR, "[FAIL] .env exists before installation!\n");
    exit(1);
}
echo "[PASS] .env is absent.\n";

if (file_exists($lockFile)) {
    fwrite(STDERR, "[FAIL] install/install.lock exists before installation!\n");
    exit(1);
}
echo "[PASS] install/install.lock is absent.\n";

if (file_exists($keyFile)) {
    fwrite(STDERR, "[FAIL] config/license.key exists before installation!\n");
    exit(1);
}
echo "[PASS] config/license.key is absent.\n";

if (!is_file($installIndex)) {
    fwrite(STDERR, "[FAIL] install/index.php does not exist!\n");
    exit(1);
}
echo "[PASS] install/index.php exists (" . filesize($installIndex) . " bytes).\n";

if (!is_file($schemaFile)) {
    fwrite(STDERR, "[FAIL] install/schema.sql does not exist!\n");
    exit(1);
}
echo "[PASS] install/schema.sql exists (" . filesize($schemaFile) . " bytes).\n";

echo "\n[PHASE B COMPLETED SUCCESSFULLY]\n";
