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

    <!-- Addon Installer Card -->
    <div class="col-xl-4 col-lg-6">
        <div class="module-card h-100 border-dashed addon-upload-card" data-module-action="trigger-addon-upload">
            <div class="module-icon-box text-primary addon-upload-icon">
                <i class="ti ti-upload"></i>
            </div>
            
            <div class="module-content">
                <h6 class="module-title">Install New Addon</h6>
                <span class="module-desc">Upload .zip from ScholarAims Store</span>
            </div>
            
            <input type="file" id="addonZip" accept=".zip" class="addon-upload-input" data-module-change="addon-upload">
        </div>
    </div>
</div>
<input type="hidden" id="csrf_token_val" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
