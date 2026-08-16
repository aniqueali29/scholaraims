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
                    <p class="text-muted small">Provide a custom password or leave blank to auto-generate a secure random one.</p>
                    <input type="password" name="new_password" id="reset_new_password" class="form-control rounded-3" placeholder="Custom Password (Optional)" minlength="8">
                </div>
                <div class="modal-footer p-4 pt-0 border-top-0"><button type="submit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold">Reset Now</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Success Password Display Modal -->
<div class="modal fade" id="passwordDisplayModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content modal-card modal-card-soft shadow-lg border-0">
            <div class="modal-body p-4 text-center">
                <div class="p-3 bg-success bg-opacity-10 rounded-circle d-inline-block mb-3"><i class="ti ti-circle-check fs-9 text-success"></i></div>
                <h4 class="fw-bold mb-1" id="pwdModalTitle">Operation Success</h4>
                <p class="text-muted small" id="pwdModalDesc">Credential updated successfully.</p>
                <div class="p-3 bg-light rounded-4 border my-4">
                    <div class="h3 fw-bold mb-0 text-success staff-email-title"><i class="ti ti-mail me-2"></i>Email Sent</div>
                    <div class="small text-muted mt-2">Credentials sent to staff email</div>
                </div>
                <button type="button" id="pwdModalCloseBtn" class="btn btn-dark w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
