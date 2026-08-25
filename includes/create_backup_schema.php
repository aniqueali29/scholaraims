<?php
/**
 * create_backup_schema.php
 * Creates database tables & triggers MigrationRunner for ScholarAIMS
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/migrations/MigrationRunner.php');

function initializeBackupSchema($conn) {
    static $initialized = false;
    if ($initialized) return;

    require_once(__DIR__ . '/migrations/MigrationRunner.php');

    // Dynamic Gate: If all disk migrations are recorded in schema_version, return immediately
    if (MigrationRunner::isUpToDate($conn)) {
        $initialized = true;
        return;
    }

    // Execute migration pipeline. Backup DDL lives in includes/migrations/list/m004_backup_tables.php.
    if (!MigrationRunner::run($conn)) {
        error_log('[BACKUP_SCHEMA] Migration pipeline failed.');
        return;
    }

    $stmt = $conn->prepare("SELECT id FROM backup_settings WHERE id = 1");
    $stmt?->execute();
    $res = $stmt ? $stmt->get_result() : null;
    if ($res && $res->num_rows === 0) {
        $insertStmt = $conn->prepare("INSERT INTO backup_settings (id, enabled, frequency, preferred_time) VALUES (1, 1, 'daily', '02:00')");
        $insertStmt?->execute();
        $insertStmt?->close();
    }
    $stmt?->close();

    $initialized = true;
}

// Run if called directly
initializeBackupSchema($conn);
?>
