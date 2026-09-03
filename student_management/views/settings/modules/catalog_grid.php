<?php
/**
 * ScholarAIMS - Module Management Catalog Grid Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
?>
<div class="row g-3">
    <?php foreach ($all_modules as $key => $mod): 
        $is_active = in_array($key, $enabled_modules, true);
        $iconColor = $mod['color'] ?? '#4f46e5';
        $iconStyle = 'background: ' . htmlspecialchars($iconColor, ENT_QUOTES, 'UTF-8') . '15; color: ' . htmlspecialchars($iconColor, ENT_QUOTES, 'UTF-8') . ';';
    ?>
    <div class="col-6 col-md-6 col-lg-4 col-xl-3">
        <div class="module-card">
            <div class="module-icon-box" style="<?= $iconStyle ?>">
                <i class="<?= htmlspecialchars($mod['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
            </div>
            
            <div class="module-content">
                <h6 class="module-title"><?= htmlspecialchars($mod['name']) ?></h6>
                <span class="module-desc"><?= htmlspecialchars($mod['desc']) ?></span>
            </div>

            <div class="form-check form-switch m-0 d-flex align-items-center">
                <input class="form-check-input module-toggle" type="checkbox" role="switch" 
                        id="mod_<?= htmlspecialchars($key) ?>" 
                        data-module="<?= htmlspecialchars($key) ?>"
                        data-subs="<?= isset($mod['sub_modules']) ? htmlspecialchars(implode(',', $mod['sub_modules'])) : '' ?>"
                        <?= !empty($mod['locked']) ? 'disabled title="Required core module"' : '' ?>
                        <?= $is_active ? 'checked' : '' ?>>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="d-flex justify-content-end mt-3 mb-2">
    <button type="button" class="btn btn-primary rounded-pill px-3 py-1.5 btn-sm shadow-sm d-inline-flex align-items-center gap-1.5 btn-save-settings" data-module-action="save-settings">
        <i class="ti ti-device-floppy"></i> Save Changes
    </button>
</div>
