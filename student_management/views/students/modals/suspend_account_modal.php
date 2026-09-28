<?php
/**
 * Student Account Suspension / Activation Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Suspend/Activate Modal -->
<div class="modal fade" id="suspendAccountModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sa_title"><i class="fas fa-ban me-2 text-danger"></i>Suspend Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="students.php" id="suspendAccountForm" data-ajax-self="1">
                <div class="modal-body">
                    <input type="hidden" name="action" value="suspend_account">
                    <input type="hidden" name="student_id" id="sa_student_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label-pro">Action</label>
                        <select class="form-control-pro" name="suspension_type" id="sa_type">
                            <option value="suspend">Suspend Account</option>
                            <option value="activate">Activate Account</option>
                        </select>
                    </div>

                    <div class="mb-3" id="sa_reason_div">
                        <label class="form-label-pro">Reason for Suspension</label>
                        <textarea class="form-control-pro" name="reason" id="sa_reason" rows="3" placeholder="e.g. Disciplinary action..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-danger" id="sa_submit">Confirm Suspension</button>
                </div>
            </form>
        </div>
    </div>
</div>
