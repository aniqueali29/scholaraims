<?php
require_once __DIR__ . '/cli_only.php';
/**
 * ScholarAIMS Database Migration Runner
 * 
 * Applies pending modular PHP migrations from includes/migrations/list.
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

// Run the single canonical modular migration pipeline.
require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';
echo "\nChecking modular PHP schema migrations (includes/migrations/list/)... \n";
if (MigrationRunner::isUpToDate($conn)) {
    echo "Modular PHP schema migrations are already up to date.\n";
} else {
    $success = MigrationRunner::run($conn);
    if ($success) {
        echo "Successfully applied modular PHP schema migrations.\n";
    } else {
        $detail = MigrationRunner::getLastError();
        fwrite(STDERR, "FAILED to apply modular PHP schema migrations" . ($detail ? ": {$detail}" : '.') . "\n");
        exit(1);
    }
}
