<?php
/**
 * System Backups & Recovery Controller
 * ScholarAIMS Enterprise Management (Modularized - optimized.md Architecture)
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/create_backup_schema.php');
require_once(__DIR__ . '/../includes/BackupEngine.php');
require_once(__DIR__ . '/../includes/BackupHelper.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/email_service.php');
require_once(__DIR__ . '/../includes/version.php');
require_once(__DIR__ . '/../includes/SeekPaginator.php');

// ACCESS CONTROL: Restricted to Institution Admins / Superadmins
$backupAllowedRoles = ['institution_admin', 'super_admin'];
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], $backupAllowedRoles, true)) {
    http_response_code(403);
    echo "<div class='container-fluid py-5 text-center'>
            <i class='ti ti-lock fs-1 text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only System Administrators can manage database and system backups.</p>
          </div>";
    exit;
}

// CSRF Helper for system_backups
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function backupJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

function logBackupSecurityEvent($conn, $action, $details) {
    try {
        if (function_exists('logAdminAction')) {
            $institutionId = (int)($_SESSION['institution_id'] ?? 0);
            logAdminAction($conn, $institutionId, $_SESSION['email'] ?? 'Unknown Admin', $action, $details);
        }
    } catch (Throwable $e) {
        error_log("Backup audit logging failed: " . $e->getMessage());
    }
}

function requireValidRestoreOtp($conn, $filename, $otp) {
    $state = $_SESSION['backup_restore_otp'] ?? null;
    if (!is_array($state) || empty($state['hash']) || empty($state['file']) || empty($state['expires'])) {
        logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: missing OTP challenge.");
        backupJson(['success' => false, 'message' => 'Restore OTP required. Please request a fresh restore code.'], 403);
    }

    if (!hash_equals($state['file'], $filename)) {
        logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: OTP was issued for another file.");
        backupJson(['success' => false, 'message' => 'Restore OTP does not match this backup file.'], 403);
    }

    if (time() > (int)$state['expires']) {
        unset($_SESSION['backup_restore_otp']);
        logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: OTP expired.");
        backupJson(['success' => false, 'message' => 'Restore OTP expired. Please request a new code.'], 403);
    }

    if ((int)($state['attempts'] ?? 0) >= 3) {
        unset($_SESSION['backup_restore_otp']);
        logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: too many OTP attempts.");
        backupJson(['success' => false, 'message' => 'Too many invalid OTP attempts. Please request a new code.'], 403);
    }

    $otp = trim((string)$otp);
    if (!preg_match('/^\d{6}$/', $otp) || !password_verify($otp, $state['hash'])) {
        $_SESSION['backup_restore_otp']['attempts'] = (int)($state['attempts'] ?? 0) + 1;
        logBackupSecurityEvent($conn, 'BACKUP_RESTORE_BLOCKED', "Restore blocked for {$filename}: invalid OTP attempt.");
        backupJson(['success' => false, 'message' => 'Invalid restore OTP.'], 403);
    }

    unset($_SESSION['backup_restore_otp']);
}

function backupPctClass($value) {
    $pct = max(0, min(100, (int)round((float)$value)));
    return 'backup-pct-' . $pct;
}

// -------------------------------------------------------------
// ACTION HANDLERS 
// -------------------------------------------------------------
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    // CSRF Protection for state-changing actions
    $stateChangingActions = ['save_gdrive_credentials', 'disconnect_gdrive', 'run_backup', 'delete_backup', 'send_restore_otp', 'restore_backup', 'save_settings'];
    if (in_array($action, $stateChangingActions)) {
        $submittedCsrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($csrfToken, $submittedCsrf)) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['ajax'])) {
                header('Content-Type: application/json', true, 403);
                echo json_encode(['success' => false, 'message' => 'Security Alert: CSRF token validation failed.']);
                exit;
            }
            $_SESSION['backup_err'] = "Security Alert: CSRF token validation failed.";
            header("Location: system-backups");
            exit;
        }
    }

    // Download Backup File
    if ($action === 'download') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit("Method not allowed.");
        }
        $submittedCsrf = $_POST['csrf_token'] ?? '';
        if (!hash_equals($csrfToken, $submittedCsrf)) {
            http_response_code(403);
            exit("Invalid security token.");
        }
        $filename = basename($_POST['file'] ?? '');
        $token = $_POST['token'] ?? '';
        if ($filename === '' || $token === '') {
            http_response_code(400);
            exit("Invalid download request.");
        }
        BackupHelper::downloadBackup($filename, $token);
        exit;
    }

    // Google Drive Connect Redirect
    if ($action === 'connect_gdrive') {
        require_once(__DIR__ . '/../includes/GoogleDriveAdapter.php');
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $redirectUri = $protocol . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?') . '?action=gdrive_callback';
        try {
            header("Location: " . GoogleDriveAdapter::getAuthUrl($redirectUri, $conn));
            exit;
        } catch (Exception $e) {
            $_SESSION['backup_err'] = $e->getMessage();
            header("Location: system-backups");
            exit;
        }
    }

    // Save Google Drive API Credentials
    if ($action === 'save_gdrive_credentials' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $client_id = trim($_POST['gdrive_client_id'] ?? '');
        $client_secret = trim($_POST['gdrive_client_secret'] ?? '');

        if (!empty($client_secret)) {
            $encryptedSecret = SecurityHelper::encrypt($client_secret);
            $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_client_id = ?, gdrive_client_secret = ? WHERE id = 1");
            $stmt->bind_param("ss", $client_id, $encryptedSecret);
        } else {
            $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_client_id = ? WHERE id = 1");
            $stmt->bind_param("s", $client_id);
        }
        $stmt->execute();
        $stmt->close();

        $_SESSION['backup_msg'] = "Google Drive API credentials saved successfully.";
        if (!isset($_GET['ajax'])) {
            header("Location: system-backups");
            exit;
        }
    }

    // Google Drive Callback
    if ($action === 'gdrive_callback' && isset($_GET['code'])) {
        require_once(__DIR__ . '/../includes/GoogleDriveAdapter.php');
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $redirectUri = $protocol . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?') . '?action=gdrive_callback';
        $state = $_GET['state'] ?? null;
        try {
            GoogleDriveAdapter::handleCallback($_GET['code'], $redirectUri, $conn, $state);
            $_SESSION['backup_msg'] = "Google Drive successfully connected!";
        } catch (Exception $e) {
            $_SESSION['backup_err'] = "Google Drive Connection Failed: " . $e->getMessage();
        }
        header("Location: system-backups");
        exit;
    }

    // Disconnect Google Drive
    if ($action === 'disconnect_gdrive' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_once(__DIR__ . '/../includes/GoogleDriveAdapter.php');
        GoogleDriveAdapter::disconnect($conn);
        $_SESSION['backup_msg'] = "Google Drive disconnected.";
        if (!isset($_GET['ajax'])) {
            header("Location: system-backups");
            exit;
        }
    }

    // Run Backup Instant
    if ($action === 'run_backup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        $jobToken = bin2hex(random_bytes(16));
        $res = BackupEngine::executeJob($jobToken, $conn, true);
        echo json_encode($res);
        exit;
    }

    // Delete Backup File
    if ($action === 'delete_backup' && isset($_POST['file'])) {
        header('Content-Type: application/json');
        $rawFile = $_POST['file'];
        $filename = basename($rawFile);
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
                require_once(__DIR__ . '/../includes/GoogleDriveAdapter.php');
                GoogleDriveAdapter::deleteFile($row['drive_file_id'], $conn);
            } catch (Exception $e) {
                error_log("Google Drive Delete Exception: " . $e->getMessage());
            }
        }

        $deleted = BackupHelper::deleteBackup($filename);
        if ($deleted) {
            $stmt = $conn->prepare("DELETE FROM backup_jobs WHERE file_path = ? OR file_path LIKE ?");
            $stmt->bind_param("ss", $filename, $likePattern);
            $stmt->execute();
            $stmt->close();
        }

        echo json_encode([
            'success' => $deleted,
            'message' => $deleted ? 'Backup record and archive removed successfully.' : 'Failed to delete backup file.'
        ]);
        exit;
    }

    // Send Restore OTP
    if ($action === 'send_restore_otp' && isset($_POST['file'])) {
        $filename = basename($_POST['file'] ?? '');
        if ($filename === '' || !preg_match('/^[\w.\-]+$/', $filename)) {
            backupJson(['success' => false, 'message' => 'Invalid backup file.'], 400);
        }

        $lastSent = (int)($_SESSION['backup_restore_otp_last_sent'] ?? 0);
        if (time() - $lastSent < 60) {
            backupJson(['success' => false, 'message' => 'Please wait before requesting another restore code.'], 429);
        }

        $otp = (string)random_int(100000, 999999);
        $_SESSION['backup_restore_otp'] = [
            'file' => $filename,
            'hash' => password_hash($otp, PASSWORD_DEFAULT),
            'expires' => time() + 300,
            'attempts' => 0,
        ];
        $_SESSION['backup_restore_otp_last_sent'] = time();

        $appEnv = strtolower($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production');
        $smtpDisabled = strtolower($_ENV['SMTP_ENABLED'] ?? getenv('SMTP_ENABLED') ?: '') === 'false';
        $to = $_SESSION['email'] ?? '';
        $sent = false;
        if (!$smtpDisabled && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $message = "A system restore was requested for backup file:\n\n{$filename}\n\nYour restore OTP is: {$otp}\n\nThis code expires in 5 minutes. If you did not request this, change your password immediately.";
            $sent = EmailService::sendCustomEmail($to, 'Security OTP: Backup Restore', $message, 'ScholarAIMS');
        }

        logBackupSecurityEvent($conn, 'BACKUP_RESTORE_OTP_SENT', "Restore OTP requested for {$filename}.");

        $response = ['success' => $sent, 'message' => $sent ? 'Restore OTP sent to your account email.' : 'Unable to send restore OTP. Check SMTP settings.'];
        if ($appEnv !== 'production' && $smtpDisabled) {
            $response['debug_otp'] = $otp;
            $response['success'] = true;
        }
        backupJson($response, $response['success'] ? 200 : 500);
    }

    // Restore System Snapshot
    if ($action === 'restore_backup' && isset($_POST['file'])) {
        header('Content-Type: application/json');
        try {
            $filename = basename($_POST['file'] ?? '');
            requireValidRestoreOtp($conn, $filename, $_POST['restore_otp'] ?? '');
            logBackupSecurityEvent($conn, 'BACKUP_RESTORE_STARTED', "Restore started for {$filename}.");
            BackupEngine::restoreBackup($filename, $conn);
            logBackupSecurityEvent($conn, 'BACKUP_RESTORE_SUCCESS', "Restore completed for {$filename}.");
            echo json_encode(['success' => true, 'message' => 'System & database restored successfully!']);
        } catch (Exception $e) {
            logBackupSecurityEvent($conn, 'BACKUP_RESTORE_FAILED', "Restore failed for " . basename($_POST['file'] ?? '') . ": " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Update Settings with Server-Side Whitelist Validation
    if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $validTimes = ['00:00', '02:00', '04:00', '06:00', '12:00', '18:00'];
        $validRetentions = [7, 14, 30, 60, 90];

        $preferred_time = in_array($_POST['preferred_time'] ?? '', $validTimes) ? $_POST['preferred_time'] : '02:00';
        $retention_daily = in_array(intval($_POST['retention_daily'] ?? 7), $validRetentions) ? intval($_POST['retention_daily']) : 7;
        $enabled = isset($_POST['enabled']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE backup_settings SET preferred_time = ?, retention_daily = ?, enabled = ? WHERE id = 1");
        $stmt->bind_param("sii", $preferred_time, $retention_daily, $enabled);
        $stmt->execute();
        $stmt->close();

        $_SESSION['backup_msg'] = "Backup configuration updated successfully.";
        if (!isset($_GET['ajax'])) {
            header("Location: system-backups");
            exit;
        }
    }
}

// Fetch fresh settings
$settings = BackupEngine::getSettings($conn);

// Auto-sync any existing local archives into DB log table
BackupEngine::syncLocalBackups($conn);

// SeekPaginator Cursor Pagination Integration
$activeTab = $_GET['tab'] ?? 'archives';
$perPage = isset($_GET['per_page']) ? max(10, min(100, intval($_GET['per_page']))) : 50;

// 1. Fetch Archives Tab
$archiveLastId = isset($_GET['archive_last_id']) ? intval($_GET['archive_last_id']) : 0;
$whereArchive = "(file_path LIKE '%.slbackup' OR (drive_file_id IS NOT NULL AND drive_file_id != ''))";
$archiveJobs = SeekPaginator::fetch($conn, 'backup_jobs', 'id', $archiveLastId, $perPage, $whereArchive, '', [], 'DESC');
$archiveLastJobId = !empty($archiveJobs) ? end($archiveJobs)['id'] : 0;
$archiveHasNext = (count($archiveJobs) === $perPage);

// 2. Fetch Audit Logs Tab
$auditLastId = isset($_GET['audit_last_id']) ? intval($_GET['audit_last_id']) : 0;
$auditJobs = SeekPaginator::fetch($conn, 'backup_jobs', 'id', $auditLastId, $perPage, '1=1', '', [], 'DESC');
$auditLastJobId = !empty($auditJobs) ? end($auditJobs)['id'] : 0;
$auditHasNext = (count($auditJobs) === $perPage);

// Storage Quota Calculation
$quotaUsed = $settings['gdrive_quota_used'] ?? 0;
$quotaTotal = $settings['gdrive_quota_total'] ?: (15 * 1024 * 1024 * 1024);
$quotaPercent = ($quotaTotal > 0) ? min(100, round(($quotaUsed / $quotaTotal) * 100, 1)) : 0;

$usedFormatted = BackupHelper::formatBytes($quotaUsed);
$totalFormatted = BackupHelper::formatBytes($quotaTotal);
$availableFormatted = BackupHelper::formatBytes(max(0, $quotaTotal - $quotaUsed));

$lastBackupTime = !empty($settings['last_backup_at']) ? date('d M Y, h:i A', strtotime($settings['last_backup_at'])) : 'Never';
$lastBackupTimestamp = !empty($settings['last_backup_at']) ? strtotime($settings['last_backup_at']) : 0;
$isRecentSuccess = ($lastBackupTimestamp > 0 && (time() - $lastBackupTimestamp) < (14 * 86400));
$isProtected = (!empty($settings['enabled']) && ($settings['last_backup_status'] === 'success') && $isRecentSuccess);
?>

<link rel="stylesheet" href="assets/css/system_backups.css?v=<?= getAssetVersion() ?>">

<script nonce="<?= CSP_NONCE ?>">
    window.BACKUP_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
</script>

<div class="container-fluid py-4">
    <?php include('views/settings/backups/backup_header.php'); ?>
    <?php include('views/settings/backups/backup_banner.php'); ?>
    <?php include('views/settings/backups/backup_cards.php'); ?>
    <?php include('views/settings/backups/backup_table.php'); ?>
    <?php include('views/settings/backups/backup_modals.php'); ?>
</div>

<script src="assets/js/system_backups.js?v=<?= getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
