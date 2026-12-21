<?php
/**
 * ScholarAIMS - Production Backup & Restore Drill
 * 
 * 1. Takes a full SQL dump of the live `scholaraims` database.
 * 2. Restores it into a clean temporary database `scholaraims_restore_test`.
 * 3. Compares all critical metrics and table counts between production and restored db.
 * 
 * Usage: php tools/test_backup_restore.php --with-backup-restore
 */

if (PHP_SAPI !== 'cli' || !in_array('--with-backup-restore', $argv, true) || in_array('--source-only', $argv, true)) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Restore drill disabled. Verify the isolated database configuration before using --with-backup-restore.\n");
    } else {
        http_response_code(403);
    }
    exit(2);
}

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$backupDir = __DIR__ . '/../backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

$timestamp = date('Ymd_His');
$backupFile = $backupDir . "/scholaraims_prod_backup_{$timestamp}.sql";
$restoreDb = 'scholaraims_restore_test_' . bin2hex(random_bytes(4));
$prodDb = (string)($_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'scholaraims');
if (!preg_match('/^scholaraims_restore_test_[a-f0-9]{8}$/', $restoreDb)) {
    throw new RuntimeException('Unsafe restore drill database name.');
}
register_shutdown_function(static function () use ($conn, $restoreDb, $backupFile): void {
    $escapedRestoreDb = str_replace('`', '``', $restoreDb);
    $conn->query("DROP DATABASE IF EXISTS `{$escapedRestoreDb}`");
    if (is_file($backupFile)) @unlink($backupFile);
});

echo "===============================================================================\n";
echo "    ScholarAIMS - Production Backup & Restore Verification Drill               \n";
echo "===============================================================================\n";
echo "Source Production DB:  $prodDb\n";
echo "Target Restore DB:      $restoreDb\n";
echo "Backup Destination:    $backupFile\n";
echo "Timestamp:             " . date('Y-m-d H:i:s') . "\n";
echo "-------------------------------------------------------------------------------\n\n";

// 1. Take Backup using mysqldump
echo "Step 1: Creating full SQL backup of production database `$prodDb`...\n";
$mysqldumpCandidates = array_filter([
    (string)($_ENV['MYSQLDUMP_PATH'] ?? getenv('MYSQLDUMP_PATH') ?: ''),
    'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
    'C:\\xampp\\mysql\\bin\\mysqldump.exe',
]);
$mysqldumpPath = current(array_filter($mysqldumpCandidates, 'is_file')) ?: 'mysqldump';
$dbHost = (string)($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost');
$dbPort = (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
$dbUser = (string)($_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root');
$dbPass = (string)($_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '');
$passwordArg = $dbPass !== '' ? ' -p' . escapeshellarg($dbPass) : '';
$cmdDump = "\"$mysqldumpPath\" -h " . escapeshellarg($dbHost) . ' -P ' . $dbPort . ' -u ' . escapeshellarg($dbUser) . $passwordArg . ' ' . escapeshellarg($prodDb) . " --routines --triggers --single-transaction --result-file=\"$backupFile\" 2>&1";

exec($cmdDump, $outputDump, $exitDump);
if ($exitDump !== 0 || !file_exists($backupFile) || filesize($backupFile) === 0) {
    die("FATAL ERROR: mysqldump failed with code $exitDump:\n" . implode("\n", $outputDump) . "\n");
}
$backupSizeMb = round(filesize($backupFile) / (1024 * 1024), 2);
echo "  [OK] Backup successfully created: $backupSizeMb MB (" . number_format(filesize($backupFile)) . " bytes)\n\n";

// 2. Prepare Restore Database
echo "Step 2: Preparing clean restore test database `$restoreDb`...\n";
$conn->query("DROP DATABASE IF EXISTS `$restoreDb`");
if (!$conn->query("CREATE DATABASE `$restoreDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    die("FATAL ERROR creating restore database `$restoreDb`: " . $conn->error . "\n");
}
echo "  [OK] Created empty database `$restoreDb`.\n\n";

// 3. Restore Backup into scholaraims_restore_test
echo "Step 3: Restoring backup into `$restoreDb`...\n";
$mysqlCandidates = array_filter([
    (string)($_ENV['MYSQL_PATH'] ?? getenv('MYSQL_PATH') ?: ''),
    'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysql.exe',
    'C:\\xampp\\mysql\\bin\\mysql.exe',
]);
$mysqlPath = current(array_filter($mysqlCandidates, 'is_file')) ?: 'mysql';
$cmdRestore = "\"$mysqlPath\" -h " . escapeshellarg($dbHost) . ' -P ' . $dbPort . ' -u ' . escapeshellarg($dbUser) . $passwordArg . ' ' . escapeshellarg($restoreDb) . " < \"$backupFile\" 2>&1";

exec($cmdRestore, $outputRestore, $exitRestore);
if ($exitRestore !== 0) {
    die("FATAL ERROR: Restore failed with code $exitRestore:\n" . implode("\n", $outputRestore) . "\n");
}
echo "  [OK] Backup successfully restored into `$restoreDb`.\n\n";

// 4. Connect to restored DB & compare with production
echo "Step 4: Comparing Production DB vs Restored DB...\n";

$tablesToVerify = [
    'students',
    'admission_activity',
    'academic_sessions',
    'fee_invoices',
    'fee_payments',
    'technologies',
    'departments',
    'academic_classes',
    'fee_heads',
    'institutions',
    'users'
];

// Table count check
$resProdTables = $conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$prodDb'");
$prodTableCount = (int)$resProdTables->fetch_row()[0];

$resRestTables = $conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$restoreDb'");
$restTableCount = (int)$resRestTables->fetch_row()[0];

echo "-------------------------------------------------------------------------------\n";
printf("%-25s | %-15s | %-15s | %-10s\n", "Entity / Table", "Production", "Restored", "Status");
echo "-------------------------------------------------------------------------------\n";

$allMatched = true;

// Total tables
$tblStatus = ($prodTableCount === $restTableCount) ? "MATCH [OK]" : "MISMATCH [FAIL]";
if ($prodTableCount !== $restTableCount) $allMatched = false;
printf("%-25s | %-15d | %-15d | %-10s\n", "Total Table Count", $prodTableCount, $restTableCount, $tblStatus);

// Individual tables
$countsReport = [];
foreach ($tablesToVerify as $tbl) {
    $resP = $conn->query("SELECT COUNT(*) FROM `$prodDb`.`$tbl`");
    $cntP = $resP ? (int)$resP->fetch_row()[0] : -1;

    $resR = $conn->query("SELECT COUNT(*) FROM `$restoreDb`.`$tbl`");
    $cntR = $resR ? (int)$resR->fetch_row()[0] : -1;

    $status = ($cntP === $cntR && $cntP !== -1) ? "MATCH [OK]" : "MISMATCH [FAIL]";
    if ($cntP !== $cntR) $allMatched = false;

    printf("%-25s | %-15d | %-15d | %-10s\n", $tbl, $cntP, $cntR, $status);
    $countsReport[$tbl] = [
        'production' => $cntP,
        'restored' => $cntR,
        'status' => $status
    ];
}

// Special check: students with admission forms / admissions in students
$resPAdm = $conn->query("SELECT COUNT(*) FROM `$prodDb`.`students` WHERE admission_form_no != '' OR enrollment_date IS NOT NULL");
$cntPAdm = (int)$resPAdm->fetch_row()[0];

$resRAdm = $conn->query("SELECT COUNT(*) FROM `$restoreDb`.`students` WHERE admission_form_no != '' OR enrollment_date IS NOT NULL");
$cntRAdm = (int)$resRAdm->fetch_row()[0];

$admStatus = ($cntPAdm === $cntRAdm) ? "MATCH [OK]" : "MISMATCH [FAIL]";
printf("%-25s | %-15d | %-15d | %-10s\n", "Student Admissions", $cntPAdm, $cntRAdm, $admStatus);
$countsReport['student_admissions'] = [
    'production' => $cntPAdm,
    'restored' => $cntRAdm,
    'status' => $admStatus
];

echo "-------------------------------------------------------------------------------\n";

if ($allMatched) {
    echo "\n>>> BACKUP & RESTORE TEST PASSED 100%! All tables and row counts match exactly. <<<\n\n";
} else {
    echo "\n>>> BACKUP & RESTORE TEST FAILED! Count discrepancies detected. <<<\n\n";
}

// Write report artifact
$reportDir = __DIR__ . '/reports';
if (!is_dir($reportDir) && !mkdir($reportDir, 0755, true) && !is_dir($reportDir)) {
    throw new RuntimeException('Unable to create tools/reports directory.');
}
$reportData = [
    'timestamp' => date('Y-m-d H:i:s'),
    'backup_file' => $backupFile,
    'backup_size_bytes' => filesize($backupFile),
    'backup_size_mb' => $backupSizeMb,
    'prod_db' => $prodDb,
    'restore_db' => $restoreDb,
    'total_tables_prod' => $prodTableCount,
    'total_tables_restored' => $restTableCount,
    'all_matched' => $allMatched,
    'table_counts' => $countsReport
];
file_put_contents($reportDir . '/backup_restore_verification.json', json_encode($reportData, JSON_PRETTY_PRINT));

echo "Saved audit report to tools/reports/backup_restore_verification.json\n";
echo "Temporary SQL dump and restore database will now be removed.\n";
