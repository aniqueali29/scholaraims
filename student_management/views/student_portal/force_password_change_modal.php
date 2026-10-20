<?php
/**
 * Force Password Change on First Login Modal for Student Portal
 */
if (!empty($forcePasswordChange)):
?>
<div class="modal fade show" id="forcePasswordChangeModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-modal="true" role="dialog" style="display: block; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(4px);">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-0 py-3 px-4 d-flex align-items-center" style="background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%);">
                <h5 class="modal-title fw-bold text-white d-flex align-items-center mb-0" style="color: #ffffff !important; font-size: 1.1rem; letter-spacing: -0.01em;">
                    <i class="fas fa-shield-alt me-2 text-white" style="color: #ffffff !important; font-size: 1.15rem;"></i>Welcome! Set Your New Password
                </h5>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="portal_change_password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                <div class="modal-body p-4">
                    <div class="text-center mb-3">
                        <div class="d-inline-flex align-items-center justify-content-center text-primary rounded-circle mb-2" style="width: 52px; height: 52px; background: rgba(79, 70, 229, 0.1) !important;">
                            <i class="fas fa-key fs-3 text-primary"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Hello, <?= htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?>!</h6>
                        <p class="text-secondary small mb-0">
                            Because you logged in with your initial default password, your institution requires you to choose a new private password before accessing your student portal.
                        </p>
                    </div>

                    <?php if (!empty($_SESSION['portal_toast'])): ?>
                        <div class="alert alert-<?= htmlspecialchars($_SESSION['portal_toast']['type']); ?> py-2 px-3 small rounded-3 mb-3">
                            <?= htmlspecialchars($_SESSION['portal_toast']['message']); ?>
                        </div>
                        <?php unset($_SESSION['portal_toast']); ?>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-dark" for="forceNewPassword">New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="forceNewPassword" name="new_password" required
                                   placeholder="Minimum <?= (int)($credSettings['min_password_length'] ?? 6); ?> characters"
                                   minlength="<?= (int)($credSettings['min_password_length'] ?? 6); ?>" maxlength="1024" autocomplete="new-password">
                            <button type="button" class="btn btn-outline-secondary" data-password-toggle="forceNewPassword" aria-label="Show new password" aria-pressed="false">
                                <i class="fas fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-dark" for="forceConfirmPassword">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="forceConfirmPassword" name="confirm_password" required
                                   placeholder="Re-type your new password"
                                   minlength="<?= (int)($credSettings['min_password_length'] ?? 6); ?>" maxlength="1024" autocomplete="new-password">
                            <button type="button" class="btn btn-outline-secondary" data-password-toggle="forceConfirmPassword" aria-label="Show confirmation password" aria-pressed="false">
                                <i class="fas fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light justify-content-between px-4 py-3">
                    <a href="../auth/logout.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                        <i class="fas fa-sign-out-alt me-1"></i> Log Out
                    </a>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4" style="background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%); border: none;">
                        <i class="fas fa-check me-1"></i> Save &amp; Enter Portal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
