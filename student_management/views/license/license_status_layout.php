<?php
/**
 * ScholarAIMS - License Status & Subscription Dashboard Presentation Layout Shell
 * Extracted View Partial (Step 72)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="container-fluid py-4 license-status-page">
    <div class="row g-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-primary text-white p-4 d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="fw-bold mb-1"><i class="fas fa-certificate me-2"></i>License & Subscription Intelligence</h4>
                        <p class="mb-0 text-white-50 small">System License Key, Domain Lock, & Support Status</p>
                    </div>
                    <button class="btn btn-light btn-sm rounded-pill px-3 shadow-sm" id="btnSyncLicense">
                        <i class="fas fa-sync-alt me-1"></i> Sync License
                    </button>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="text-muted small d-block mb-1">License Key</span>
                                <span class="fw-bold text-dark font-monospace"><?php echo htmlspecialchars(mask_license_key($license_key)); ?></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="text-muted small d-block mb-1">Registered Email</span>
                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($email ?: 'N/A'); ?></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="text-muted small d-block mb-1">License Status</span>
                                <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 py-2">
                                    <i class="fas fa-check-circle me-1"></i> Active & Verified
                                </span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="text-muted small d-block mb-1">Domain Lock</span>
                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'localhost'); ?></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="text-muted small d-block mb-1">Edition</span>
                                <span class="badge bg-info bg-opacity-10 text-info rounded-pill px-3 py-2">
                                    ScholarAIMS Enterprise
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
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
        alert(d.message);
        location.reload();
    })
    .catch(() => alert('Sync error'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-sync-alt me-1"></i> Sync License';
    });
});
</script>
