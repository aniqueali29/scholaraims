<?php
/**
 * ScholarAIMS - Staff Module Permissions Access Modal Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Manage Access Modal -->
<div class="modal fade" id="manageAccessModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-xl">
        <form id="manageAccessForm" data-staff-submit="manage-access" class="modal-content modal-card shadow-lg border-0">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="modal-header-clean bg-white p-4 flex-shrink-0 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0 text-slate-800"><i class="ti ti-shield-lock me-2 text-primary"></i>Module Authorization Control</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <input type="hidden" name="id" id="access_staff_id">
            <div class="modal-body-clean modal-body p-4 pt-2">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <p class="text-muted small mb-0">Check the modules this user is allowed to access and manage.</p>
                    <div class="d-flex gap-2">
                         <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1 d-flex align-items-center staff-access-btn" data-staff-action="set-access" data-checked="0">
                            <i class="ti ti-square-minus me-1"></i>Uncheck All
                         </button>
                         <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1 d-flex align-items-center staff-access-btn" data-staff-action="set-access" data-checked="1">
                            <i class="ti ti-square-check me-1"></i>Select All
                         </button>
                    </div>
                </div>
                <div class="alert alert-info py-2 px-3 rounded-3 mb-4 d-flex align-items-center staff-access-tip">
                    <i class="ti ti-info-circle me-2 fs-5"></i>
                    <span id="staffAccessRule"><strong>Access rule:</strong> Saving with every box unchecked gives this user <span class="fw-bold">no module access</span>.</span>
                </div>
                <div class="alert alert-warning py-2 px-3 rounded-3 mb-4 d-flex align-items-start staff-access-scope-tip">
                    <i class="ti ti-map-pin me-2 fs-5 mt-1"></i>
                    <span><strong>Student data scope:</strong> Students and other academic permissions do not grant institution-wide records to restricted staff. Assign their permitted program(s) in <strong>Edit Profile</strong>; without a program assignment, student results intentionally remain empty.</span>
                </div>
                <div class="staff-permission-jump-shell">
                    <button type="button" class="staff-permission-scroll-cue is-left" data-staff-action="scroll-permission-categories" data-direction="left" aria-label="Scroll permission categories left"><i class="ti ti-chevron-left" aria-hidden="true"></i></button>
                    <nav class="staff-permission-jumpbar" aria-label="Permission categories">
                        <?php foreach($permission_categories as $category => $permissionKeys): $categoryId = 'acc_category_' . md5($category); ?>
                        <button type="button" class="staff-permission-jump" data-staff-action="jump-permission-category" data-target="<?= $categoryId ?>" aria-controls="<?= $categoryId ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></button>
                        <?php endforeach; ?>
                    </nav>
                    <button type="button" class="staff-permission-scroll-cue is-right" data-staff-action="scroll-permission-categories" data-direction="right" aria-label="Scroll permission categories right"><i class="ti ti-chevron-right" aria-hidden="true"></i></button>
                </div>
                <div class="staff-permission-categories">
                    <?php foreach($permission_categories as $category => $permissionKeys): ?>
                    <section class="staff-permission-category" aria-labelledby="acc_category_<?= md5($category) ?>">
                        <h6 class="staff-permission-category-title" id="acc_category_<?= md5($category) ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></h6>
                        <div class="row g-2">
                            <?php foreach($permissionKeys as $key): $label = $full_modules_list[$key]; ?>
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="p-3 bg-light rounded-3 border d-block w-100 staff-clickable staff-access-card h-100" for="acc_p_<?= $key ?>">
                                    <div class="form-check m-0 d-flex align-items-center">
                                        <input class="form-check-input access-perm staff-clickable flex-shrink-0" type="checkbox" name="permissions[]" value="<?= $key ?>" id="acc_p_<?= $key ?>">
                                        <span class="form-check-label small fw-bold ms-2 staff-clickable"><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer bg-light p-4 pt-0 border-top-0 d-flex flex-row justify-content-end align-items-center gap-2">
                <button type="button" class="btn btn-light rounded-pill px-4 w-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold w-auto">Update Authorized Roles</button>
            </div>
        </form>
    </div>
</div>
