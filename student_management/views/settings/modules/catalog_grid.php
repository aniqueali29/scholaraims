<?php
/**
 * ScholarAIMS - Module Management Catalog Grid Partial
 * Modern responsive card grid displaying module information, active state, and all contained pages/features.
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
?>
<div class="row g-3 module-catalog-grid">
    <?php foreach ($all_modules as $key => $mod): 
        $is_active = in_array($key, $enabled_modules, true);
        $items = $mod['items'] ?? [];
        $itemCount = count($items);
    ?>
    <div class="col-12 col-md-6 col-lg-4">
        <div class="module-card h-100 d-flex flex-column <?= $is_active ? 'is-active' : 'is-inactive' ?><?= !empty($mod['locked']) ? ' is-locked' : '' ?>" data-module-card="<?= htmlspecialchars($key) ?>">
            
            <!-- Card Header: Icon, Title, Counter Badge, and Switch -->
            <div class="module-card-header d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center min-w-0 flex-grow-1 me-2">
                    <div class="module-icon-box">
                        <i class="<?= htmlspecialchars($mod['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    </div>
                    <div class="module-header-meta min-w-0">
                        <h6 class="module-title text-truncate" title="<?= htmlspecialchars($mod['name']) ?>"><?= htmlspecialchars($mod['name']) ?></h6>
                        <div class="module-badge-row d-flex align-items-center gap-2 flex-wrap">
                            <span class="module-count-badge">
                                <i class="ti ti-layers-subtract"></i>
                                <?= $itemCount ?> <?= $itemCount === 1 ? 'Feature' : 'Pages' ?>
                            </span>
                            <?php if (!empty($mod['locked'])): ?>
                                <span class="module-locked-pill"><i class="ti ti-lock"></i> Core System</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-check form-switch m-0 d-flex align-items-center flex-shrink-0">
                    <input class="form-check-input module-toggle" type="checkbox" role="switch"
                            id="mod_<?= htmlspecialchars($key) ?>"
                            data-module="<?= htmlspecialchars($key) ?>"
                            data-subs="<?= isset($mod['sub_modules']) ? htmlspecialchars(implode(',', $mod['sub_modules'])) : '' ?>"
                            <?= !empty($mod['locked']) ? 'disabled title="Required core module"' : '' ?>
                            <?= $is_active ? 'checked' : '' ?>
                            aria-label="Toggle <?= htmlspecialchars($mod['name']) ?>">
                </div>
            </div>

            <!-- Card Description / Content Area -->
            <div class="module-content">
                <p class="module-desc"><?= htmlspecialchars($mod['desc']) ?></p>
            </div>

            <!-- Contained Pages & Features Section -->
            <div class="module-items-section mt-auto">
                <div class="module-items-label d-flex align-items-center justify-content-between">
                    <span class="label-heading">Controlled Pages &amp; Features</span>
                    <span class="module-status-indicator">
                        <span class="status-dot <?= $is_active ? 'status-dot-active' : 'status-dot-inactive' ?>"></span>
                        <span class="status-text"><?= $is_active ? 'Active' : 'Disabled' ?></span>
                    </span>
                </div>
                <div class="module-items-list d-flex flex-wrap">
                    <?php if (!empty($items)): ?>
                        <?php foreach ($items as $item): ?>
                            <span class="module-item-pill" title="<?= htmlspecialchars($item) ?>">
                                <span class="item-bullet"></span>
                                <span class="item-text"><?= htmlspecialchars($item) ?></span>
                            </span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span class="module-item-pill text-muted fst-italic">Single core feature</span>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="d-flex justify-content-end mt-4 mb-2">
    <button type="button" class="btn btn-primary rounded-pill px-3 py-1.5 btn-sm shadow-sm d-inline-flex align-items-center gap-1.5 btn-save-settings" data-module-action="save-settings">
        <i class="ti ti-device-floppy"></i> Save Changes
    </button>
</div>
