<?php
/**
 * ScholarAIMS - System Backups & Disaster Recovery Domain Service
 * 
 * Encapsulates:
 * - Backup action routing and dispatching
 * - Restore OTP generation, verification, and rate limiting
 * - Google Drive OAuth credential encryption and synchronization
 * - Local archive and cloud backup deletion cascades
 * - Storage quota math, SeekPaginator cursor pagination, and protection health indicators
 */

require_once(__DIR__ . '/session_config.php');
require_once(__DIR__ . '/create_backup_schema.php');
require_once(__DIR__ . '/BackupEngine.php');
require_once(__DIR__ . '/BackupHelper.php');
require_once(__DIR__ . '/GoogleDriveAdapter.php');
require_once(__DIR__ . '/SecurityHelper.php');
require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/SeekPaginator.php');
require_once(__DIR__ . '/version.php');
require_once(__DIR__ . '/EnvLoader.php');

class BackupService {

    public static function isSingleInstitutionInstallation(mysqli $conn): bool {
        $result = $conn->query('SELECT COUNT(*) AS total FROM institutions');
        return $result && (int)($result->fetch_assoc()['total'] ?? 0) === 1;
    }

    /**
     * Full-system archives are installation-wide. Tenant-scoped portal admins
     * must never create or read them from a shared multi-institution database.
     */
    public static function assertSingleInstitutionInstallation(mysqli $conn): void {
        if (!self::isSingleInstitutionInstallation($conn)) {
            http_response_code(403);
            exit('System backups are unavailable because this database is not a single-institution installation.');
        }
    }

    /**
     * Terminate request with clean JSON response.
     */
    public static function backupJson(array $payload, int $code = 200): void {
        if (ob_get_level()) ob_clean();
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }

    /**
     * Compute CSS percentage class for quota progress bar.
     */
    public static function backupPctClass($value): string {
        $pct = max(0, min(100, (int)round((float)$value)));
        return 'backup-pct-' . $pct;
    }

    /**
     * Google requires this URI to match the OAuth Console entry exactly.
     */
    public static function getGoogleDriveRedirectUri(): string {
        $scheme = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http');
        $scheme = strtolower(trim(explode(',', (string)$scheme)[0]));
        if (!in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'http';
        }

        $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = trim(explode(',', (string)$host)[0]);
        $path = strtok($_SERVER['REQUEST_URI'] ?? '/system-backups', '?') ?: '/system-backups';
        $path = str_replace('\\', '/', $path);

        if (preg_match('#/system-backups(?:/(?:connect-gdrive|gdrive-callback))?$#', $path)) {
            $path = preg_replace('#/system-backups(?:/(?:connect-gdrive|gdrive-callback))?$#', '/system-backups', $path);
        } elseif (preg_match('#/student_management/system_backups\.php$#', $path)) {
            $path = preg_replace('#/student_management/system_backups\.php$#', '/system-backups', $path);
        } else {
            $path = rtrim(getAppBaseUrl(), '/') . '/system-backups';
        }

        return $scheme . '://' . $host . $path . '/gdrive-callback';
    }

    public static function getGoogleDriveConnectUrl(): string {
        return str_replace('/gdrive-callback', '/connect-gdrive', self::getGoogleDriveRedirectUri());
    }

    public static function getSystemBackupsUrl(): string {
        return str_replace('/gdrive-callback', '', self::getGoogleDriveRedirectUri());
    }

    private static function redirectToSystemBackups(): void {
        header("Location: " . self::getSystemBackupsUrl());
        exit;
    }

    private static function getBackupDir(): string {
        $dir = __DIR__ . '/../storage/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return realpath($dir) ?: $dir;
    }

    private static function hasValidBackupSignature(string $path, string $extension): bool {
        $handle = @fopen($path, 'rb');
        if (!$handle) return false;
        $header = fread($handle, 9);
        fclose($handle);

        if ($extension === 'slbackup') return $header === 'SA_ENC_V1';
        return in_array(substr($header, 0, 4), ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true);
    }

    private static function importUploadedBackupArchive(mysqli $conn, array $file): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Please choose a valid backup archive.'];
        }

        $originalName = basename((string)($file['name'] ?? ''));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext !== 'slbackup') {
            return ['success' => false, 'message' => 'Only encrypted .slbackup archives are accepted for restore.'];
        }
        $tmpPath = (string)($file['tmp_name'] ?? '');
        if (($file['size'] ?? 0) < 1 || !is_file($tmpPath) || !self::hasValidBackupSignature($tmpPath, $ext)) {
            return ['success' => false, 'message' => 'The selected file is not a valid ScholarAIMS backup archive.'];
        }

        $dir = self::getBackupDir();
        $filename = 'uploaded-backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $target = $dir . '/' . $filename;
        if (!move_uploaded_file($tmpPath, $target)) {
            return ['success' => false, 'message' => 'Backup archive upload failed.'];
        }

        $jobToken = bin2hex(random_bytes(16));
        $size = filesize($target) ?: 0;
        $checksum = hash_file('sha256', $target);
        $stmt = $conn->prepare("INSERT INTO backup_jobs (job_token, type, status, current_stage, progress, file_path, file_size, checksum_sha256) VALUES (?, 'uploaded', 'completed', 'uploaded', 100, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("ssis", $jobToken, $filename, $size, $checksum);
            $stmt->execute();
            $stmt->close();
        }

        return ['success' => true, 'file' => $filename, 'message' => 'Backup archive uploaded. Verify OTP to restore it.'];
    }

    private static function downloadRecoveryKey(string $csrfToken, array $params): void {
        $submittedCsrf = $params['csrf_token'] ?? '';
        if (!hash_equals($csrfToken, $submittedCsrf)) {
            http_response_code(403);
            exit("Invalid security token.");
        }

        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="scholaraims-backup-recovery-key.txt"');
        echo BackupEngine::recoveryKeyDownloadText();
        exit;
    }

    /**
     * Log backup security event to audit system.
     */
    public static function logBackupSecurityEvent(mysqli $conn, string $action, string $details, int $institutionId = 0, string $email = ''): void {
        try {
            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $institutionId, $email ?: 'Unknown Admin', $action, $details);
            }
        } catch (Throwable $e) {
            error_log("Backup audit logging failed: " . $e->getMessage());
        }
    }

    /**
     * Verify restore OTP challenge with constant-time and bcrypt validation.
     */
    public static function requireValidRestoreOtp(mysqli $conn, string $filename, string $otp, int $institutionId, string $email): void {
        $state = $_SESSION['backup_restore_otp'] ?? null;
        if (!is_array($state) || empty($state['hash']) || empty($state['file']) || empty($state['expires'])) {
            self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: missing OTP challenge.", $institutionId, $email);
            self::backupJson(['success' => false, 'message' => 'Restore OTP required. Please request a fresh restore code.'], 403);
        }

        if (!hash_equals($state['file'], $filename)) {
            self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: OTP was issued for another file.", $institutionId, $email);
            self::backupJson(['success' => false, 'message' => 'Restore OTP does not match this backup file.'], 403);
        }

        if (time() > (int)$state['expires']) {
            unset($_SESSION['backup_restore_otp']);
            self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: OTP expired.", $institutionId, $email);
            self::backupJson(['success' => false, 'message' => 'Restore OTP expired. Please request a new code.'], 403);
        }

        if ((int)($state['attempts'] ?? 0) >= 3) {
            unset($_SESSION['backup_restore_otp']);
            self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: too many OTP attempts.", $institutionId, $email);
            self::backupJson(['success' => false, 'message' => 'Too many invalid OTP attempts. Please request a new code.'], 403);
        }

        $otp = trim((string)$otp);
        if (!preg_match('/^\d{6}$/', $otp) || !password_verify($otp, $state['hash'])) {
            $_SESSION['backup_restore_otp']['attempts'] = (int)($state['attempts'] ?? 0) + 1;
            self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: invalid OTP attempt.", $institutionId, $email);
            self::backupJson(['success' => false, 'message' => 'Invalid restore OTP.'], 403);
        }

        unset($_SESSION['backup_restore_otp']);
    }

    /**
     * Generate and dispatch 6-digit restore OTP via email.
     */
    public static function sendRestoreOtp(mysqli $conn, string $filename, string $userEmail, int $institutionId): void {
        $filename = basename($filename);
        if ($filename === '' || !preg_match('/^[\w.\-]+$/', $filename)) {
            self::backupJson(['success' => false, 'message' => 'Invalid backup file.'], 400);
        }

        $lastSent = (int)($_SESSION['backup_restore_otp_last_sent'] ?? 0);
        if (time() - $lastSent < 60) {
            self::backupJson(['success' => false, 'message' => 'Please wait before requesting another restore code.'], 429);
        }

        $otp = (string)random_int(100000, 999999);
        $otpState = [
            'file' => $filename,
            'hash' => password_hash($otp, PASSWORD_DEFAULT),
            'expires' => time() + 300,
            'attempts' => 0,
        ];
        $_SESSION['backup_restore_otp_last_sent'] = time();

        $smtpDisabled = !MailConfig::isEnabled('AUTH_SEC');
        $delivery = ['accepted' => false];
        if (!$smtpDisabled && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
            $delivery = EmailService::sendTemplateResult($institutionId, $userEmail, 'backup_restore_otp', [
                'filename' => $filename,
                'otp' => $otp,
                'expires_in' => '5 minutes',
            ], 'AUTH_SEC', 'high');
        }
        $sent = !empty($delivery['accepted']);

        self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_OTP_SENT', "Restore OTP requested for {$filename}.", $institutionId, $userEmail);

        if ($sent) {
            $_SESSION['backup_restore_otp'] = $otpState;
        }
        $response = ['success' => $sent, 'message' => $sent ? 'Restore OTP sent to your account email.' : 'Unable to send restore OTP. Check SMTP settings.'];
        if (!$sent && $smtpDisabled && EnvLoader::allowsDebugOtp()) {
            $_SESSION['backup_restore_otp'] = $otpState;
            $response['debug_otp'] = $otp;
            $response['success'] = true;
        }
        self::backupJson($response, $response['success'] ? 200 : 500);
    }

    /**
     * Save and encrypt Google Drive client credentials.
     */
    public static function saveGdriveCredentials(mysqli $conn, string $clientId, string $clientSecret): void {
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);

        if (!empty($clientSecret)) {
            $encryptedSecret = SecurityHelper::encrypt($clientSecret);
            $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_client_id = ?, gdrive_client_secret = ? WHERE id = 1");
            $stmt->bind_param("ss", $clientId, $encryptedSecret);
        } else {
            $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_client_id = ? WHERE id = 1");
            $stmt->bind_param("s", $clientId);
        }
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Delete local backup archive, remove Google Drive cloud mirror, and purge DB record.
     */
    public static function deleteBackupArchive(mysqli $conn, string $filename): array {
        $filename = basename($filename);
        if ($filename === '') {
            return ['success' => false, 'message' => 'Invalid backup file.'];
        }

        $lockDir = dirname(self::getBackupDir()) . '/locks';
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0755, true) && !is_dir($lockDir)) {
            return ['success' => false, 'message' => 'Unable to prepare the backup deletion.'];
        }

        // Per-archive local lock; move this to a shared DB lock if backups run on multiple web servers.
        $lockPath = $lockDir . '/delete-' . hash('sha256', $filename) . '.lock';
        $lock = @fopen($lockPath, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            return [
                'success' => false,
                'in_progress' => true,
                'message' => 'This backup is already being deleted. Please wait for it to finish.'
            ];
        }

        try {
        $escapedName = addcslashes($filename, '%_\\');
        $likePattern = "%" . $escapedName;

        // Check if mirrored on Google Drive and delete from Cloud if connected
        $stmt = $conn->prepare("SELECT drive_file_id FROM backup_jobs WHERE file_path = ? OR file_path LIKE ?");
        $stmt->bind_param("ss", $filename, $likePattern);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!empty($row['drive_file_id'])) {
            try {
                if (!GoogleDriveAdapter::deleteFile($row['drive_file_id'], $conn)) {
                    return ['success' => false, 'message' => 'The cloud copy could not be removed. Nothing was deleted locally.'];
                }
            } catch (Exception $e) {
                error_log("Google Drive Delete Exception: " . $e->getMessage());
                return ['success' => false, 'message' => 'The cloud copy could not be removed. Nothing was deleted locally.'];
            }
        }

        $deleted = BackupHelper::deleteBackup($filename);
        if ($deleted) {
            $stmt = $conn->prepare("DELETE FROM backup_jobs WHERE file_path = ? OR file_path LIKE ?");
            $stmt->bind_param("ss", $filename, $likePattern);
            $stmt->execute();
            $stmt->close();
        }

        return [
            'success' => $deleted,
            'message' => $deleted ? 'Backup record and archive removed successfully.' : 'Failed to delete backup file.'
        ];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockPath);
        }
    }

    /**
     * Save automated backup schedule and retention settings with whitelist validation.
     */
    public static function saveBackupSettings(mysqli $conn, array $postData): void {
        $preferredTime = $postData['preferred_time'] ?? '';
        $retentionDaily = filter_var($postData['retention_daily'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($preferredTime) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $preferredTime)
            || !in_array($retentionDaily, [7, 14, 30, 60, 90], true)) {
            throw new InvalidArgumentException('Choose a valid run time and retention count.');
        }
        $enabled = isset($postData['enabled']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE backup_settings SET preferred_time = ?, retention_daily = ?, enabled = ? WHERE id = 1");
        $stmt->bind_param("sii", $preferredTime, $retentionDaily, $enabled);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Dispatch all backup action routes.
     */
    public static function handleAction(mysqli $conn, string $action, array $params, array $userContext): void {
        $csrfToken = $userContext['csrf_token'] ?? '';
        $institutionId = (int)($userContext['institution_id'] ?? 0);
        $email = (string)($userContext['email'] ?? '');

        // CSRF Protection for state-changing actions
        $stateChangingActions = ['save_gdrive_credentials', 'disconnect_gdrive', 'run_backup', 'upload_backup_archive', 'delete_backup', 'send_restore_otp', 'restore_backup', 'save_settings', 'scheduler_tick'];
        if (in_array($action, $stateChangingActions, true)) {
            $submittedCsrf = $params['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!hash_equals($csrfToken, $submittedCsrf)) {
                if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['ajax'])) {
                    self::backupJson(['success' => false, 'message' => 'Security Alert: CSRF token validation failed.'], 403);
                }
                $_SESSION['backup_err'] = "Security Alert: CSRF token validation failed.";
                self::redirectToSystemBackups();
            }
        }

        // 1. Download Backup File
        if ($action === 'download') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                exit("Method not allowed.");
            }
            $submittedCsrf = $params['csrf_token'] ?? '';
            if (!hash_equals($csrfToken, $submittedCsrf)) {
                http_response_code(403);
                exit("Invalid security token.");
            }
            $filename = basename($params['file'] ?? '');
            $token = $params['token'] ?? '';
            if ($filename === '' || $token === '') {
                http_response_code(400);
                exit("Invalid download request.");
            }
            BackupHelper::downloadBackup($filename, $token);
            exit;
        }

        if ($action === 'download_recovery_key') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                exit("Method not allowed.");
            }
            self::downloadRecoveryKey($csrfToken, $params);
        }

        // 2. Google Drive Connect Redirect
        if ($action === 'connect_gdrive') {
            $redirectUri = self::getGoogleDriveRedirectUri();
            try {
                header("Location: " . GoogleDriveAdapter::getAuthUrl($redirectUri, $conn));
                exit;
            } catch (Exception $e) {
                $_SESSION['backup_err'] = $e->getMessage();
                self::redirectToSystemBackups();
            }
        }

        // 3. Save Google Drive API Credentials
        if ($action === 'save_gdrive_credentials' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            self::saveGdriveCredentials($conn, $params['gdrive_client_id'] ?? '', $params['gdrive_client_secret'] ?? '');
            $_SESSION['backup_msg'] = "Google Drive API credentials saved successfully.";
            if (!isset($_GET['ajax'])) {
                self::redirectToSystemBackups();
            }
        }

        // 4. Google Drive Callback
        if ($action === 'gdrive_callback' && isset($_GET['error'])) {
            $_SESSION['backup_err'] = "Google Drive Connection Failed: " . ($_GET['error_description'] ?? $_GET['error']);
            self::redirectToSystemBackups();
        }

        if ($action === 'gdrive_callback' && isset($_GET['code'])) {
            $redirectUri = self::getGoogleDriveRedirectUri();
            $state = $_GET['state'] ?? null;
            try {
                GoogleDriveAdapter::handleCallback($_GET['code'], $redirectUri, $conn, $state);
                $_SESSION['backup_msg'] = "Google Drive successfully connected!";
            } catch (Exception $e) {
                $_SESSION['backup_err'] = "Google Drive Connection Failed: " . $e->getMessage();
            }
            self::redirectToSystemBackups();
        }

        // 5. Disconnect Google Drive
        if ($action === 'disconnect_gdrive' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            GoogleDriveAdapter::disconnect($conn);
            $_SESSION['backup_msg'] = "Google Drive disconnected.";
            if (isset($_GET['ajax'])) {
                unset($_SESSION['backup_msg']);
                self::backupJson(['success' => true, 'message' => 'Google Drive disconnected.']);
            }
            if (!isset($_GET['ajax'])) {
                self::redirectToSystemBackups();
            }
        }

        // 6. Run Backup Instant
        if ($action === 'run_backup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $jobToken = bin2hex(random_bytes(16));
            $res = BackupEngine::executeJob($jobToken, $conn, true);
            self::backupJson($res);
        }

        // 6b. Upload Backup Archive for Disaster Recovery Restore
        if ($action === 'upload_backup_archive' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $res = self::importUploadedBackupArchive($conn, $_FILES['backup_archive'] ?? []);
            self::backupJson($res, !empty($res['success']) ? 200 : 400);
        }

        // 7. Delete Backup File
        if ($action === 'delete_backup' && isset($params['file'])) {
            $res = self::deleteBackupArchive($conn, $params['file']);
            self::backupJson($res);
        }

        // 8. Send Restore OTP
        if ($action === 'send_restore_otp' && isset($params['file'])) {
            self::sendRestoreOtp($conn, $params['file'], $email, $institutionId);
        }

        // 9. Restore System Snapshot
        if ($action === 'restore_backup' && isset($params['file'])) {
            try {
                $filename = basename($params['file'] ?? '');
                self::requireValidRestoreOtp($conn, $filename, $params['restore_otp'] ?? '', $institutionId, $email);
                self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_STARTED', "Restore started for {$filename}.", $institutionId, $email);
                BackupEngine::restoreBackup($filename, $conn);
                self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_SUCCESS', "Restore completed for {$filename}.", $institutionId, $email);
                self::backupJson(['success' => true, 'message' => 'System & database restored successfully!']);
            } catch (Exception $e) {
                self::logBackupSecurityEvent($conn, 'BACKUP_RESTORE_FAILED', "Restore failed for " . basename($params['file'] ?? '') . ": " . $e->getMessage(), $institutionId, $email);
                self::backupJson(['success' => false, 'message' => $e->getMessage()]);
            }
        }

        // 10. Save Settings
        if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                self::saveBackupSettings($conn, $_POST);
            } catch (InvalidArgumentException $e) {
                self::backupJson(['success' => false, 'message' => $e->getMessage()], 422);
            }
            if (($params['format'] ?? '') === 'json') {
                self::backupJson(['success' => true, 'message' => 'Backup schedule saved.']);
            }
            $_SESSION['backup_msg'] = "Backup configuration updated successfully.";
            if (!isset($_GET['ajax'])) {
                self::redirectToSystemBackups();
            }
        }

        // 11. Smart Scheduler Activity Tick
        if ($action === 'scheduler_tick' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $result = BackupEngine::smartSchedulerTrigger($conn, 'smart_activity');
                self::backupJson([
                    'success' => true,
                    'triggered' => !empty($result),
                    'message' => !empty($result) ? 'Automated backup completed.' : 'No automated backup due.'
                ]);
            } catch (Throwable $e) {
                error_log('Backup scheduler tick failed: ' . $e->getMessage());
                self::backupJson(['success' => false, 'message' => 'Backup scheduler tick failed.'], 500);
            }
        }
    }

    /**
     * Retrieve settings, cursor pagination jobs, storage quota math, and health indicators for view rendering.
     */
    public static function getBackupOverviewData(mysqli $conn, array $queryParams): array {
        $settings = BackupEngine::getSettings($conn);
        BackupEngine::syncLocalBackups($conn);

        $activeTab = ($queryParams['tab'] ?? '') === 'audit' ? 'audit' : 'archives';
        $perPage = isset($queryParams['per_page']) ? max(10, min(100, intval($queryParams['per_page']))) : 50;
        $search = substr(trim((string)($queryParams['search'] ?? '')), 0, 120);
        $searchPattern = '%' . addcslashes($search, '%_\\') . '%';

        // 1. Fetch Archives Tab
        $archiveLastId = isset($queryParams['archive_last_id']) ? intval($queryParams['archive_last_id']) : 0;
        $whereArchive = "(file_path LIKE '%.slbackup' OR (drive_file_id IS NOT NULL AND drive_file_id != ''))";
        $archiveTypes = '';
        $archiveParams = [];
        if ($search !== '') {
            $whereArchive .= " AND (file_path LIKE ? ESCAPE '\\\\' OR job_token LIKE ? ESCAPE '\\\\' OR status LIKE ? ESCAPE '\\\\' OR current_stage LIKE ? ESCAPE '\\\\')";
            $archiveTypes = 'ssss';
            $archiveParams = [$searchPattern, $searchPattern, $searchPattern, $searchPattern];
        }
        $archiveJobs = SeekPaginator::fetch($conn, 'backup_jobs', 'id', $archiveLastId, $perPage + 1, $whereArchive, $archiveTypes, $archiveParams, 'DESC');
        $archiveHasNext = count($archiveJobs) > $perPage;
        if ($archiveHasNext) {
            array_pop($archiveJobs);
        }
        $archiveLastJobId = !empty($archiveJobs) ? end($archiveJobs)['id'] : 0;

        // 2. Fetch Audit Logs Tab
        $auditLastId = isset($queryParams['audit_last_id']) ? intval($queryParams['audit_last_id']) : 0;
        $whereAudit = '1=1';
        $auditTypes = '';
        $auditParams = [];
        if ($search !== '') {
            $whereAudit .= " AND (file_path LIKE ? ESCAPE '\\\\' OR job_token LIKE ? ESCAPE '\\\\' OR type LIKE ? ESCAPE '\\\\' OR status LIKE ? ESCAPE '\\\\' OR current_stage LIKE ? ESCAPE '\\\\' OR error_message LIKE ? ESCAPE '\\\\')";
            $auditTypes = 'ssssss';
            $auditParams = array_fill(0, 6, $searchPattern);
        }
        $auditJobs = SeekPaginator::fetch($conn, 'backup_jobs', 'id', $auditLastId, $perPage + 1, $whereAudit, $auditTypes, $auditParams, 'DESC');
        $auditHasNext = count($auditJobs) > $perPage;
        if ($auditHasNext) {
            array_pop($auditJobs);
        }
        $auditLastJobId = !empty($auditJobs) ? end($auditJobs)['id'] : 0;

        // Storage Quota Calculation
        $quotaUsed = $settings['gdrive_quota_used'] ?? 0;
        $quotaTotal = max(0, (int)($settings['gdrive_quota_total'] ?? 0));
        $quotaPercent = ($quotaTotal > 0) ? ($quotaUsed >= $quotaTotal ? 100 : min(99.9, round(($quotaUsed / $quotaTotal) * 100, 1))) : 0;

        $usedFormatted = BackupHelper::formatBytes($quotaUsed);
        $totalFormatted = BackupHelper::formatBytes($quotaTotal);
        $availableFormatted = BackupHelper::formatBytes(max(0, $quotaTotal - $quotaUsed));

        $dailyResult = $conn->query("SELECT status, created_at, drive_file_id, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds FROM backup_jobs WHERE type = 'daily' ORDER BY id DESC LIMIT 1");
        $lastDailyJob = $dailyResult ? $dailyResult->fetch_assoc() : null;
        $lastBackupTimestamp = !empty($lastDailyJob['created_at']) ? strtotime($lastDailyJob['created_at']) : 0;
        $lastBackupTime = $lastBackupTimestamp > 0 ? date('d M Y, h:i A', $lastBackupTimestamp) : 'Never';
        $isRecentSuccess = (($lastDailyJob['status'] ?? '') === 'completed'
            && $lastBackupTimestamp > 0
            && $lastDailyJob['age_seconds'] >= 0 && $lastDailyJob['age_seconds'] < (36 * 3600));
        $cloudRequired = !empty($settings['gdrive_connected']);
        $cloudHealthy = !$cloudRequired || !empty($lastDailyJob['drive_file_id']);
        $isProtected = (!empty($settings['enabled']) && $isRecentSuccess && $cloudHealthy);
        [$scheduleLabel, $protectionMessage] = match (true) {
            empty($settings['enabled']) => ['Paused', 'Automatic backups are disabled.'],
            !$lastDailyJob => ['Waiting', 'No scheduled backup has been recorded yet.'],
            $lastDailyJob['status'] === 'failed' => ['Failed', 'The latest scheduled backup failed. Review the audit log and retry.'],
            in_array($lastDailyJob['status'], ['pending', 'running'], true) => ['In progress', 'Check the audit log for backup progress.'],
            !$isRecentSuccess => ['Overdue', 'No recent completion within 36 hours. Check the scheduler and audit log.'],
            !$cloudHealthy => ['Local only', 'The latest scheduled backup completed locally without a Drive copy.'],
            default => ['Healthy', 'The latest scheduled backup reached all configured destinations.'],
        };

        return [
            'settings' => $settings,
            'activeTab' => $activeTab,
            'perPage' => $perPage,
            'search' => $search,
            'archiveJobs' => $archiveJobs,
            'archiveLastId' => $archiveLastId,
            'archiveLastJobId' => $archiveLastJobId,
            'archiveHasNext' => $archiveHasNext,
            'auditJobs' => $auditJobs,
            'auditLastId' => $auditLastId,
            'auditLastJobId' => $auditLastJobId,
            'auditHasNext' => $auditHasNext,
            'quotaUsed' => $quotaUsed,
            'quotaTotal' => $quotaTotal,
            'quotaPercent' => $quotaPercent,
            'usedFormatted' => $usedFormatted,
            'totalFormatted' => $totalFormatted,
            'availableFormatted' => $availableFormatted,
            'lastBackupTime' => $lastBackupTime,
            'lastBackupTimestamp' => $lastBackupTimestamp,
            'isRecentSuccess' => $isRecentSuccess,
            'isProtected' => $isProtected,
            'scheduleLabel' => $scheduleLabel,
            'protectionMessage' => $protectionMessage,
            'gdriveRedirectUri' => self::getGoogleDriveRedirectUri(),
            'gdriveConnectUrl' => self::getGoogleDriveConnectUrl()
        ];
    }
}
