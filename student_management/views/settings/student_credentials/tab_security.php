<?php
/**
 * Tab 2: Portal Login & Security Rules Partial
 */
?>
<div class="row g-4">
    <div class="col-lg-8">
        <form id="scSecurityForm" method="POST" action="student_credential_settings.php">
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <!-- Hidden mirrors of tab 1 fields to maintain atomic saves -->
            <input type="hidden" name="password_pattern" value="<?= htmlspecialchars($settings['password_pattern'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="password_prefix" value="<?= htmlspecialchars($settings['password_prefix'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="fixed_password" value="<?= htmlspecialchars($settings['fixed_password'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="dob_format" value="<?= htmlspecialchars($settings['dob_format'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="roll_transform" value="<?= htmlspecialchars($settings['roll_transform'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="username_prefix" value="<?= htmlspecialchars($settings['username_prefix'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="username_pattern" value="<?= htmlspecialchars($settings['username_pattern'], ENT_QUOTES, 'UTF-8'); ?>">

            <div class="sc-card">
                <div class="sc-card-header">
                    <h5 class="sc-card-title">
                        <i class="ti ti-shield-lock"></i>
                        <span>Student Portal Access &amp; Authentication Rules</span>
                    </h5>
                    <span class="badge rounded-pill bg-success-subtle text-success fw-semibold px-3 py-1">
                        Hardened Baseline
                    </span>
                </div>
                <div class="sc-card-body">
                    <!-- Rule 1: Allow Roll Number Login -->
                    <div class="sc-toggle-box">
                        <div class="sc-toggle-text">
                            <div class="sc-toggle-title">
                                <i class="ti ti-number text-primary"></i> Allow Login via Roll Number
                            </div>
                            <p class="sc-toggle-desc">
                                Permits students to log into the portal by directly typing their Roll Number (e.g. <code>25-CH-01</code> or <code>25ch01</code>) in the login gateway identifier field, in addition to standard Username or Email.
                            </p>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="allow_roll_login" name="allow_roll_login" value="1" <?= !empty($settings['allow_roll_login']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <!-- Rule 2: Force Password Change on First Login -->
                    <div class="sc-toggle-box">
                        <div class="sc-toggle-text">
                            <div class="sc-toggle-title">
                                <i class="ti ti-rotate-clockwise-2 text-warning"></i> Force Password Change on First Login
                            </div>
                            <p class="sc-toggle-desc">
                                When students log in for the first time using their initial default password, they will be required to choose a private custom password before they can access their dashboard, grades, and attendance records.
                            </p>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="force_password_change" name="force_password_change" value="1" <?= !empty($settings['force_password_change']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <!-- Rule 3: Allow Portal Self-Service Password Reset -->
                    <div class="sc-toggle-box">
                        <div class="sc-toggle-text">
                            <div class="sc-toggle-title">
                                <i class="ti ti-user-cog text-info"></i> Student Portal Password Self-Service
                            </div>
                            <p class="sc-toggle-desc">
                                Enables students to update their password at any time directly within their Student Portal profile settings by verifying their existing password.
                            </p>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="allow_portal_self_service" name="allow_portal_self_service" value="1" <?= !empty($settings['allow_portal_self_service']) ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <!-- Rule 4: Minimum Password Length -->
                    <div class="mt-4 pt-3 border-top">
                        <div class="row align-items-center">
                            <div class="col-md-7">
                                <label class="sc-form-label mb-1" for="min_password_length">Minimum Password Length</label>
                                <div class="sc-form-hint mt-0">
                                    Enforces minimum length constraint when students update their password via self-service or first-login prompts.
                                </div>
                            </div>
                            <div class="col-md-5 d-flex justify-content-md-end mt-2 mt-md-0">
                                <div class="input-group sc-input-group-compact">
                                    <input type="number" class="form-control sc-input text-center fw-semibold" id="min_password_length" name="min_password_length"
                                           value="<?= (int)($settings['min_password_length'] ?? 6); ?>" min="4" max="32" required>
                                    <span class="input-group-text">Characters</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm" id="btnSaveSecurity">
                    <i class="ti ti-device-floppy me-1"></i> Save Security Rules
                </button>
            </div>
        </form>
    </div>

    <!-- Security Info Summary -->
    <div class="col-lg-4">
        <div class="sc-card">
            <div class="sc-card-header">
                <h6 class="sc-card-title">
                    <i class="ti ti-shield-check text-success"></i> Security Compliance
                </h6>
            </div>
            <div class="sc-card-body">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <i class="ti ti-lock text-primary fs-4 mt-1"></i>
                    <div>
                        <strong class="d-block text-dark small">Bcrypt Salted Hashes</strong>
                        <span class="text-secondary small">All passwords stored in the database are hashed with standard Blowfish Bcrypt encryption. Plain text is never stored.</span>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3 mb-3">
                    <i class="ti ti-database-search text-info fs-4 mt-1"></i>
                    <div>
                        <strong class="d-block text-dark small">Strict Tenant Isolation</strong>
                        <span class="text-secondary small">Login queries and password changes are bounded strictly by <code>institution_id</code> preventing cross-tenant access.</span>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3">
                    <i class="ti ti-history text-warning fs-4 mt-1"></i>
                    <div>
                        <strong class="d-block text-dark small">Administrative Auditing</strong>
                        <span class="text-secondary small">All individual resets, batch resets, and policy modifications are permanently recorded in the Audit Logs.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
