<?php
/**
 * BackupEngine.php
 * ScholarAIMS Smart Backup & Recovery Engine
 * Features: Smart Scheduler, Atomic DB Lock, Manifest Generator, AES-256 Encryption, SHA-256 Integrity Verification, and Retention Cleanup.
 */

require_once(__DIR__ . '/EnvLoader.php');
require_once(__DIR__ . '/SecurityHelper.php');
require_once(__DIR__ . '/GoogleDriveAdapter.php');
require_once(__DIR__ . '/version.php');

EnvLoader::load(__DIR__ . '/../.env');

class BackupEngine {
    private const BACKUP_FORMAT = 'SA_BACKUP_V2';
    private const STALE_ARTIFACT_SECONDS = 21600;
    private const DATA_DIRECTORIES = [
        'uploads',
        'storage/registration_uploads',
        'registration-portal/uploads'
    ];

    private static function getProjectRoot(): string {
        return realpath(__DIR__ . '/..') ?: dirname(__DIR__);
    }

    private static function getDataDirectories(): array {
        return self::DATA_DIRECTORIES;
    }

    private static function getBlockedUploadExtensions(): array {
        return ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'cgi', 'pl', 'py'];
    }

    private static function isAllowedUploadEntry(string $path): bool {
        $path = str_replace('\\', '/', ltrim($path, '/'));
        foreach (self::getDataDirectories() as $dir) {
            if ($path === $dir || strpos($path, $dir . '/') === 0) {
                return true;
            }
        }
        return false;
    }

    private static function getMasterSecret() {
        $envKey = $_ENV['APP_ENCRYPTION_KEY'] ?? getenv('APP_ENCRYPTION_KEY') ?: ($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');
        if ((!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') && $envKey !== '') {
            define('APP_ENCRYPTION_KEY', $envKey);
        }
        if (!defined('APP_ENCRYPTION_KEY') || APP_ENCRYPTION_KEY === '') {
            throw new Exception('Application encryption key is not configured.');
        }
        return APP_ENCRYPTION_KEY;
    }

    private static function getRecoveryKeyPath(): string {
        return __DIR__ . '/../config/backup_recovery.key';
    }

    private static function getLicenseCachePath(): string {
        return __DIR__ . '/../config/license.key';
    }

    public static function ensureRecoveryKey(): string {
        $path = self::getRecoveryKeyPath();
        if (is_file($path)) {
            $bundle = self::parseRecoveryKeyText((string)file_get_contents($path));
            if (!empty($bundle['backup_recovery_key'])) {
                return $bundle['backup_recovery_key'];
            }
            throw new Exception('Backup recovery key file is invalid.');
        }

        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new Exception('Backup recovery key directory is unavailable.');
        }

        $key = 'SA-RK1-' . base64_encode(random_bytes(32));
        if (file_put_contents($path, $key . PHP_EOL, LOCK_EX) === false) {
            throw new Exception('Backup recovery key could not be created.');
        }
        @chmod($path, 0600);
        return $key;
    }

    public static function parseRecoveryKeyText(string $text): array {
        $text = trim($text);
        $result = [];
        if (preg_match('/^SA-RK1-[A-Za-z0-9+\/=]{44}$/', $text)) {
            $result['backup_recovery_key'] = $text;
            return $result;
        }

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '=') === false) continue;
            [$name, $value] = array_map('trim', explode('=', $line, 2));
            if ($name === 'BACKUP_RECOVERY_KEY' && preg_match('/^SA-RK1-[A-Za-z0-9+\/=]{44}$/', $value)) {
                $result['backup_recovery_key'] = $value;
            }
            if ($name === 'APP_KEY' && preg_match('/^(SA_[a-f0-9]{32}|[a-f0-9]{64})$/i', $value)) {
                $result['app_key'] = $value;
            }
        }

        return $result;
    }

    public static function recoveryKeyDownloadText(): string {
        return "ScholarAIMS Backup Recovery Key\n"
            . "Store this file separately from your .slbackup archives.\n"
            . "A fresh disaster restore needs both values below.\n\n"
            . "BACKUP_RECOVERY_KEY=" . self::ensureRecoveryKey() . "\n"
            . "APP_KEY=" . self::getMasterSecret() . "\n";
    }

    private static function getArchiveSecrets(?string $overrideRecoveryKey = null): array {
        $recoveryKey = trim((string)($overrideRecoveryKey ?? ''));
        if ($recoveryKey === '') {
            $envRecoveryKey = $_ENV['BACKUP_RECOVERY_KEY'] ?? getenv('BACKUP_RECOVERY_KEY') ?: '';
            $recoveryKey = trim((string)$envRecoveryKey);
        }
        if ($recoveryKey === '') {
            $recoveryKey = self::ensureRecoveryKey();
        }
        if (!preg_match('/^SA-RK1-[A-Za-z0-9+\/=]{44}$/', $recoveryKey)) {
            throw new Exception('Backup recovery key is invalid.');
        }

        return [
            [
                'label' => 'recovery',
                'secret' => $recoveryKey,
                'fingerprint' => hash('sha256', $recoveryKey),
            ],
            [
                'label' => 'app',
                'secret' => self::getMasterSecret(),
                'fingerprint' => null,
            ],
        ];
    }

    private static function encryptArchive(string $plainZip, string $outPath): void {
        $secret = self::getArchiveSecrets()[0];
        $encKey = hash_hmac('sha256', 'enc_key_v1', $secret['secret'], true);
        $macKey = hash_hmac('sha256', 'mac_key_v1', $secret['secret'], true);

        $magicHeader = 'SA_ENC_V1';
        $iv = openssl_random_pseudo_bytes(16);
        $ciphertext = openssl_encrypt(file_get_contents($plainZip), 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new Exception('Backup archive encryption failed.');
        }

        $metadata = json_encode(['k' => 'recovery', 'fp' => $secret['fingerprint']], JSON_UNESCAPED_SLASHES);
        $metadata = $metadata === false ? '' : $metadata;
        if (strlen($metadata) > 65535) {
            throw new Exception('Backup archive metadata is too large.');
        }
        $metaLen = pack('n', strlen($metadata));

        // SA_ENC_V1: magic | flags | metadata length | metadata | IV | HMAC | ciphertext.
        $flags = "\x01";
        $hmacTag = hash_hmac('sha256', $magicHeader . $flags . $metaLen . $metadata . $iv . $ciphertext, $macKey, true);
        file_put_contents($outPath, $magicHeader . $flags . $metaLen . $metadata . $iv . $hmacTag . $ciphertext);
    }

    private static function decryptArchive(string $rawContent, ?string $overrideRecoveryKey = null): string {
        if (substr($rawContent, 0, 9) !== 'SA_ENC_V1') {
            return self::decryptLegacyArchive($rawContent, self::getMasterSecret());
        }

        if (strlen($rawContent) < 57) {
            throw new Exception("Corrupted backup archive container format.");
        }

        $legacyIv = substr($rawContent, 9, 16);
        $legacyHmacTag = substr($rawContent, 25, 32);
        $legacyCiphertext = substr($rawContent, 57);
        foreach (self::getArchiveSecrets($overrideRecoveryKey) as $candidate) {
            $encKey = hash_hmac('sha256', 'enc_key_v1', $candidate['secret'], true);
            $macKey = hash_hmac('sha256', 'mac_key_v1', $candidate['secret'], true);
            $expectedHmac = hash_hmac('sha256', 'SA_ENC_V1' . $legacyIv . $legacyCiphertext, $macKey, true);
            if (!hash_equals($expectedHmac, $legacyHmacTag)) {
                continue;
            }
            $decrypted = openssl_decrypt($legacyCiphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $legacyIv);
            if ($decrypted !== false) {
                return $decrypted;
            }
        }

        $flags = ord($rawContent[9] ?? "\0");
        $hasMetadata = (($flags & 1) === 1);
        $offset = 9;
        $signedPrefix = substr($rawContent, 0, 9);
        $fingerprint = null;

        if ($hasMetadata) {
            if (strlen($rawContent) < 60) {
                throw new Exception("Corrupted backup archive metadata.");
            }
            $offset = 10;
            $metaLen = unpack('n', substr($rawContent, $offset, 2))[1] ?? 0;
            $offset += 2;
            $metadataJson = substr($rawContent, $offset, $metaLen);
            $offset += $metaLen;
            $metadata = json_decode($metadataJson, true);
            $fingerprint = is_array($metadata) ? ($metadata['fp'] ?? null) : null;
            $signedPrefix = substr($rawContent, 0, $offset);
        }

        if (strlen($rawContent) < $offset + 48) {
            throw new Exception("Corrupted backup archive container format.");
        }

        $iv = substr($rawContent, $offset, 16);
        $hmacTag = substr($rawContent, $offset + 16, 32);
        $ciphertext = substr($rawContent, $offset + 48);

        foreach (self::getArchiveSecrets($overrideRecoveryKey) as $candidate) {
            if ($fingerprint && $candidate['fingerprint'] && !hash_equals($fingerprint, $candidate['fingerprint'])) {
                continue;
            }
            $encKey = hash_hmac('sha256', 'enc_key_v1', $candidate['secret'], true);
            $macKey = hash_hmac('sha256', 'mac_key_v1', $candidate['secret'], true);
            $expectedHmac = hash_hmac('sha256', $signedPrefix . $iv . $ciphertext, $macKey, true);
            if (!hash_equals($expectedHmac, $hmacTag)) {
                continue;
            }
            $decrypted = openssl_decrypt($ciphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
            if ($decrypted !== false) {
                return $decrypted;
            }
        }

        throw new Exception("Security Alert: Backup archive HMAC integrity verification failed. The file has been tampered with or an incorrect recovery key was used.");
    }

    public static function decryptBackupContainerForVerification(string $rawContent, ?string $overrideRecoveryKey = null): string {
        return self::decryptArchive($rawContent, $overrideRecoveryKey);
    }

    private static function decryptLegacyArchive(string $rawContent, string $masterSecret): string {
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
                $decrypted = openssl_decrypt($ciphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
                if ($decrypted !== false) return $decrypted;
            }
        }

        $legacyKey = hash('sha256', 'scholaraims_backup_key_' . $masterSecret, true);
        $decrypted = openssl_decrypt(substr($rawContent, 16), 'aes-256-cbc', $legacyKey, OPENSSL_RAW_DATA, $iv);
        if ($decrypted === false) {
            throw new Exception("Security Alert: Backup archive decryption failed. Decryption key mismatch.");
        }
        return $decrypted;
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
        $res = $conn->query("SELECT * FROM backup_settings WHERE id = 1")->fetch_assoc();
        if (!$res) {
            $conn->query("INSERT INTO backup_settings (id, enabled, frequency, preferred_time) VALUES (1, 1, 'daily', '02:00')");
            $res = $conn->query("SELECT * FROM backup_settings WHERE id = 1")->fetch_assoc();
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
        $res = $conn->query("SELECT CURDATE() AS sa_current_date, DATE_FORMAT(NOW(), '%H:%i') AS sa_current_time, DATE_FORMAT(NOW(), '%Y%m%d-%H%i%s') AS sa_current_stamp");
        $row = $res ? $res->fetch_assoc() : null;
        return [
            'date' => $row['sa_current_date'] ?? date('Y-m-d'),
            'time' => $row['sa_current_time'] ?? date('H:i'),
            'stamp' => $row['sa_current_stamp'] ?? date('Ymd-His')
        ];
    }

    /**
     * Execute Backup Job Step-by-Step
     */
    public static function executeJob($jobToken, $conn, $isManual = false, $includeCode = false, $syncCloud = true) {
        $dir = self::getBackupDir();
        self::cleanupStaleArtifacts($dir);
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
            if (self::zipUploadFolders(self::getDataDirectories(), $uploadsTempZip) && file_exists($uploadsTempZip)) {
                $uploadsSize = filesize($uploadsTempZip);
            }

            // Step 3: Package Manifest JSON
            $manifestData = [
                'product' => 'ScholarAIMS',
                'format' => self::BACKUP_FORMAT,
                'version' => defined('SA_VERSION') ? SA_VERSION : '4.3.0',
                'created_at' => date('Y-m-d H:i:s'),
                'job_token' => $jobToken,
                'database' => ['file' => 'scholaraims.sql.gz'],
                'files' => self::getDataDirectories(),
                'license_cache' => is_file(self::getLicenseCachePath()) ? 'config/license.key' : null,
                'db_size' => $dbSize,
                'uploads_size' => $uploadsSize,
                'checksum_type' => 'SHA256'
            ];
            file_put_contents($manifestFile, json_encode($manifestData, JSON_PRETTY_PRINT));

            if (is_file(self::getLicenseCachePath())) {
                $licenseTargetDir = $tempFolder . DIRECTORY_SEPARATOR . 'config';
                if (!is_dir($licenseTargetDir)) {
                    mkdir($licenseTargetDir, 0755, true);
                }
                copy(self::getLicenseCachePath(), $licenseTargetDir . DIRECTORY_SEPARATOR . 'license.key');
            }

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

            self::encryptArchive($archivePath, $finalFilePath);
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
            $cloudSyncError = null;
            if ($syncCloud && !empty($settings['gdrive_connected'])) {
                self::updateJob($conn, $jobToken, ['current_stage' => 'uploading_drive', 'progress' => 90]);
                try {
                    $driveProgress = 0;
                    $driveFileId = GoogleDriveAdapter::uploadFileResumable($finalFilePath, $finalFileName, 'application/octet-stream', $conn, $driveProgress);
                } catch (Exception $e) {
                    $cloudSyncError = "Google Drive sync failed: " . $e->getMessage();
                    error_log("Google Drive Upload Exception: " . $e->getMessage());
                }
            }

            // Step 7: Finalize Job & Enforce Retention Rules
            $finalJobState = [
                'status' => 'completed',
                'current_stage' => 'completed',
                'progress' => 100,
                'drive_file_id' => $driveFileId
            ];
            if ($cloudSyncError !== null) {
                $finalJobState['error_message'] = $cloudSyncError;
            }
            self::updateJob($conn, $jobToken, $finalJobState);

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

        } catch (Throwable $e) {
            self::updateJob($conn, $jobToken, [
                'status' => 'failed',
                'current_stage' => 'failed',
                'error_message' => 'Backup process stopped before completion.'
            ]);
            throw $e;
        } finally {
            // Guarantee staging folder cleanup even on abort or exception
            self::deleteRecursive($tempFolder);
        }
    }

    private static function updateJob($conn, $jobToken, $params) {
        $fields = [];
        $types = "";
        $values = [];

        foreach ($params as $col => $val) {
            $fields[] = "`{$col}` = ?";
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
        $cmd = "{$mysqldumpBin} -h " . escapeshellarg($host) . " -u " . escapeshellarg($user) . " {$passArg} --max_allowed_packet=512M --single-transaction " . escapeshellarg($name) . " > " . escapeshellarg($outputPath);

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
                $row2 = $conn->query("SHOW CREATE TABLE `{$table}`")->fetch_row();
                $sql .= "\n\n" . $row2[1] . ";\n\n";
                $res3 = $conn->query("SELECT * FROM `{$table}`");
                while ($row3 = $res3->fetch_assoc()) {
                    $sql .= "INSERT INTO `{$table}` VALUES(";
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

        $root = self::getProjectRoot();
        $added = [];
        $blockedExtensions = self::getBlockedUploadExtensions();
        foreach ($sourceDirs as $sourceDir) {
            $relativeRoot = trim(str_replace('\\', '/', $sourceDir), '/');
            if (!self::isAllowedUploadEntry($relativeRoot)) continue;

            $absoluteRoot = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeRoot));
            if (!$absoluteRoot || !is_dir($absoluteRoot)) continue;

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($absoluteRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                $filePath = $file->getRealPath();
                if (!$filePath || !is_file($filePath)) continue;

                $insidePath = str_replace('\\', '/', substr($filePath, strlen($absoluteRoot) + 1));
                $relativePath = $relativeRoot . '/' . $insidePath;
                $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
                if (isset($added[$relativePath]) || in_array($ext, $blockedExtensions, true)) {
                    continue;
                }
                $zip->addFile($filePath, $relativePath);
                $added[$relativePath] = true;
            }
        }

        if (empty($added)) {
            $zip->addFromString('uploads/.placeholder', '');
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

    private static function cleanupStaleArtifacts(string $dir): void {
        $cutoff = time() - self::STALE_ARTIFACT_SECONDS;
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') continue;

            $path = $dir . DIRECTORY_SEPARATOR . $item;
            $modified = @filemtime($path);
            if ($modified === false || $modified >= $cutoff) continue;

            if (is_dir($path) && preg_match('/^(?:temp_[a-f0-9]{32}|restore_temp_\d{8}-\d{6})$/', $item)) {
                self::deleteRecursive($path);
            } elseif (is_file($path) && preg_match('/^scholaraims-backup-\d{8}-\d{6}\.zip(?:\.[a-f0-9]+)?$/', $item)) {
                @unlink($path);
            }
        }
    }

    /**
     * Enforce Retention Rules (Keep last X daily backups & purge cloud files)
     */
    public static function enforceRetentionPolicy($conn, $keepCount = 7) {
        $dir = self::getBackupDir();
        $res = $conn->query("SELECT id, file_path, drive_file_id FROM backup_jobs WHERE status = 'completed' AND file_path IS NOT NULL ORDER BY created_at DESC");
        $count = 0;
        $deleteIds = [];
        while ($row = $res->fetch_assoc()) {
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

        if (!empty($deleteIds)) {
            $idList = implode(',', $deleteIds);
            $conn->query("DELETE FROM backup_jobs WHERE id IN ({$idList})");
        }
    }

    /**
     * Auto-sync any un-logged backup archives from storage/backups/ into backup_jobs DB table
     */
    public static function syncLocalBackups($conn, $syncCloud = false) {
        $dir = self::getBackupDir();
        if (!is_dir($dir)) return;

        self::cleanupStaleArtifacts($dir);

        // Interrupted jobs without an archive are failures, never completed backups.
        $conn->query("UPDATE backup_jobs SET status = 'failed', current_stage = 'failed', error_message = COALESCE(NULLIF(error_message, ''), 'Backup process stopped before completion.') WHERE status IN ('pending', 'running') AND (file_path IS NULL OR file_path = '') AND updated_at < DATE_SUB(NOW(), INTERVAL 6 HOUR)");
        $conn->query("UPDATE backup_jobs SET status = 'failed', current_stage = 'failed', error_message = COALESCE(NULLIF(error_message, ''), 'Backup archive was not created.') WHERE status = 'completed' AND (file_path IS NULL OR file_path = '') AND (drive_file_id IS NULL OR drive_file_id = '')");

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
            $mirroredRes = $conn->query("SELECT id, drive_file_id FROM backup_jobs WHERE drive_file_id IS NOT NULL AND drive_file_id != ''");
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
                $decryptedContent = self::decryptArchive($rawContent);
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
            $hasBackupSettings = $conn->query("SHOW TABLES LIKE 'backup_settings'");
            if ($hasBackupSettings && $hasBackupSettings->num_rows > 0) {
                $resSettings = $conn->query("SELECT * FROM backup_settings WHERE id = 1");
                if ($resSettings && $resSettings->num_rows > 0) {
                    $currentSettings = $resSettings->fetch_assoc();
                }
            }

            $driveFileMappings = [];
            $hasBackupJobs = $conn->query("SHOW TABLES LIKE 'backup_jobs'");
            if ($hasBackupJobs && $hasBackupJobs->num_rows > 0) {
                $resJobs = $conn->query("SELECT file_path, drive_file_id FROM backup_jobs WHERE drive_file_id IS NOT NULL AND drive_file_id != ''");
                if ($resJobs) {
                    while ($row = $resJobs->fetch_assoc()) {
                        $driveFileMappings[basename($row['file_path'])] = $row['drive_file_id'];
                    }
                }
            }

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
                $conn->query("UPDATE backup_jobs SET status = 'completed', current_stage = 'completed', progress = 100 WHERE status = 'running'");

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
                try {
                    GoogleDriveAdapter::syncCloudFileIds($conn);
                } catch (Throwable $e) {
                    error_log("Post-restore Google Drive sync skipped: " . $e->getMessage());
                }

                require_once(__DIR__ . '/migrations/MigrationRunner.php');
                if (!MigrationRunner::run($conn)) {
                    throw new Exception("Database restored, but post-restore migrations failed. Please run migrations before using the portal.");
                }
            }

            // Step 5: Restore Uploads Directory
            $uploadsZip = "{$tempFolder}/uploads.zip";
            if (file_exists($uploadsZip)) {
                self::restoreUploadsArchive($uploadsZip);
            }

            $licenseCache = $tempFolder . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'license.key';
            if (is_file($licenseCache)) {
                $configDir = dirname(self::getLicenseCachePath());
                if (!is_dir($configDir) && !mkdir($configDir, 0755, true)) {
                    throw new Exception("Backup restore could not create config directory.");
                }
                if (!copy($licenseCache, self::getLicenseCachePath())) {
                    throw new Exception("Backup restore could not restore license cache.");
                }
            }

            return true;

        } finally {
            // Guarantee cleanup of restore temp directory
            self::deleteRecursive($tempFolder);
        }
    }

    private static function restoreUploadsArchive(string $uploadsZip): void {
        $uZip = new ZipArchive();
        if ($uZip->open($uploadsZip) !== true) {
            throw new Exception("Backup uploads archive is unreadable.");
        }

        $root = self::getProjectRoot();
        $hasRootedEntries = false;
        for ($i = 0; $i < $uZip->numFiles; $i++) {
            $name = self::normalizeZipEntryName($uZip->getNameIndex($i));
            if (substr($name, -1) === '/') continue;
            if (self::isAllowedUploadEntry($name)) {
                $hasRootedEntries = true;
                break;
            }
        }

        if ($hasRootedEntries) {
            self::extractZipSafely($uZip, $root, true, true);
        } else {
            $legacyTarget = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'registration_uploads';
            if (!is_dir($legacyTarget) && !mkdir($legacyTarget, 0755, true)) {
                $uZip->close();
                throw new Exception("Backup restore could not create legacy registration upload directory.");
            }
            self::extractZipSafely($uZip, $legacyTarget, true, false);
        }
        $uZip->close();
    }

    private static function validateZipEntries($zip, $uploadsOnly = false) {
        $blockedExtensions = self::getBlockedUploadExtensions();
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
                $isAllowedMaster = ($base === 'manifest.json' || $base === 'uploads.zip' || $normalized === 'config/license.key' || preg_match('/\.sql(\.gz)?$/i', $base));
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

    private static function extractZipSafely($zip, $targetDir, $uploadsOnly = false, $requireKnownUploadRoot = false) {
        $targetBase = realpath($targetDir);
        if (!$targetBase || !is_dir($targetBase)) {
            throw new Exception("Backup restore target directory is unavailable.");
        }

        $blockedExtensions = self::getBlockedUploadExtensions();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            $normalized = self::normalizeZipEntryName($rawName);
            if (substr($normalized, -1) === '/') {
                continue;
            }

            $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if ($uploadsOnly) {
                if (in_array($ext, $blockedExtensions, true) || ($requireKnownUploadRoot && !self::isAllowedUploadEntry($normalized))) {
                    error_log("Skipped unsafe backup upload entry during restore: " . $normalized);
                    continue;
                }
            } else {
                $base = basename($normalized);
                $isAllowedMaster = ($base === 'manifest.json' || $base === 'uploads.zip' || $normalized === 'config/license.key' || preg_match('/\.sql(\.gz)?$/i', $base));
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
        $cmd = "{$mysqlBin} -h " . escapeshellarg($dbHost) . " -u " . escapeshellarg($dbUser) . " {$passArg} --max_allowed_packet=512M " . escapeshellarg($dbName) . " < " . escapeshellarg($sqlFile);
        @exec($cmd, $output, $returnVar);

        if ($returnVar === 0) {
            return true;
        }

        // Method B: Robust PHP multi_query Fallback
        $sql = file_get_contents($sqlFile);
        if (empty($sql)) return false;

        $conn->query("SET FOREIGN_KEY_CHECKS=0;");
        if ($conn->multi_query($sql)) {
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->more_results() && $conn->next_result());
        }
        $conn->query("SET FOREIGN_KEY_CHECKS=1;");

        return true;
    }
}
?>
