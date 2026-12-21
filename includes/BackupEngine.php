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
        $iv = random_bytes(16);

        $metadata = json_encode(['k' => 'recovery', 'fp' => $secret['fingerprint']], JSON_UNESCAPED_SLASHES);
        $metadata = $metadata === false ? '' : $metadata;
        if (strlen($metadata) > 65535) {
            throw new Exception('Backup archive metadata is too large.');
        }
        $metaLen = pack('n', strlen($metadata));

        // SA_ENC_V1: magic | flags | metadata length | metadata | IV | HMAC | ciphertext.
        $flags = "\x01";
        $signedPrefix = $magicHeader . $flags . $metaLen . $metadata . $iv;
        $cipherTemp = $outPath . '.cipher.' . bin2hex(random_bytes(4));
        $in = fopen($plainZip, 'rb');
        $cipherOut = fopen($cipherTemp, 'wb');
        if (!$in || !$cipherOut) {
            if (is_resource($in)) fclose($in);
            if (is_resource($cipherOut)) fclose($cipherOut);
            @unlink($cipherTemp);
            throw new Exception('Backup archive encryption could not open its streams.');
        }

        $hmac = hash_init('sha256', HASH_HMAC, $macKey);
        hash_update($hmac, $signedPrefix);
        $buffer = '';
        $currentIv = $iv;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 1024 * 1024);
                if ($chunk === false) throw new Exception('Backup archive could not be read during encryption.');
                $buffer .= $chunk;
                $encryptLength = intdiv(max(0, strlen($buffer) - 16), 16) * 16;
                if ($encryptLength === 0) continue;
                $plainChunk = substr($buffer, 0, $encryptLength);
                $buffer = substr($buffer, $encryptLength);
                $cipherChunk = openssl_encrypt($plainChunk, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $currentIv);
                if ($cipherChunk === false || fwrite($cipherOut, $cipherChunk) !== strlen($cipherChunk)) {
                    throw new Exception('Backup archive encryption failed.');
                }
                hash_update($hmac, $cipherChunk);
                $currentIv = substr($cipherChunk, -16);
            }

            $padLength = 16 - (strlen($buffer) % 16);
            $buffer .= str_repeat(chr($padLength), $padLength);
            $cipherChunk = openssl_encrypt($buffer, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $currentIv);
            if ($cipherChunk === false || fwrite($cipherOut, $cipherChunk) !== strlen($cipherChunk)) {
                throw new Exception('Backup archive final encryption block failed.');
            }
            hash_update($hmac, $cipherChunk);
        } finally {
            fclose($in);
            fclose($cipherOut);
        }

        $hmacTag = hash_final($hmac, true);
        $out = fopen($outPath, 'wb');
        $cipherIn = fopen($cipherTemp, 'rb');
        if (!$out || !$cipherIn) {
            if (is_resource($out)) fclose($out);
            if (is_resource($cipherIn)) fclose($cipherIn);
            @unlink($cipherTemp);
            throw new Exception('Encrypted backup archive could not be assembled.');
        }
        try {
            $header = $signedPrefix . $hmacTag;
            if (fwrite($out, $header) !== strlen($header) || stream_copy_to_stream($cipherIn, $out) === false) {
                throw new Exception('Encrypted backup archive could not be written.');
            }
        } finally {
            fclose($cipherIn);
            fclose($out);
            @unlink($cipherTemp);
        }
    }

    private static function decryptArchiveFile(string $inputPath, string $outputPath): void {
        $in = fopen($inputPath, 'rb');
        if (!$in) throw new Exception('Backup archive could not be opened.');
        $prefix = fread($in, 12);
        if ($prefix === false || strlen($prefix) < 12 || substr($prefix, 0, 9) !== 'SA_ENC_V1' || (ord($prefix[9]) & 1) !== 1) {
            fclose($in);
            $raw = file_get_contents($inputPath);
            if ($raw === false || file_put_contents($outputPath, self::decryptArchive($raw), LOCK_EX) === false) {
                throw new Exception('Legacy backup archive could not be decrypted.');
            }
            return;
        }

        $metaLen = unpack('n', substr($prefix, 10, 2))[1] ?? 0;
        $metadataJson = $metaLen > 0 ? fread($in, $metaLen) : '';
        $iv = fread($in, 16);
        $hmacTag = fread($in, 32);
        if ($metadataJson === false || strlen($metadataJson) !== $metaLen || $iv === false || strlen($iv) !== 16 || $hmacTag === false || strlen($hmacTag) !== 32) {
            fclose($in);
            throw new Exception('Corrupted backup archive header.');
        }
        $cipherOffset = ftell($in);
        $metadata = json_decode($metadataJson, true);
        $fingerprint = is_array($metadata) ? ($metadata['fp'] ?? null) : null;
        $signedPrefix = $prefix . $metadataJson . $iv;
        $matchedSecret = null;

        foreach (self::getArchiveSecrets() as $candidate) {
            if ($fingerprint && $candidate['fingerprint'] && !hash_equals((string)$fingerprint, $candidate['fingerprint'])) continue;
            $macKey = hash_hmac('sha256', 'mac_key_v1', $candidate['secret'], true);
            $hmac = hash_init('sha256', HASH_HMAC, $macKey);
            hash_update($hmac, $signedPrefix);
            fseek($in, $cipherOffset);
            while (!feof($in)) {
                $chunk = fread($in, 1024 * 1024);
                if ($chunk === false) {
                    fclose($in);
                    throw new Exception('Backup archive could not be read during verification.');
                }
                if ($chunk !== '') hash_update($hmac, $chunk);
            }
            if (hash_equals(hash_final($hmac, true), $hmacTag)) {
                $matchedSecret = $candidate['secret'];
                break;
            }
        }
        if ($matchedSecret === null) {
            fclose($in);
            throw new Exception('Security Alert: Backup archive HMAC integrity verification failed.');
        }

        $encKey = hash_hmac('sha256', 'enc_key_v1', $matchedSecret, true);
        $out = fopen($outputPath, 'wb');
        if (!$out) {
            fclose($in);
            throw new Exception('Decrypted backup staging file could not be opened.');
        }
        fseek($in, $cipherOffset);
        $buffer = '';
        $currentIv = $iv;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 1024 * 1024);
                if ($chunk === false) throw new Exception('Backup archive could not be read during decryption.');
                $buffer .= $chunk;
                $decryptLength = intdiv(max(0, strlen($buffer) - 16), 16) * 16;
                if ($decryptLength === 0) continue;
                $cipherChunk = substr($buffer, 0, $decryptLength);
                $buffer = substr($buffer, $decryptLength);
                $plain = openssl_decrypt($cipherChunk, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $currentIv);
                if ($plain === false || fwrite($out, $plain) !== strlen($plain)) throw new Exception('Backup archive decryption failed.');
                $currentIv = substr($cipherChunk, -16);
            }
            if ($buffer === '' || strlen($buffer) % 16 !== 0) throw new Exception('Corrupted backup archive ciphertext.');
            $plain = openssl_decrypt($buffer, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $currentIv);
            if ($plain === false || $plain === '') throw new Exception('Backup archive final decryption block failed.');
            $padLength = ord(substr($plain, -1));
            if ($padLength < 1 || $padLength > 16 || substr($plain, -$padLength) !== str_repeat(chr($padLength), $padLength)) {
                throw new Exception('Backup archive padding is invalid.');
            }
            $plain = substr($plain, 0, -$padLength);
            if ($plain !== '' && fwrite($out, $plain) !== strlen($plain)) throw new Exception('Decrypted backup archive could not be written.');
        } finally {
            fclose($out);
            fclose($in);
        }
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

        // One successful run per day. Failed or abandoned lock rows are reusable.
        $stmt = $conn->prepare("SELECT id, status, updated_at FROM backup_jobs WHERE backup_lock = ? LIMIT 1");
        $stmt->bind_param("s", $todayLock);
        $stmt->execute();
        $existingJob = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (($existingJob['status'] ?? '') === 'completed') return false;

        // Ensure the saved run time has passed for every automatic trigger.
        if ($currentTime < $preferredTime) {
            return false;
        }

        // Create or reclaim the atomic daily lock. A live job keeps ownership for six hours.
        $jobToken = bin2hex(random_bytes(16));
        if ($existingJob) {
            $stmt = $conn->prepare("UPDATE backup_jobs SET job_token = ?, status = 'pending', current_stage = 'initializing', progress = 0, file_path = NULL, file_size = NULL, checksum_sha256 = NULL, drive_file_id = NULL, error_message = NULL, updated_at = NOW() WHERE id = ? AND (status = 'failed' OR (status IN ('pending', 'running') AND updated_at < DATE_SUB(NOW(), INTERVAL 6 HOUR)))");
            $jobId = (int)$existingJob['id'];
            $stmt->bind_param("si", $jobToken, $jobId);
            $stmt->execute();
            $acquired = $stmt->affected_rows > 0;
            $stmt->close();
        } else {
            $stmt = $conn->prepare("INSERT IGNORE INTO backup_jobs (job_token, backup_lock, type, status, current_stage) VALUES (?, ?, 'daily', 'pending', 'initializing')");
            $stmt->bind_param("ss", $jobToken, $todayLock);
            $stmt->execute();
            $acquired = $stmt->affected_rows > 0;
            $stmt->close();
        }

        if (!$acquired) {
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

        [$dbHost, $dbPort] = self::databaseEndpoint();
        $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
        $dbName = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'scholaraims';

        // Unique staging folder per job token to prevent collisions
        $tempFolder = "{$dir}/temp_{$jobToken}";
        @mkdir($tempFolder, 0755, true);

        $operationLock = null;
        try {
            $operationLock = self::acquireOperationLock();
            $dbDumpFile = "{$tempFolder}/scholaraims.sql";
            $dbDumpGz = "{$tempFolder}/scholaraims.sql.gz";
            $manifestFile = "{$tempFolder}/manifest.json";

            // Step 1: Database Dump
            $dbSuccess = self::dumpDatabase($dbHost, $dbPort, $dbUser, $dbPass, $dbName, $dbDumpFile, $conn);
            $dbSize = 0;

            if (!$dbSuccess || !is_file($dbDumpFile) || filesize($dbDumpFile) <= 100) {
                throw new Exception('Database dump failed or produced an empty file.');
            }
            $source = fopen($dbDumpFile, 'rb');
            $gz = gzopen($dbDumpGz, 'w9');
            if (!$source || !$gz) {
                if (is_resource($source)) fclose($source);
                if (is_resource($gz)) gzclose($gz);
                throw new Exception('Database dump compression could not be started.');
            }
            while (!feof($source)) {
                $chunk = fread($source, 1024 * 1024);
                if ($chunk === false || ($chunk !== '' && gzwrite($gz, $chunk) === false)) {
                    fclose($source);
                    gzclose($gz);
                    throw new Exception('Database dump compression failed.');
                }
            }
            fclose($source);
            gzclose($gz);
            @unlink($dbDumpFile);
            if (!is_file($dbDumpGz) || filesize($dbDumpGz) < 1) {
                throw new Exception('Compressed database dump is missing or empty.');
            }
            $dbSize = filesize($dbDumpGz);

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
            $manifestJson = json_encode($manifestData, JSON_PRETTY_PRINT);
            if ($manifestJson === false || file_put_contents($manifestFile, $manifestJson, LOCK_EX) === false) {
                throw new Exception('Backup manifest creation failed.');
            }

            if (is_file(self::getLicenseCachePath())) {
                $licenseTargetDir = $tempFolder . DIRECTORY_SEPARATOR . 'config';
                if (!is_dir($licenseTargetDir)) {
                    mkdir($licenseTargetDir, 0755, true);
                }
                copy(self::getLicenseCachePath(), $licenseTargetDir . DIRECTORY_SEPARATOR . 'license.key');
            }

            self::updateJob($conn, $jobToken, ['current_stage' => 'zipping_archive', 'progress' => 60]);

            // Step 4: Zip Master Archive
            $jobSuffix = substr(preg_replace('/[^a-f0-9]/i', '', (string)$jobToken), 0, 8);
            $archiveName = "scholaraims-backup-{$timestamp}-{$jobSuffix}.zip";
            $archivePath = "{$dir}/{$archiveName}";
            $zipCreated = self::zipFolder($tempFolder, $archivePath);

            if (!$zipCreated || !is_file($archivePath) || filesize($archivePath) < 1) {
                throw new Exception('Archive creation failed.');
            }

            // Step 5: AES-256 Encrypt-then-MAC (SA_ENC_V1 Format) & SHA-256 Checksum Calculation
            self::updateJob($conn, $jobToken, ['current_stage' => 'encrypting_sha256', 'progress' => 75]);

            $finalFileName = "scholaraims-backup-{$timestamp}-{$jobSuffix}.slbackup";
            $finalFilePath = "{$dir}/{$finalFileName}";

            self::encryptArchive($archivePath, $finalFilePath);
            @unlink($archivePath); // Remove unencrypted Zip

            if (!is_file($finalFilePath) || filesize($finalFilePath) < 58) {
                throw new Exception('Encrypted backup archive is missing or invalid.');
            }
            $checksum = hash_file('sha256', $finalFilePath);
            if (!is_string($checksum) || strlen($checksum) !== 64) {
                throw new Exception('Encrypted backup checksum calculation failed.');
            }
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
            $lastBackupStatus = $cloudSyncError === null ? 'success' : 'degraded';
            $stmt = $conn->prepare("UPDATE backup_settings SET last_backup_at = NOW(), last_backup_status = ? WHERE id = 1");
            $stmt->bind_param('s', $lastBackupStatus);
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
            self::releaseOperationLock($operationLock);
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

    private static function dumpDatabase($host, $port, $user, $pass, $name, $outputPath, $conn) {
        $mysqldumpBin = 'mysqldump';
        $canUseCli = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true);
        if (filter_var($_ENV['BACKUP_FORCE_PHP_DUMP'] ?? getenv('BACKUP_FORCE_PHP_DUMP') ?: false, FILTER_VALIDATE_BOOL)) {
            $canUseCli = false;
        }
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $windowsCandidates = array_filter([
                (string)($_ENV['MYSQLDUMP_PATH'] ?? getenv('MYSQLDUMP_PATH') ?: ''),
                'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
                'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            ]);
            $windowsDump = current(array_filter($windowsCandidates, 'is_file'));
            if ($windowsDump) {
                $mysqldumpBin = "\"{$windowsDump}\"";
            } else {
                $canUseCli = false;
            }
        }

        $passArg = !empty($pass) ? "-p" . escapeshellarg($pass) : "";
        $cmd = "{$mysqldumpBin} -h " . escapeshellarg($host) . " -P " . (int)$port . " -u " . escapeshellarg($user) . " {$passArg} --max_allowed_packet=512M --single-transaction --routines --events --triggers " . escapeshellarg($name) . " > " . escapeshellarg($outputPath);

        if ($canUseCli) {
            @exec($cmd, $output, $returnVar);
            if ($returnVar === 0 && file_exists($outputPath) && filesize($outputPath) > 100) {
                return true;
            }
            @unlink($outputPath);
        }

        // Native PHP streaming fallback for hosts where mysqldump is unavailable.
        if ($conn && !$conn->connect_error) {
            $conn->set_charset("utf8mb4");
            $routineCountResult = $conn->query("SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE()");
            $eventCountResult = $conn->query("SELECT COUNT(*) FROM information_schema.events WHERE event_schema = DATABASE()");
            if (($routineCountResult && (int)$routineCountResult->fetch_row()[0] > 0)
                || ($eventCountResult && (int)$eventCountResult->fetch_row()[0] > 0)) {
                error_log('Native backup fallback refuses to omit stored routines or events. Configure mysqldump for this database.');
                return false;
            }

            $out = fopen($outputPath, 'wb');
            if (!$out) return false;
            $write = static function ($handle, string $data): void {
                if (fwrite($handle, $data) !== strlen($data)) {
                    throw new RuntimeException('Native database dump write failed.');
                }
            };

            try {
                $write($out, "-- ScholarAIMS Native Database Dump\nSET FOREIGN_KEY_CHECKS=0;\n\n");
                $tables = [];
                $views = [];
                $res = $conn->query("SHOW FULL TABLES");
                while ($row = $res->fetch_row()) {
                    if (strtoupper((string)($row[1] ?? '')) === 'VIEW') $views[] = $row[0];
                    else $tables[] = $row[0];
                }

                foreach ($tables as $table) {
                    $escapedTable = str_replace('`', '``', $table);
                    $createRow = $conn->query("SHOW CREATE TABLE `{$escapedTable}`")->fetch_row();
                    if (empty($createRow[1])) throw new RuntimeException("Could not read table definition for {$table}.");
                    $write($out, "DROP TABLE IF EXISTS `{$escapedTable}`;\n{$createRow[1]};\n");
                    // Generated values must be recalculated on restore. Explicit names also
                    // preserve writable invisible columns that SELECT * would omit.
                    $fields = $conn->query("SHOW COLUMNS FROM `{$escapedTable}`");
                    if (!$fields) throw new RuntimeException("Could not read columns for {$table}.");
                    $columns = [];
                    while ($field = $fields->fetch_assoc()) {
                        if (preg_match('/\b(?:STORED|VIRTUAL|PERSISTENT) GENERATED\b/i', $field['Extra'])) continue;
                        $columns[] = '`' . str_replace('`', '``', $field['Field']) . '`';
                    }
                    $fields->free();
                    if (!$columns) throw new RuntimeException("No writable columns for {$table}.");
                    $columnList = implode(',', $columns);
                    $rows = $conn->query("SELECT {$columnList} FROM `{$escapedTable}`", MYSQLI_USE_RESULT);
                    if (!$rows) throw new RuntimeException("Could not read table data for {$table}.");
                    while ($row = $rows->fetch_assoc()) {
                        $values = [];
                        foreach ($row as $value) {
                            $values[] = $value === null ? 'NULL' : "'" . $conn->real_escape_string((string)$value) . "'";
                        }
                        $write($out, "INSERT INTO `{$escapedTable}` ({$columnList}) VALUES(" . implode(', ', $values) . ");\n");
                    }
                    $rows->free();
                    $write($out, "\n");
                }

                foreach ($views as $view) {
                    $escapedView = str_replace('`', '``', $view);
                    $create = $conn->query("SHOW CREATE VIEW `{$escapedView}`")->fetch_assoc();
                    $definition = $create['Create View'] ?? '';
                    if ($definition === '') throw new RuntimeException("Could not read view definition for {$view}.");
                    $write($out, "DROP VIEW IF EXISTS `{$escapedView}`;\n{$definition};\n\n");
                }

                $triggers = $conn->query('SHOW TRIGGERS');
                while ($triggers && ($trigger = $triggers->fetch_assoc())) {
                    $nameEscaped = str_replace('`', '``', (string)$trigger['Trigger']);
                    $create = $conn->query("SHOW CREATE TRIGGER `{$nameEscaped}`")->fetch_assoc();
                    $definition = $create['SQL Original Statement'] ?? ($create['Create Trigger'] ?? '');
                    if ($definition === '') throw new RuntimeException("Could not read trigger definition for {$nameEscaped}.");
                    $write($out, "DROP TRIGGER IF EXISTS `{$nameEscaped}`;\nDELIMITER $$\n{$definition}$$\nDELIMITER ;\n\n");
                }
                $write($out, "SET FOREIGN_KEY_CHECKS=1;\n");
            } catch (Throwable $e) {
                error_log('Native database dump failed: ' . $e->getMessage());
                fclose($out);
                @unlink($outputPath);
                return false;
            }
            fclose($out);
            return is_file($outputPath) && filesize($outputPath) > 100;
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

            if (is_dir($path) && preg_match('/^(?:temp_[a-f0-9]{32}|(?:restore|rollback)_temp_\d{8}-\d{6}(?:-[a-f0-9]{8})?)$/', $item)) {
                self::deleteRecursive($path);
            } elseif (is_file($path) && preg_match('/^scholaraims-backup-\d{8}-\d{6}(?:-[a-f0-9]{1,32})?\.zip(?:\.[a-f0-9]+)?$/', $item)) {
                @unlink($path);
            }
        }
    }

    private static function acquireOperationLock() {
        return self::acquireNamedLock('backup-restore.lock', 'Another backup or restore operation is already running.');
    }

    private static function acquireNamedLock(string $fileName, string $busyMessage) {
        $lockDir = self::getProjectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'locks';
        if (!is_dir($lockDir) && !mkdir($lockDir, 0755, true) && !is_dir($lockDir)) {
            throw new Exception('Backup operation lock directory is unavailable.');
        }
        $handle = fopen($lockDir . DIRECTORY_SEPARATOR . $fileName, 'c+');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) fclose($handle);
            throw new Exception($busyMessage);
        }
        return $handle;
    }

    private static function releaseOperationLock($handle): void {
        if (!is_resource($handle)) return;
        flock($handle, LOCK_UN);
        fclose($handle);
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

        $preRestoreArchive = null;
        $timestamp = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        $tempFolder = "{$dir}/restore_temp_{$timestamp}";
        @mkdir($tempFolder, 0755, true);

        $operationLock = null;
        $restoreLock = null;
        $maintenanceLock = self::getProjectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'maintenance.lock';
        $maintenancePlaced = false;
        $liveDatabaseMutationStarted = false;
        try {
            $restoreLock = self::acquireNamedLock('restore.lock', 'Another restore operation is already running.');
            if (file_put_contents($maintenanceLock, json_encode(['started_at' => time(), 'operation' => 'restore']), LOCK_EX) === false) {
                throw new Exception('Could not place the portal in maintenance mode for restore.');
            }
            $maintenancePlaced = true;

            $existingTables = $conn->query('SHOW TABLES');
            $requiresStagingValidation = $existingTables && $existingTables->num_rows > 0;
            if ($requiresStagingValidation) {
                // Quiesce browser writes before taking the recovery point that
                // protects this destructive operation.
                $recoveryPoint = self::executeJob(bin2hex(random_bytes(16)), $conn, true, false, false);
                $preRestoreArchive = $dir . DIRECTORY_SEPARATOR . ($recoveryPoint['file'] ?? '');
                if (!is_file($preRestoreArchive)) {
                    throw new Exception('Pre-restore recovery point was not created. Live restore was canceled.');
                }
            }
            $operationLock = self::acquireOperationLock();
            $zipPath = "{$tempFolder}/extracted.zip";

            // Step 1: Decrypt & Authenticate HMAC if .slbackup container
            if (substr($fileName, -9) === '.slbackup') {
                self::decryptArchiveFile($filePath, $zipPath);
            } elseif (!copy($filePath, $zipPath)) {
                throw new Exception('Backup archive could not be staged.');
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
            if (!is_file($manifestPath)) {
                throw new Exception('Security Alert: Backup manifest is missing.');
            }
            $manifest = json_decode((string)file_get_contents($manifestPath), true);
            if (!is_array($manifest)
                || strtolower((string)($manifest['product'] ?? '')) !== 'scholaraims'
                || ($manifest['format'] ?? '') !== self::BACKUP_FORMAT
                || ($manifest['database']['file'] ?? '') !== 'scholaraims.sql.gz') {
                throw new Exception("Security Alert: Invalid or unsupported backup manifest.");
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
                    if (!$gz || !$out) {
                        if (is_resource($gz)) gzclose($gz);
                        if (is_resource($out)) fclose($out);
                        throw new Exception('Compressed database dump could not be opened.');
                    }
                    while (!gzeof($gz)) {
                        $chunk = gzread($gz, 1024 * 1024);
                        if ($chunk === false || ($chunk !== '' && fwrite($out, $chunk) !== strlen($chunk))) {
                            gzclose($gz);
                            fclose($out);
                            throw new Exception('Compressed database dump could not be extracted.');
                        }
                    }
                    gzclose($gz);
                    fclose($out);
                    if (!is_file($sqlDump) || filesize($sqlDump) <= 100) {
                        throw new Exception('Extracted database dump is missing or empty.');
                    }
                }
                $sqlFiles = glob("{$tempFolder}/*.sql");
            }

            if (empty($sqlFiles)) {
                throw new Exception('Backup archive does not contain a database dump.');
            }
            if ($requiresStagingValidation) {
                self::validateSqlFilesInTemporaryDatabase($sqlFiles);
            }
            if (!empty($sqlFiles)) {
                foreach ($sqlFiles as $sqlFile) {
                    $liveDatabaseMutationStarted = true;
                    if (!self::importSqlFile($sqlFile, $conn)) {
                        throw new Exception('Database restore failed while importing SQL.');
                    }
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
        } catch (Throwable $e) {
            if ($liveDatabaseMutationStarted && is_string($preRestoreArchive) && is_file($preRestoreArchive)) {
                try {
                    self::rollbackFromRecoveryArchive($preRestoreArchive, $conn);
                } catch (Throwable $rollbackError) {
                    throw new Exception($e->getMessage() . ' Automatic rollback also failed; the encrypted pre-restore archive is preserved at ' . basename($preRestoreArchive) . '.', 0, $e);
                }
                throw new Exception($e->getMessage() . ' The pre-restore database and uploads were restored automatically.', 0, $e);
            }
            throw $e;
        } finally {
            // Guarantee cleanup of restore temp directory
            self::deleteRecursive($tempFolder);
            if ($maintenancePlaced) @unlink($maintenanceLock);
            self::releaseOperationLock($operationLock);
            self::releaseOperationLock($restoreLock);
        }
    }

    private static function rollbackFromRecoveryArchive(string $archivePath, $conn): void {
        $tempFolder = self::getBackupDir() . DIRECTORY_SEPARATOR . 'rollback_temp_' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        if (!mkdir($tempFolder, 0755, true) && !is_dir($tempFolder)) {
            throw new Exception('Rollback staging directory could not be created.');
        }
        try {
            $zipPath = $tempFolder . DIRECTORY_SEPARATOR . 'rollback.zip';
            self::decryptArchiveFile($archivePath, $zipPath);
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) throw new Exception('Rollback archive is unreadable.');
            self::validateZipEntries($zip);
            self::extractZipSafely($zip, $tempFolder, false);
            $zip->close();

            $sqlGz = $tempFolder . DIRECTORY_SEPARATOR . 'scholaraims.sql.gz';
            $sqlFile = $tempFolder . DIRECTORY_SEPARATOR . 'scholaraims.sql';
            if (!is_file($sqlGz)) throw new Exception('Rollback database dump is missing.');
            $gz = gzopen($sqlGz, 'rb');
            $out = fopen($sqlFile, 'wb');
            if (!$gz || !$out) throw new Exception('Rollback database dump could not be opened.');
            while (!gzeof($gz)) {
                $chunk = gzread($gz, 1024 * 1024);
                if ($chunk === false || ($chunk !== '' && fwrite($out, $chunk) !== strlen($chunk))) {
                    gzclose($gz);
                    fclose($out);
                    throw new Exception('Rollback database dump extraction failed.');
                }
            }
            gzclose($gz);
            fclose($out);
            self::clearDatabaseForRollback($conn);
            if (!self::importSqlFile($sqlFile, $conn)) throw new Exception('Rollback database import failed.');

            $uploadsZip = $tempFolder . DIRECTORY_SEPARATOR . 'uploads.zip';
            if (is_file($uploadsZip)) self::restoreUploadsArchive($uploadsZip);
        } finally {
            self::deleteRecursive($tempFolder);
        }
    }

    private static function clearDatabaseForRollback($conn): void {
        $objects = $conn->query('SHOW FULL TABLES');
        if (!$objects) throw new Exception('Rollback could not inspect the current database.');
        $tables = [];
        $views = [];
        while ($row = $objects->fetch_row()) {
            $escaped = '`' . str_replace('`', '``', (string)$row[0]) . '`';
            if (strtoupper((string)($row[1] ?? '')) === 'VIEW') $views[] = $escaped;
            else $tables[] = $escaped;
        }
        $conn->query('SET FOREIGN_KEY_CHECKS=0');
        try {
            if ($views && !$conn->query('DROP VIEW IF EXISTS ' . implode(', ', $views))) throw new Exception('Rollback could not remove restored views.');
            if ($tables && !$conn->query('DROP TABLE IF EXISTS ' . implode(', ', $tables))) throw new Exception('Rollback could not remove restored tables.');
        } finally {
            $conn->query('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private static function restoreUploadsArchive(string $uploadsZip): void {
        $uZip = new ZipArchive();
        if ($uZip->open($uploadsZip) !== true) {
            throw new Exception("Backup uploads archive is unreadable.");
        }

        $root = self::getProjectRoot();
        $stageRoot = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . '.restore_uploads_' . bin2hex(random_bytes(6));
        if (!mkdir($stageRoot, 0755, true) && !is_dir($stageRoot)) {
            $uZip->close();
            throw new Exception('Backup restore could not create upload staging directory.');
        }
        $hasRootedEntries = false;
        for ($i = 0; $i < $uZip->numFiles; $i++) {
            $name = self::normalizeZipEntryName($uZip->getNameIndex($i));
            if (substr($name, -1) === '/') continue;
            if (self::isAllowedUploadEntry($name)) {
                $hasRootedEntries = true;
                break;
            }
        }

        $swapped = [];
        try {
            if ($hasRootedEntries) {
                self::extractZipSafely($uZip, $stageRoot, true, true);
            } else {
                $legacyStage = $stageRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'registration_uploads';
                if (!mkdir($legacyStage, 0755, true) && !is_dir($legacyStage)) {
                    throw new Exception("Backup restore could not create legacy registration upload staging directory.");
                }
                self::extractZipSafely($uZip, $legacyStage, true, false);
            }
            $uZip->close();

            foreach (self::getDataDirectories() as $relativeDir) {
                $relativePath = str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
                $staged = $stageRoot . DIRECTORY_SEPARATOR . $relativePath;
                if (!is_dir($staged)) continue;

                $target = $root . DIRECTORY_SEPARATOR . $relativePath;
                $old = $target . '.restore-old-' . bin2hex(random_bytes(4));
                if (is_dir($target) && !rename($target, $old)) {
                    throw new Exception("Backup restore could not preserve the current {$relativeDir} directory.");
                }
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                    if (is_dir($old)) rename($old, $target);
                    throw new Exception("Backup restore could not create the {$relativeDir} parent directory.");
                }
                if (!rename($staged, $target)) {
                    if (is_dir($old)) rename($old, $target);
                    throw new Exception("Backup restore could not activate the restored {$relativeDir} directory.");
                }
                $swapped[] = ['target' => $target, 'old' => $old];
            }

            foreach ($swapped as $entry) {
                if (is_dir($entry['old'])) self::deleteRecursive($entry['old']);
            }
        } catch (Throwable $e) {
            @$uZip->close();
            foreach (array_reverse($swapped) as $entry) {
                if (is_dir($entry['target'])) self::deleteRecursive($entry['target']);
                if (is_dir($entry['old'])) rename($entry['old'], $entry['target']);
            }
            throw $e;
        } finally {
            self::deleteRecursive($stageRoot);
        }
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

    private static function databaseEndpoint(): array {
        $host = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
        $port = $_ENV['DB_PORT'] ?? getenv('DB_PORT');
        // Existing GUI installations store host:port. Match mysqli when invoking CLI tools.
        if (preg_match('/^([^:]+):([0-9]+)$/D', $host, $parts)) {
            $host = $parts[1];
            $port = (int)$parts[2];
        }
        if ($port === false || $port === '') $port = 3306;
        $value = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($value === false) throw new RuntimeException('Invalid DB_PORT for backup or restore.');
        return [$host, $value];
    }

    private static function validateSqlFilesInTemporaryDatabase(array $sqlFiles): void {
        [$dbHost, $dbPort] = self::databaseEndpoint();
        $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
        $stageDatabase = 'scholaraims_restore_stage_' . bin2hex(random_bytes(6));
        $escapedStage = str_replace('`', '``', $stageDatabase);
        $admin = @new mysqli($dbHost, $dbUser, $dbPass, null, $dbPort);
        if ($admin->connect_error || !$admin->query("CREATE DATABASE `{$escapedStage}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
            throw new Exception('Live restore requires CREATE DATABASE permission for isolated validation. Use installer disaster recovery with a host-created empty database instead.');
        }
        $stage = null;
        try {
            $stage = @new mysqli($dbHost, $dbUser, $dbPass, $stageDatabase, $dbPort);
            if ($stage->connect_error) {
                throw new Exception('Restore validation database could not be opened.');
            }
            foreach ($sqlFiles as $sqlFile) {
                if (!self::importSqlFile($sqlFile, $stage, $stageDatabase)) {
                    throw new Exception('Restore archive failed isolated database validation. Live data was not changed.');
                }
            }
            $tables = $stage->query('SHOW TABLES');
            if (!$tables || $tables->num_rows === 0) {
                throw new Exception('Restore archive validation produced no database tables. Live data was not changed.');
            }
        } finally {
            if ($stage instanceof mysqli) $stage->close();
            $admin->query("DROP DATABASE IF EXISTS `{$escapedStage}`");
            $admin->close();
        }
    }

    private static function importSqlFile($sqlFile, $conn, ?string $targetDatabase = null) {
        [$dbHost, $dbPort] = self::databaseEndpoint();
        $dbUser = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $dbPass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '';
        $dbName = $targetDatabase ?: ($_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'scholaraims');

        // Method A: CLI mysql.exe (Fast & 100% Reliable for MySQL Dumps)
        $mysqlBin = 'mysql';
        $canUseCli = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true);
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $xamppMysql = 'C:\\xampp\\mysql\\bin\\mysql.exe';
            if (file_exists($xamppMysql)) {
                $mysqlBin = "\"{$xamppMysql}\"";
            } else {
                $canUseCli = false;
            }
        }

        if ($canUseCli) {
            $passArg = !empty($dbPass) ? "-p" . escapeshellarg($dbPass) : "";
            $cmd = "{$mysqlBin} -h " . escapeshellarg($dbHost) . " -P " . $dbPort . " -u " . escapeshellarg($dbUser) . " {$passArg} --max_allowed_packet=512M " . escapeshellarg($dbName) . " < " . escapeshellarg($sqlFile);
            @exec($cmd, $output, $returnVar);
            // A failed mysql client may already have applied earlier statements.
            // Never replay the same dump through another parser into that database.
            return $returnVar === 0;
        }

        // Method B: streaming PHP fallback. Keep only one SQL statement in memory.
        $handle = fopen($sqlFile, 'rb');
        if (!$handle) return false;
        try {
            $foreignKeysDisabled = $conn->query("SET FOREIGN_KEY_CHECKS=0");
        } catch (Throwable $e) {
            $foreignKeysDisabled = false;
        }
        if (!$foreignKeysDisabled) {
            fclose($handle);
            return false;
        }
        $delimiter = ';';
        $statement = '';
        $ok = true;
        try {
            while (($line = fgets($handle)) !== false) {
                $trimmedLine = trim($line);
                if ($statement === '' && ($trimmedLine === '' || str_starts_with($trimmedLine, '-- ') || str_starts_with($trimmedLine, '#'))) {
                    continue;
                }
                if ($statement === '' && preg_match('/^DELIMITER\s+(\S+)$/i', $trimmedLine, $match)) {
                    $delimiter = $match[1];
                    continue;
                }
                $statement .= $line;
                $trimmedStatement = rtrim($statement);
                if ($trimmedStatement === '' || !str_ends_with($trimmedStatement, $delimiter)) continue;

                $sql = trim(substr($trimmedStatement, 0, -strlen($delimiter)));
                $statement = '';
                if ($sql === '' || preg_match('/^--[^\r\n]*$/', $sql)) continue;
                try {
                    $executed = $conn->query($sql);
                } catch (Throwable $e) {
                    $executed = false;
                    error_log('Backup SQL import failed: ' . $e->getMessage());
                }
                if (!$executed) {
                    if ($conn->error !== '') error_log('Backup SQL import failed: ' . $conn->error);
                    $ok = false;
                    break;
                }
            }
            if ($ok && trim($statement) !== '') {
                error_log('Backup SQL import ended with an incomplete statement.');
                $ok = false;
            }
        } finally {
            fclose($handle);
            try {
                if (!$conn->query("SET FOREIGN_KEY_CHECKS=1")) $ok = false;
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        return $ok;
    }
}
?>
