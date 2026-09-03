<?php
/**
 * ScholarAIMS - Module Management Premium Addons Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
?>
<div class="mt-5 mb-3">
    <h4 class="fw-bold"><i class="ti ti-crown text-warning me-2"></i> Premium Addons</h4>
    <p class="text-muted small">Manage licenses and specific features that are paid separately.</p>
</div>

<div class="row g-3 mb-4 d-flex align-items-stretch">
    <?php if (!empty($institution['has_pro_sms_addon'])): ?>
        <div class="col-xl-4 col-lg-6">
            <div class="module-card h-100 border-warning-subtle premium-addon-card">
                <div class="module-icon-box text-warning premium-addon-icon">
                    <i class="ti ti-message-report"></i>
                </div>
                
                <div class="module-content">
                    <h6 class="module-title">Pro SMS Gateway Addon</h6>
                    <span class="module-desc">
                        <?= in_array('sms_pro', $enabled_modules, true) ? 'Unlocked & Active' : 'Unlocked - Currently Disabled'; ?>
                    </span>
                </div>

                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-link link-danger p-0 m-0 remove-addon-btn" data-module-action="remove-addon" data-addon="sms_pro" title="Remove Addon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"></path></svg>
                    </button>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input module-toggle" type="checkbox" role="switch" 
                                id="addon_sms_pro" 
                                data-module="sms_pro"
                                <?= in_array('sms_pro', $enabled_modules, true) ? 'checked' : ''; ?>>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (empty($institution['has_pro_sms_addon'])): ?>
    <!-- SMS Pro License Activation -->
    <div class="col-xl-4 col-lg-6">
        <div class="module-card h-100 addon-license-card">
            <div class="module-icon-box text-primary addon-upload-icon">
                <i class="ti ti-key"></i>
            </div>
            <div class="module-content">
                <h6 class="module-title">Activate Pro SMS</h6>
                <span class="module-desc">Uses your registered portal license email</span>
            </div>
            <div class="addon-license-controls">
                <label class="visually-hidden" for="smsAddonLicenseKey">Pro SMS license key</label>
                <input type="text" id="smsAddonLicenseKey" class="form-control form-control-sm" maxlength="96" autocomplete="off" placeholder="Enter Pro SMS license key" aria-label="Pro SMS license key">
                <button type="button" class="btn btn-primary btn-sm" data-module-action="activate-sms-addon">Activate</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ── Bottom Actions Bar ─────────────────────────────────────────── -->
<div class="module-save-footer mt-4 mb-4 d-flex align-items-center justify-content-between flex-wrap gap-3">
    <div class="d-flex align-items-center gap-2 text-muted small">
        <i class="ti ti-info-circle text-primary fs-5 flex-shrink-0"></i>
        <span>Module changes take effect immediately across all user portals and navigation sidebars upon saving.</span>
    </div>
    <div class="d-flex align-items-center gap-2 w-100 w-sm-auto justify-content-end">
        <button type="button" class="btn btn-primary rounded-pill px-4 py-2.5 text-nowrap shadow-sm d-flex align-items-center justify-content-center gap-2 btn-save-settings w-100 w-sm-auto" data-module-action="save-settings">
            <i class="ti ti-device-floppy fs-5"></i> Save Changes
        </button>
    </div>
</div>

<input type="hidden" id="csrf_token_val" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
