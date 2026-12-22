<?php
/**
 * ScholarAIMS - Institution Profile Tab: Leadership & Info Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ════ TAB 2: LEADERSHIP & INFO ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-leadership') ? 'active' : ''; ?>" id="tab-leadership">
    <div class="iph-grid-equal">
        <div>
            <!-- Head of Institution -->
            <form class="iph-panel iph-section-form" method="post" action="institution_profile.php">
                <?= getCSRFTokenField() ?>
                <input type="hidden" name="profile_section" value="leadership">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-leadership"><i class="fas fa-user-tie"></i></div>
                    <h5 class="iph-panel-title">Head of Institution</h5>
                    <button type="submit" class="iph-save-btn" aria-label="Save head of institution">
                        <i class="ti ti-device-floppy" aria-hidden="true"></i> Save
                    </button>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Principal / Admin Name</label>
                            <input type="text" name="principal_name" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['principal_name'] ?? ''); ?>"
                                placeholder="Full Name">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Direct Contact Number</label>
                            <input type="text" name="principal_phone" class="iph-input"
                                value="<?php echo htmlspecialchars($institution['principal_phone'] ?? ''); ?>"
                                placeholder="+1 234 567 890">
                        </div>
                    </div>
                </div>
            </form>

            <!-- Security Links -->
            <div class="iph-panel">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-security"><i class="fas fa-shield-alt"></i></div>
                    <h5 class="iph-panel-title">Security &amp; Access Controls</h5>
                </div>
                <div class="iph-panel-body iph-actions-row">
                    <button type="button" id="btnStaffManagement" class="iph-outline-btn iph-action-flex">
                        <i class="fas fa-users-cog"></i> Manage Staff Access
                    </button>
                    <button type="button" id="btnSetup2fa" class="iph-outline-btn btn-teal iph-action-flex">
                        <i class="fas fa-lock"></i> Setup 2FA
                    </button>
                </div>
            </div>
        </div>

        <div>
            <!-- Institution Overview Details -->
            <div class="iph-panel">
                <div class="iph-panel-header">
                    <div class="iph-panel-icon iph-panel-icon-id"><i class="fas fa-id-card"></i></div>
                    <h5 class="iph-panel-title">Institution Details</h5>
                </div>
                <div class="iph-panel-body">
                    <div class="iph-info-row">
                        <span class="iph-info-key">ID Code</span>
                        <span class="iph-info-val iph-code-val"><?php echo htmlspecialchars($institution['institution_code'] ?? ''); ?></span>
                    </div>
                    <div class="iph-info-row">
                        <span class="iph-info-key">Status</span>
                        <span class="iph-info-val iph-status-active">Active</span>
                    </div>
                    <div class="iph-info-row">
                        <span class="iph-info-key">Portal</span>
                        <span class="iph-info-val">Verified</span>
                    </div>
                    <div class="iph-info-row">
                        <span class="iph-info-key">Email</span>
                        <span class="iph-info-val iph-email-val"><?php echo htmlspecialchars($institution['email'] ?? ''); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
