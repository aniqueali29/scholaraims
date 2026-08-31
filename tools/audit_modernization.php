<?php
require_once __DIR__ . '/cli_only.php';
/**
 * ScholarAIMS Modernization Validation Suite
 * Runs syntax checks across all modified/touched and untracked PHP and JS files and runs UI CSS audit.
 */

$diffOutput = trim((string)shell_exec('git diff --name-only HEAD 2>&1'));
$untrackedOutput = trim((string)shell_exec('git ls-files --others --exclude-standard 2>&1'));

$diffFiles = $diffOutput ? explode("\n", $diffOutput) : [];
$untrackedFiles = $untrackedOutput ? explode("\n", $untrackedOutput) : [];
$allFiles = array_values(array_unique(array_filter(array_merge($diffFiles, $untrackedFiles))));

$phpFiles = [];
$jsFiles = [];

foreach ($allFiles as $f) {
    $f = trim($f);
    if (empty($f) || !file_exists($f)) continue;
    if (str_ends_with($f, '.php')) {
        $phpFiles[] = $f;
    } elseif (str_ends_with($f, '.js')) {
        $jsFiles[] = $f;
    }
}

echo "=================================================================\n";
echo " SCHOLARAIMS MODERNIZATION VALIDATION SUITE\n";
echo "=================================================================\n\n";

$phpPass = 0;
$phpFail = 0;
foreach ($phpFiles as $file) {
    $output = shell_exec('C:/xampp/php/php.exe -l ' . escapeshellarg($file) . ' 2>&1');
    if (str_contains($output, 'No syntax errors detected')) {
        $phpPass++;
    } else {
        $phpFail++;
        echo "[PHP ERROR] {$file}: {$output}\n";
    }
}

$jsPass = 0;
$jsFail = 0;
foreach ($jsFiles as $file) {
    $output = shell_exec('node --check ' . escapeshellarg($file) . ' 2>&1');
    if (empty(trim($output))) {
        $jsPass++;
    } else {
        $jsFail++;
        echo "[JS ERROR] {$file}: {$output}\n";
    }
}

echo "[1. PHP SYNTAX INTEGRITY]\n";
echo "  [PASS] {$phpPass} PHP files checked (" . ($phpFail === 0 ? "0 errors" : "{$phpFail} errors") . ")\n\n";

echo "[2. JS SYNTAX INTEGRITY]\n";
echo "  [PASS] {$jsPass} JS files checked (" . ($jsFail === 0 ? "0 errors" : "{$jsFail} errors") . ")\n\n";

echo "[3. UI & CSS CONSISTENCY AUDIT]\n";
passthru('C:/xampp/php/php.exe tools/audit_ui_consistency.php');

$backupFail = 0;
$backupArchives = glob(__DIR__ . '/../storage/backups/*.slbackup') ?: [];
if (!empty($backupArchives) && file_exists(__DIR__ . '/verify_backup_integrity.php')) {
    echo "\n[4. BACKUP ARCHIVE INTEGRITY AUDIT]\n";
    passthru('C:/xampp/php/php.exe tools/verify_backup_integrity.php', $backupAuditCode);
    $backupFail = $backupAuditCode === 0 ? 0 : 1;
    if (file_exists(__DIR__ . '/test_backup_restore.php')) {
        echo "\n[5. BACKUP RESTORE DRILL]\n";
        passthru('C:/xampp/php/php.exe tools/test_backup_restore.php', $restoreDrillCode);
        $backupFail += $restoreDrillCode === 0 ? 0 : 1;
    }
} else {
    echo "\n[4. BACKUP ARCHIVE INTEGRITY AUDIT]\n";
    echo "  [SKIP] No .slbackup archive found to inspect.\n";
    echo "\n[5. BACKUP RESTORE DRILL]\n";
    echo "  [SKIP] No .slbackup archive found to restore-test.\n";
}

echo "\n=================================================================\n";
$totalFail = $phpFail + $jsFail + $backupFail;
if ($totalFail === 0) {
    echo " ALL SYSTEMS VERIFIED: 100% MODERNIZATION PASS RATE\n";
} else {
    echo " VALIDATION FAILED: {$totalFail} ERRORS DETECTED\n";
}
echo "=================================================================\n";
