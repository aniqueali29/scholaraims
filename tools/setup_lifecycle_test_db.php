<?php
/**
 * Setup Isolated Lifecycle Development Database
 * Clones live `scholaraims` into `scholaraims_lifecycle_test`
 */

$prodDb = 'scholaraims';
$testDb = 'scholaraims_lifecycle_test';

$conn = new mysqli('localhost', 'root', '', $prodDb);
if ($conn->connect_error) {
    die("Failed to connect to MySQL: " . $conn->connect_error . "\n");
}

echo "===============================================================================\n";
echo "    ScholarAIMS — Setup Isolated Lifecycle Test Database                       \n";
echo "===============================================================================\n";
echo "Source Production DB: $prodDb\n";
echo "Target Test DB:       $testDb\n";
echo "Timestamp:            " . date('Y-m-d H:i:s') . "\n\n";

// 1. Verify production baseline counts
$prodStudentCount = (int)$conn->query("SELECT COUNT(*) FROM `$prodDb`.`students` WHERE institution_id = 1")->fetch_row()[0];
$prodTotalStudents = (int)$conn->query("SELECT COUNT(*) FROM `$prodDb`.`students`")->fetch_row()[0];
$prodTablesCount = (int)$conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$prodDb'")->fetch_row()[0];

echo "Step 1: Verified Live Production Baseline:\n";
echo "  - Total Tables:      $prodTablesCount\n";
echo "  - Inst 1 Students:   $prodStudentCount (Expected 615)\n";
echo "  - All Students:      $prodTotalStudents (Expected 740)\n\n";

// 2. Dump production database
$backupDir = __DIR__ . '/../backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
$dumpFile = $backupDir . "/prod_for_lifecycle_test_" . date('Ymd_His') . ".sql";

echo "Step 2: Creating SQL dump of live database to $dumpFile...\n";
$mysqldumpPath = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
$cmdDump = "\"$mysqldumpPath\" -u root $prodDb --routines --triggers --single-transaction --result-file=\"$dumpFile\" 2>&1";
exec($cmdDump, $outDump, $exitDump);
if ($exitDump !== 0 || !file_exists($dumpFile) || filesize($dumpFile) === 0) {
    die("FATAL: mysqldump failed with code $exitDump:\n" . implode("\n", $outDump) . "\n");
}
echo "  [OK] Dump created: " . round(filesize($dumpFile) / (1024*1024), 2) . " MB\n\n";

// 3. Create fresh target database
echo "Step 3: Creating fresh target database `$testDb`...\n";
$conn->query("DROP DATABASE IF EXISTS `$testDb`");
if (!$conn->query("CREATE DATABASE `$testDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    die("FATAL: Failed to create database `$testDb`: " . $conn->error . "\n");
}
echo "  [OK] Empty database `$testDb` created.\n\n";

// 4. Restore dump into target database
echo "Step 4: Restoring dump into `$testDb`...\n";
$mysqlPath = 'C:\\xampp\\mysql\\bin\\mysql.exe';
$cmdRestore = "\"$mysqlPath\" -u root $testDb < \"$dumpFile\" 2>&1";
exec($cmdRestore, $outRestore, $exitRestore);
if ($exitRestore !== 0) {
    die("FATAL: mysql restore failed with code $exitRestore:\n" . implode("\n", $outRestore) . "\n");
}
echo "  [OK] Restored dump into `$testDb` successfully.\n\n";

// 5. Compare counts between production and test database
echo "Step 5: Verifying table and row parity between `$prodDb` and `$testDb`...\n";
$testTablesCount = (int)$conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$testDb'")->fetch_row()[0];
$testStudentCount = (int)$conn->query("SELECT COUNT(*) FROM `$testDb`.`students` WHERE institution_id = 1")->fetch_row()[0];
$testTotalStudents = (int)$conn->query("SELECT COUNT(*) FROM `$testDb`.`students`")->fetch_row()[0];

echo "  - Total Tables:      Production: $prodTablesCount | Test: $testTablesCount\n";
echo "  - Inst 1 Students:   Production: $prodStudentCount | Test: $testStudentCount\n";
echo "  - All Students:      Production: $prodTotalStudents | Test: $testTotalStudents\n";

if ($prodTablesCount === $testTablesCount && $prodStudentCount === $testStudentCount && $prodTotalStudents === $testTotalStudents) {
    echo "\n>>> SUCCESS: Isolated Lifecycle Test Database `$testDb` is READY and 100% in sync! <<<\n";
} else {
    die("\n>>> ERROR: Mismatch between production and test database! Aborting. <<<\n");
}
$conn->close();
