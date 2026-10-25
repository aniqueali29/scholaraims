<?php
/**
 * MigrationRunner.php
 * Framework-free schema migration engine for ScholarAIMS.
 * Tracks applied migrations in schema_version and executes pending migration scripts in order.
 */

class MigrationRunner {
    private static $cachedStatus = null;
    private static $lastError = null;

    public static function getLastError(): ?string {
        return self::$lastError;
    }

    /**
     * Dynamically checks whether all available migration files have been applied
     */
    public static function isUpToDate($conn) {
        if (self::$cachedStatus !== null) return self::$cachedStatus;

        // 1. Check if schema_version table exists
        $res = $conn->query("SHOW TABLES LIKE 'schema_version'");
        if (!$res || $res->num_rows === 0) {
            self::$cachedStatus = false;
            return false;
        }

        // 2. Compare applied migration names against migration files on disk
        $applied = [];
        $res = $conn->query("SELECT version FROM schema_version");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $applied[$row['version']] = true;
            }
        }

        $dir = __DIR__ . '/list';
        if (is_dir($dir)) {
            $files = scandir($dir);
            foreach ($files as $f) {
                if (pathinfo($f, PATHINFO_EXTENSION) !== 'php') {
                    continue;
                }
                if (!isset($applied[pathinfo($f, PATHINFO_FILENAME)])) {
                    self::$cachedStatus = false;
                    return false;
                }
            }
        }

        self::$cachedStatus = true;
        return self::$cachedStatus;
    }

    /**
     * Executes pending migrations in numerical order
     */
    public static function run($conn) {
        static $alreadyExecutedInRequest = false;
        if ($alreadyExecutedInRequest) return true;
        self::$lastError = null;

        // 1. Ensure schema_version tracking table exists
        $versionTableSql = "CREATE TABLE IF NOT EXISTS schema_version (
            id INT AUTO_INCREMENT PRIMARY KEY,
            version VARCHAR(50) UNIQUE NOT NULL,
            migration_name VARCHAR(255) NOT NULL,
            executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

        if (!$conn->query($versionTableSql)) {
            self::$lastError = "Failed to ensure schema_version table: " . $conn->error;
            error_log("[MIGRATION_RUNNER_ERROR] " . self::$lastError);
            return false;
        }

        // 2. Query already applied migration versions
        $applied = [];
        $res = $conn->query("SELECT version FROM schema_version");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $applied[$row['version']] = true;
            }
        }

        // 3. Scan list directory for migration scripts
        $dir = __DIR__ . '/list';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $files = scandir($dir);
        sort($files);

        $allSuccess = true;
        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || pathinfo($file, PATHINFO_EXTENSION) !== 'php') continue;

            $version = pathinfo($file, PATHINFO_FILENAME);
            if (!isset($applied[$version])) {
                $migrationFilePath = $dir . '/' . $file;
                $migration = require($migrationFilePath);

                if (is_callable($migration)) {
                    try {
                        $success = $migration($conn);
                    } catch (Exception $e) {
                        self::$lastError = "Migration {$file} threw exception: " . $e->getMessage();
                        error_log("[MIGRATION_EXCEPTION] " . self::$lastError);
                        $success = false;
                    }

                    if ($success) {
                        $stmt = $conn->prepare("INSERT INTO schema_version (version, migration_name) VALUES (?, ?)");
                        if (!$stmt) {
                            self::$lastError = "Could not record migration {$file}: " . $conn->error;
                            error_log("[MIGRATION_RUNNER_ERROR] " . self::$lastError);
                            $allSuccess = false;
                            break;
                        }
                        $stmt->bind_param("ss", $version, $file);
                        $recorded = $stmt->execute();
                        $recordError = $stmt->error;
                        $stmt->close();
                        if (!$recorded) {
                            self::$lastError = "Could not record migration {$file}: {$recordError}";
                            error_log("[MIGRATION_RUNNER_ERROR] " . self::$lastError);
                            $allSuccess = false;
                            break;
                        }
                    } else {
                        self::$lastError ??= "Migration {$file} returned failure.";
                        error_log("[MIGRATION_RUNNER_ERROR] Migration {$file} failed. Stopping migration sequence.");
                        $allSuccess = false;
                        break; // Stop migration pipeline if a migration fails
                    }
                }
            }
        }

        self::$cachedStatus = $allSuccess;
        $alreadyExecutedInRequest = true;
        return $allSuccess;
    }
}
