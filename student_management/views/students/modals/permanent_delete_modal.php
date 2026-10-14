<?php
/** OTP-protected permanent student removal modal. */
?>
<div class="modal fade" id="permanentDeleteModal" tabindex="-1" aria-labelledby="permanentDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title text-danger" id="permanentDeleteModalLabel"><i class="fas fa-user-times me-2"></i>Permanently Remove Student</h5>
                    <div class="text-muted small">Available only to accounts with the permanent student deletion permission.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="permanentDeleteStudentId">
                <div id="permanentDeleteLoading" class="text-center py-4">
                    <span class="spinner-border spinner-border-sm me-2"></span>Checking student dependencies…
                </div>
                <div id="permanentDeleteContent" class="d-none">
                    <div class="alert alert-danger mb-3">
                        <strong id="permanentDeleteTarget"></strong><br>
                        This permanently removes the student's operational admission, academic, finance, and portal records. Immutable audit and security evidence is retained without the student link.
                    </div>
                    <div id="permanentDeleteBlocked" class="alert alert-warning d-none"></div>
                    <div id="permanentDeleteDependencySummary" class="small text-muted mb-3"></div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="permanentDeleteReason" class="form-label">Reason</label>
                            <textarea id="permanentDeleteReason" class="form-control" rows="2" maxlength="500" placeholder="Reason for permanent removal" required></textarea>
                        </div>
                        <div class="col-md-6">
                            <label for="permanentDeletePassword" class="form-label">Your account password</label>
                            <input type="password" id="permanentDeletePassword" class="form-control" autocomplete="current-password" required>
                        </div>
                        <div class="col-md-6">
                            <label for="permanentDeleteTypedRoll" class="form-label">Type the exact roll number</label>
                            <input type="text" id="permanentDeleteTypedRoll" class="form-control" autocomplete="off" required>
                        </div>
                        <div class="col-md-6">
                            <label for="permanentDeleteOtp" class="form-label">Verification code</label>
                            <div class="input-group">
                                <input type="text" id="permanentDeleteOtp" class="form-control" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                                <button type="button" class="btn btn-outline-primary" id="permanentDeleteSendOtp">Send code</button>
                            </div>
                            <div class="form-text" id="permanentDeleteOtpHint"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="permanentDeleteConfirm" disabled>
                    <i class="fas fa-trash-alt me-1"></i>Permanently Remove Student
                </button>
            </div>
        </div>
    </div>
</div>
