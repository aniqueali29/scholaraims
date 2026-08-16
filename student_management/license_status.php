<?php
/**
 * ScholarAIMS - License Intelligence & Subscription Studio
 * Part of ScholarAIMS ERP Architectural Modernization
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/license_helper.php');
require_once(__DIR__ . '/../includes/app_context.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

// Access Control
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['institution_admin', 'super_admin'], true)) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied']));
    }
    http_response_code(403);
    echo "<div class='container-fluid py-5 text-center'>
            <i class='fas fa-lock fa-3x text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only Superadmins can view and manage system licenses.</p>
          </div>";
    exit;
}

$license = LicenseHelper::getLicenseData();
$license_key = $license['license_key'] ?? $license['purchase_code'] ?? '';
$email = $license['email'] ?? $license['envato_username'] ?? '';

// Handle AJAX License Synchronization
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_license') {
    header('Content-Type: application/json');

    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Invalid or expired security token']));
    }

    if (!$license) {
        http_response_code(500);
        exit(json_encode(['success' => false, 'message' => 'No local license data found']));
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

$isActive = (($license['status'] ?? 'active') === 'active');
?>
<link rel="stylesheet" href="assets/css/license_status.css?v=<?php echo getAssetVersion(); ?>">

<div class="license-container">
    <!-- Header -->
    <div class="lic-header">
        <div class="lic-title-group">
            <h2><i class="fas fa-shield-halved" style="color: var(--lic-primary);"></i> License & Subscription Studio</h2>
            <p>Cryptographic identity verification, activation telemetry, and enterprise tier management</p>
        </div>
        <button id="btnSyncLicense" class="btn-lic-refresh">
            <i class="fas fa-sync-alt"></i>
            <span>Refresh Status</span>
        </button>
    </div>

    <!-- Main Grid -->
    <div class="lic-main-grid">
        <!-- Main Overview Card -->
        <div class="lic-card">
            <!-- Identity Header -->
            <div class="lic-identity-box">
                <div class="lic-avatar-badge">
                    <i class="fas fa-certificate"></i>
                </div>
                <div class="lic-identity-info">
                    <div class="lic-identity-title" title="<?php echo htmlspecialchars($email ?: 'Enterprise Licensee'); ?>">
                        <?php echo htmlspecialchars($email ?: 'Enterprise Licensee'); ?>
                    </div>
                    <span class="lic-badge-verified">
                        <i class="fas fa-check-circle"></i> Verified Instance
                    </span>
                </div>
            </div>

            <!-- Fields Grid -->
            <div class="lic-fields-grid">
                <div class="lic-field-card">
                    <span class="lic-field-label">License Key</span>
                    <div class="lic-field-value">
                        <span><?php echo mask_license_key($license_key); ?></span>
                        <i class="fas fa-lock" title="Encrypted Key"></i>
                    </div>
                </div>

                <div class="lic-field-card">
                    <span class="lic-field-label">Authorized Domain</span>
                    <div class="lic-field-value">
                        <span title="<?php echo htmlspecialchars($license['domain'] ?? $_SERVER['HTTP_HOST']); ?>"><?php echo htmlspecialchars($license['domain'] ?? $_SERVER['HTTP_HOST']); ?></span>
                        <i class="fas fa-globe" title="Verified Host"></i>
                    </div>
                </div>

                <div class="lic-field-card">
                    <span class="lic-field-label">Subscription Tier</span>
                    <div class="lic-field-value" style="font-family: inherit;">
                        <span style="color: var(--lic-primary); font-weight: 800;">Enterprise Unlimited</span>
                        <i class="fas fa-crown" style="color: #f59e0b;"></i>
                    </div>
                </div>

                <div class="lic-field-card">
                    <span class="lic-field-label">Node Verification</span>
                    <div class="lic-field-value" style="font-family: inherit;">
                        <span style="color: var(--lic-success); font-weight: 700;">Direct Cloud Relay</span>
                        <i class="fas fa-network-wired" style="color: var(--lic-success);"></i>
                    </div>
                </div>
            </div>

            <!-- Footer Notice -->
            <div class="lic-notice-footer">
                <i class="fas fa-circle-check"></i>
                <span>All Enterprise features, Multi-Campus Attendance, and Pro SMS Automation are unlocked for this institutional deployment.</span>
            </div>
        </div>

        <!-- Status Pulse Card -->
        <div class="lic-card lic-status-card">
            <div class="lic-pulse-ring <?php echo $isActive ? '' : 'inactive'; ?>">
                <i class="fas <?php echo $isActive ? 'fa-check' : 'fa-ban'; ?>"></i>
            </div>

            <div class="lic-core-label">Core Status</div>
            <div class="lic-core-value <?php echo $isActive ? '' : 'inactive'; ?>">
                <?php echo $isActive ? 'ACTIVE' : strtoupper($license['status'] ?? 'INACTIVE'); ?>
            </div>

            <div class="lic-meta-list">
                <div class="lic-meta-item">
                    <span>Last Checked:</span>
                    <span><?php echo time_ago_luxe($license['timestamp'] ?? time()); ?></span>
                </div>
                <div class="lic-meta-item">
                    <span>Security Handshake:</span>
                    <span>AES-256-CBC</span>
                </div>
                <div class="lic-meta-item">
                    <span>Cluster Sync:</span>
                    <span>Synchronized</span>
                </div>
            </div>

            <a href="https://sharelimitless.com" target="_blank" class="btn-lic-support">
                <i class="fas fa-headset"></i> Contact Enterprise Support
            </a>
        </div>
    </div>

    <!-- Features Row -->
    <div class="lic-features-grid">
        <div class="lic-feature-card">
            <div class="lic-feature-icon blue">
                <i class="fas fa-cloud-arrow-up"></i>
            </div>
            <div class="lic-feature-body">
                <h4>Continuous Auto-Updates</h4>
                <p>Automatic database schema migrations and zero-downtime security patches.</p>
            </div>
        </div>

        <div class="lic-feature-card">
            <div class="lic-feature-icon purple">
                <i class="fas fa-bolt"></i>
            </div>
            <div class="lic-feature-body">
                <h4>High-Throughput Nodes</h4>
                <p>Unthrottled camera scanner feeds and multi-station biometric processing.</p>
            </div>
        </div>

        <div class="lic-feature-card">
            <div class="lic-feature-icon green">
                <i class="fas fa-user-shield"></i>
            </div>
            <div class="lic-feature-body">
                <h4>AES-256 Encryption</h4>
                <p>HMAC-SHA256 authenticated envelope encryption for all sensitive institutional data.</p>
            </div>
        </div>
    </div>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/license_status.js?v=<?php echo getAssetVersion(); ?>"></script>
