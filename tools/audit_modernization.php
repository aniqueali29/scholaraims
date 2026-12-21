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
echo empty($phpFiles)
    ? "  [SKIP] No modified or untracked PHP files to inspect.\n\n"
    : "  [" . ($phpFail === 0 ? 'PASS' : 'FAIL') . "] {$phpPass} PHP files passed ({$phpFail} errors)\n\n";

echo "[2. JS SYNTAX INTEGRITY]\n";
echo empty($jsFiles)
    ? "  [SKIP] No modified or untracked JS files to inspect.\n\n"
    : "  [" . ($jsFail === 0 ? 'PASS' : 'FAIL') . "] {$jsPass} JS files passed ({$jsFail} errors)\n\n";

echo "[3. UI & CSS CONSISTENCY AUDIT]\n";
passthru('C:/xampp/php/php.exe tools/audit_ui_consistency.php', $uiExit);

$backupFail = 0;
// Backup checks can export the configured database. Never infer consent from an archive's presence.
$sourceOnly = in_array('--source-only', $argv, true) || !in_array('--with-backup-restore', $argv, true);
$backupArchives = $sourceOnly ? [] : (glob(__DIR__ . '/../storage/backups/*.slbackup') ?: []);
if ($sourceOnly) {
    echo "Source-only run. Run archive integrity and restore separately on an isolated database.\n";
} elseif (!empty($backupArchives) && file_exists(__DIR__ . '/verify_backup_integrity.php')) {
    echo "\n[4. BACKUP ARCHIVE INTEGRITY AUDIT]\n";
    passthru('C:/xampp/php/php.exe tools/verify_backup_integrity.php', $backupAuditCode);
    $backupFail = $backupAuditCode === 0 ? 0 : 1;
    if (file_exists(__DIR__ . '/test_backup_restore.php')) {
        echo "\n[5. BACKUP RESTORE DRILL]\n";
        passthru('C:/xampp/php/php.exe tools/test_backup_restore.php --with-backup-restore', $restoreDrillCode);
        $backupFail += $restoreDrillCode === 0 ? 0 : 1;
    }
} else {
    echo "\n[4. BACKUP ARCHIVE INTEGRITY AUDIT]\n";
    echo "  [SKIP] No .slbackup archive found to inspect.\n";
    echo "\n[5. BACKUP RESTORE DRILL]\n";
    echo "  [SKIP] No .slbackup archive found to restore-test.\n";
}

echo "\n=================================================================\n";
$totalFail = $phpFail + $jsFail + $backupFail + (int)($uiExit !== 0);
if ($totalFail === 0) {
    echo " MODERNIZATION CHECKS PASSED FOR THE INSPECTED SCOPE\n";
} else {
    echo " VALIDATION FAILED: {$totalFail} ERRORS DETECTED\n";
}
echo "=================================================================\n";
exit($totalFail ? 1 : 0);
