<?php
/**
 * ScholarAIMS - Add Role Modal View Partial
 */
?>
<div class="modal fade" id="addRoleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form id="addRoleForm" data-role-submit="add-role" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Create New Authority Role</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Name</label>
                    <input type="text" name="role_name" class="form-control rounded-3" placeholder="e.g. Librarian" required data-role-input="sync-slug">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Slug (System ID)</label>
                    <input type="text" name="role_slug" id="new_role_slug" class="form-control rounded-3 bg-light" placeholder="e.g. librarian" required readonly>
                </div>
                <p class="text-muted small mb-0">Permissions can be configured after the role is created.</p>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">Create Role</button>
            </div>
        </form>
    </div>
</div>
