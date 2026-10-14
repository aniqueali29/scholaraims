<?php
if (!defined('CSP_NONCE') || empty($canManageLoginSecurity)) exit;

$bypassActive = !empty($login_security_settings['active']);
$bypassUntil = (int)($login_security_settings['until'] ?? 0);
$bypassReason = (string)($login_security_settings['reason'] ?? '');
?>
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-security-testing') ? 'active' : ''; ?>" id="tab-security-testing">
    <form method="POST" id="ipFormSecurityTesting">
        <?php echo getCSRFTokenField(); ?>
        <input type="hidden" name="active_tab" class="iph-active-tab-input" value="tab-security-testing">
        <input type="hidden" name="update_login_security" value="1">

        <div class="iph-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-captcha"><i class="fas fa-user-shield"></i></div>
                <h5 class="iph-panel-title">Login Security Testing</h5>
            </div>
            <div class="iph-panel-body">
                <div class="alert alert-warning border-0 mb-4">
                    <strong><i class="fas fa-exclamation-triangle me-1"></i> Testing only.</strong>
                    This temporarily lets unverified accounts from this institution sign in. Password, account status, suspension, and two-factor checks still apply.
                </div>

                <div class="iph-field">
                    <div class="form-check form-switch">
                        <input type="checkbox" class="form-check-input" role="switch" id="verification_bypass_enabled" name="verification_bypass_enabled" value="1" <?php echo $bypassActive ? 'checked' : ''; ?>>
                        <label class="form-check-label fw-bold" for="verification_bypass_enabled">Allow unverified accounts during testing</label>
                    </div>
                    <p class="iph-hint mb-0">
                        Current status: <strong class="<?php echo $bypassActive ? 'text-danger' : 'text-success'; ?>"><?php echo $bypassActive ? 'Active until ' . htmlspecialchars(date('d M Y, h:i A T', $bypassUntil)) : 'Off'; ?></strong>
                    </p>
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label" for="verification_bypass_duration">Automatic Expiry</label>
                        <select name="verification_bypass_duration" id="verification_bypass_duration" class="iph-input">
                            <option value="15">15 minutes</option>
                            <option value="60">1 hour</option>
                            <option value="240">4 hours</option>
                        </select>
                    </div>
                    <div class="iph-field">
                        <label class="iph-label" for="verification_bypass_reason">Testing Reason</label>
                        <input type="text" name="verification_bypass_reason" id="verification_bypass_reason" class="iph-input" maxlength="200" value="<?php echo htmlspecialchars($bypassReason); ?>" placeholder="e.g. Validate a newly created staff login">
                    </div>
                </div>

                <button type="submit" class="smtp-btn-save">
                    <i class="fas fa-save iph-btn-icon"></i> Save Security Testing Settings
                </button>
            </div>
        </div>
    </form>
</div>
