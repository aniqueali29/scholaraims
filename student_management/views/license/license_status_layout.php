<?php
/**
 * ScholarAIMS - License Intelligence & Subscription Dashboard Presentation Layout Shell
 * Streamlined Enterprise Architecture (Clean, Balanced & Compact)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<link rel="stylesheet" href="assets/vendors/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
<link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
<link rel="stylesheet" href="assets/css/license_status.css?v=<?php echo defined('SA_BUILD') ? SA_BUILD : time(); ?>">

<div class="license-container license-status-page">
    <!-- Header Matching Module Management Pattern -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-3">
        <div>
            <h2 class="fw-bold mb-1 d-flex align-items-center">
                <i class="ti ti-shield-check text-primary me-2"></i>
                License Intelligence
            </h2>
            <p class="text-muted mb-0">Manage subscription, entitlements, and license health across your institution.</p>
        </div>
        <div class="ms-md-auto">
            <button type="button" class="btn btn-primary rounded-pill px-4 py-2 text-nowrap shadow-sm d-flex align-items-center gap-2 btn-lic-refresh" id="btnSyncLicense">
                <i class="fas fa-sync-alt"></i> <span>Refresh Status</span>
            </button>
        </div>
    </div>

    <!-- 1. Top Two-Column Grid: License Overview & Core Status (Equal Height & Balanced) -->
    <div class="lic-top-grid">
        <!-- 1.1 License Overview Card -->
        <section class="lic-card lic-overview-card">
            <div class="lic-overview-top">
                <div class="lic-overview-header">
                    <div class="lic-identity-main">
                        <h3 class="lic-account-email"><?php echo htmlspecialchars($email ?: 'Registered Instance'); ?></h3>
                        <?php if (!empty($institution_name)): ?>
                            <div class="lic-inst-name"><?php echo htmlspecialchars($institution_name); ?></div>
                        <?php endif; ?>
                    </div>
                    <span class="lic-badge-verified">
                        <i class="fas fa-check-circle"></i> VERIFIED
                    </span>
                </div>

                <!-- Compact Combined Metadata Line -->
                <div class="lic-meta-summary">
                    <i class="fas fa-award text-primary me-1"></i>
                    <span><?php echo htmlspecialchars($plan_meta_line); ?></span>
                </div>

                <div class="lic-divider"></div>
            </div>

            <!-- Clean Key-Value Rows -->
            <div class="lic-kv-list">
                <div class="lic-kv-row">
                    <span class="lic-kv-label">License Key</span>
                    <span class="lic-kv-value font-monospace"><?php echo htmlspecialchars(mask_license_key($license_key)); ?></span>
                </div>
                <div class="lic-kv-row">
                    <span class="lic-kv-label">Authorized Domain</span>
                    <span class="lic-kv-value"><?php echo htmlspecialchars($host); ?></span>
                </div>
                <div class="lic-kv-row">
                    <span class="lic-kv-label">Activated</span>
                    <span class="lic-kv-value"><?php echo htmlspecialchars($activation_date); ?></span>
                </div>
                <div class="lic-kv-row lic-instance-row">
                    <span class="lic-kv-label">Instance ID</span>
                    <div class="lic-instance-val">
                        <code class="lic-instance-code" id="instanceIdText"><?php echo htmlspecialchars($instance_id); ?></code>
                        <button type="button" class="btn-lic-copy-sm" data-copy-instance-id="<?php echo htmlspecialchars($instance_id); ?>" title="Copy Public Instance ID">
                            <i class="fas fa-copy me-1"></i> Copy
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- 1.2 Core Status Card -->
        <aside class="lic-card lic-status-card">
            <div class="lic-status-hero">
                <div class="lic-pulse-ring <?php echo $isActive ? '' : ($isWarning ? 'warning' : 'inactive'); ?>">
                    <i class="fas <?php echo $isActive ? 'fa-check' : ($isWarning ? 'fa-exclamation' : 'fa-times'); ?>"></i>
                </div>
                <div class="lic-core-value <?php echo $isActive ? '' : ($isWarning ? 'warning' : 'inactive'); ?>">
                    <?php echo htmlspecialchars($statusLabel); ?>
                </div>
                <div class="lic-health-pill <?php echo $healthTheme; ?>">
                    <span class="lic-dot"></span> <?php echo htmlspecialchars($healthBadge); ?>
                </div>
            </div>

            <!-- Clean Minimal Metadata List -->
            <div class="lic-kv-list lic-status-kv-list">
                <div class="lic-kv-row">
                    <span class="lic-kv-label">Last Verified</span>
                    <span class="lic-kv-value" id="lastVerifiedDisplay"><?php echo htmlspecialchars($last_checked); ?></span>
                </div>
                <div class="lic-kv-row">
                    <span class="lic-kv-label">Sync Channel</span>
                    <span class="lic-kv-value">Direct Relay</span>
                </div>
                <div class="lic-kv-row">
                    <span class="lic-kv-label">Environment</span>
                    <span class="lic-kv-value">Production</span>
                </div>
            </div>

            <a class="btn-lic-support" href="mailto:support@scholaraims.pro?subject=License%20Inquiry%20-%20<?php echo urlencode($instance_id); ?>&body=Instance%20ID:%20<?php echo urlencode($instance_id); ?>%0ADomain:%20<?php echo urlencode($host); ?>%0AStatus:%20<?php echo urlencode($statusLabel); ?>">
                <i class="fas fa-headset me-1"></i> Contact Support
            </a>
        </aside>
    </div>

    <!-- 2. Licensed Modules Section (Full-Width Clean Grid) -->
    <section class="lic-card lic-modules-section">
        <div class="lic-section-header">
            <h3 class="lic-section-title d-flex align-items-center">
                <i class="ti ti-packages text-primary me-2"></i>
                Licensed Modules
            </h3>
            <span class="lic-count-badge">
                <?php echo count($licensedModules); ?> Active
            </span>
        </div>
        <div class="lic-modules-grid">
            <?php foreach ($licensedModules as $slug => $mod): ?>
                <div class="lic-module-tile">
                    <div class="lic-mod-icon" style="color: <?php echo htmlspecialchars($mod['color']); ?>; background: <?php echo htmlspecialchars($mod['color']); ?>14;">
                        <i class="<?php echo htmlspecialchars($mod['icon']); ?>"></i>
                    </div>
                    <span class="lic-mod-name"><?php echo htmlspecialchars($mod['name']); ?></span>
                    <span class="lic-mod-dot" title="Active"></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 3. Technical License Details (Full-Width Sleek Collapsible Drawer) -->
    <section class="lic-card lic-details-card">
        <details class="lic-details-collapse">
            <summary class="lic-details-summary">
                <div class="lic-summary-title-group">
                    <span class="lic-section-title d-flex align-items-center">
                        <i class="ti ti-adjustments-alt text-primary me-2"></i>
                        Technical License Details
                    </span>
                    <div class="lic-details-hint">View technical installation metadata</div>
                </div>
                <span class="lic-toggle-text">
                    <span class="lic-toggle-label">Show</span>
                    <i class="fas fa-chevron-down lic-chevron"></i>
                </span>
            </summary>
            <div class="lic-details-body">
                <div class="lic-tech-grid">
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Plan Tier</span>
                        <span class="lic-kv-value fw-bold text-dark"><?php echo htmlspecialchars($plan); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">License Type</span>
                        <span class="lic-kv-value"><?php echo htmlspecialchars($license_type); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Authorized Host</span>
                        <span class="lic-kv-value font-monospace"><?php echo htmlspecialchars($host); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Instance ID</span>
                        <span class="lic-kv-value font-monospace text-primary fw-bold"><?php echo htmlspecialchars($instance_id); ?></span>
                    </div>
                    <div class="lic-kv-row">
                        <span class="lic-kv-label">Authority Gateway</span>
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

    <!-- 4. Recent License Activity (Full-Width Clean Timeline) -->
    <section class="lic-card lic-activity-card">
        <div class="lic-section-header">
            <h3 class="lic-section-title d-flex align-items-center">
                <i class="ti ti-history text-primary me-2"></i>
                Recent License Activity
            </h3>
        </div>
        <div class="lic-activity-list">
            <?php foreach ($activities as $act): ?>
                <div class="lic-act-row">
                    <span class="lic-act-icon <?php echo htmlspecialchars($act['theme'] ?? 'text-success'); ?>">
                        <i class="<?php echo htmlspecialchars($act['icon'] ?? 'fas fa-check'); ?>"></i>
                    </span>
                    <div class="lic-act-body">
                        <div class="lic-act-title"><?php echo htmlspecialchars($act['title']); ?></div>
                        <div class="lic-act-time"><?php echo htmlspecialchars($act['time']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php if (file_exists(__DIR__ . '/../../../includes/toast_notifications.php')) {
    include_once __DIR__ . '/../../../includes/toast_notifications.php';
} ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/license_status.js?v=<?php echo defined('SA_BUILD') ? SA_BUILD : time(); ?>"></script>
