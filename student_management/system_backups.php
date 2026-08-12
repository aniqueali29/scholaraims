<?php
/**
 * System Backups & Recovery Console
 * ScholarAIMS Enterprise Management (Theme Matched & Fully Responsive)
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/create_backup_schema.php');
require_once(__DIR__ . '/../includes/BackupEngine.php');
require_once(__DIR__ . '/../includes/BackupHelper.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/email_service.php');

// ACCESS CONTROL: Restricted to Institution Admins / Superadmins
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'institution_admin') {
    echo "<div class='container-fluid py-5 text-center'>
            <i class='fas fa-lock fa-3x text-danger mb-3'></i>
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
    if ($action === 'download' && isset($_GET['file']) && isset($_GET['token'])) {
        $filename = basename($_GET['file']);
        BackupHelper::downloadBackup($filename, $_GET['token']);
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

// Fetch fresh settings after action handlers execution
$settings = BackupEngine::getSettings($conn);

// Auto-sync any existing local archives into DB log table
BackupEngine::syncLocalBackups($conn);

// SeekPaginator Cursor Pagination Integration (Database Level Per-Tab Filtering)
require_once(__DIR__ . '/../includes/SeekPaginator.php');

$activeTab = $_GET['tab'] ?? 'archives';
$perPage = isset($_GET['per_page']) ? max(10, min(100, intval($_GET['per_page']))) : 50;

// 1. Fetch Archives Tab (SQL-level filtering for .slbackup files & Google Drive IDs)
$archiveLastId = isset($_GET['archive_last_id']) ? intval($_GET['archive_last_id']) : 0;
$whereArchive = "(file_path LIKE '%.slbackup' OR (drive_file_id IS NOT NULL AND drive_file_id != ''))";
$archiveJobs = SeekPaginator::fetch($conn, 'backup_jobs', 'id', $archiveLastId, $perPage, $whereArchive, '', [], 'DESC');
$archiveLastJobId = !empty($archiveJobs) ? end($archiveJobs)['id'] : 0;
$archiveHasNext = (count($archiveJobs) === $perPage);

// 2. Fetch Audit Logs Tab (SQL-level query for all job execution logs)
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

<div class="container-fluid py-4">
    <!-- Page Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">
                <i class="ti ti-database-export me-2" style="color:#4b49ac;"></i>System Backups &amp; Recovery
            </h3>
            <p class="text-muted small mb-0">Automated database snapshots, media archives, and cloud disaster recovery</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-light border d-flex align-items-center gap-2 px-4 js-open-cron-modal" style="border-radius: 10px; font-weight: 600; height: 42px; font-size: 0.875rem;">
                <i class="ti ti-clock"></i> Smart Scheduler
            </button>
            <button class="btn d-flex align-items-center gap-2 px-4 shadow-sm js-trigger-backup" style="border-radius: 10px; font-weight: 600; height: 42px; background-color: #4b49ac; border-color: #4b49ac; color:#fff; min-width: 150px; font-size: 0.875rem;">
                <i class="ti ti-player-play" id="backup-icon"></i>
                <span id="backup-btn-text">Backup Now</span>
            </button>
        </div>
    </div>

    <?php if (isset($_SESSION['backup_msg'])): ?>
        <script>
            if (typeof notifyUser === 'function') {
                notifyUser(<?= json_encode($_SESSION['backup_msg']) ?>, 'success');
            } else if (typeof window.showToast === 'function') {
                window.showToast(<?= json_encode($_SESSION['backup_msg']) ?>, 'success');
            }
        </script>
        <?php unset($_SESSION['backup_msg']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['backup_err'])): ?>
        <script>
            if (typeof notifyUser === 'function') {
                notifyUser(<?= json_encode($_SESSION['backup_err']) ?>, 'danger');
            } else if (typeof window.showToast === 'function') {
                window.showToast(<?= json_encode($_SESSION['backup_err']) ?>, 'danger');
            }
        </script>
        <?php unset($_SESSION['backup_err']); ?>
    <?php endif; ?>

    <div id="backup-alert-box"></div>

    <!-- Health Protection Banner -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 16px; background: #ffffff;">
        <div class="card-body px-4 py-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 flex-shrink-0 d-flex align-items-center justify-content-center <?= $isProtected ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>" style="width:64px;height:64px;">
                        <i class="ti <?= $isProtected ? 'ti-shield-check' : 'ti-alert-triangle' ?>" style="font-size:2rem;"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <span class="fw-bold text-dark" style="font-size:0.95rem;"><?= $isProtected ? 'System Protection Active' : 'System Protection Alert' ?></span>
                            <span class="badge rounded-pill px-3 py-1 <?= $isProtected ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>" style="font-size:0.7rem;">
                                <?= $isProtected ? '● All Systems &amp; Media Protected' : '● Action Required' ?>
                            </span>
                        </div>
                        <p class="text-muted mb-0" style="font-size:0.78rem;">Smart Backup Engine &nbsp;·&nbsp; AES-256 Encryption &nbsp;·&nbsp; SHA-256 Verification &nbsp;·&nbsp; Google Drive Sync</p>
                    </div>
                </div>
                <div class="text-md-end">
                    <div class="text-muted text-uppercase fw-semibold mb-1" style="font-size:0.68rem;letter-spacing:0.6px;">Last Successful Run</div>
                    <div class="fw-bold text-dark" style="font-size:1rem;"><?= $lastBackupTime ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Grid: Google Drive + Auto Scheduler Cards -->
    <div class="row g-4 mb-4">

        <!-- Google Drive Backup Card -->
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius:16px;">
                <div class="card-body p-4 d-flex flex-column">
                    <!-- Header -->
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="d-flex align-items-center gap-2">
                            <div class="rounded-3 d-flex align-items-center justify-content-center" style="width:50px;height:50px;background:#e8f5e9;">
                                <i class="fab fa-google-drive" style="color:#34a853;font-size:1.6rem;"></i>
                            </div>
                            <span class="fw-bold text-dark" style="font-size:0.95rem;">Google Drive Backup</span>
                        </div>
                        <?php if (!empty($settings['gdrive_connected'])): ?>
                            <span class="badge rounded-pill px-3 py-1" style="background:#e8f5e9;color:#1e7e34;font-size:0.7rem;">● Connected</span>
                        <?php else: ?>
                            <span class="badge rounded-pill px-3 py-1" style="background:#f1f5f9;color:#64748b;font-size:0.7rem;">Not Connected</span>
                        <?php endif; ?>
                    </div>

                    <!-- Body -->
                    <div class="flex-grow-1">
                        <?php if (!empty($settings['gdrive_connected'])): ?>
                            <div class="p-3 rounded-3 mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;">
                                <div class="fw-semibold text-dark mb-2" style="font-size:0.875rem;"><?= htmlspecialchars($settings['gdrive_email']) ?></div>
                                <div class="d-flex justify-content-between align-items-center mb-2" style="font-size:0.78rem;color:#64748b;">
                                    <span><?= $availableFormatted ?> available of <?= $totalFormatted ?></span>
                                    <span><?= $quotaPercent ?>% used</span>
                                </div>
                                <div class="rounded-pill overflow-hidden" style="height:5px;background:#e2e8f0;">
                                    <div class="rounded-pill" style="height:5px;width:<?= $quotaPercent ?>%;background:<?= $quotaPercent > 90 ? '#dc3545' : '#22c55e' ?>;"></div>
                                </div>
                            </div>
                        <?php else: ?>
                            <p class="text-muted mb-3" style="font-size:0.82rem;line-height:1.6;">Connect your Google Drive account to automatically mirror encrypted backup archives to the cloud with 15 GB free storage.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Footer -->
                    <?php if (!empty($settings['gdrive_connected'])): ?>
                        <div class="d-flex justify-content-between align-items-center pt-3" style="border-top:1px solid #f1f5f9;">
                            <span class="text-muted" style="font-size:0.75rem;"><i class="ti ti-lock me-1" style="color:#4b49ac;"></i>Encrypted via <code>drive.file</code> scope</span>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-light border px-3 js-open-api-config" style="border-radius:8px;font-size:0.78rem;">
                                    <i class="ti ti-key me-1"></i>API Keys
                                </button>
                                <form action="../student_management/system_backups.php?action=disconnect_gdrive" method="POST" class="d-inline js-confirm-disconnect-gdrive">
                                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                    <button type="submit" class="btn btn-sm btn-light border px-3" style="border-radius:8px;font-size:0.78rem;color:#dc3545;">Disconnect</button>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="d-flex gap-2 mt-auto pt-3" style="border-top:1px solid #f1f5f9;">
                            <a href="../student_management/system_backups.php?action=connect_gdrive" class="btn flex-grow-1 d-flex align-items-center justify-content-center gap-2" style="border-radius:10px;font-weight:600;font-size:0.85rem;background:#4b49ac;color:#fff;border:none;height:40px;">
                                <i class="fab fa-google"></i> Connect Google Drive
                            </a>
                            <button type="button" class="btn btn-light border js-open-api-config" style="border-radius:10px;" title="Configure API Credentials">
                                <i class="ti ti-key"></i>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Auto Backup Scheduler Card -->
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius:16px;">
                <div class="card-body p-4 d-flex flex-column">
                    <form action="../student_management/system_backups.php?action=save_settings" method="POST" class="d-flex flex-column h-100">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                        <!-- Header -->
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width:50px;height:50px;background:#ede7f6;">
                                    <i class="ti ti-settings" style="color:#4b49ac;font-size:1.6rem;"></i>
                                </div>
                                <span class="fw-bold text-dark" style="font-size:0.95rem;">Automatic Configuration</span>
                            </div>
                            <span class="badge rounded-pill px-3 py-1" style="background:#ede7f6;color:#4b49ac;font-size:0.7rem;">Smart Trigger Active</span>
                        </div>

                        <!-- Fields -->
                        <div class="row g-3 mb-3 flex-grow-1">
                            <div class="col-12 col-sm-6">
                                <label for="preferredTimeSelect" class="form-label fw-medium" style="font-size:0.78rem;color:#64748b;">Preferred Run Time</label>
                                <select id="preferredTimeSelect" name="preferred_time" class="form-select shadow-none" style="border-radius:10px;font-size:0.85rem;border-color:#e2e8f0;">
                                    <option value="00:00" <?= ($settings['preferred_time'] ?? '') === '00:00' ? 'selected' : '' ?>>12:00 AM (Midnight)</option>
                                    <option value="02:00" <?= ($settings['preferred_time'] ?? '') === '02:00' ? 'selected' : '' ?>>02:00 AM</option>
                                    <option value="04:00" <?= ($settings['preferred_time'] ?? '') === '04:00' ? 'selected' : '' ?>>04:00 AM</option>
                                    <option value="06:00" <?= ($settings['preferred_time'] ?? '') === '06:00' ? 'selected' : '' ?>>06:00 AM</option>
                                    <option value="12:00" <?= ($settings['preferred_time'] ?? '') === '12:00' ? 'selected' : '' ?>>12:00 PM (Noon)</option>
                                    <option value="18:00" <?= ($settings['preferred_time'] ?? '') === '18:00' ? 'selected' : '' ?>>06:00 PM (Evening)</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="retentionSelect" class="form-label fw-medium" style="font-size:0.78rem;color:#64748b;">Retention Policy</label>
                                <select id="retentionSelect" name="retention_daily" class="form-select shadow-none" style="border-radius:10px;font-size:0.85rem;border-color:#e2e8f0;">
                                    <option value="7" <?= ($settings['retention_daily'] ?? 7) == 7 ? 'selected' : '' ?>>Keep Last 7 Days</option>
                                    <option value="14" <?= ($settings['retention_daily'] ?? 7) == 14 ? 'selected' : '' ?>>Keep Last 14 Days</option>
                                    <option value="30" <?= ($settings['retention_daily'] ?? 7) == 30 ? 'selected' : '' ?>>Keep Last 30 Days</option>
                                    <option value="60" <?= ($settings['retention_daily'] ?? 7) == 60 ? 'selected' : '' ?>>Keep Last 60 Days</option>
                                    <option value="90" <?= ($settings['retention_daily'] ?? 7) == 90 ? 'selected' : '' ?>>Keep Last 90 Days</option>
                                </select>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="d-flex justify-content-between align-items-center pt-3" style="border-top:1px solid #f1f5f9;">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" name="enabled" value="1" id="autoBackupSwitch" <?= !empty($settings['enabled']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold text-dark" style="font-size:0.85rem;" for="autoBackupSwitch">Enable Auto Scheduler</label>
                            </div>
                            <button type="submit" class="btn px-4" style="border-radius:10px;background:#4b49ac;color:#fff;border:none;font-size:0.85rem;font-weight:600;height:38px;">
                                Save Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Backup Console -->
    <div class="card border-0 shadow-sm backup-console-card" style="border-radius:16px;">
        <div class="card-header bg-white py-3 px-4" style="border-radius:16px 16px 0 0;border-bottom:1px solid #f1f5f9;">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <span class="fw-bold text-dark" style="font-size:0.95rem;">Backup Console</span>
                    <ul class="nav p-1 rounded-pill gap-1" id="backupConsoleTabs" role="tablist" style="background:#f1f5f9;">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active rounded-pill fw-semibold text-nowrap" id="tab-archives" data-bs-toggle="pill" data-bs-target="#pane-archives" type="button" role="tab" style="padding:0.3rem 0.9rem;font-size:0.8rem;">
                                <i class="ti ti-archive me-1"></i>Backup Archives
                                <span class="badge rounded-pill ms-1" style="font-size:0.68rem;background:#4b49ac;color:#fff;"><?= count($archiveJobs) ?></span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link rounded-pill fw-semibold text-nowrap" id="tab-audit" data-bs-toggle="pill" data-bs-target="#pane-audit" type="button" role="tab" style="padding:0.3rem 0.9rem;font-size:0.8rem;">
                                <i class="ti ti-history me-1"></i>Execution Audit Logs
                                <span class="badge rounded-pill ms-1" style="font-size:0.68rem;background:#e2e8f0;color:#64748b;"><?= count($auditJobs) ?></span>
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center rounded-pill px-3" style="background:#f1f5f9;height:36px;min-width:200px;">
                        <i class="ti ti-search text-muted me-2" style="font-size:0.85rem;"></i>
                        <input type="text" id="logSearchInput" class="border-0 bg-transparent shadow-none w-100 js-filter-backup-logs" placeholder="Search archives &amp; logs..." aria-label="Search archives and logs" style="font-size:0.8rem;outline:none;">
                    </div>
                    <button class="btn btn-light border js-refresh-backups" style="border-radius:10px;font-size:0.8rem;height:36px;padding:0 0.9rem;">
                        <i class="ti ti-refresh me-1"></i>Refresh
                    </button>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="tab-content" id="backupConsoleTabContent">
                
                <!-- TAB 1: BACKUP ARCHIVES -->
                <div class="tab-pane fade show active" id="pane-archives" role="tabpanel">
                    <div class="table-responsive w-100 backup-table-wrap">
                        <table class="table table-hover align-middle mb-0 backup-table">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4 py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Archive Container</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Stage / Status</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">File Size</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">SHA-256 Checksum</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Cloud Status</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Timestamp</th>
                                    <th class="text-end pe-4 py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($archiveJobs)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="ti ti-box fa-3x mb-3 text-secondary opacity-50"></i>
                                            <p class="mb-0 fw-semibold">No backup archives available.</p>
                                            <small>Click "Backup Now" above to create an encrypted backup snapshot.</small>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($archiveJobs as $j): ?>
                                        <tr>
                                            <td class="ps-4 py-3 text-nowrap">
                                                <div class="d-flex align-items-center">
                                                    <div class="me-2 fs-4 text-primary">
                                                        <i class="ti ti-shield-lock"></i>
                                                    </div>
                                                    <div style="min-width: 0;">
                                                        <div class="fw-bold text-dark font-monospace text-truncate" style="font-size: 0.82rem; max-width: 220px;" title="<?= htmlspecialchars($j['file_path']) ?>">
                                                            <?= htmlspecialchars(basename($j['file_path'])) ?>
                                                        </div>
                                                        <small class="text-muted" style="font-size: 0.75rem;">Type: <?= htmlspecialchars(strtoupper($j['type'] ?? '')) ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-3 text-nowrap">
                                                <?php if ($j['status'] === 'completed'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;"><i class="ti ti-circle-check me-1"></i> Completed</span>
                                                <?php elseif ($j['status'] === 'running'): ?>
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;"><i class="ti ti-loader icon-spin me-1"></i> <?= htmlspecialchars($j['current_stage']) ?></span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger-subtle text-danger rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;">Failed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 fw-semibold text-dark text-nowrap" style="font-size: 0.82rem;">
                                                <?= $j['file_size'] > 0 ? BackupHelper::formatBytes($j['file_size']) : '—' ?>
                                            </td>
                                            <td class="py-3 font-monospace small text-muted text-nowrap" style="font-size: 0.78rem;">
                                                <?php if (!empty($j['checksum_sha256'])): ?>
                                                    <span title="<?= htmlspecialchars($j['checksum_sha256']) ?>" style="cursor: pointer;" class="js-copy-checksum" data-checksum="<?= htmlspecialchars($j['checksum_sha256'], ENT_QUOTES) ?>">
                                                        <?= htmlspecialchars(substr($j['checksum_sha256'], 0, 14)) ?>...
                                                        <i class="ti ti-copy ms-1 text-primary"></i>
                                                    </span>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 text-nowrap">
                                                <?php if (!empty($j['drive_file_id'])): ?>
                                                    <span class="badge bg-success-subtle text-success rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;"><i class="fab fa-google-drive me-1"></i> Mirrored</span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;">Local Only</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 text-muted small text-nowrap" style="font-size: 0.78rem;">
                                                <?= date('d M Y, h:i A', strtotime($j['created_at'])) ?>
                                            </td>
                                            <td class="text-end pe-4 py-3 text-nowrap" style="position: relative;">
                                                <?php if (!empty($j['file_path'])): ?>
                                                    <?php $downloadToken = hash('sha256', basename($j['file_path']) . $csrfToken . SecurityHelper::getEncryptionKey()); ?>
                                                    <div class="dropdown d-inline-block">
                                                        <button class="btn btn-sm btn-light border-0 rounded-circle p-0" 
                                                                type="button" 
                                                                data-bs-toggle="dropdown" 
                                                                data-bs-popper-config='{"strategy":"fixed"}'
                                                                aria-expanded="false" 
                                                                style="width: 32px; height: 32px; line-height: 32px; background: #f1f5f9;" 
                                                                title="Actions">
                                                            <i class="ti ti-dots-vertical text-secondary fs-5" style="vertical-align: middle;"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2" style="border-radius: 12px; font-size: 0.84rem; min-width: 175px;">
                                                            <li>
                                                                <button class="dropdown-item py-2 px-3 fw-medium text-dark d-flex align-items-center js-restore-backup"
                                                                        data-file="<?= htmlspecialchars($j['file_path'], ENT_QUOTES) ?>">
                                                                    <i class="ti ti-rotate-clockwise text-success me-2 fs-5"></i>
                                                                    Restore Snapshot
                                                                </button>
                                                            </li>
                                                            <li>
                                                                <a class="dropdown-item py-2 px-3 fw-medium text-dark d-flex align-items-center" 
                                                                   href="../student_management/system_backups.php?action=download&file=<?= urlencode($j['file_path']) ?>&token=<?= $downloadToken ?>">
                                                                    <i class="ti ti-download text-primary me-2 fs-5"></i>
                                                                    Download Archive
                                                                </a>
                                                            </li>
                                                            <li><hr class="dropdown-divider my-1 text-muted opacity-25"></li>
                                                            <li>
                                                                <button class="dropdown-item py-2 px-3 fw-medium text-danger d-flex align-items-center js-delete-backup"
                                                                        data-file="<?= htmlspecialchars($j['file_path'], ENT_QUOTES) ?>">
                                                                    <i class="ti ti-trash text-danger me-2 fs-5"></i>
                                                                    Delete Archive
                                                                </button>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <!-- Archives Pagination Footer -->
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center px-4 py-3 gap-2" style="border-top:1px solid #f1f5f9;">
                        <span class="text-muted" style="font-size:0.78rem;" id="archives-pagination-info">
                            Showing <strong><?= count($archiveJobs) ?></strong> archive entries<?= $archiveLastId > 0 ? " <span style='color:#94a3b8;'>(after ID #{$archiveLastId})</span>" : '' ?>
                        </span>
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($archiveLastId > 0): ?>
                                <a href="../student_management/system_backups.php?tab=archives&per_page=<?= $perPage ?>" class="btn btn-sm btn-light border" style="border-radius:8px;font-size:0.78rem;">
                                    <i class="ti ti-arrow-left me-1"></i>First Page
                                </a>
                            <?php endif; ?>
                            <?php if ($archiveHasNext && $archiveLastJobId > 0): ?>
                                <a href="../student_management/system_backups.php?tab=archives&archive_last_id=<?= $archiveLastJobId ?>&per_page=<?= $perPage ?>" class="btn btn-sm" style="border-radius:8px;font-size:0.78rem;background:#4b49ac;color:#fff;border:none;">
                                    Next Page <i class="ti ti-arrow-right ms-1"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: EXECUTION AUDIT LOGS -->
                <div class="tab-pane fade" id="pane-audit" role="tabpanel">
                    <div class="table-responsive w-100 backup-table-wrap">
                        <table class="table table-hover align-middle mb-0 backup-table">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4 py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Job Token / Event</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Trigger Type</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Current Stage</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Progress</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Status</th>
                                    <th class="py-3 text-muted text-uppercase text-nowrap" style="font-size: 11px; letter-spacing: 0.5px;">Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($auditJobs)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <i class="ti ti-history fa-3x mb-3 text-secondary opacity-50"></i>
                                            <p class="mb-0 fw-semibold">No audit logs available.</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($auditJobs as $a): ?>
                                        <tr>
                                            <td class="ps-4 py-3 text-nowrap">
                                                <div class="d-flex align-items-center">
                                                    <div class="me-2 fs-5 text-secondary">
                                                        <i class="ti ti-activity"></i>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold text-dark small font-monospace">
                                                            <?= htmlspecialchars($a['job_token'] ?? 'SYSTEM_EVENT') ?>
                                                        </div>
                                                        <small class="text-muted" style="font-size: 0.72rem;">
                                                            <?= !empty($a['file_path']) ? htmlspecialchars(basename($a['file_path'])) : 'System Snapshot Pipeline' ?>
                                                        </small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-3 text-nowrap">
                                                <span class="badge bg-light text-dark border rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.72rem;">
                                                    <i class="ti ti-bolt me-1 text-warning"></i><?= strtoupper(htmlspecialchars($a['type'] ?? 'daily')) ?>
                                                </span>
                                            </td>
                                            <td class="py-3 text-nowrap">
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.72rem;">
                                                    <?= htmlspecialchars($a['current_stage'] ?? 'completed') ?>
                                                </span>
                                            </td>
                                            <td class="py-3 text-nowrap" style="width: 140px;">
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="progress flex-grow-1" style="height: 6px; border-radius: 6px;">
                                                        <div class="progress-bar bg-success" style="width: <?= intval($a['progress'] ?? 100) ?>%;"></div>
                                                    </div>
                                                    <small class="fw-bold text-muted" style="font-size: 11px;"><?= intval($a['progress'] ?? 100) ?>%</small>
                                                </div>
                                            </td>
                                            <td class="py-3 text-nowrap">
                                                <?php if (($a['status'] ?? '') === 'completed'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.72rem;">
                                                        <i class="ti ti-check me-1"></i>Completed
                                                    </span>
                                                <?php elseif (($a['status'] ?? '') === 'failed'): ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.72rem;">
                                                        <i class="ti ti-alert-triangle me-1"></i>Failed
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill" style="padding: 0.25rem 0.6rem; font-size: 0.72rem;">
                                                        <i class="ti ti-loader icon-spin me-1"></i>In Progress
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 text-muted small text-nowrap" style="font-size: 0.75rem;">
                                                <?= date('d M Y, h:i A', strtotime($a['created_at'])) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <!-- Audit Logs Pagination Footer -->
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center p-3 border-top bg-light-subtle gap-2">
                        <div class="small text-muted" id="audit-pagination-info">
                            Showing <strong><?= count($auditJobs) ?></strong> audit log entries <?= $auditLastId > 0 ? "(after ID #{$auditLastId})" : "" ?>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($auditLastId > 0): ?>
                                <a href="../student_management/system_backups.php?tab=audit&per_page=<?= $perPage ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3" style="font-size: 0.78rem;">
                                    <i class="ti ti-arrow-left me-1"></i> First Page
                                </a>
                            <?php endif; ?>
                            <?php if ($auditHasNext && $auditLastJobId > 0): ?>
                                <a href="../student_management/system_backups.php?tab=audit&audit_last_id=<?= $auditLastJobId ?>&per_page=<?= $perPage ?>" class="btn btn-sm btn-primary rounded-pill px-3" style="font-size: 0.78rem; background-color: #4b49ac; border-color: #4b49ac;">
                                    Next Page <i class="ti ti-arrow-right ms-1"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
function notifyUser(msg, type = 'info') {
    if (typeof window.showToast === 'function') {
        window.showToast(msg, type);
    } else {
        const toastBg = type === 'success' ? '#10b981' : (type === 'danger' || type === 'error' ? '#ef4444' : '#3b82f6');
        const alertDiv = document.createElement('div');
        alertDiv.style.cssText = `position: fixed; bottom: 20px; right: 20px; z-index: 99999; background: ${toastBg}; color: #fff; padding: 12px 20px; border-radius: 12px; font-size: 14px; font-weight: 600; box-shadow: 0 10px 25px rgba(0,0,0,0.15); transition: all 0.3s ease;`;
        alertDiv.innerText = msg;
        document.body.appendChild(alertDiv);
        setTimeout(() => { alertDiv.remove(); }, 4000);
    }
}

function copyChecksum(hash) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(hash).then(() => {
            notifyUser('SHA-256 Checksum copied to clipboard!', 'success');
        });
    } else {
        const input = document.createElement('input');
        input.value = hash;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        document.body.removeChild(input);
        notifyUser('SHA-256 Checksum copied to clipboard!', 'success');
    }
}

function filterBackupLogs() {
    const query = (document.getElementById('logSearchInput')?.value || '').toLowerCase().trim();
    ['archives', 'audit'].forEach(tabKey => {
        const pane = document.getElementById('pane-' + tabKey);
        if (!pane) return;
        const rows = Array.from(pane.querySelectorAll('tbody tr'));
        rows.forEach(r => {
            if (r.children.length === 1 && r.children[0].hasAttribute('colspan')) return;
            if (!query) {
                r.style.display = '';
            } else {
                r.style.display = r.innerText.toLowerCase().includes(query) ? '' : 'none';
            }
        });
    });
}

function triggerInstantBackup(btn) {
    const modalEl = document.getElementById('instantBackupProgressModal');
    let bsModal = null;
    if (modalEl) {
        bsModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: false });
        document.getElementById('backup-progress-bar').style.width = '15%';
        document.getElementById('backup-stage-percent').innerText = '15%';
        document.getElementById('backup-stage-label').innerText = 'Dumping Database Schema & Records...';
        document.getElementById('backup-modal-close-btn').disabled = true;
        bsModal.show();
    } else {
        btn.disabled = true;
        document.getElementById('backup-icon').className = 'ti ti-loader icon-spin';
        document.getElementById('backup-btn-text').innerText = 'Encrypting & Packaging...';
    }

    let currentPct = 15;
    const stageTimer = setInterval(() => {
        if (!modalEl) return;
        if (currentPct < 45) {
            currentPct += 5;
            document.getElementById('backup-progress-bar').style.width = currentPct + '%';
            document.getElementById('backup-stage-percent').innerText = currentPct + '%';
            if (currentPct >= 40) {
                document.getElementById('backup-stage-label').innerText = 'Compressing & Generating Manifest...';
            }
        } else if (currentPct < 85) {
            currentPct += 4;
            document.getElementById('backup-progress-bar').style.width = currentPct + '%';
            document.getElementById('backup-stage-percent').innerText = currentPct + '%';
            if (currentPct >= 70) {
                document.getElementById('backup-stage-label').innerText = 'Authenticating HMAC & Encrypting AES-256...';
            }
        }
    }, 150);

    const formData = new FormData();
    formData.append('csrf_token', '<?= $csrfToken ?>');

    fetch('../student_management/system_backups.php?action=run_backup', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        clearInterval(stageTimer);
        btn.disabled = false;
        document.getElementById('backup-icon').className = 'ti ti-player-play';
        document.getElementById('backup-btn-text').innerText = 'Backup Now';

        if (data.success) {
            if (modalEl) {
                document.getElementById('backup-progress-bar').style.width = '100%';
                document.getElementById('backup-progress-bar').className = 'progress-bar bg-success';
                document.getElementById('backup-stage-percent').innerText = '100%';
                document.getElementById('backup-stage-label').innerText = 'Backup Created & Encrypted Successfully!';
                document.getElementById('backup-main-icon').className = 'ti ti-circle-check-filled fa-2x text-success';
            }
            notifyUser(`Backup created successfully! Archive: ${data.file}`, 'success');
            setTimeout(() => {
                if (bsModal) bsModal.hide();
                loadModule('system-backups', document.querySelector('.sidebar-link.active'));
            }, 1200);
        } else {
            if (modalEl) {
                document.getElementById('backup-progress-bar').style.width = '100%';
                document.getElementById('backup-progress-bar').className = 'progress-bar bg-danger';
                document.getElementById('backup-stage-percent').innerText = 'Failed';
                document.getElementById('backup-stage-label').innerText = data.message || 'Backup execution failed.';
                const closeBtn = document.getElementById('backup-modal-close-btn');
                closeBtn.disabled = false;
                closeBtn.innerText = 'Close';
                closeBtn.className = 'btn btn-danger rounded-pill px-4';
            }
            notifyUser(data.message || 'Backup execution failed.', 'danger');
        }
    })
    .catch(err => {
        clearInterval(stageTimer);
        btn.disabled = false;
        document.getElementById('backup-icon').className = 'ti ti-player-play';
        document.getElementById('backup-btn-text').innerText = 'Backup Now';
        notifyUser('Backup execution error.', 'danger');
    });
}

function confirmDeleteBackup(filename) {
    const doDelete = function() {
        const formData = new FormData();
        formData.append('file', filename);
        formData.append('csrf_token', '<?= $csrfToken ?>');

        fetch('../student_management/system_backups.php?action=delete_backup', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notifyUser('Backup archive deleted successfully.', 'success');
                loadModule('system-backups', document.querySelector('.sidebar-link.active'));
            } else {
                notifyUser(data.message || 'Failed to delete backup file.', 'danger');
            }
        });
    };

    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm('Delete Backup Archive', `Are you sure you want to permanently delete backup archive "${filename}"?`, doDelete);
    } else if (confirm(`Are you sure you want to permanently delete backup archive "${filename}"?`)) {
        doDelete();
    }
}

function confirmRestoreBackup(filename) {
    const doRestore = function(restoreOtp) {
        const modalEl = document.getElementById('restoreProgressModal');
        if (!modalEl) return;
        
        const bsModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: false });
        
        // Reset Modal UI Elements
        document.getElementById('restore-target-file').innerText = filename;
        const mainIcon = document.getElementById('restore-main-icon');
        const progressBar = document.getElementById('restore-progress-bar');
        const stageLabel = document.getElementById('restore-stage-label');
        const stagePercent = document.getElementById('restore-stage-percent');
        const closeBtn = document.getElementById('restore-modal-close-btn');

        mainIcon.className = 'ti ti-rotate-clockwise icon-spin fa-2x text-primary';
        progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-primary';
        progressBar.style.width = '15%';
        stageLabel.className = 'fw-bold text-dark small';
        stageLabel.innerText = 'Initializing System Recovery...';
        stagePercent.innerText = '15%';
        closeBtn.disabled = true;
        closeBtn.innerText = 'Processing...';

        // Reset Steps
        const steps = ['archive', 'decrypt', 'db', 'files'];
        steps.forEach(s => {
            const icon = document.getElementById(`step-icon-${s}`);
            const text = document.getElementById(`step-text-${s}`);
            if (icon) icon.className = 'ti ti-circle-dashed me-2 fs-5 text-muted';
            if (text) text.className = 'small text-muted';
        });

        // Step 1 Active
        document.getElementById('step-icon-archive').className = 'ti ti-circle-dot me-2 fs-5 text-primary icon-spin';
        document.getElementById('step-text-archive').className = 'small fw-bold text-dark';

        bsModal.show();

        let currentPct = 15;
        const stageTimer = setInterval(() => {
            if (currentPct < 40) {
                currentPct += 5;
                progressBar.style.width = currentPct + '%';
                stagePercent.innerText = currentPct + '%';
                if (currentPct >= 35) {
                    stageLabel.innerText = 'Checking local storage & Google Drive mirror...';
                    document.getElementById('step-icon-archive').className = 'ti ti-circle-check-filled me-2 fs-5 text-success';
                    document.getElementById('step-text-archive').className = 'small text-success fw-semibold';
                    document.getElementById('step-icon-decrypt').className = 'ti ti-circle-dot me-2 fs-5 text-primary icon-spin';
                    document.getElementById('step-text-decrypt').className = 'small fw-bold text-dark';
                }
            } else if (currentPct < 75) {
                currentPct += 3;
                progressBar.style.width = currentPct + '%';
                stagePercent.innerText = currentPct + '%';
                if (currentPct >= 60) {
                    stageLabel.innerText = 'Decrypting AES-256 HMAC container...';
                    document.getElementById('step-icon-decrypt').className = 'ti ti-circle-check-filled me-2 fs-5 text-success';
                    document.getElementById('step-text-decrypt').className = 'small text-success fw-semibold';
                    document.getElementById('step-icon-db').className = 'ti ti-circle-dot me-2 fs-5 text-primary icon-spin';
                    document.getElementById('step-text-db').className = 'small fw-bold text-dark';
                }
            } else if (currentPct < 90) {
                currentPct += 1;
                progressBar.style.width = currentPct + '%';
                stagePercent.innerText = currentPct + '%';
                if (currentPct >= 80) {
                    stageLabel.innerText = 'Restoring database tables & system state...';
                }
            }
        }, 150);

        const formData = new FormData();
        formData.append('file', filename);
        formData.append('restore_otp', restoreOtp);
        formData.append('csrf_token', '<?= $csrfToken ?>');

        fetch('../student_management/system_backups.php?action=restore_backup', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            clearInterval(stageTimer);
            if (data.success) {
                progressBar.style.width = '100%';
                progressBar.className = 'progress-bar bg-success';
                stagePercent.innerText = '100%';
                stageLabel.className = 'fw-bold text-success small';
                stageLabel.innerText = 'System & Database Restored Successfully!';
                mainIcon.className = 'ti ti-circle-check-filled fa-2x text-success';

                steps.forEach(s => {
                    const icon = document.getElementById(`step-icon-${s}`);
                    const text = document.getElementById(`step-text-${s}`);
                    if (icon) icon.className = 'ti ti-circle-check-filled me-2 fs-5 text-success';
                    if (text) text.className = 'small text-success fw-semibold';
                });

                notifyUser('System & Database restored successfully!', 'success');

                setTimeout(() => { location.reload(); }, 1400);
            } else {
                progressBar.style.width = '100%';
                progressBar.className = 'progress-bar bg-danger';
                stagePercent.innerText = 'Failed';
                stageLabel.className = 'fw-bold text-danger small';
                stageLabel.innerText = data.message || 'System restore failed.';
                mainIcon.className = 'ti ti-circle-x-filled fa-2x text-danger';

                closeBtn.disabled = false;
                closeBtn.innerText = 'Close';
                closeBtn.className = 'btn btn-danger rounded-pill px-4';

                notifyUser(data.message || 'Restore failed.', 'danger');
            }
        })
        .catch(err => {
            clearInterval(stageTimer);
            progressBar.style.width = '100%';
            progressBar.className = 'progress-bar bg-danger';
            stagePercent.innerText = 'Error';
            stageLabel.className = 'fw-bold text-danger small';
            stageLabel.innerText = 'Network error during system restore.';
            mainIcon.className = 'ti ti-circle-x-filled fa-2x text-danger';

            closeBtn.disabled = false;
            closeBtn.innerText = 'Close';
            closeBtn.className = 'btn btn-danger rounded-pill px-4';
        });
    };

    const requestOtpThenRestore = function() {
        const formData = new FormData();
        formData.append('file', filename);
        formData.append('csrf_token', '<?= $csrfToken ?>');

        fetch('../student_management/system_backups.php?action=send_restore_otp', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                notifyUser(data.message || 'Unable to send restore OTP.', 'danger');
                return;
            }

            const helper = data.debug_otp ? `\n\nDevelopment OTP: ${data.debug_otp}` : '';
            const otp = prompt((data.message || 'Restore OTP sent to your account email.') + helper + '\n\nEnter the 6-digit restore OTP to continue:');
            if (!otp) return;

            doRestore(String(otp).trim());
        })
        .catch(() => {
            notifyUser('Unable to request restore OTP.', 'danger');
        });
    };

    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm('Restore System Snapshot', `Warning: Restoring "${filename}" will overwrite current database records and uploads with this backup snapshot. Continue?`, requestOtpThenRestore);
    } else if (confirm(`Restore system snapshot from "${filename}"?`)) {
        requestOtpThenRestore();
    }
}

function openCronModal() {
    const modalEl = document.getElementById('smartSchedulerInfoModal');
    if (modalEl) {
        const bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
    }
}

function openApiConfigModal() {
    const modalEl = document.getElementById('gdriveApiModal');
    if (modalEl) {
        const bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
    }
}

document.addEventListener('click', function(e) {
    if (e.target.closest('.js-open-cron-modal')) {
        openCronModal();
        return;
    }

    const backupButton = e.target.closest('.js-trigger-backup');
    if (backupButton) {
        triggerInstantBackup(backupButton);
        return;
    }

    if (e.target.closest('.js-open-api-config')) {
        openApiConfigModal();
        return;
    }

    if (e.target.closest('.js-refresh-backups')) {
        loadModule('system-backups', document.querySelector('.sidebar-link.active'));
        return;
    }

    const checksum = e.target.closest('.js-copy-checksum');
    if (checksum) {
        copyChecksum(checksum.dataset.checksum);
        return;
    }

    const restore = e.target.closest('.js-restore-backup');
    if (restore) {
        confirmRestoreBackup(restore.dataset.file);
        return;
    }

    const deleteBackup = e.target.closest('.js-delete-backup');
    if (deleteBackup) {
        confirmDeleteBackup(deleteBackup.dataset.file);
    }
});

document.addEventListener('input', function(e) {
    if (e.target.closest('.js-filter-backup-logs')) filterBackupLogs();
});

document.addEventListener('submit', function(e) {
    if (!e.target.closest('.js-confirm-disconnect-gdrive')) return;
    if (!confirm('Disconnect Google Drive?')) e.preventDefault();
});
</script>

<!-- Google Drive API Credentials Modal -->
<div class="modal fade" id="gdriveApiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="ti ti-key text-primary me-2"></i>Google Drive API Credentials</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="../student_management/system_backups.php?action=save_gdrive_credentials" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="modal-body py-3">
                    <p class="text-muted small mb-3">If hosting ScholarAIMS on a custom domain, enter your institution's Google OAuth Client ID & Secret from Google Cloud Console.</p>
                    <div class="mb-3">
                        <label for="gdriveClientIdInput" class="form-label small fw-bold text-dark">Google Client ID</label>
                        <input id="gdriveClientIdInput" type="text" name="gdrive_client_id" class="form-control rounded-3" placeholder="xxxxxx.apps.googleusercontent.com" value="<?= htmlspecialchars($settings['gdrive_client_id'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="gdriveClientSecretInput" class="form-label small fw-bold text-dark">Google Client Secret</label>
                        <input id="gdriveClientSecretInput" type="password" name="gdrive_client_secret" class="form-control rounded-3" placeholder="Enter Client Secret" value="">
                        <small class="text-muted" style="font-size: 11px;">Leave empty to keep existing encrypted secret.</small>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4" style="background-color: #4b49ac; border-color: #4b49ac;">Save API Keys</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Enterprise System Restore Progress Modal -->
<div class="modal fade" id="restoreProgressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 bg-light py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center mb-0">
                    <i class="ti ti-rotate-clockwise text-primary me-2 fs-4"></i>
                    <span>System Recovery Console</span>
                </h5>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center mb-3 bg-primary-subtle text-primary rounded-circle" style="width: 64px; height: 64px;">
                        <i class="ti ti-rotate-clockwise icon-spin fa-2x text-primary" id="restore-main-icon"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">Restoring System Snapshot</h6>
                    <small class="text-muted font-monospace" id="restore-target-file">scholaraims-backup.slbackup</small>
                </div>

                <!-- Progress Bar Container -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark small" id="restore-stage-label">Initializing System Recovery...</span>
                        <span class="fw-bold text-primary small" id="restore-stage-percent">15%</span>
                    </div>
                    <div class="progress" style="height: 10px; border-radius: 10px; background-color: #e2e8f0;">
                        <div id="restore-progress-bar" 
                             class="progress-bar progress-bar-striped progress-bar-animated bg-primary" 
                             role="progressbar" 
                             style="width: 15%; transition: width 0.3s ease; border-radius: 10px;">
                        </div>
                    </div>
                </div>

                <!-- Modern Step Checklist -->
                <div class="bg-light rounded-3 p-3" style="border: 1px solid #e2e8f0;">
                    <div class="d-flex align-items-center mb-2" id="step-row-archive">
                        <i class="ti ti-circle-dot me-2 fs-5 text-primary icon-spin" id="step-icon-archive"></i>
                        <span class="small fw-bold text-dark" id="step-text-archive">Checking archive & cloud mirror</span>
                    </div>
                    <div class="d-flex align-items-center mb-2" id="step-row-decrypt">
                        <i class="ti ti-circle-dashed me-2 fs-5 text-muted" id="step-icon-decrypt"></i>
                        <span class="small text-muted" id="step-text-decrypt">Authenticating HMAC & decrypting container</span>
                    </div>
                    <div class="d-flex align-items-center mb-2" id="step-row-db">
                        <i class="ti ti-circle-dashed me-2 fs-5 text-muted" id="step-icon-db"></i>
                        <span class="small text-muted" id="step-text-db">Restoring database & schema tables</span>
                    </div>
                    <div class="d-flex align-items-center" id="step-row-files">
                        <i class="ti ti-circle-dashed me-2 fs-5 text-muted" id="step-icon-files"></i>
                        <span class="small text-muted" id="step-text-files">Restoring uploads & system state</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-3 px-4 d-flex justify-content-between align-items-center">
                <small class="text-muted"><i class="ti ti-lock me-1"></i>Do not refresh or close browser</small>
                <button type="button" class="btn btn-secondary rounded-pill px-4" id="restore-modal-close-btn" data-bs-dismiss="modal" disabled>Processing...</button>
            </div>
        </div>
    </div>
</div>

<!-- Instant Backup Progress Modal -->
<div class="modal fade" id="instantBackupProgressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 bg-light py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center mb-0">
                    <i class="ti ti-shield-lock text-primary me-2 fs-4"></i>
                    <span>Backup Pipeline Console</span>
                </h5>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="d-inline-flex align-items-center justify-content-center mb-3 bg-primary-subtle text-primary rounded-circle" style="width: 64px; height: 64px;">
                    <i class="ti ti-player-play icon-spin fa-2x text-primary" id="backup-main-icon"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">Creating Encrypted System Snapshot</h6>
                <small class="text-muted font-monospace mb-4 d-block">Generating AES-256 HMAC Encrypted Archive</small>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark small" id="backup-stage-label">Dumping Database Schema & Records...</span>
                        <span class="fw-bold text-primary small" id="backup-stage-percent">15%</span>
                    </div>
                    <div class="progress" style="height: 10px; border-radius: 10px; background-color: #e2e8f0;">
                        <div id="backup-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 15%; transition: width 0.3s ease; border-radius: 10px;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-3 px-4 d-flex justify-content-between align-items-center">
                <small class="text-muted"><i class="ti ti-shield-check me-1"></i>SHA-256 Verification Enforced</small>
                <button type="button" class="btn btn-secondary rounded-pill px-4" id="backup-modal-close-btn" data-bs-dismiss="modal" disabled>Processing...</button>
            </div>
        </div>
    </div>
</div>

<!-- Smart Scheduler Info Modal -->
<div class="modal fade" id="smartSchedulerInfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="ti ti-clock text-primary me-2"></i>Smart Trigger Engine Configuration</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <h6 class="fw-bold text-dark mb-1"><i class="ti ti-bolt text-warning me-2"></i>Automated Backup Triggering</h6>
                    <p class="text-muted small mb-0">ScholarAIMS Smart Scheduler automatically triggers database and system uploads when your designated Preferred Run Time passes. Server crontabs are fully supported but not required for active operations.</p>
                </div>
                <ul class="list-group list-group-flush border-0 small">
                    <li class="list-group-item border-0 px-0 d-flex align-items-center"><i class="ti ti-check text-success me-2 fs-5"></i>Automated Retention Policy Enforcement</li>
                    <li class="list-group-item border-0 px-0 d-flex align-items-center"><i class="ti ti-check text-success me-2 fs-5"></i>Google Drive Auto-Mirroring on Connection</li>
                    <li class="list-group-item border-0 px-0 d-flex align-items-center"><i class="ti ti-check text-success me-2 fs-5"></i>HMAC-SHA256 Encrypted Container Verification</li>
                </ul>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-dismiss="modal">Got It</button>
            </div>
        </div>
    </div>
</div>

<style>
.bg-primary-subtle { background-color: #f1f0ff !important; color: #4b49ac !important; }
.bg-success-subtle { background-color: #e8fbed !important; color: #166534 !important; }
.bg-danger-subtle { background-color: #fef2f2 !important; color: #991b1b !important; }
.bg-warning-subtle { background-color: #fffbeb !important; color: #92400e !important; }
.bg-light-subtle { background-color: #f8fafc !important; }
.text-primary { color: #4b49ac !important; }
.btn-primary { background-color: #4b49ac; border-color: #4b49ac; }
.btn-primary:hover { background-color: #3f3e91; border-color: #3f3e91; }
.backup-console-card { overflow: hidden; max-width: 100%; }
.backup-table-wrap {
    overflow-x: auto !important;
    overflow-y: visible;
    -webkit-overflow-scrolling: touch;
}
.backup-table { min-width: 980px; }
.backup-table th,
.backup-table td { vertical-align: middle; }
.icon-spin { animation: icon-spin-anim 1s linear infinite; }
@keyframes icon-spin-anim { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>
