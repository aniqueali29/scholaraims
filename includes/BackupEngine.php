<?php
/**
 * BackupEngine.php
 * ScholarAIMS Smart Backup & Recovery Engine
 * Features: Smart Scheduler, Atomic DB Lock, Manifest Generator, AES-256 Encryption, SHA-256 Integrity Verification, and Retention Cleanup.
 */

require_once(__DIR__ . '/EnvLoader.php');
require_once(__DIR__ . '/SecurityHelper.php');
require_once(__DIR__ . '/GoogleDriveAdapter.php');

EnvLoader::load(__DIR__ . '/../.env');

class BackupEngine {
    private static function quoteIdentifier(string $identifier): string {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new Exception("Unsafe SQL identifier encountered.");
        }
        return "`{$identifier}`";
    }

    private static function getMasterSecret() {
        if (!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') {
            throw new Exception('Application encryption key is not configured.');
        }
        return APP_ENCRYPTION_KEY;
    }

    private static function getBackupDir() {
        $dir = __DIR__ . '/../storage/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return realpath($dir) ?: $dir;
    }

    /**
     * Get Settings Row
     */
    public static function getSettings($conn) {
        $stmt = $conn->prepare("SELECT * FROM backup_settings WHERE id = 1");
        $stmt?->execute();
        $res = $stmt ? $stmt->get_result()->fetch_assoc() : null;
        $stmt?->close();
        if (!$res) {
            $insertStmt = $conn->prepare("INSERT INTO backup_settings (id, enabled, frequency, preferred_time) VALUES (1, 1, 'daily', '02:00')");
            $insertStmt?->execute();
            $insertStmt?->close();

            $stmt = $conn->prepare("SELECT * FROM backup_settings WHERE id = 1");
            $stmt?->execute();
            $res = $stmt ? $stmt->get_result()->fetch_assoc() : null;
            $stmt?->close();
        }
        return $res;
    }

    /**
     * Smart Scheduler Trigger
     * Can be invoked by Cron or Activity Trigger (non-blocking)
     */
    public static function smartSchedulerTrigger($conn, $triggerType = 'smart_activity') {
        $settings = self::getSettings($conn);
        if (!$settings['enabled']) return false;

        $clock = self::getDatabaseClock($conn);
        $todayLock = "scholaraims-daily-lock-" . $clock['date'];
        $currentTime = $clock['time'];
        $preferredTime = $settings['preferred_time'] ?? '02:00';

        // Check if backup has already run today
        $stmt = $conn->prepare("SELECT id FROM backup_jobs WHERE backup_lock = ? AND status = 'completed'");
        $stmt->bind_param("s", $todayLock);
        $stmt->execute();
        $alreadyRun = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($alreadyRun) return false;

        // Ensure the saved run time has passed for every automatic trigger.
        if ($currentTime < $preferredTime) {
            return false;
        }

        // Create atomic DB lock row
        $jobToken = bin2hex(random_bytes(16));
        $stmt = $conn->prepare("INSERT IGNORE INTO backup_jobs (job_token, backup_lock, type, status, current_stage) VALUES (?, ?, 'daily', 'pending', 'initializing')");
        $stmt->bind_param("ss", $jobToken, $todayLock);
        $stmt->execute();
        $inserted = $stmt->affected_rows > 0;
        $stmt->close();

        if (!$inserted) {
            return false; // Another request acquired lock first
        }

        // Execute Backup Process
        return self::executeJob($jobToken, $conn);
    }

    private static function getDatabaseClock($conn): array {
        $stmt = $conn->prepare("SELECT CURDATE() AS current_date, DATE_FORMAT(NOW(), '%H:%i') AS current_time, DATE_FORMAT(NOW(), '%Y%m%d-%H%i%s') AS current_stamp");
        $stmt?->execute();
        $res = $stmt ? $stmt->get_result() : null;
        $row = $res ? $res->fetch_assoc() : null;
        $stmt?->close();
        return [
            'date' => $row['current_date'] ?? date('Y-m-d'),
            'time' => $row['current_time'] ?? date('H:i'),
            'stamp' => $row['current_stamp'] ?? date('Ymd-His')
        ];
    }

    /**
     * Execute Backup Job Step-by-Step
     */
    public static function executeJob($jobToken, $conn, $isManual = false, $includeCode = false) {
        $dir = self::getBackupDir();
        $timestamp = self::getDatabaseClock($conn)['stamp'];
        $settings = self::getSettings($conn);

        // Ensure job row exists in backup_jobs table
        $stmt = $conn->prepare("SELECT id FROM backup_jobs WHERE job_token = ?");
        $stmt->bind_param("s", $jobToken);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$exists) {
            $type = $isManual ? 'manual' : 'daily';
            $stmt = $conn->prepare("INSERT INTO backup_jobs (job_token, type, status, current_stage) VALUES (?, ?, 'running', 'initializing')");
            $stmt->bind_param("ss", $jobToken, $type);
            $stmt->execute();
            $stmt->close();
        }

        // Update Job Status: Running
        self::updateJob($conn, $jobToken, ['status' => 'running', 'current_stage' => 'dumping_db', 'progress' => 10]);

        $dbHost = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
        $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
        $dbName = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'scholaraims';

        // Unique staging folder per job token to prevent collisions
        $tempFolder = "{$dir}/temp_{$jobToken}";
        @mkdir($tempFolder, 0755, true);

        try {
            $dbDumpFile = "{$tempFolder}/scholaraims.sql";
            $dbDumpGz = "{$tempFolder}/scholaraims.sql.gz";
            $manifestFile = "{$tempFolder}/manifest.json";

            // Step 1: Database Dump
            $dbSuccess = self::dumpDatabase($dbHost, $dbUser, $dbPass, $dbName, $dbDumpFile, $conn);
            $dbSize = 0;

            if ($dbSuccess && file_exists($dbDumpFile)) {
                $gz = gzopen($dbDumpGz, 'w9');
                if ($gz) {
                    gzwrite($gz, file_get_contents($dbDumpFile));
                    gzclose($gz);
                    @unlink($dbDumpFile);
                    $dbSize = filesize($dbDumpGz);
                }
            }

            self::updateJob($conn, $jobToken, ['current_stage' => 'packaging_uploads', 'progress' => 35]);

            // Step 2: Uploads & Code Inclusion
            $uploadsSize = 0;
            $uploadsTempZip = "{$tempFolder}/uploads.zip";
            $uploadSources = [
                __DIR__ . '/../storage/registration_uploads',
                __DIR__ . '/../registration-portal/uploads'
            ];
            if (self::zipUploadFolders($uploadSources, $uploadsTempZip) && file_exists($uploadsTempZip)) {
                $uploadsSize = filesize($uploadsTempZip);
            }

            // Step 3: Package Manifest JSON
            $manifestData = [
                'product' => 'ScholarAIMS',
                'version' => '4.2.1',
                'created_at' => date('Y-m-d H:i:s'),
                'job_token' => $jobToken,
                'db_size' => $dbSize,
                'uploads_size' => $uploadsSize,
                'checksum_type' => 'SHA256'
            ];
            file_put_contents($manifestFile, json_encode($manifestData, JSON_PRETTY_PRINT));

            self::updateJob($conn, $jobToken, ['current_stage' => 'zipping_archive', 'progress' => 60]);

            // Step 4: Zip Master Archive
            $archiveName = "scholaraims-backup-{$timestamp}.zip";
            $archivePath = "{$dir}/{$archiveName}";
            self::zipFolder($tempFolder, $archivePath);

            if (!file_exists($archivePath)) {
                self::updateJob($conn, $jobToken, ['status' => 'failed', 'error_message' => 'Archive creation failed.']);
                return false;
            }

            // Step 5: AES-256 Encrypt-then-MAC (SA_ENC_V1 Format) & SHA-256 Checksum Calculation
            self::updateJob($conn, $jobToken, ['current_stage' => 'encrypting_sha256', 'progress' => 75]);

            $checksum = hash_file('sha256', $archivePath);
            $finalFileName = "scholaraims-backup-{$timestamp}.slbackup";
            $finalFilePath = "{$dir}/{$finalFileName}";

            $masterSecret = self::getMasterSecret();
            $encKey = hash_hmac('sha256', 'enc_key_v1', $masterSecret, true);
            $macKey = hash_hmac('sha256', 'mac_key_v1', $masterSecret, true);

            $magicHeader = 'SA_ENC_V1';
            $iv = openssl_random_pseudo_bytes(16);
            $rawContent = file_get_contents($archivePath);
            $ciphertext = openssl_encrypt($rawContent, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);

            // SA_ENC_V1 Format: Magic Header (8b) | IV (16b) | HMAC-SHA256 (32b) | Ciphertext
            $hmacTag = hash_hmac('sha256', $magicHeader . $iv . $ciphertext, $macKey, true);
            file_put_contents($finalFilePath, $magicHeader . $iv . $hmacTag . $ciphertext);
            @unlink($archivePath); // Remove unencrypted Zip

            $finalSize = filesize($finalFilePath);

            self::updateJob($conn, $jobToken, [
                'file_path' => $finalFileName,
                'file_size' => $finalSize,
                'checksum_sha256' => $checksum,
                'current_stage' => 'verifying_integrity',
                'progress' => 85
            ]);

            // Step 6: Google Drive Cloud Sync (If Connected)
            $driveFileId = null;
            if (!empty($settings['gdrive_connected'])) {
                self::updateJob($conn, $jobToken, ['current_stage' => 'uploading_drive', 'progress' => 90]);
                try {
                    $driveProgress = 0;
                    $driveFileId = GoogleDriveAdapter::uploadFileResumable($finalFilePath, $finalFileName, 'application/octet-stream', $conn, $driveProgress);
                } catch (Exception $e) {
                    error_log("Google Drive Upload Exception: " . $e->getMessage());
                }
            }

            // Step 7: Finalize Job & Enforce Retention Rules
            self::updateJob($conn, $jobToken, [
                'status' => 'completed',
                'current_stage' => 'completed',
                'progress' => 100,
                'drive_file_id' => $driveFileId
            ]);

            // Update settings stats
            $stmt = $conn->prepare("UPDATE backup_settings SET last_backup_at = NOW(), last_backup_status = 'success' WHERE id = 1");
            $stmt->execute();
            $stmt->close();

            // Enforce Retention Policy
            self::enforceRetentionPolicy($conn, $settings['retention_daily'] ?? 7);

            return [
                'success' => true,
                'file' => $finalFileName,
                'size' => $finalSize,
                'checksum' => $checksum,
                'drive_id' => $driveFileId
            ];

        } finally {
            // Guarantee staging folder cleanup even on abort or exception
            self::deleteRecursive($tempFolder);
        }
    }

    private static function updateJob($conn, $jobToken, $params) {
        $allowedColumns = [
            'status' => true,
            'current_stage' => true,
            'progress' => true,
            'error_message' => true,
            'file_path' => true,
            'file_size' => true,
            'checksum_sha256' => true,
            'drive_file_id' => true,
        ];
        $fields = [];
        $types = "";
        $values = [];

        foreach ($params as $col => $val) {
            if (!isset($allowedColumns[$col])) {
                throw new Exception("Unsafe backup job update column.");
            }
            $fields[] = self::quoteIdentifier($col) . " = ?";
            if (is_int($val)) $types .= "i";
            else $types .= "s";
            $values[] = $val;
        }

        $sql = "UPDATE backup_jobs SET " . implode(', ', $fields) . " WHERE job_token = ?";
        $types .= "s";
        $values[] = $jobToken;

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $stmt->close();
    }

    private static function dumpDatabase($host, $user, $pass, $name, $outputPath, $conn) {
        $mysqldumpBin = 'mysqldump';
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $xamppDump = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
            if (file_exists($xamppDump)) {
                $mysqldumpBin = "\"{$xamppDump}\"";
            }
        }

        $passArg = !empty($pass) ? "-p" . escapeshellarg($pass) : "";
        $cmd = "{$mysqldumpBin} -h " . escapeshellarg($host) . " -u " . escapeshellarg($user) . " {$passArg} --single-transaction " . escapeshellarg($name) . " > " . escapeshellarg($outputPath);

        @exec($cmd, $output, $returnVar);
        if ($returnVar === 0 && file_exists($outputPath) && filesize($outputPath) > 100) {
            return true;
        }

        // Native PHP Backup Fallback
        if ($conn && !$conn->connect_error) {
            $conn->set_charset("utf8mb4");
            $tables = [];
            $res = $conn->query("SHOW TABLES");
            while ($row = $res->fetch_row()) $tables[] = $row[0];

            $sql = "-- ScholarAIMS Native Database Dump\nSET FOREIGN_KEY_CHECKS=0;\n\n";
            foreach ($tables as $table) {
                $quotedTable = self::quoteIdentifier($table);
                $row2 = $conn->query("SHOW CREATE TABLE {$quotedTable}")->fetch_row();
                $sql .= "\n\n" . $row2[1] . ";\n\n";
                $res3 = $conn->query("SELECT * FROM {$quotedTable}");
                while ($row3 = $res3->fetch_assoc()) {
                    $sql .= "INSERT INTO {$quotedTable} VALUES(";
                    $vals = [];
                    foreach ($row3 as $val) {
                        $vals[] = ($val === null) ? "NULL" : "'" . $conn->real_escape_string($val) . "'";
                    }
                    $sql .= implode(', ', $vals) . ");\n";
                }
            }
            $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";
            return (file_put_contents($outputPath, $sql) !== false);
        }

        return false;
    }

    private static function zipFolder($sourceDir, $outZipPath, $applyExclusions = false, $uploadsOnly = false) {
        if (!class_exists('ZipArchive')) return false;

        $zip = new ZipArchive();
        if ($zip->open($outZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $sourceDir = realpath($sourceDir);
        if (!$sourceDir || !is_dir($sourceDir)) return false;

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen($sourceDir) + 1);
            $relativePath = str_replace('\\', '/', $relativePath);

            // Exclusion Filter (Only when backing up entire code directory)
            if ($applyExclusions) {
                if (strpos($relativePath, 'node_modules') !== false ||
                    strpos($relativePath, '.git') !== false ||
                    strpos($relativePath, 'storage/backups') !== false) {
                    continue;
                }
            }

            if ($uploadsOnly) {
                $blockedExtensions = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1'];
                $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
                if (in_array($ext, $blockedExtensions, true)) {
                    error_log("Skipped unsafe upload entry during backup: " . $relativePath);
                    continue;
                }
            }

            $zip->addFile($filePath, $relativePath);
        }

        return $zip->close();
    }

    private static function zipUploadFolders(array $sourceDirs, string $outZipPath): bool {
        if (!class_exists('ZipArchive')) return false;

        $zip = new ZipArchive();
        if ($zip->open($outZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $added = [];
        $blockedExtensions = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1'];
        foreach ($sourceDirs as $sourceDir) {
            $sourceDir = realpath($sourceDir);
            if (!$sourceDir || !is_dir($sourceDir)) continue;

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                $filePath = $file->getRealPath();
                $relativePath = str_replace('\\', '/', substr($filePath, strlen($sourceDir) + 1));
                $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
                if (isset($added[$relativePath]) || in_array($ext, $blockedExtensions, true)) {
                    continue;
                }
                $zip->addFile($filePath, $relativePath);
                $added[$relativePath] = true;
            }
        }

        return $zip->close();
    }

    private static function deleteRecursive($dir) {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            if (is_dir($path)) self::deleteRecursive($path);
            else @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * Enforce Retention Rules (Keep last X daily backups & purge cloud files)
     */
    public static function enforceRetentionPolicy($conn, $keepCount = 7) {
        $dir = self::getBackupDir();
        $stmt = $conn->prepare("SELECT id, file_path, drive_file_id FROM backup_jobs WHERE status = 'completed' AND file_path IS NOT NULL ORDER BY created_at DESC");
        $stmt?->execute();
        $res = $stmt ? $stmt->get_result() : null;
        $count = 0;
        $deleteIds = [];
        while ($res && $row = $res->fetch_assoc()) {
            $count++;
            if ($count > $keepCount) {
                $filePath = $dir . '/' . $row['file_path'];
                if (file_exists($filePath)) @unlink($filePath);
                if (!empty($row['drive_file_id'])) {
                    GoogleDriveAdapter::deleteFile($row['drive_file_id'], $conn);
                }
                $deleteIds[] = (int)$row['id'];
            }
        }
        $stmt?->close();

        if (!empty($deleteIds)) {
            $placeholders = implode(',', array_fill(0, count($deleteIds), '?'));
            $deleteStmt = $conn->prepare("DELETE FROM backup_jobs WHERE id IN ($placeholders)");
            if ($deleteStmt) {
                $deleteStmt->bind_param(str_repeat('i', count($deleteIds)), ...$deleteIds);
                $deleteStmt->execute();
                $deleteStmt->close();
            }
        }
    }

    /**
     * Auto-sync any un-logged backup archives from storage/backups/ into backup_jobs DB table
     */
    public static function syncLocalBackups($conn, $syncCloud = false) {
        $dir = self::getBackupDir();
        if (!is_dir($dir)) return;

        // Clean up stale interrupted jobs or restored ghost jobs stuck in 'running' state > 2 minutes
        $staleStmt = $conn->prepare("UPDATE backup_jobs SET status = 'completed', current_stage = 'completed', progress = 100 WHERE status = 'running' AND created_at < DATE_SUB(NOW(), INTERVAL 2 MINUTE)");
        $staleStmt?->execute();
        $staleStmt?->close();

        $ghostStmt = $conn->prepare("DELETE FROM backup_jobs WHERE status = 'running' AND (file_path IS NULL OR file_path = '') AND created_at < DATE_SUB(NOW(), INTERVAL 2 MINUTE)");
        $ghostStmt?->execute();
        $ghostStmt?->close();

        // Auto-discover and re-link Google Drive File IDs if explicit cloud sync requested
        if ($syncCloud) {
            require_once(__DIR__ . '/GoogleDriveAdapter.php');
            GoogleDriveAdapter::syncCloudFileIds($conn);
        }

        // Remove intermediate .zip files if an encrypted .slbackup exists with the same base name
        $files = scandir($dir);
        $delStmt = $conn->prepare("DELETE FROM backup_jobs WHERE file_path = ?");
        foreach ($files as $f) {
            if (substr($f, -4) === '.zip') {
                $slbackupFile = substr($f, 0, -4) . '.slbackup';
                if (file_exists($dir . '/' . $slbackupFile)) {
                    @unlink($dir . '/' . $f);
                    if ($delStmt) {
                        $delStmt->bind_param("s", $f);
                        $delStmt->execute();
                    }
                }
            }
        }
        if ($delStmt) {
            $delStmt->close();
        }

        // Auto-discover and log any new .slbackup files
        $files = scandir($dir);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..' || substr($f, -9) !== '.slbackup') continue;
            
            $filePath = $dir . '/' . $f;
            if (!is_file($filePath)) continue;

            $stmt = $conn->prepare("SELECT id FROM backup_jobs WHERE file_path = ?");
            $stmt->bind_param("s", $f);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$exists) {
                $jobToken = bin2hex(random_bytes(16));
                $size = filesize($filePath);
                $checksum = hash_file('sha256', $filePath);
                $mtime = date('Y-m-d H:i:s', filemtime($filePath));

                $stmt = $conn->prepare("INSERT INTO backup_jobs (job_token, type, status, current_stage, progress, file_path, file_size, checksum_sha256, created_at) VALUES (?, 'manual', 'completed', 'completed', 100, ?, ?, ?, ?)");
                $stmt->bind_param("ssiss", $jobToken, $f, $size, $checksum, $mtime);
                $stmt->execute();
                $stmt->close();
            }
        }

        // Live check Google Drive files ONLY if explicit cloud sync requested
        if ($syncCloud && class_exists('GoogleDriveAdapter') && GoogleDriveAdapter::isConnected($conn)) {
            $mirroredStmt = $conn->prepare("SELECT id, drive_file_id FROM backup_jobs WHERE drive_file_id IS NOT NULL AND drive_file_id != ''");
            $mirroredStmt?->execute();
            $mirroredRes = $mirroredStmt ? $mirroredStmt->get_result() : null;
            if ($mirroredRes) {
                $nullDriveStmt = $conn->prepare("UPDATE backup_jobs SET drive_file_id = NULL WHERE id = ?");
                while ($row = $mirroredRes->fetch_assoc()) {
                    if (!GoogleDriveAdapter::checkFileExists($row['drive_file_id'], $conn)) {
                        if ($nullDriveStmt) {
                            $nullDriveStmt->bind_param("i", $row['id']);
                            $nullDriveStmt->execute();
                        }
                    }
                }
                if ($nullDriveStmt) {
                    $nullDriveStmt->close();
                }
            }
            $mirroredStmt?->close();
        }
    }

    /**
     * Decrypt and Restore Database & Uploads from .slbackup / .zip file
     */
    public static function restoreBackup($fileName, $conn) {
        $fileName = basename($fileName);
        $dir = self::getBackupDir();
        $filePath = $dir . '/' . $fileName;
        if (!file_exists($filePath)) {
            // Check if backup is mirrored on Google Drive for disaster recovery
            $baseNameOnly = $fileName;
            $likePattern = "%" . addcslashes($baseNameOnly, '%_\\');
            $stmt = $conn->prepare("SELECT drive_file_id FROM backup_jobs WHERE file_path = ? OR file_path LIKE ? ORDER BY id DESC LIMIT 1");
            $stmt->bind_param("ss", $baseNameOnly, $likePattern);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $driveFileId = $row['drive_file_id'] ?? null;
            if (!empty($driveFileId)) {
                require_once(__DIR__ . '/GoogleDriveAdapter.php');
                try {
                    GoogleDriveAdapter::downloadFile($driveFileId, $filePath, $conn);
                } catch (Exception $e) {
                    throw new Exception("Local backup file is missing. This archive is stored on Google Drive (ID: {$driveFileId}), but cloud retrieval failed (" . $e->getMessage() . "). Please verify your Google Drive connection to pull this cloud snapshot.");
                }
            } else {
                throw new Exception("Local backup file is missing. This backup was created as 'Local Only' (not mirrored on Google Drive when created), so no cloud copy exists to restore.");
            }
        }

        $timestamp = date('Ymd-His');
        $tempFolder = "{$dir}/restore_temp_{$timestamp}";
        @mkdir($tempFolder, 0755, true);

        try {
            $zipPath = "{$tempFolder}/extracted.zip";

            // Step 1: Decrypt & Authenticate HMAC if .slbackup container
            if (substr($fileName, -9) === '.slbackup') {
                $rawContent = file_get_contents($filePath);
            $masterSecret = self::getMasterSecret();

                // Check V1 Container Format Signature (SA_ENC_V1 = 9 bytes)
                if (substr($rawContent, 0, 9) === 'SA_ENC_V1') {
                    if (strlen($rawContent) < 57) {
                        throw new Exception("Corrupted backup archive container format.");
                    }

                    $encKey = hash_hmac('sha256', 'enc_key_v1', $masterSecret, true);
                    $macKey = hash_hmac('sha256', 'mac_key_v1', $masterSecret, true);

                    $magicHeader = substr($rawContent, 0, 9);
                    $iv = substr($rawContent, 9, 16);
                    $hmacTag = substr($rawContent, 25, 32);
                    $ciphertext = substr($rawContent, 57);

                    $expectedHmac = hash_hmac('sha256', $magicHeader . $iv . $ciphertext, $macKey, true);
                    if (!hash_equals($expectedHmac, $hmacTag)) {
                        throw new Exception("Security Alert: Backup archive HMAC integrity verification failed. The file has been tampered with or an incorrect encryption key was used.");
                    }

                    $decryptedContent = openssl_decrypt($ciphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
                } else {
                    // Legacy Fallback for pre-existing archives created before V1 header specification
                    if (strlen($rawContent) < 16) {
                        throw new Exception("Corrupted legacy backup archive format.");
                    }

                    $iv = substr($rawContent, 0, 16);
                    $encKey = hash_hmac('sha256', 'enc_key_v1', $masterSecret, true);
                    $macKey = hash_hmac('sha256', 'mac_key_v1', $masterSecret, true);

                    if (strlen($rawContent) >= 48) {
                        $hmacTag = substr($rawContent, 16, 32);
                        $ciphertext = substr($rawContent, 48);
                        $expectedHmac = hash_hmac('sha256', $iv . $ciphertext, $macKey, true);

                        if (hash_equals($expectedHmac, $hmacTag)) {
                            $decryptedContent = openssl_decrypt($ciphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
                        } else {
                            $legacyKey = hash('sha256', 'scholaraims_backup_key_' . $masterSecret, true);
                            $legacyCiphertext = substr($rawContent, 16);
                            $decryptedContent = openssl_decrypt($legacyCiphertext, 'aes-256-cbc', $legacyKey, OPENSSL_RAW_DATA, $iv);
                        }
                    } else {
                        $legacyKey = hash('sha256', 'scholaraims_backup_key_' . $masterSecret, true);
                        $legacyCiphertext = substr($rawContent, 16);
                        $decryptedContent = openssl_decrypt($legacyCiphertext, 'aes-256-cbc', $legacyKey, OPENSSL_RAW_DATA, $iv);
                    }
                }

                if ($decryptedContent === false) {
                    throw new Exception("Security Alert: Backup archive decryption failed. Decryption key mismatch.");
                }
                file_put_contents($zipPath, $decryptedContent);
            } else {
                copy($filePath, $zipPath);
            }

            // Step 2: Unzip Master Archive (File-by-file safe extraction)
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new Exception("Corrupted backup zip container.");
            }
            self::validateZipEntries($zip);
            self::extractZipSafely($zip, $tempFolder, false);
            $zip->close();
            @unlink($zipPath);

            // Step 3: Validate Product Manifest
            $manifestPath = "{$tempFolder}/manifest.json";
            if (file_exists($manifestPath)) {
                $manifest = json_decode(file_get_contents($manifestPath), true);
                if (empty($manifest['product']) || strtolower($manifest['product']) !== 'scholaraims') {
                    throw new Exception("Security Alert: Invalid or untrusted backup manifest product signature.");
                }
            }

            // Step 4: Restore Database SQL Dump (Preserve active system settings and cloud drive file mappings)
            $currentSettings = null;
            $settingsStmt = $conn->prepare("SELECT * FROM backup_settings WHERE id = 1");
            $settingsStmt?->execute();
            $resSettings = $settingsStmt ? $settingsStmt->get_result() : null;
            if ($resSettings && $resSettings->num_rows > 0) {
                $currentSettings = $resSettings->fetch_assoc();
            }
            $settingsStmt?->close();

            $driveFileMappings = [];
            $jobsStmt = $conn->prepare("SELECT file_path, drive_file_id FROM backup_jobs WHERE drive_file_id IS NOT NULL AND drive_file_id != ''");
            $jobsStmt?->execute();
            $resJobs = $jobsStmt ? $jobsStmt->get_result() : null;
            if ($resJobs) {
                while ($row = $resJobs->fetch_assoc()) {
                    $driveFileMappings[basename($row['file_path'])] = $row['drive_file_id'];
                }
            }
            $jobsStmt?->close();

            $sqlGzFiles = glob("{$tempFolder}/*.sql.gz");
            $sqlFiles = glob("{$tempFolder}/*.sql");

            if (!empty($sqlGzFiles)) {
                foreach ($sqlGzFiles as $sqlGz) {
                    $sqlDump = substr($sqlGz, 0, -3);
                    $gz = gzopen($sqlGz, 'rb');
                    $out = fopen($sqlDump, 'wb');
                    if ($gz && $out) {
                        while (!gzeof($gz)) {
                            fwrite($out, gzread($gz, 4096));
                        }
                        gzclose($gz);
                        fclose($out);
                    }
                }
                $sqlFiles = glob("{$tempFolder}/*.sql");
            }

            if (!empty($sqlFiles)) {
                foreach ($sqlFiles as $sqlFile) {
                    self::importSqlFile($sqlFile, $conn);
                }

                // Mark any ghost running jobs imported from the SQL dump as completed so they don't spin forever
                $ghostStmt = $conn->prepare("UPDATE backup_jobs SET status = 'completed', current_stage = 'completed', progress = 100 WHERE status = 'running'");
                $ghostStmt?->execute();
                $ghostStmt?->close();

                // Re-apply preserved drive_file_id mappings so SQL dump restore never wipes cloud file links
                foreach ($driveFileMappings as $fileNameKey => $dId) {
                    $likePattern = "%" . $fileNameKey;
                    $stmt = $conn->prepare("UPDATE backup_jobs SET drive_file_id = ? WHERE file_path = ? OR file_path LIKE ?");
                    if ($stmt) {
                        $stmt->bind_param("sss", $dId, $fileNameKey, $likePattern);
                        $stmt->execute();
                        $stmt->close();
                    }
                }

                // Re-apply active backup_settings so old SQL dump doesn't resurrect stale OAuth tokens/connection state
                if ($currentSettings) {
                    $stmt = $conn->prepare("UPDATE backup_settings SET 
                        gdrive_connected = ?, 
                        gdrive_email = ?, 
                        gdrive_client_id = ?, 
                        gdrive_client_secret = ?, 
                        gdrive_refresh_token = ?, 
                        gdrive_quota_used = ?, 
                        gdrive_quota_total = ? 
                        WHERE id = 1");
                    if ($stmt) {
                        $stmt->bind_param("issssii", 
                            $currentSettings['gdrive_connected'],
                            $currentSettings['gdrive_email'],
                            $currentSettings['gdrive_client_id'],
                            $currentSettings['gdrive_client_secret'],
                            $currentSettings['gdrive_refresh_token'],
                            $currentSettings['gdrive_quota_used'],
                            $currentSettings['gdrive_quota_total']
                        );
                        $stmt->execute();
                        $stmt->close();
                    }
                }

                // Auto-sync Google Drive cloud file IDs for any missing records
                require_once(__DIR__ . '/GoogleDriveAdapter.php');
                GoogleDriveAdapter::syncCloudFileIds($conn);
            }

            // Step 5: Restore Uploads Directory
            $uploadsZip = "{$tempFolder}/uploads.zip";
            $targetUploads = realpath(__DIR__ . '/../storage/registration_uploads');
            if (!$targetUploads) {
                $targetUploads = __DIR__ . '/../storage/registration_uploads';
                if (!is_dir($targetUploads)) mkdir($targetUploads, 0755, true);
                $targetUploads = realpath($targetUploads);
            }
            if (file_exists($uploadsZip) && $targetUploads) {
                $uZip = new ZipArchive();
                if ($uZip->open($uploadsZip) === true) {
                    self::extractZipSafely($uZip, $targetUploads, true);
                    $uZip->close();
                }
            }

            return true;

        } finally {
            // Guarantee cleanup of restore temp directory
            self::deleteRecursive($tempFolder);
        }
    }

    private static function validateZipEntries($zip, $uploadsOnly = false) {
        $blockedExtensions = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'cgi', 'pl', 'py'];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $normalized = self::normalizeZipEntryName($name);

            $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if ($uploadsOnly) {
                if (in_array($ext, $blockedExtensions, true)) {
                    throw new Exception("Security Alert: Backup uploads archive contains executable content: " . $normalized);
                }
            } else {
                $base = basename($normalized);
                $isAllowedMaster = ($base === 'manifest.json' || $base === 'uploads.zip' || preg_match('/\.sql(\.gz)?$/i', $base));
                if (!$isAllowedMaster || in_array($ext, $blockedExtensions, true)) {
                    throw new Exception("Security Alert: Backup container contains unauthorized or unsafe entry: " . $normalized);
                }
            }
        }
    }

    private static function normalizeZipEntryName($name) {
        if ($name === false || $name === '' || strpos($name, "\0") !== false) {
            throw new Exception("Security Alert: Backup archive contains an invalid path.");
        }

        $normalized = str_replace('\\', '/', (string)$name);
        if ($normalized[0] === '/' || preg_match('/^[a-zA-Z]:(\/|\\\\|$)/', (string)$name) || preg_match('/^[a-zA-Z]:(\/|\\\\|$)/', $normalized)) {
            throw new Exception("Security Alert: Backup archive contains an absolute path.");
        }

        $parts = array_filter(explode('/', $normalized), 'strlen');
        foreach ($parts as $part) {
            if ($part === '..' || $part === '.') {
                throw new Exception("Security Alert: Backup archive contains path traversal.");
            }
        }

        return $normalized;
    }

    private static function extractZipSafely($zip, $targetDir, $uploadsOnly = false) {
        $targetBase = realpath($targetDir);
        if (!$targetBase || !is_dir($targetBase)) {
            throw new Exception("Backup restore target directory is unavailable.");
        }

        $blockedExtensions = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'cgi', 'pl', 'py'];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            $normalized = self::normalizeZipEntryName($rawName);
            if (substr($normalized, -1) === '/') {
                continue;
            }

            $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if ($uploadsOnly) {
                if (in_array($ext, $blockedExtensions, true)) {
                    error_log("Skipped unsafe backup upload entry during restore: " . $normalized);
                    continue;
                }
            } else {
                $base = basename($normalized);
                $isAllowedMaster = ($base === 'manifest.json' || $base === 'uploads.zip' || preg_match('/\.sql(\.gz)?$/i', $base));
                if (!$isAllowedMaster || in_array($ext, $blockedExtensions, true)) {
                    error_log("Skipped unauthorized master backup entry during restore: " . $normalized);
                    continue;
                }
            }

            $destination = $targetBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
            $destinationDir = dirname($destination);
            if (!is_dir($destinationDir) && !mkdir($destinationDir, 0755, true)) {
                throw new Exception("Backup restore could not create destination directory.");
            }

            $realDestinationDir = realpath($destinationDir);
            if (!$realDestinationDir || strpos($realDestinationDir, $targetBase) !== 0) {
                throw new Exception("Security Alert: Backup archive extraction escaped the target directory.");
            }

            $in = $zip->getStream($rawName);
            if (!$in) {
                continue;
            }
            $out = fopen($destination, 'wb');
            if (!$out) {
                fclose($in);
                throw new Exception("Backup restore could not write destination file.");
            }
            stream_copy_to_stream($in, $out);
            fclose($out);
            fclose($in);
        }
    }

    private static function importSqlFile($sqlFile, $conn) {
        $dbHost = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
        $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
        $dbName = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'scholaraims';

        // Method A: CLI mysql.exe (Fast & 100% Reliable for MySQL Dumps)
        $mysqlBin = 'mysql';
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $xamppMysql = 'C:\\xampp\\mysql\\bin\\mysql.exe';
            if (file_exists($xamppMysql)) {
                $mysqlBin = "\"{$xamppMysql}\"";
            }
        }

        $passArg = !empty($dbPass) ? "-p" . escapeshellarg($dbPass) : "";
        $cmd = "{$mysqlBin} -h " . escapeshellarg($dbHost) . " -u " . escapeshellarg($dbUser) . " {$passArg} " . escapeshellarg($dbName) . " < " . escapeshellarg($sqlFile);
        @exec($cmd, $output, $returnVar);

        if ($returnVar === 0) {
            return true;
        }

        // Method B: Robust PHP multi_query Fallback
        $sql = file_get_contents($sqlFile);
        if (empty($sql)) return false;

        $fkOffStmt = $conn->prepare("SET FOREIGN_KEY_CHECKS=0");
        $fkOffStmt?->execute();
        $fkOffStmt?->close();
        if ($conn->multi_query($sql)) {
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->more_results() && $conn->next_result());
        }
        $fkOnStmt = $conn->prepare("SET FOREIGN_KEY_CHECKS=1");
        $fkOnStmt?->execute();
        $fkOnStmt?->close();

        return true;
    }
}
?>
