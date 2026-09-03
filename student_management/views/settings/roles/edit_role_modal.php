<?php
/**
 * ScholarAIMS - Edit Role Permissions Modal View Partial
 */
?>
<div class="modal fade" id="editRoleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form id="editRoleForm" data-role-submit="edit-role" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Configure Role & Designation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="roleEditContent">
                <!-- Loaded via AJAX -->
                <div class="text-center py-5">
                    <div class="spinner-border text-primary"></div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <input type="hidden" name="role_id" id="edit_role_id_val">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success rounded-pill px-4">Save Role & Designation</button>
            </div>
        </form>
    </div>
</div>
