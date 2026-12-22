<?php
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
require_once __DIR__ . '/../layout/page_header.php';
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= filemtime(__DIR__ . '/../../assets/css/page_header.css') ?>">
<link rel="stylesheet" href="assets/css/license_status.css?v=<?= filemtime(__DIR__ . '/../../assets/css/license_status.css') ?>">

<div class="sa-module-page license-status-page">
    <?php renderPageHeader([
        'title' => 'License intelligence',
        'subtitle' => 'Review your subscription, license status and recent activity.',
        'actions' => '<button type="button" class="btn btn-primary btn-lic-refresh" id="btnSyncLicense">
            <i class="ti ti-refresh"></i> Refresh status
        </button>',
    ]); ?>

    <div class="lic-grid">
        <section class="lic-card">
            <div class="lic-section-header">
                <h3 class="lic-section-title"><i class="ti ti-id"></i>Subscription</h3>
                <span class="lic-chip"><?= htmlspecialchars($expires === 'Lifetime' ? $expires : 'Expires ' . $expires) ?></span>
            </div>
            <div class="lic-body">
                <div class="lic-primary"><?= htmlspecialchars($institution_name ?: $email ?: 'Registered instance') ?></div>
                <?php if ($institution_name && $email): ?>
                    <div class="lic-muted"><?= htmlspecialchars($email) ?></div>
                <?php endif; ?>
                <div class="lic-plan"><?= htmlspecialchars($plan . ' · ' . $license_type) ?></div>
                <div class="lic-fields">
                    <div><span>License key</span><code><?= htmlspecialchars(mask_license_key($license_key)) ?></code></div>
                    <div><span>Instance ID</span>
                        <div class="lic-instance-val">
                            <code id="instanceIdText"><?= htmlspecialchars($instance_id) ?></code>
                            <button type="button" class="btn-lic-copy-sm" data-copy-instance-id="<?= htmlspecialchars($instance_id) ?>" aria-label="Copy instance ID">
                                <i class="fas fa-copy me-1"></i>Copy
                            </button>
                        </div>
                    </div>
                    <div><span>Domain</span><?= htmlspecialchars($host) ?></div>
                    <div><span>Activated</span><?= htmlspecialchars($activation_date) ?></div>
                </div>
            </div>
        </section>

        <section class="lic-card lic-health">
            <div class="lic-section-header">
                <h3 class="lic-section-title"><i class="ti ti-shield-check"></i>License status</h3>
                <span class="lic-chip lic-<?= $isActive ? 'success' : ($isWarning ? 'warning' : 'danger') ?>">
                    <?= htmlspecialchars(ucfirst(strtolower($statusLabel))) ?>
                </span>
            </div>
            <div class="lic-body">
                <div class="lic-kv-row"><span>Last verified</span><strong id="lastVerifiedDisplay"><?= htmlspecialchars($last_checked) ?></strong></div>
                <div class="lic-kv-row"><span>Verification server</span><strong><?= htmlspecialchars($authority_host) ?></strong></div>
                <div class="lic-kv-row"><span>Environment</span><strong><?= htmlspecialchars(ucfirst($environment ?: 'Not configured')) ?></strong></div>
            <a class="btn-lic-support" href="mailto:support@scholaraims.pro?subject=License%20Inquiry%20-%20<?php echo urlencode($instance_id); ?>&body=Instance%20ID:%20<?php echo urlencode($instance_id); ?>%0ADomain:%20<?php echo urlencode($host); ?>%0AStatus:%20<?php echo urlencode($statusLabel); ?>">
                <i class="fas fa-headset me-1"></i> Contact support
            </a>
            </div>
        </section>

        <section class="lic-card">
            <div class="lic-section-header">
                <h3 class="lic-section-title"><i class="ti ti-apps"></i>Module catalog</h3>
                <span class="lic-chip"><?= count($licensedModules) ?> modules</span>
            </div>
            <div class="lic-modules-grid">
                <?php foreach ($licensedModules as $mod): ?>
                    <div class="lic-module-tile">
                        <i class="<?= htmlspecialchars($mod['icon']) ?>" aria-hidden="true"></i>
                        <?= htmlspecialchars($mod['name']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="lic-card lic-activity-card">
            <div class="lic-section-header">
                <h3 class="lic-section-title"><i class="ti ti-history"></i>Recent activity</h3>
            </div>
            <div class="lic-body">
                <?php if (!$activities): ?>
                    <div class="lic-empty"><i class="ti ti-history"></i>No license activity recorded yet.</div>
                <?php endif; ?>
                <?php foreach ($activities as $act): ?>
                    <div class="lic-event">
                        <strong><?= htmlspecialchars($act['title']) ?></strong>
                        <div class="lic-muted"><?= htmlspecialchars($act['time']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <section class="lic-card lic-details-card">
        <details class="lic-details-collapse">
            <summary class="lic-section-header">
                <span class="lic-section-title"><i class="ti ti-adjustments-alt"></i>Technical details</span>
                <span class="lic-toggle-text"><span class="lic-toggle-label">Show</span> <i class="ti ti-chevron-down"></i></span>
            </summary>
            <div class="lic-details-body">
                <div class="lic-tech-grid">
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Plan tier</span>
                        <span class="lic-kv-value fw-bold text-dark"><?php echo htmlspecialchars($plan); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">License type</span>
                        <span class="lic-kv-value"><?php echo htmlspecialchars($license_type); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Host</span>
                        <span class="lic-kv-value font-monospace"><?php echo htmlspecialchars($host); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Instance ID</span>
                        <span class="lic-kv-value font-monospace text-primary fw-bold"><?php echo htmlspecialchars($instance_id); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Verification server</span>
                        <span class="lic-kv-value font-monospace"><?php echo htmlspecialchars($authority_host); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Security</span>
                        <span class="lic-kv-value">AES-256-CBC · SHA-256 HMAC</span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Runtime</span>
                        <span class="lic-kv-value">ScholarAIMS ERP v<?php echo htmlspecialchars($app_version); ?></span>
                    </div>
                </div>
            </div>
        </details>
    </section>
</div>

<?php if (file_exists(__DIR__ . '/../../../includes/toast_notifications.php')) {
    include_once __DIR__ . '/../../../includes/toast_notifications.php';
} ?>
<script src="assets/js/license_status.js?v=<?php echo defined('SA_BUILD') ? SA_BUILD : time(); ?>"></script>
