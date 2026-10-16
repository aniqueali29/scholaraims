<?php
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution.
}
?>
<section class="student-portal-access-section mt-5" aria-labelledby="studentPortalAccessTitle">
    <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark" id="studentPortalAccessTitle">
                <i class="ti ti-school me-2 text-primary"></i>Student Portal Module Access
            </h5>
            <p class="text-muted small mb-0">Choose which pages students can see and open in their portal.</p>
        </div>
        <span class="module-count-badge flex-shrink-0"><i class="ti ti-layout-grid"></i>13 Modules</span>
    </div>

    <div class="row g-3 student-portal-module-grid">
        <?php foreach ($student_portal_modules as $key => $module):
            $isActive = in_array($key, $enabled_student_portal_modules, true);
            $dependency = ModuleService::getStudentPortalModuleDependencies()[$key] ?? null;
            $dependencyAvailable = $dependency === null || isModuleEnabled($dependency, $institution);
        ?>
        <div class="col-12 col-sm-6 col-lg-4">
            <div class="module-card portal-module-card h-100 <?= $isActive ? 'is-active' : 'is-inactive' ?>" data-portal-module-card="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                <div class="module-card-header d-flex align-items-center justify-content-between mb-2">
                    <div class="d-flex align-items-center min-w-0 me-2">
                        <div class="module-icon-box"><i class="<?= htmlspecialchars($module['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></div>
                        <div class="min-w-0">
                            <h6 class="module-title mb-1"><?= htmlspecialchars($module['name'], ENT_QUOTES, 'UTF-8') ?></h6>
                            <span class="module-status-indicator">
                                <span class="status-dot <?= $isActive ? 'status-dot-active' : 'status-dot-inactive' ?>"></span>
                                <span class="status-text"><?= $isActive ? 'Enabled' : 'Disabled' ?></span>
                            </span>
                        </div>
                    </div>
                    <div class="form-check form-switch m-0 flex-shrink-0">
                        <input class="form-check-input portal-module-toggle" type="checkbox" role="switch"
                               id="portal_mod_<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                               data-portal-module="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                               <?= $isActive ? 'checked' : '' ?>
                               aria-label="Toggle student portal <?= htmlspecialchars($module['name'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
                <p class="module-desc mb-0"><?= htmlspecialchars($module['desc'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php if (!$dependencyAvailable): ?>
                    <small class="portal-module-dependency-note"><i class="ti ti-info-circle"></i>Unavailable until its main system module is enabled.</small>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="d-flex justify-content-end mt-4">
        <button type="button" class="btn btn-primary rounded-pill px-3 py-1.5 btn-sm shadow-sm d-inline-flex align-items-center gap-1.5" data-module-action="save-portal-settings">
            <i class="ti ti-device-floppy"></i> Save Student Portal Access
        </button>
    </div>
</section>
