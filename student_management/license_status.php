<?php
/**
 * Customer-Facing License Status Page
 * Clean & Professional Edition
 */
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/license_helper.php');

// ACCESS CONTROL: Only authenticated license administrators can view status.
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['institution_admin', 'super_admin'], true)) {
    http_response_code(403);
    echo "<div class='container-fluid py-5 text-center'>
            <i class='fas fa-lock fa-3x text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only Superadmins can view and manage system licenses. Admin roles are restricted from this section.</p>
          </div>";
    exit;
}

$license = LicenseHelper::getLicenseData();
$is_force_sync = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_license');

// Normalize keys for the UI and logic
$license_key = $license['license_key'] ?? $license['purchase_code'] ?? '';
$email = $license['email'] ?? $license['envato_username'] ?? '';

if ($is_force_sync) {
    header('Content-Type: application/json');

    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        exit;
    }

    if (!$license) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'No local license data found']);
        exit;
    }
    
    $success = LicenseHelper::remoteVerify($license_key, $email);

    echo json_encode([
        'success' => $success,
        'message' => $success ? 'License details synchronized successfully.' : ($_SESSION['sync_error'] ?? 'Synchronization failed. Please check your connection.'),
    ]);
    exit;
}

function mask_license_key($code) {
    if (!$code) return "N/A";
    $parts = explode('-', $code);
    if (count($parts) < 2) return substr($code, 0, 8) . '....';
    return "XXXX-XXXX-XXXX-" . end($parts);
}

function time_ago_luxe($timestamp) {
    if (empty($timestamp) || $timestamp === '0000-00-00 00:00:00') return "Never";
    $time = is_numeric($timestamp) ? (int)$timestamp : strtotime($timestamp);
    if (!$time || $time <= 0) return "Never";
    $time_ago = time() - $time;
    if ($time_ago < 0) return "Just now"; 
    if ($time_ago < 60) return "Just now";
    $units = [31536000 => 'year', 2592000 => 'month', 604800 => 'week', 86400 => 'day', 3600 => 'hour', 60 => 'minute'];
    foreach ($units as $seconds => $label) {
        if ($time_ago >= $seconds) {
            $value = floor($time_ago / $seconds);
            return $value . " " . $label . ($value > 1 ? 's' : '') . " ago";
        }
    }
    return date('d M Y', $time);
}
?>

<div class="container-fluid py-4">
    <!-- Clean Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end align-items-lg-center mb-4 gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">License Intelligence</h3>
            <p class="text-muted small mb-0">Manage your system subscription and identity</p>
        </div>
        <div class="ms-md-auto">
            <button id="btnSyncLicense" class="btn btn-primary d-flex align-items-center justify-content-center gap-2 px-4 shadow-sm w-100 sync-license-btn" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <i class="fas fa-sync-alt" id="sync-icon"></i>
                <span>Refresh Status</span>
            </button>
        </div>
    </div>

    <?php if (isset($_GET['synced'])): ?>
        <script nonce="<?php echo CSP_NONCE; ?>">
            if (typeof showToast === 'function') {
                <?php if ($_GET['synced'] == '1'): ?>
                    showToast("License details synchronized successfully.", "success");
                <?php else: ?>
                    <?php 
                    $errorMsg = $_SESSION['sync_error'] ?? "Synchronization failed. Please check your connection."; 
                    unset($_SESSION['sync_error']);
                    ?>
                    showToast("<?php echo addslashes($errorMsg); ?>", "error");
                <?php endif; ?>
            }
        </script>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Main Stats -->
        <div class="col-lg-8 order-2 order-lg-1">
            <div class="card border-0 shadow-sm license-card-lg">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex align-items-center mb-4 overflow-hidden">
                        <div class="bg-primary-subtle p-3 rounded-3 me-3 flex-shrink-0">
                            <i class="fas fa-id-card text-primary fs-4"></i>
                        </div>
                        <div class="overflow-hidden">
                            <h5 class="fw-bold mb-0 text-truncate" title="<?php echo htmlspecialchars($email ?: 'Software License'); ?>"><?php echo htmlspecialchars($email ?: 'Software License'); ?></h5>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 rounded-pill mt-1 verified-badge">Verified Instance</span>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light-subtle">
                                <small class="text-muted text-uppercase fw-bold license-field-label">License Key</small>
                                <div class="d-flex align-items-center mt-1">
                                    <span class="fw-bold text-dark me-2 small"><?php echo mask_license_key($license_key); ?></span>
                                    <i class="fas fa-lock text-muted small"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light-subtle">
                                <small class="text-muted text-uppercase fw-bold license-field-label">Authorized Domain</small>
                                <div class="d-flex align-items-center mt-1">
                                    <span class="fw-bold text-dark me-2 text-truncate"><?php echo htmlspecialchars($license['domain'] ?? $_SERVER['HTTP_HOST']); ?></span>
                                    <i class="fas fa-globe text-muted small"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex align-items-center text-muted small">
                            <i class="fas fa-info-circle me-2 flex-shrink-0"></i>
                            <span class="small">All core features are currently unlocked for this institutional deployment.</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Features Information -->
            <div class="row g-3 mt-1">
                <div class="col-6 col-md-4">
                    <div class="card border-0 shadow-sm h-100 license-card-sm">
                        <div class="card-body text-center py-4 px-2">
                            <div class="text-primary mb-3">
                                <i class="fas fa-cloud-upload-alt fs-3"></i>
                            </div>
                            <h6 class="fw-bold mb-1 small">Live Updates</h6>
                            <p class="text-muted small mb-0 d-none d-md-block">Automatic patching enabled.</p>
                            <p class="text-muted small mb-0 d-md-none">Active</p>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="card border-0 shadow-sm h-100 license-card-sm">
                        <div class="card-body text-center py-4 px-2">
                            <div class="text-info mb-3">
                                <i class="fas fa-bolt fs-3"></i>
                            </div>
                            <h6 class="fw-bold mb-1 small">Max Speed</h6>
                            <p class="text-muted small mb-0 d-none d-md-block">Priority node bandwidth.</p>
                            <p class="text-muted small mb-0 d-md-none">Enabled</p>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="card border-0 shadow-sm h-100 license-card-sm">
                        <div class="card-body text-center py-4 px-2">
                            <div class="text-success mb-3">
                                <i class="fas fa-user-shield fs-3"></i>
                            </div>
                            <h6 class="fw-bold mb-1 small">AES-256 Encryption</h6>
                            <p class="text-muted small mb-0 d-none d-md-block">Secure key handshake.</p>
                            <p class="text-muted small mb-0 d-md-none">Secure Link</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Status Sidebar -->
        <div class="col-lg-4 order-1 order-lg-2">
            <div class="card border-0 shadow-sm text-center overflow-hidden license-card-lg">
                <div class="card-body p-4">
                    <div class="status-indicator mb-4 mx-auto">
                        <div class="status-circle <?php echo (($license['status'] ?? 'active') === 'active' ? 'success' : 'blocked'); ?> shadow-sm">
                            <i class="fas <?php echo (($license['status'] ?? 'active') === 'active' ? 'fa-check' : 'fa-ban'); ?>"></i>
                        </div>
                    </div>
                    
                    <h5 class="text-muted text-uppercase fw-bold mb-1 core-status-label">Core Status</h5>
                    <h2 class="fw-bold <?php echo (($license['status'] ?? 'active') === 'active' ? 'text-success' : 'text-danger'); ?> mb-3">
                        <?php echo (($license['status'] ?? 'active') === 'active' ? 'ACTIVE' : (strtoupper($license['status'] ?? 'INACTIVE'))); ?>
                    </h2>
                    
                    <div class="bg-light p-3 rounded-3 mt-4">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Last Checked</span>
                            <span class="fw-bold small"><?php echo time_ago_luxe($license['timestamp'] ?? time()); ?></span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted small">Server Node</span>
                            <span class="fw-bold small">Direct Relay</span>
                        </div>
                    </div>

                    <div class="d-grid mt-4">
                        <a href="https://sharelimitless.com" target="_blank" class="btn btn-outline-secondary border-2 fw-bold support-btn">
                            <i class="fas fa-headset me-2"></i>Contact Support
                        </a>
                    </div>
                </div>
                <div class="bg-dark p-3">
                    <span class="text-white-50 fs-xs license-footer-text">Licensed via ShareLimitless Global Enrollment.</span>
                </div>
            </div>
        </div>
    </div>
</div>

<style nonce="<?php echo CSP_NONCE; ?>">
    /* Theme overrides for a cleaner look */
    .bg-primary-subtle { background-color: #f1f0ff !important; }
    .bg-success-subtle { background-color: #e8fbed !important; }
    .bg-light-subtle { background-color: #f8fafc !important; }
    .text-primary { color: #4b49ac !important; }
    .btn-primary { background-color: #4b49ac; border-color: #4b49ac; }
    .btn-primary:hover { background-color: #3f3e91; border-color: #3f3e91; transform: translateY(-1px); }
    .sync-license-btn { border-radius: 10px; height: 45px; font-weight: 600; min-width: 180px; }
    .license-card-lg { border-radius: 18px; }
    .license-card-sm { border-radius: 15px; }
    .verified-badge { font-size: 11px; }
    .license-field-label { font-size: 10px; letter-spacing: 0.5px; }
    .core-status-label { font-size: 11px; letter-spacing: 2px; }
    .support-btn { border-radius: 10px; font-size: 13px; }
    .license-footer-text { font-size: 10px; }
    
    .status-indicator {
        position: relative;
        width: 80px;
        height: 80px;
    }
    
    .status-circle {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 32px;
        background: white;
    }
    
    .status-circle.success {
        border: 5px solid #00d284;
        color: #00d284;
    }
    
    .status-circle.blocked {
        border: 5px solid var(--danger);
        color: var(--danger);
    }
    
    .fs-xs { font-size: 0.75rem; }
    .fw-bold { font-weight: 700 !important; }
    
    #sync-icon.loading {
        animation: rotate 1s linear infinite;
    }
    
    @keyframes rotate {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }

    @media (max-width: 768px) {
        .card-body { padding: 1.25rem !important; }
        h3 { font-size: 1.5rem; }
        .fs-4 { font-size: 1.1rem !important; }
    }
</style>

<script nonce="<?php echo CSP_NONCE; ?>">
(function() {
    document.getElementById('btnSyncLicense')?.addEventListener('click', function() {
        const button = this;
        const body = new URLSearchParams();
        body.set('action', 'sync_license');
        body.set('csrf_token', button.dataset.csrfToken || '');

        button.disabled = true;
        fetch('license_status.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body
        })
        .then(response => response.json())
        .then(data => {
            if (typeof showToast === 'function') {
                showToast(data.message || 'License sync finished.', data.success ? 'success' : 'error');
            }
            if (typeof loadModule === 'function') loadModule('license_status.php', button);
        })
        .catch(() => {
            if (typeof showToast === 'function') showToast('License sync failed.', 'error');
        })
        .finally(() => {
            button.disabled = false;
        });
    });
})();
</script>
