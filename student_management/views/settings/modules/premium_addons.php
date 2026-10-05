<?php
/**
 * ScholarAIMS - Module Management Premium Addons Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
?>
<div class="mt-5 mb-3">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle p-1.5 rounded-2">
            <i class="ti ti-crown fs-5"></i>
        </span>
        <div>
            <h5 class="fw-bold mb-0 text-dark">Premium Addons &amp; Extensions</h5>
            <p class="text-muted small mb-0">Manage licensed external integrations and paid institutional addons.</p>
        </div>
    </div>
</div>

<div class="row g-3 mb-4 d-flex align-items-stretch">
    <?php if (!empty($institution['has_pro_sms_addon'])):
        $smsActive = in_array('sms_pro', $enabled_modules, true);
        $smsFeatures = [
            'Automated Fee Alerts',
            'Attendance Notifications',
            'Branded Sender ID',
            'Real-Time Gateway Dispatch'
        ];
    ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="module-card h-100 d-flex flex-column border-warning-subtle premium-addon-card <?= $smsActive ? 'is-active' : 'is-inactive' ?>" data-module-card="sms_pro">
                <div class="module-card-header d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center min-w-0 flex-grow-1 me-2">
                        <div class="module-icon-box text-warning premium-addon-icon">
                            <i class="ti ti-message-report"></i>
                        </div>
                        <div class="module-header-meta min-w-0">
                            <h6 class="module-title text-truncate" title="Pro SMS Gateway Addon">Pro SMS Gateway Addon</h6>
                            <div class="module-badge-row d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                    <i class="ti ti-crown"></i> Licensed Addon
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <button class="btn btn-link link-danger p-0 m-0 remove-addon-btn" data-module-action="remove-addon" data-addon="sms_pro" title="Remove Addon" aria-label="Remove Addon">
                            <i class="ti ti-trash fs-5"></i>
                        </button>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input module-toggle" type="checkbox" role="switch"
                                    id="addon_sms_pro"
                                    data-module="sms_pro"
                                    <?= $smsActive ? 'checked' : ''; ?>
                                    aria-label="Toggle Pro SMS Gateway Addon">
                        </div>
                    </div>
                </div>

                <div class="module-content">
                    <p class="module-desc">
                        <?= $smsActive ? 'Unlocked and actively dispatching SMS broadcasts & alerts.' : 'Unlocked but currently paused by administrator.'; ?>
                    </p>
                </div>

                <div class="module-items-section mt-auto">
                    <div class="module-items-label d-flex align-items-center justify-content-between">
                        <span class="label-heading">Addon Features</span>
                        <span class="module-status-indicator">
                            <span class="status-dot <?= $smsActive ? 'status-dot-active' : 'status-dot-inactive' ?>"></span>
                            <span class="status-text"><?= $smsActive ? 'Active' : 'Disabled' ?></span>
                        </span>
                    </div>
                    <div class="module-items-list d-flex flex-wrap">
                        <?php foreach ($smsFeatures as $feature): ?>
                            <span class="module-item-pill" title="<?= htmlspecialchars($feature) ?>">
                                <span class="item-bullet bullet-warning"></span>
                                <span class="item-text"><?= htmlspecialchars($feature) ?></span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (empty($institution['has_pro_sms_addon'])): ?>
    <!-- SMS Pro License Activation Card -->
    <div class="col-12 col-md-6 col-lg-4">
        <div class="module-card h-100 d-flex flex-column addon-license-card">
            <div class="module-card-header d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2.5 min-w-0">
                    <div class="module-icon-box text-primary addon-upload-icon">
                        <i class="ti ti-key"></i>
                    </div>
                    <div class="module-header-meta min-w-0">
                        <h6 class="module-title text-truncate">Activate Pro SMS</h6>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis border">Unactivated</span>
                    </div>
                </div>
            </div>
            <div class="module-content">
                <p class="module-desc">Enter the license key and one-time activation secret issued with your add-on.</p>
            </div>
            <div class="addon-license-controls mt-auto pt-2">
                <label class="visually-hidden" for="smsAddonLicenseKey">Pro SMS license key</label>
                <div class="d-grid gap-2">
                    <input type="text" id="smsAddonLicenseKey" class="form-control form-control-sm" maxlength="96" autocomplete="off" placeholder="License key" aria-label="Pro SMS license key">
                    <input type="password" id="smsAddonActivationToken" class="form-control form-control-sm" maxlength="128" autocomplete="one-time-code" placeholder="Activation secret" aria-label="Pro SMS activation secret">
                    <button type="button" class="btn btn-primary btn-sm" data-module-action="activate-sms-addon">Activate</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<input type="hidden" id="csrf_token_val" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
