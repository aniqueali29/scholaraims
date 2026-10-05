<?php
/**
 * ScholarAIMS - Reset Password & Password Display Modals Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card shadow-lg border-0">
            <div class="modal-header p-4 border-bottom-0"><h5 class="fw-bold mb-0">Reset Security Credentials</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form id="resetPasswordForm" data-staff-submit="reset-password">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="id" id="reset_staff_id">
                <div class="modal-body p-4 pt-0">
                    <div class="btn-group w-100 mb-3" role="group" aria-label="Password reset method">
                        <input type="radio" class="btn-check" name="reset_mode" id="reset_mode_link" value="link" checked>
                        <label class="btn btn-outline-primary" for="reset_mode_link"><i class="ti ti-mail-forward me-1"></i>Email Reset Link</label>
                        <input type="radio" class="btn-check" name="reset_mode" id="reset_mode_direct" value="direct">
                        <label class="btn btn-outline-primary" for="reset_mode_direct"><i class="ti ti-key me-1"></i>Set Password Now</label>
                    </div>
                    <p class="text-muted small mb-0" id="resetPasswordHelp">This will disable the current password and email a secure one-time link to the staff member.</p>
                    <div class="d-none mt-3" id="directPasswordFields">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="staff_new_password">New Password</label>
                            <input type="password" class="form-control" id="staff_new_password" name="new_password" minlength="8" maxlength="1024" autocomplete="new-password" placeholder="Minimum 8 characters">
                        </div>
                        <div>
                            <label class="form-label fw-semibold" for="staff_confirm_password">Confirm Password</label>
                            <input type="password" class="form-control" id="staff_confirm_password" name="confirm_password" minlength="8" maxlength="1024" autocomplete="new-password" placeholder="Re-enter the new password">
                        </div>
                        <p class="text-muted small mt-2 mb-0">The password will become active immediately and will not be sent by email.</p>
                    </div>
                </div>
                <div class="modal-footer p-4 pt-0 border-top-0"><button type="submit" id="resetPasswordSubmit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold">Send Reset Link</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Success Password Display Modal -->
<div class="modal fade" id="passwordDisplayModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered staff-result-dialog">
        <div class="modal-content modal-card modal-card-soft shadow-lg border-0">
            <div class="modal-body staff-result-body text-center">
                <div class="staff-success-icon"><i class="ti ti-check"></i></div>
                <h4 class="staff-result-title" id="pwdModalTitle">Operation Successful</h4>
                <p class="staff-result-message" id="pwdModalDesc">Credentials updated successfully.</p>
                <button type="button" id="pwdModalCloseBtn" class="btn btn-primary w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
