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

    // Fast Version Gate: Check if latest version is already applied in schema_version
    $latestVersion = 'm001_add_performance_indexes';
    $check = $conn->query("SELECT version FROM schema_version ORDER BY id DESC LIMIT 1");
    if ($check !== false && $row = $check->fetch_assoc()) {
        if ($row['version'] === $latestVersion) {
            $initialized = true;
            return;
        }
    }

    // 1. Ensure core backup tables exist
    $sql1 = "CREATE TABLE IF NOT EXISTS backup_jobs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_token VARCHAR(64) UNIQUE NOT NULL,
        backup_lock VARCHAR(100) UNIQUE NULL,
        type VARCHAR(30) DEFAULT 'daily',
        status VARCHAR(30) DEFAULT 'pending',
        current_stage VARCHAR(50) DEFAULT 'initializing',
        progress INT DEFAULT 0,
        file_path VARCHAR(255) NULL,
        file_size BIGINT DEFAULT 0,
        checksum_sha256 VARCHAR(64) NULL,
        drive_file_id VARCHAR(100) NULL,
        error_message TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX (status),
        INDEX (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    $sql2 = "CREATE TABLE IF NOT EXISTS backup_settings (
        id INT PRIMARY KEY DEFAULT 1,
        enabled TINYINT(1) DEFAULT 1,
        frequency VARCHAR(20) DEFAULT 'daily',
        preferred_time VARCHAR(10) DEFAULT '02:00',
        include_db TINYINT(1) DEFAULT 1,
        include_uploads TINYINT(1) DEFAULT 1,
        include_code TINYINT(1) DEFAULT 0,
        retention_daily INT DEFAULT 7,
        retention_weekly INT DEFAULT 4,
        retention_monthly INT DEFAULT 3,
        gdrive_connected TINYINT(1) DEFAULT 0,
        gdrive_client_id VARCHAR(255) NULL,
        gdrive_client_secret VARCHAR(255) NULL,
        gdrive_email VARCHAR(150) NULL,
        gdrive_refresh_token TEXT NULL,
        gdrive_quota_used BIGINT DEFAULT 0,
        gdrive_quota_total BIGINT DEFAULT 0,
        last_backup_at DATETIME NULL,
        last_backup_status VARCHAR(20) DEFAULT 'none',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    $conn->query($sql1);
    $conn->query($sql2);

    @$conn->query("ALTER TABLE backup_settings ADD COLUMN gdrive_client_id VARCHAR(255) NULL AFTER gdrive_connected");
    @$conn->query("ALTER TABLE backup_settings ADD COLUMN gdrive_client_secret VARCHAR(255) NULL AFTER gdrive_client_id");

    $res = $conn->query("SELECT id FROM backup_settings WHERE id = 1");
    if ($res && $res->num_rows === 0) {
        $conn->query("INSERT INTO backup_settings (id, enabled, frequency, preferred_time) VALUES (1, 1, 'daily', '02:00')");
    }

    // 2. Execute Migration Pipeline
    MigrationRunner::run($conn);

    $initialized = true;
}

// Run if called directly
initializeBackupSchema($conn);
?>
