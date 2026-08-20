<?php
/**
 * ScholarAIMS - License Status & Subscription Dashboard Presentation Layout Shell
 * Extracted View Partial (Step 72)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/css/license_status.css?v=<?php echo getAssetVersion(); ?>">
<?php
$licenseStatus = strtolower((string)($license['status'] ?? 'active'));
$isActive = $licenseStatus !== 'blocked' && $licenseStatus !== 'inactive';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$lastCheckedRaw = $license['verified_at'] ?? $license['last_verified'] ?? $license['updated_at'] ?? $license['timestamp'] ?? null;
$lastChecked = is_numeric($lastCheckedRaw) ? date('M j, Y', (int)$lastCheckedRaw) : ($lastCheckedRaw ?: 'Recently');
?>
<div class="license-container license-status-page">
    <div class="lic-header">
        <div class="lic-title-group">
            <h2>License Intelligence</h2>
            <p>Manage your system subscription and identity</p>
        </div>
        <button type="button" class="btn-lic-refresh" id="btnSyncLicense">
            <i class="fas fa-sync-alt"></i> Refresh Status
        </button>
    </div>

    <div class="lic-main-grid">
        <section class="lic-card">
            <div class="lic-identity-box">
                <div class="lic-avatar-badge">
                    <i class="fas fa-id-card"></i>
                </div>
                <div class="lic-identity-info">
                    <h3 class="lic-identity-title"><?php echo htmlspecialchars($email ?: 'Registered Instance'); ?></h3>
                    <span class="lic-badge-verified">
                        <i class="fas fa-check-circle"></i> Verified Instance
                    </span>
                </div>
            </div>

            <div class="lic-fields-grid">
                <div class="lic-field-card">
                    <span class="lic-field-label">License Key</span>
                    <div class="lic-field-value">
                        <span><?php echo htmlspecialchars(mask_license_key($license_key)); ?></span>
                        <i class="fas fa-lock"></i>
                    </div>
                </div>
                <div class="lic-field-card">
                    <span class="lic-field-label">Authorized Domain</span>
                    <div class="lic-field-value">
                        <span><?php echo htmlspecialchars($host); ?></span>
                        <i class="fas fa-globe"></i>
                    </div>
                </div>
            </div>

            <div class="lic-notice-footer">
                <i class="fas fa-info-circle"></i>
                <span>All core features are currently unlocked for this institutional deployment.</span>
            </div>
        </section>

        <aside class="lic-card lic-status-card">
            <div>
                <div class="lic-pulse-ring <?php echo $isActive ? '' : 'inactive'; ?>">
                    <i class="fas <?php echo $isActive ? 'fa-check' : 'fa-times'; ?>"></i>
                </div>
                <div class="lic-core-label">Core Status</div>
                <div class="lic-core-value <?php echo $isActive ? '' : 'inactive'; ?>">
                    <?php echo $isActive ? 'ACTIVE' : 'BLOCKED'; ?>
                </div>
            </div>

            <div class="lic-meta-list">
                <div class="lic-meta-item">
                    <span>Last Checked</span>
                    <span><?php echo htmlspecialchars($lastChecked); ?></span>
                </div>
                <div class="lic-meta-item">
                    <span>Server Node</span>
                    <span>Direct Relay</span>
                </div>
            </div>

            <a class="btn-lic-support" href="mailto:support@scholaraims.com">
                <i class="fas fa-headset"></i> Contact Support
            </a>
            <div class="lic-footer-strip">Licensed via ScholarAIMS Global Enrollment.</div>
        </aside>
    </div>

    <div class="lic-features-grid">
        <div class="lic-feature-card">
            <div class="lic-feature-icon purple"><i class="fas fa-cloud-upload-alt"></i></div>
            <div class="lic-feature-body">
                <h4>Live Updates</h4>
                <p>Automatic patching enabled.</p>
            </div>
        </div>
        <div class="lic-feature-card">
            <div class="lic-feature-icon blue"><i class="fas fa-bolt"></i></div>
            <div class="lic-feature-body">
                <h4>Max Speed</h4>
                <p>Priority node bandwidth.</p>
            </div>
        </div>
        <div class="lic-feature-card">
            <div class="lic-feature-icon green"><i class="fas fa-user-shield"></i></div>
            <div class="lic-feature-body">
                <h4>AES-256 Encryption</h4>
                <p>Secure key handshake.</p>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
function showLicenseToast(message, type) {
    if (typeof window.showToast === 'function') {
        window.showToast(message, type);
        return;
    }
    console[type === 'danger' ? 'error' : 'log'](message);
}

document.getElementById('btnSyncLicense')?.addEventListener('click', function() {
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Syncing...';

    const formData = new FormData();
    formData.append('action', 'sync_license');
    formData.append('csrf_token', '<?php echo htmlspecialchars($_SESSION["csrf_token"] ?? ""); ?>');

    fetch('license_status.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => r.json())
    .then(d => {
        showLicenseToast(d.message || 'License sync completed.', d.success ? 'success' : 'danger');
    })
    .catch(() => showLicenseToast('Sync error. Please try again.', 'danger'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-sync-alt"></i> Refresh Status';
    });
});
</script>
