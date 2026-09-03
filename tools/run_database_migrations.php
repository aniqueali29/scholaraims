<?php
require_once __DIR__ . '/cli_only.php';
/**
 * ScholarAIMS Database Migration Runner
 * 
 * Automatically applies pending SQL migrations from the migrations/ directory
 * and logs applied migrations in a tracking table.
 * 
 * Usage:
 *   php tools/run_database_migrations.php [--database=<name>]
 */

define('SUPPRESS_ERROR_HANDLER', true);

// Support optional --database=<name> CLI argument
if (isset($argv) && is_array($argv)) {
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--database=') || str_starts_with($arg, '--db=')) {
            $customDb = trim(explode('=', $arg, 2)[1]);
            if ($customDb !== '') {
                putenv("DB_NAME={$customDb}");
                $_ENV['DB_NAME'] = $customDb;
                $_SERVER['DB_NAME'] = $customDb;
            }
        }
    }
}

require_once __DIR__ . '/../connection/db_config.php';

echo "========================================\n";
echo " ScholarAIMS Database Migration Runner\n";
echo "========================================\n\n";

if (!isset($conn) || $conn->connect_error) {
    fwrite(STDERR, "Error: Database connection is not available.\n");
    exit(1);
}

$activeDb = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? 'unknown';
echo "Active Target Database: {$activeDb}\n\n";

// 1. Ensure migrations tracking table exists
$conn->query("
    CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `migration` varchar(255) NOT NULL,
        `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_migration` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// 2. Fetch already applied migrations
$applied = [];
$res = $conn->query("SELECT `migration` FROM `schema_migrations`");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $applied[] = $row['migration'];
    }
}

// 3. Scan migrations directory
$migrationsDir = realpath(__DIR__ . '/../migrations');
if (!$migrationsDir || !is_dir($migrationsDir)) {
    echo "No migrations directory found.\n";
    exit(0);
}

$files = glob($migrationsDir . '/*.sql');
sort($files);

$pending = 0;
foreach ($files as $file) {
    $filename = basename($file);
    if (in_array($filename, $applied, true)) {
        continue;
    }

    echo "Applying migration: {$filename} ... ";
    $sqlContent = file_get_contents($file);
    
    // Split statements by semicolon
    $statements = array_filter(array_map('trim', explode(';', $sqlContent)));
    
    $conn->begin_transaction();
    $failed = false;
    foreach ($statements as $stmt) {
        if (empty($stmt)) continue;
        if (!$conn->query($stmt)) {
            // Check if error is because index/column already exists (non-fatal)
            if (stripos($conn->error, 'Duplicate key name') !== false || stripos($conn->error, 'already exists') !== false) {
                continue;
            }
            $failed = true;
            echo "FAILED: " . $conn->error . "\n";
            $conn->rollback();
            break;
        }
    }

    if (!$failed) {
        $logStmt = $conn->prepare("INSERT INTO `schema_migrations` (`migration`) VALUES (?)");
        $logStmt->bind_param("s", $filename);
        $logStmt->execute();
        $logStmt->close();
        $conn->commit();
        echo "SUCCESS\n";
        $pending++;
    }
}

if ($pending === 0) {
    echo "Raw SQL migrations are already up to date. No pending SQL migrations.\n";
} else {
    echo "\nSuccessfully applied {$pending} raw SQL migration(s).\n";
}

// 4. Run modular PHP migrations (includes/migrations/list/)
require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';
echo "\nChecking modular PHP schema migrations (includes/migrations/list/)... \n";
if (MigrationRunner::isUpToDate($conn)) {
    echo "Modular PHP schema migrations are already up to date.\n";
} else {
    $success = MigrationRunner::run($conn);
    if ($success) {
        echo "Successfully applied modular PHP schema migrations.\n";
    } else {
        fwrite(STDERR, "FAILED to apply modular PHP schema migrations.\n");
        exit(1);
    }
}
