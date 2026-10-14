<?php
/**
 * Student Self-Service Password Change Modal
 * Enables students to update their password from the Student Portal profile menu
 * when allow_portal_self_service is enabled by the institution.
 */
if (!empty($credSettings['allow_portal_self_service']) && empty($forcePasswordChange)):
    $minLen = (int)($credSettings['min_password_length'] ?? 6);
?>
<div class="modal fade" id="selfServicePasswordModal" tabindex="-1" aria-labelledby="selfServicePasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-white border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="selfServicePasswordModalLabel">
                    <i class="ti ti-shield-lock text-primary fs-4"></i> Change Password
                </h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="portal_change_password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                <div class="modal-body p-4">
                    <p class="text-secondary small mb-3">
                        Enter your current password followed by your new password. Passwords must be at least <?= $minLen; ?> characters.
                    </p>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-dark" for="portal_current_password">Current Password</label>
                        <input type="password" class="form-control rounded-3" id="portal_current_password" name="current_password" required placeholder="Enter your current password" autocomplete="current-password">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-dark" for="portal_new_password">New Password</label>
                        <input type="password" class="form-control rounded-3" id="portal_new_password" name="new_password" required placeholder="Minimum <?= $minLen; ?> characters" minlength="<?= $minLen; ?>" autocomplete="new-password">
                        <div class="form-text small text-muted">Must be at least <?= $minLen; ?> characters long.</div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-dark" for="portal_confirm_password">Confirm New Password</label>
                        <input type="password" class="form-control rounded-3" id="portal_confirm_password" name="confirm_password" required placeholder="Re-type your new password" minlength="<?= $minLen; ?>" autocomplete="new-password">
                    </div>
                </div>

                <div class="modal-footer border-top bg-light justify-content-end gap-2 px-4 py-3">
                    <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4">
                        <i class="ti ti-check me-1"></i> Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
