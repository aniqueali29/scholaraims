<?php
/**
 * ScholarAIMS - Edit Staff Designation Modal View Partial
 */
?>
<div class="modal fade" id="editDesignationModal" tabindex="-1" aria-labelledby="editDesignationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable designation-form-dialog">
        <form id="editDesignationForm" method="post" data-ajax-self data-designation-submit="edit-designation" class="modal-content rounded-4 border-0 shadow-lg designation-form-content">
            <input type="hidden" name="id" id="edit_designation_id">
            <div class="modal-header border-0 p-4 pb-0 designation-form-header">
                <div class="d-flex align-items-center gap-3 designation-form-heading">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="fas fa-edit fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-slate-800" id="editDesignationModalLabel" style="font-size: 1.05rem;">Edit Staff Designation</h5>
                        <div class="text-muted" style="font-size: 0.75rem;">Modify designation title, recommended role, or active status</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 designation-form-body">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-slate-700">Official Designation Title <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="edit_designation_name" class="form-control rounded-3" required autocomplete="off">
                    <div class="form-text text-muted small">Public employment title shown across staff records, ID cards, rosters, and payslips.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-slate-700">Recommended Account Role</label>
                    <select name="recommended_role" id="edit_designation_recommended_role" class="form-select rounded-3">
                        <option value="">-- No Specific Role (Staff) --</option>
                        <?php if (!empty($roles)): ?>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= htmlspecialchars((string)$r['role_slug']) ?>"><?= htmlspecialchars((string)$r['role_name']) ?></option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="mb-3 p-3 bg-light rounded-3 border">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="fw-bold small text-slate-800">Status</div>
                            <div class="text-muted fs-xs">Deactivating keeps existing records intact but hides this title from new staff dropdowns.</div>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="edit_designation_is_active_toggle" checked>
                            <input type="hidden" name="is_active" id="edit_designation_is_active" value="1">
                        </div>
                    </div>
                </div>
                <div id="edit_designation_usage_banner" class="alert alert-info py-2 px-3 small rounded-3 d-none align-items-center gap-2 mb-0">
                    <i class="fas fa-users fs-5 text-primary flex-shrink-0"></i>
                    <span id="edit_designation_usage_text">Currently assigned to 0 staff members.</span>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0 designation-form-footer">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">Save Changes</button>
            </div>
        </form>
    </div>
</div>
