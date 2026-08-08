<?php
/**
 * System Backups & Recovery Console
 * ScholarAIMS Enterprise Management (Smart Backup Engine & Google Drive Sync)
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/create_backup_schema.php');
require_once(__DIR__ . '/../includes/BackupEngine.php');
require_once(__DIR__ . '/../includes/BackupHelper.php');
require_once(__DIR__ . '/../includes/GoogleDriveAdapter.php');

// ACCESS CONTROL: Restricted to Institution Admins / Superadmins
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'institution_admin') {
    echo "<div class='container-fluid py-5 text-center'>
            <i class='fas fa-lock fa-3x text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only System Administrators can manage database and system backups.</p>
          </div>";
    exit;
}

$settings = BackupEngine::getSettings($conn);

// -------------------------------------------------------------
// ACTION HANDLERS
// -------------------------------------------------------------
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    // Google Drive Connect Redirect
    if ($action === 'connect_gdrive') {
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $redirectUri = $protocol . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?') . '?action=gdrive_callback';
        header("Location: " . GoogleDriveAdapter::getAuthUrl($redirectUri));
        exit;
    }

    // Google Drive Callback
    if ($action === 'gdrive_callback' && isset($_GET['code'])) {
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $redirectUri = $protocol . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?') . '?action=gdrive_callback';
        try {
            GoogleDriveAdapter::handleCallback($_GET['code'], $redirectUri, $conn);
            $_SESSION['backup_msg'] = "Google Drive successfully connected!";
        } catch (Exception $e) {
            $_SESSION['backup_err'] = "Google Drive Connection Failed: " . $e->getMessage();
        }
        header("Location: index.php?module=../student_management/system_backups.php");
        exit;
    }

    // Disconnect Google Drive
    if ($action === 'disconnect_gdrive') {
        GoogleDriveAdapter::disconnect($conn);
        $_SESSION['backup_msg'] = "Google Drive disconnected.";
        header("Location: index.php?module=../student_management/system_backups.php");
        exit;
    }

    // Run Backup Instant
    if ($action === 'run_backup') {
        header('Content-Type: application/json');
        $jobToken = bin2hex(random_bytes(16));
        $res = BackupEngine::executeJob($jobToken, $conn, true);
        echo json_encode($res);
        exit;
    }

    // Update Settings
    if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $preferred_time = $_POST['preferred_time'] ?? '02:00';
        $retention_daily = intval($_POST['retention_daily'] ?? 7);
        $enabled = isset($_POST['enabled']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE backup_settings SET preferred_time = ?, retention_daily = ?, enabled = ? WHERE id = 1");
        $stmt->bind_param("sii", $preferred_time, $retention_daily, $enabled);
        $stmt->execute();
        $stmt->close();

        $_SESSION['backup_msg'] = "Backup settings updated successfully.";
        header("Location: index.php?module=../student_management/system_backups.php");
        exit;
    }
}

// Fetch Recent Jobs
$jobs = [];
$res = $conn->query("SELECT * FROM backup_jobs ORDER BY created_at DESC LIMIT 20");
if ($res) {
    while ($row = $res->fetch_assoc()) $jobs[] = $row;
}

// Storage Quota Calculation
$quotaUsed = $settings['gdrive_quota_used'] ?? 0;
$quotaTotal = $settings['gdrive_quota_total'] ?: (15 * 1024 * 1024 * 1024);
$quotaPercent = ($quotaTotal > 0) ? min(100, round(($quotaUsed / $quotaTotal) * 100, 1)) : 0;

$usedFormatted = BackupHelper::formatBytes($quotaUsed);
$totalFormatted = BackupHelper::formatBytes($quotaTotal);
$availableFormatted = BackupHelper::formatBytes(max(0, $quotaTotal - $quotaUsed));

$lastBackupTime = !empty($settings['last_backup_at']) ? date('d M Y, h:i A', strtotime($settings['last_backup_at'])) : 'Never';
$isProtected = ($settings['last_backup_status'] === 'success');
?>

<div class="container-fluid py-4">
    <!-- Header & Health Status Banner -->
    <div class="card border-0 shadow-sm mb-4 overflow-hidden" style="border-radius: 20px; background: linear-gradient(135deg, #1e293b, #0f172a);">
        <div class="card-body p-4 text-white">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-3 rounded-circle <?= $isProtected ? 'bg-success' : 'bg-warning' ?> text-white shadow">
                        <i class="fas <?= $isProtected ? 'fa-shield-alt' : 'fa-exclamation-triangle' ?> fs-3"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h3 class="fw-bold mb-0 text-white">System Backups & Recovery</h3>
                            <span class="badge <?= $isProtected ? 'bg-success' : 'bg-warning text-dark' ?> rounded-pill px-3 py-1 fw-bold fs-xs">
                                <?= $isProtected ? '● System Protected' : '● Needs Attention' ?>
                            </span>
                        </div>
                        <p class="text-white-50 small mb-0 mt-1">Smart Engine • AES-256 Encryption • SHA-256 Verification • Google Drive Cloud Sync</p>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button onclick="openCronModal()" class="btn btn-outline-light d-flex align-items-center gap-2 px-3" style="border-radius: 10px; font-weight: 600;">
                        <i class="fas fa-clock"></i>
                        <span>Smart Scheduler</span>
                    </button>
                    <button onclick="triggerInstantBackup(this)" class="btn btn-primary d-flex align-items-center gap-2 px-4 shadow-sm" style="border-radius: 10px; font-weight: 600; min-width: 180px; background: #6366f1; border-color: #6366f1;">
                        <i class="fas fa-play" id="backup-icon"></i>
                        <span id="backup-btn-text">Backup Now</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($_SESSION['backup_msg'])): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 mb-4" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($_SESSION['backup_msg']); unset($_SESSION['backup_msg']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div id="backup-alert-box"></div>

    <div class="row g-4 mb-4">
        <!-- 1. Google Drive Cloud Card -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 18px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fab fa-google-drive text-success fs-3"></i>
                            <h5 class="fw-bold mb-0 text-dark">Google Drive Backup</h5>
                        </div>
                        <?php if (!empty($settings['gdrive_connected'])): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 rounded-pill">
                                <i class="fas fa-circle me-1" style="font-size:8px;"></i> Connected
                            </span>
                        <?php else: ?>
                            <span class="badge bg-secondary-subtle text-secondary px-3 rounded-pill">
                                Disconnected
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($settings['gdrive_connected'])): ?>
                        <div class="p-3 bg-light rounded-3 mb-3">
                            <div class="fw-bold text-dark mb-1"><?= htmlspecialchars($settings['gdrive_email']) ?></div>
                            <div class="d-flex justify-content-between align-items-center small text-muted mb-2">
                                <span><?= $availableFormatted ?> available of <?= $totalFormatted ?></span>
                                <span><?= $quotaPercent ?>% used</span>
                            </div>
                            <div class="progress" style="height: 6px; border-radius: 10px;">
                                <div class="progress-bar bg-success" style="width: <?= $quotaPercent ?>%;"></div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="text-muted"><i class="fas fa-shield-alt text-primary me-1"></i>Encrypted OAuth Token via Scope <code>drive.file</code></small>
                            <a href="../student_management/system_backups.php?action=disconnect_gdrive" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="return confirm('Disconnect Google Drive?')">
                                Disconnect
                            </a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-3">Connect your Google account to automatically mirror encrypted backup archives (`.slbackup`) to Google Drive with 15 GB Free Storage.</p>
                        <a href="../student_management/system_backups.php?action=connect_gdrive" class="btn btn-outline-primary d-flex align-items-center justify-content-center gap-2 w-100 py-2" style="border-radius: 10px; font-weight: 600;">
                            <i class="fab fa-google"></i> Connect Google Drive Account
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- 2. Smart Scheduler & Settings Card -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 18px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-cog text-primary fs-4"></i>
                            <h5 class="fw-bold mb-0 text-dark">Automatic Backups Configuration</h5>
                        </div>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 rounded-pill">
                            Smart Trigger Active
                        </span>
                    </div>

                    <form action="../student_management/system_backups.php?action=save_settings" method="POST">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">Preferred Run Time</label>
                                <select name="preferred_time" class="form-select rounded-3">
                                    <option value="02:00" <?= $settings['preferred_time'] === '02:00' ? 'selected' : '' ?>>02:00 AM (Recommended)</option>
                                    <option value="04:00" <?= $settings['preferred_time'] === '04:00' ? 'selected' : '' ?>>04:00 AM</option>
                                    <option value="12:00" <?= $settings['preferred_time'] === '12:00' ? 'selected' : '' ?>>12:00 PM (Noon)</option>
                                    <option value="20:00" <?= $settings['preferred_time'] === '20:00' ? 'selected' : '' ?>>08:00 PM</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted">Retention Policy</label>
                                <select name="retention_daily" class="form-select rounded-3">
                                    <option value="7" <?= $settings['retention_daily'] == 7 ? 'selected' : '' ?>>Keep Last 7 Days</option>
                                    <option value="14" <?= $settings['retention_daily'] == 14 ? 'selected' : '' ?>>Keep Last 14 Days</option>
                                    <option value="30" <?= $settings['retention_daily'] == 30 ? 'selected' : '' ?>>Keep Last 30 Days</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center pt-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="enabled" id="enabledSwitch" <?= $settings['enabled'] ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-bold text-dark" for="enabledSwitch">Enable Auto Scheduler</label>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4">Save Settings</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- History Table -->
    <div class="card border-0 shadow-sm" style="border-radius: 18px;">
        <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0 text-dark">Backup History & Job Audit Logs</h5>
            <button onclick="loadModule('../student_management/system_backups.php', this)" class="btn btn-light btn-sm rounded-pill px-3">
                <i class="fas fa-sync-alt me-1"></i> Refresh History
            </button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4 py-3">Archive Container</th>
                            <th class="py-3">Stage / Status</th>
                            <th class="py-3">File Size</th>
                            <th class="py-3">SHA-256 Checksum</th>
                            <th class="py-3">Cloud Status</th>
                            <th class="py-3">Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($jobs)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fas fa-box-open fa-3x mb-3 text-secondary opacity-50"></i>
                                    <p class="mb-0 fw-semibold">No backup logs available.</p>
                                    <small>Click "Backup Now" above to run an instant backup snapshot.</small>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($jobs as $j): ?>
                                <tr>
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center">
                                            <div class="me-3 fs-4 text-primary">
                                                <i class="fas fa-shield-alt"></i>
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark font-monospace" style="font-size: 0.88rem;">
                                                    <?= htmlspecialchars($j['file_path'] ?: 'Initializing Archive...') ?>
                                                </div>
                                                <small class="text-muted">Type: <?= strtoupper($j['type']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <?php if ($j['status'] === 'completed'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 rounded-pill"><i class="fas fa-check-circle me-1"></i> Completed</span>
                                        <?php elseif ($j['status'] === 'running'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 rounded-pill"><i class="fas fa-spinner fa-spin me-1"></i> <?= htmlspecialchars($j['current_stage']) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger px-3 rounded-pill">Failed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 fw-semibold text-dark">
                                        <?= $j['file_size'] > 0 ? BackupHelper::formatBytes($j['file_size']) : '—' ?>
                                    </td>
                                    <td class="py-3 font-monospace small text-muted">
                                        <?= !empty($j['checksum_sha256']) ? substr($j['checksum_sha256'], 0, 16) . '...' : '—' ?>
                                    </td>
                                    <td class="py-3">
                                        <?php if (!empty($j['drive_file_id'])): ?>
                                            <span class="badge bg-success-subtle text-success rounded-pill px-3"><i class="fab fa-google-drive me-1"></i> Mirrored</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill px-3">Local Only</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 text-muted small">
                                        <?= date('d M Y, h:i A', strtotime($j['created_at'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function triggerInstantBackup(btn) {
    const icon = document.getElementById('backup-icon');
    const btnText = document.getElementById('backup-btn-text');
    const alertBox = document.getElementById('backup-alert-box');

    btn.disabled = true;
    icon.className = 'fas fa-spinner fa-spin';
    btnText.innerText = 'Encrypting & Packaging...';

    fetch('../student_management/system_backups.php?action=run_backup')
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            icon.className = 'fas fa-play';
            btnText.innerText = 'Backup Now';

            if (data.success) {
                alertBox.innerHTML = `<div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i> Backup created successfully! File: <strong>${data.file}</strong> (SHA-256 Verified)
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>`;
                setTimeout(() => {
                    loadModule('../student_management/system_backups.php', document.querySelector('.sidebar-link.active'));
                }, 1000);
            } else {
                alertBox.innerHTML = `<div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i> Backup execution failed.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>`;
            }
        })
        .catch(err => {
            btn.disabled = false;
            icon.className = 'fas fa-play';
            btnText.innerText = 'Backup Now';
            alertBox.innerHTML = `<div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i> Backup execution error.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>`;
        });
}

function openCronModal() {
    alert("Smart Scheduler is active. Backups execute automatically when preferred time passes without requiring manual server crontabs.");
}
</script>

<style>
.bg-primary-subtle { background-color: #eef2ff !important; }
.bg-success-subtle { background-color: #ecfdf5 !important; }
.bg-danger-subtle { background-color: #fef2f2 !important; }
.bg-warning-subtle { background-color: #fffbeb !important; }
.fs-xs { font-size: 11px; }
</style>
