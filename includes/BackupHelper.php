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
            $is_slbackup = (substr($f, -9) === '.slbackup');

            $type = 'general';
            if ($is_slbackup) {
                $type = 'full';
            } else if ($is_db) {
                $type = 'database';
            } else if ($is_uploads) {
                $type = 'uploads';
            }

            if (!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') {
                throw new RuntimeException('Application encryption key is not configured.');
            }
            $masterSecret = APP_ENCRYPTION_KEY;

            $files[] = [
                'filename' => $f,
                'type' => $type,
                'size_bytes' => $size,
                'size_formatted' => self::formatBytes($size),
                'created_at' => $ctime,
                'created_formatted' => date('d M Y, h:i A', $ctime),
                'token' => hash('sha256', $f . $masterSecret)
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
            if ($item['type'] === 'database' || $item['type'] === 'full') $dbCount++;
            if ($item['type'] === 'uploads' || $item['type'] === 'full') $filesCount++;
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
     * Run backup (Delegates directly to BackupEngine for AES-256 Encrypt-then-MAC container)
     */
    public static function runBackup($db_connection = null) {
        require_once(__DIR__ . '/BackupEngine.php');
        $jobToken = bin2hex(random_bytes(16));
        $res = BackupEngine::executeJob($jobToken, $db_connection, true);
        return [
            'success' => !empty($res['success']),
            'created_files' => !empty($res['file']) ? [$res['file']] : [],
            'message' => !empty($res['file']) ? "Backup completed: {$res['file']}" : "Backup execution failed."
        ];
    }

    /**
     * Delete specific backup file securely
     */
    public static function deleteBackup($filename) {
        $safeName = basename($filename);
        $dir = self::getBackupDir();
        $target = $dir . '/' . $safeName;

        if (file_exists($target) && is_file($target)) {
            @unlink($target);
        }
        return !file_exists($target);
    }

    /**
     * Download backup file securely
     */
    public static function downloadBackup($filename, $token) {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $allowedRoles = ['institution_admin', 'admin', 'super_admin', 'administrator'];
        if (empty($_SESSION['user_id']) || empty($_SESSION['role']) || !in_array($_SESSION['role'], $allowedRoles)) {
            http_response_code(403);
            die("Access Denied: Administrative privileges required.");
        }

        $safeName = basename($filename);
        require_once(__DIR__ . '/security.php');
        $encKey = SecurityHelper::getEncryptionKey();
        $csrfToken = $_SESSION['csrf_token'] ?? '';

        // Session-bound token validation + fallback
        $expectedToken = hash('sha256', $safeName . $csrfToken . $encKey);
        $legacyToken = hash('sha256', $safeName . $encKey);

        if (!hash_equals($expectedToken, $token) && !hash_equals($legacyToken, $token)) {
            http_response_code(403);
            die("Access Denied: Invalid or expired security token.");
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
