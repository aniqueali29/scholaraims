<?php
/**
 * ScholarAIMS - Add Role Modal View Partial
 */
?>
<div class="modal fade" id="addRoleModal" tabindex="-1" aria-labelledby="addRoleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="addRoleForm" method="post" data-ajax-self data-role-submit="add-role" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <div class="role-modal-icon" aria-hidden="true">
                        <i class="ti ti-shield-plus"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-slate-800" id="addRoleModalLabel">Create Authority Role</h5>
                        <div class="role-modal-subtitle">Define an access profile for staff accounts</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-slate-700" for="new_role_name">Role Name <span class="text-danger">*</span></label>
                    <input type="text" name="role_name" id="new_role_name" class="form-control rounded-3" placeholder="e.g. Librarian, Compliance Officer" required autocomplete="off" data-role-input="sync-slug">
                    <div class="form-text text-muted small">A clear authority name describing the access this role will receive.</div>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-bold text-slate-700" for="new_role_slug">Role ID</label>
                    <input type="text" name="role_slug" id="new_role_slug" class="form-control rounded-3 bg-light" placeholder="e.g. librarian" required readonly>
                    <div class="form-text text-muted small">Generated automatically and used internally for permission assignment.</div>
                </div>
                <div class="form-check form-switch border rounded-3 p-3 ps-5 mb-4">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_department_head" value="1" id="new_role_department_head">
                    <label class="form-check-label fw-semibold" for="new_role_department_head">Department Head role</label>
                    <div class="form-text text-muted small">Enable this only when the role represents the head of an organizational department. That department will then appear in Staff Management.</div>
                </div>
                <div class="alert alert-light border py-3 px-3 small text-muted mb-0 rounded-3 d-flex align-items-start gap-2">
                    <i class="ti ti-info-circle text-primary fs-5 flex-shrink-0" aria-hidden="true"></i>
                    <div>
                        <strong class="text-slate-800">Role and designation are separate.</strong>
                        <div class="mt-1">Create the role first, then configure its permissions. Public job titles are managed independently through <strong>Add Designation</strong>.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">
                    <i class="ti ti-plus me-1" aria-hidden="true"></i>Create Role
                </button>
            </div>
        </form>
    </div>
</div>
