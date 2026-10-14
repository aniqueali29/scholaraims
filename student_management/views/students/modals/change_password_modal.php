<?php
/**
 * Student Change Password Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Change Password Modal -->
<div class="modal fade" id="changePasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-key me-2 text-primary"></i>Change Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="students.php" id="changePasswordForm" data-ajax-self="1">
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_password">
                    <input type="hidden" name="student_id" id="cp_student_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <p class="text-secondary small mb-4">Changing password for <strong id="cp_student_name" class="text-dark"></strong></p>
                    
                    <div class="mb-2">
                        <label class="form-label-pro">New Password</label>
                        <input type="text" class="form-control-pro" name="new_password" required placeholder="Enter new password">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-save">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
