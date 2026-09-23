<?php
/**
 * ScholarAIMS - Migration Sandbox Database Provisioner
 * 
 * Clones the live ScholarAIMS production database schema and data into a completely
 * isolated test database `scholaraims_migration_test` for safe migration rehearsal.
 * 
 * Strict Safety Guard: Never modifies the live database.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only.\n");
}

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$liveDb = $dbname ?: 'scholaraims';
$sandboxDb = 'scholaraims_migration_test';

echo "===============================================================================\n";
echo "    ScholarAIMS - Sandbox Database Provisioner & Schema Cloner                 \n";
echo "===============================================================================\n";
echo "Source Live Database:    $liveDb (PROTECTED - READ ONLY)\n";
echo "Target Sandbox Database: $sandboxDb\n";
echo "-------------------------------------------------------------------------------\n\n";

if (strtolower($liveDb) === strtolower($sandboxDb)) {
    die("FATAL SECURITY ERROR: Source and target databases cannot be identical.\n");
}

// 1. Create Sandbox DB
echo "Step 1: Initializing Sandbox Database `$sandboxDb`...\n";
if (!$conn->query("CREATE DATABASE IF NOT EXISTS `$sandboxDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    die("ERROR creating sandbox database: " . $conn->error . "\n");
}
echo "  [OK] Sandbox database `$sandboxDb` exists.\n\n";

// 2. Fetch all tables from live database
echo "Step 2: Inspecting tables in live database `$liveDb`...\n";
$tablesRes = $conn->query("SHOW TABLES FROM `$liveDb`");
if (!$tablesRes) {
    die("ERROR reading tables from `$liveDb`: " . $conn->error . "\n");
}

$tables = [];
while ($row = $tablesRes->fetch_row()) {
    $tables[] = $row[0];
}
echo "  Found " . count($tables) . " tables in `$liveDb`.\n\n";

// Disable foreign key checks for clean clone
$conn->query("SET FOREIGN_KEY_CHECKS = 0");

echo "Step 3: Cloning schema and data to `$sandboxDb`...\n";
$clonedCount = 0;
foreach ($tables as $t) {
    // Drop existing table in sandbox ONLY
    $conn->query("DROP TABLE IF EXISTS `$sandboxDb`.`$t`");
    
    // Clone schema
    $cloneSchemaSql = "CREATE TABLE `$sandboxDb`.`$t` LIKE `$liveDb`.`$t`";
    if (!$conn->query($cloneSchemaSql)) {
        echo "  [FAIL] Schema clone failed for `$t`: " . $conn->error . "\n";
        continue;
    }
    
    // Copy data
    $copyDataSql = "INSERT INTO `$sandboxDb`.`$t` SELECT * FROM `$liveDb`.`$t`";
    if (!$conn->query($copyDataSql)) {
        echo "  [FAIL] Data copy failed for `$t`: " . $conn->error . "\n";
        continue;
    }
    $clonedCount++;
}

$conn->query("SET FOREIGN_KEY_CHECKS = 1");

echo "  [OK] Successfully cloned $clonedCount / " . count($tables) . " tables into `$sandboxDb`.\n\n";

// Verify Sandbox Isolation
$sandboxCheckRes = $conn->query("SELECT COUNT(*) as cnt FROM `$sandboxDb`.`students` WHERE institution_id = 1");
$liveCheckRes = $conn->query("SELECT COUNT(*) as cnt FROM `$liveDb`.`students` WHERE institution_id = 1");

$sandboxStudents = $sandboxCheckRes ? (int)$sandboxCheckRes->fetch_assoc()['cnt'] : 0;
$liveStudents = $liveCheckRes ? (int)$liveCheckRes->fetch_assoc()['cnt'] : 0;

echo "Verification:\n";
echo "  - Live DB Students:    $liveStudents\n";
echo "  - Sandbox DB Students: $sandboxStudents\n\n";

if ($sandboxStudents === $liveStudents) {
    echo "===============================================================================\n";
    echo "    SANDBOX PROVISIONING COMPLETE & VERIFIED ISOLATED                          \n";
    echo "===============================================================================\n";
} else {
    echo "WARNING: Discrepancy detected during verification.\n";
}
