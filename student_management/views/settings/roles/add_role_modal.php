<?php
/**
 * ScholarAIMS - Add Role Modal View Partial
 */
?>
<div class="modal fade" id="addRoleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form id="addRoleForm" data-role-submit="add-role" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Create Role & Designation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Name <span class="text-danger">*</span></label>
                    <input type="text" name="role_name" class="form-control rounded-3" placeholder="e.g. Librarian" required data-role-input="sync-slug">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Slug (System Identifier)</label>
                    <input type="text" name="role_slug" id="new_role_slug" class="form-control rounded-3 bg-light" placeholder="e.g. librarian" required readonly>
                    <div class="form-text text-muted small">Unique system identifier used for permissions and authentication.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Official Designation (Job Title)</label>
                    <input type="text" name="default_designation" class="form-control rounded-3" placeholder="e.g. Senior Librarian">
                    <div class="form-text text-muted small">Default public job title displayed on rosters, staff cards, and profiles.</div>
                </div>
                <div class="alert alert-light border py-2 px-3 small text-muted mb-0 rounded-3">
                    <i class="ti ti-info-circle text-primary me-1"></i>Permissions matrix can be configured immediately after creating this role.
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">Create Role & Designation</button>
            </div>
        </form>
    </div>
</div>
