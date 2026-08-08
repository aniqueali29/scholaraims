<?php
/**
 * BackupHelper.php
 * Core Backup Management & Recovery Utility for ScholarAIMS
 */

require_once(__DIR__ . '/EnvLoader.php');
EnvLoader::load(__DIR__ . '/../.env');

class BackupHelper {
    private static function getBackupDir() {
        $dir = __DIR__ . '/../storage/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return realpath($dir) ?: $dir;
    }

    /**
     * Get list of all backup files with metadata
     */
    public static function getBackupList() {
        $dir = self::getBackupDir();
        $files = [];

        if (!is_dir($dir)) return $files;

        $scanned = scandir($dir);
        if (!$scanned) return $files;

        foreach ($scanned as $f) {
            if ($f === '.' || $f === '..' || $f === '.htaccess' || $f === '.gitkeep') continue;

            $filePath = $dir . '/' . $f;
            if (!is_file($filePath)) continue;

            $size = filesize($filePath);
            $ctime = filemtime($filePath);
            $is_db = (strpos($f, 'db-') === 0);
            $is_uploads = (strpos($f, 'uploads-') === 0);

            $files[] = [
                'filename' => $f,
                'type' => $is_db ? 'database' : ($is_uploads ? 'uploads' : 'general'),
                'size_bytes' => $size,
                'size_formatted' => self::formatBytes($size),
                'created_at' => $ctime,
                'created_formatted' => date('d M Y, h:i A', $ctime),
                'token' => hash('sha256', $f . (defined('APP_ENCRYPTION_KEY') ? APP_ENCRYPTION_KEY : 'SA_FALLBACK_KEY_2025'))
            ];
        }

        // Sort descending by creation timestamp
        usort($files, function($a, $b) {
            return $b['created_at'] - $a['created_at'];
        });

        return $files;
    }

    /**
     * Format bytes to human-readable string
     */
    public static function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Get system-wide backup statistics
     */
    public static function getStats() {
        $list = self::getBackupList();
        $totalSize = 0;
        $dbCount = 0;
        $filesCount = 0;
        $lastBackup = null;

        foreach ($list as $item) {
            $totalSize += $item['size_bytes'];
            if ($item['type'] === 'database') $dbCount++;
            if ($item['type'] === 'uploads') $filesCount++;
            if ($lastBackup === null || $item['created_at'] > $lastBackup) {
                $lastBackup = $item['created_at'];
            }
        }

        return [
            'total_backups' => count($list),
            'db_backups' => $dbCount,
            'file_backups' => $filesCount,
            'total_size_formatted' => self::formatBytes($totalSize),
            'last_backup_time' => $lastBackup ? date('d M Y, h:i A', $lastBackup) : 'Never',
            'last_backup_ago' => $lastBackup ? self::timeAgo($lastBackup) : 'No backups created yet',
            'health_status' => ($lastBackup && (time() - $lastBackup < 86400 * 2)) ? 'Healthy' : 'Needs Backup'
        ];
    }

    private static function timeAgo($time) {
        $diff = time() - $time;
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . ' mins ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
        return floor($diff / 86400) . ' days ago';
    }

    /**
     * Run backup (Database Dump + Uploads Media Archive)
     */
    public static function runBackup($db_connection = null) {
        $dir = self::getBackupDir();
        $timestamp = date('Ymd-His');
        $createdFiles = [];

        // 1. Database Backup
        $dbHost = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
        $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
        $dbName = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'scholaraims';

        $dbFileName = "db-{$dbName}-{$timestamp}.sql";
        $dbFilePath = "{$dir}/{$dbFileName}";

        $dbDumpSuccess = self::dumpDatabase($dbHost, $dbUser, $dbPass, $dbName, $dbFilePath, $db_connection);

        if ($dbDumpSuccess && file_exists($dbFilePath)) {
            // Compress with Gzip
            $gzFilePath = "{$dbFilePath}.gz";
            $gz = gzopen($gzFilePath, 'w9');
            if ($gz) {
                gzwrite($gz, file_get_contents($dbFilePath));
                gzclose($gz);
                @unlink($dbFilePath); // Remove uncompressed sql
                $createdFiles[] = basename($gzFilePath);
            } else {
                $createdFiles[] = $dbFileName;
            }
        }

        // 2. Uploads Directory Archive
        $uploadsDir = realpath(__DIR__ . '/../registration-portal/uploads');
        if ($uploadsDir && is_dir($uploadsDir)) {
            $zipFileName = "uploads-{$timestamp}.zip";
            $zipFilePath = "{$dir}/{$zipFileName}";

            if (class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    $files = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($uploadsDir),
                        RecursiveIteratorIterator::LEAVES_ONLY
                    );

                    foreach ($files as $file) {
                        if (!$file->isDir()) {
                            $filePath = $file->getRealPath();
                            $relativePath = substr($filePath, strlen($uploadsDir) + 1);
                            $zip->addFile($filePath, $relativePath);
                        }
                    }
                    $zip->close();
                    if (file_exists($zipFilePath)) {
                        $createdFiles[] = $zipFileName;
                    }
                }
            }
        }

        // 3. Run Retention Cleanup (Delete backups older than 30 days)
        self::cleanOldBackups(30);

        return [
            'success' => !empty($createdFiles),
            'created_files' => $createdFiles,
            'message' => !empty($createdFiles) 
                ? 'Backup completed successfully: ' . implode(', ', $createdFiles)
                : 'Backup failed to generate target files.'
        ];
    }

    /**
     * Database Dump Engine (Uses mysqldump CLI if available, falls back to PHP native dump)
     */
    private static function dumpDatabase($host, $user, $pass, $name, $outputPath, $conn = null) {
        // Try mysqldump CLI first
        $mysqldumpBin = 'mysqldump';
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $xamppDump = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
            if (file_exists($xamppDump)) {
                $mysqldumpBin = "\"{$xamppDump}\"";
            }
        }

        $passArg = !empty($pass) ? "-p" . escapeshellarg($pass) : "";
        $cmd = "{$mysqldumpBin} -h " . escapeshellarg($host) . " -u " . escapeshellarg($user) . " {$passArg} " . escapeshellarg($name) . " > " . escapeshellarg($outputPath);

        @exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($outputPath) && filesize($outputPath) > 100) {
            return true;
        }

        // Native PHP Database Dump Fallback
        if (!$conn) {
            $conn = @new mysqli($host, $user, $pass, $name);
        }

        if ($conn && !$conn->connect_error) {
            $conn->set_charset("utf8mb4");
            $tables = [];
            $res = $conn->query("SHOW TABLES");
            while ($row = $res->fetch_row()) {
                $tables[] = $row[0];
            }

            $sql = "-- ScholarAIMS Native Database Dump\n";
            $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
            $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

            foreach ($tables as $table) {
                $row2 = $conn->query("SHOW CREATE TABLE `{$table}`")->fetch_row();
                $sql .= "\n\n" . $row2[1] . ";\n\n";

                $res3 = $conn->query("SELECT * FROM `{$table}`");
                while ($row3 = $res3->fetch_assoc()) {
                    $sql .= "INSERT INTO `{$table}` VALUES(";
                    $vals = [];
                    foreach ($row3 as $val) {
                        if ($val === null) {
                            $vals[] = "NULL";
                        } else {
                            $vals[] = "'" . $conn->real_escape_string($val) . "'";
                        }
                    }
                    $sql .= implode(', ', $vals) . ");\n";
                }
            }

            $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";

            return (file_put_contents($outputPath, $sql) !== false);
        }

        return false;
    }

    /**
     * Clean backups older than X days
     */
    public static function cleanOldBackups($days = 30) {
        $dir = self::getBackupDir();
        $cutoff = time() - ($days * 86400);
        $deleted = 0;

        foreach (scandir($dir) as $f) {
            if ($f === '.' || $f === '..' || $f === '.htaccess' || $f === '.gitkeep') continue;
            $filePath = $dir . '/' . $f;
            if (is_file($filePath) && filemtime($filePath) < $cutoff) {
                if (@unlink($filePath)) $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * Delete specific backup file securely
     */
    public static function deleteBackup($filename) {
        $safeName = basename($filename);
        $dir = self::getBackupDir();
        $target = $dir . '/' . $safeName;

        if (file_exists($target) && is_file($target)) {
            return @unlink($target);
        }
        return false;
    }

    /**
     * Download backup file securely
     */
    public static function downloadBackup($filename, $token) {
        $safeName = basename($filename);
        $expectedToken = hash('sha256', $safeName . (defined('APP_ENCRYPTION_KEY') ? APP_ENCRYPTION_KEY : 'SA_FALLBACK_KEY_2025'));

        if (!hash_equals($expectedToken, $token)) {
            http_response_code(403);
            die("Access Denied: Invalid security token.");
        }

        $dir = self::getBackupDir();
        $target = $dir . '/' . $safeName;

        if (!file_exists($target) || !is_file($target)) {
            http_response_code(404);
            die("File Not Found.");
        }

        if (ob_get_level()) ob_end_clean();
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($target));
        readfile($target);
        exit;
    }
}
?>
