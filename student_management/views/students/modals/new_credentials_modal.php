<?php
/**
 * New Student Credentials Ready Modal View Partial
 */
if (!empty($newStudentCreds)):
?>
<!-- New Student Credentials Ready Modal -->
<div class="modal fade" id="newStudentCredentialsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header bg-success-subtle border-bottom">
                <h5 class="modal-title text-success"><i class="ti ti-circle-check me-2"></i>Student Enrolled &amp; Credentials Ready</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-success-subtle text-success rounded-circle mb-2" style="width: 54px; height: 54px;">
                        <i class="ti ti-user-check fs-2"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($newStudentCreds['name'], ENT_QUOTES, 'UTF-8'); ?></h5>
                    <span class="badge bg-light text-dark font-monospace px-3 py-1">
                        Roll No: <?= htmlspecialchars($newStudentCreds['roll_no'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>

                <div class="p-3 bg-light rounded-3 border mb-3">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Class &amp; Section:</span>
                        <strong class="text-dark small">
                            <?= htmlspecialchars($newStudentCreds['class_name'] ?? 'General', ENT_QUOTES, 'UTF-8'); ?>
                            <?= !empty($newStudentCreds['section']) ? ' - Sec ' . htmlspecialchars($newStudentCreds['section'], ENT_QUOTES, 'UTF-8') : ''; ?>
                        </strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Portal Username:</span>
                        <strong class="text-primary font-monospace"><?= htmlspecialchars($newStudentCreds['username'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="text-secondary small">Initial Password:</span>
                        <div class="d-flex align-items-center gap-2">
                            <span class="font-monospace fw-bold text-dark fs-6" id="newPassDisplay"><?= htmlspecialchars($newStudentCreds['password'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="btnCopyNewPass" title="Copy to clipboard">
                                <i class="ti ti-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <p class="text-muted small text-center mb-0">
                    <i class="ti ti-info-circle me-1"></i> These credentials follow your institution's configured password structure.
                </p>
            </div>
            <div class="modal-footer justify-content-between">
                <a href="<?= htmlspecialchars(getAppBaseUrl()); ?>print-credential-slips?student_id=<?= (int)($newStudentCreds['student_id'] ?? 0); ?>"
                   target="_blank" class="btn btn-outline-secondary rounded-pill">
                    <i class="ti ti-printer me-1"></i> Print Admission Slip
                </a>
                <button type="button" class="btn-modal-save" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
document.addEventListener('DOMContentLoaded', function() {
    const modalEl = document.getElementById('newStudentCredentialsModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modal = new bootstrap.Modal(modalEl);
        modal.show();

        const btnCopy = document.getElementById('btnCopyNewPass');
        if (btnCopy) {
            btnCopy.addEventListener('click', function() {
                const pass = document.getElementById('newPassDisplay').textContent;
                navigator.clipboard.writeText(pass).then(() => {
                    if (typeof showToast === 'function') {
                        showToast('Password copied to clipboard!', 'success');
                    }
                });
            });
        }
    }
});
</script>
<?php endif; ?>
