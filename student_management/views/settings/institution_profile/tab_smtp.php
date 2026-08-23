<?php
/**
 * ScholarAIMS - Institution Profile Tab: SMTP Mail Configuration Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- ════ TAB 4: SMTP CONFIGURATION ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-smtp') ? 'active' : ''; ?>" id="tab-smtp">
    <form method="POST" id="ipFormSmtp">
        <?php echo getCSRFTokenField(); ?>
        <input type="hidden" name="active_tab" class="iph-active-tab-input" value="<?php echo htmlspecialchars($active_tab); ?>">
        <input type="hidden" name="update_smtp" value="1">

        <div class="iph-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-smtp"><i class="fas fa-envelope-open-text"></i></div>
                <h5 class="iph-panel-title">SMTP (Email) Configuration</h5>
            </div>
            <div class="iph-panel-body">
                
                <!-- Master Service Toggle -->
                <div class="iph-section-toggle">
                    <div>
                        <h6 class="iph-section-title"><i class="fas fa-power-off text-primary"></i> Email Service Status</h6>
                        <p class="iph-hint iph-hint-tight">Turn this OFF to instantly pause all outgoing system emails globally.</p>
                    </div>
                    <label class="global-toggle-switch">
                        <input type="checkbox" name="smtp_enabled" id="smtp_enabled" value="true" <?php echo (($_ENV['SMTP_ENABLED'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                        <span class="global-toggle-slider"></span>
                    </label>
                </div>

                <!-- Granular Service Toggles -->
                <div class="iph-toggle-section">
                    <h6 class="iph-subsection-title"><i class="fas fa-sliders-h"></i> Module-Specific Toggles</h6>
                    
                    <div class="iph-toggle-grid">
                        <div class="iph-toggle-card">
                            <div>
                                <div class="iph-toggle-title">Auth &amp; Security</div>
                                <div class="iph-toggle-desc">OTPs, PW Resets</div>
                            </div>
                            <label class="global-toggle-switch iph-toggle-small">
                                <input type="checkbox" name="smtp_auth_sec" value="true" <?php echo (($_ENV['SMTP_AUTH_SEC'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                        
                        <div class="iph-toggle-card">
                            <div>
                                <div class="iph-toggle-title">Online Admissions</div>
                                <div class="iph-toggle-desc">Registration Receipts</div>
                            </div>
                            <label class="global-toggle-switch iph-toggle-small">
                                <input type="checkbox" name="smtp_enrollment" value="true" <?php echo (($_ENV['SMTP_ENROLLMENT'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>

                        <div class="iph-toggle-card">
                            <div>
                                <div class="iph-toggle-title">Fee &amp; Finance</div>
                                <div class="iph-toggle-desc">Invoices, Receipts</div>
                            </div>
                            <label class="global-toggle-switch iph-toggle-small">
                                <input type="checkbox" name="smtp_finance" value="true" <?php echo (($_ENV['SMTP_FINANCE'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>

                        <div class="iph-toggle-card">
                            <div>
                                <div class="iph-toggle-title">Staff Management</div>
                                <div class="iph-toggle-desc">Onboarding Info</div>
                            </div>
                            <label class="global-toggle-switch iph-toggle-small">
                                <input type="checkbox" name="smtp_staff_mgmt" value="true" <?php echo (($_ENV['SMTP_STAFF_MGMT'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label">SMTP Host</label>
                        <input type="text" name="mail_host" class="iph-input" 
                            value="<?php echo htmlspecialchars($_ENV['MAIL_HOST'] ?? 'smtp.gmail.com'); ?>" 
                            placeholder="e.g. smtp.gmail.com">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">SMTP Port</label>
                        <input type="number" name="mail_port" class="iph-input" 
                            value="<?php echo htmlspecialchars($_ENV['MAIL_PORT'] ?? '587'); ?>" 
                            placeholder="587 or 465">
                    </div>
                </div>

                <div class="iph-field">
                    <label class="iph-label">Delivery Mode</label>
                    <select name="mail_mode" class="iph-input">
                        <?php $mailMode = $_ENV['MAIL_MODE'] ?? 'sync'; ?>
                        <option value="sync" <?php echo ($mailMode === 'sync') ? 'selected' : ''; ?>>Send immediately</option>
                        <option value="queue" <?php echo ($mailMode === 'queue') ? 'selected' : ''; ?>>Queue normal emails</option>
                        <option value="log" <?php echo ($mailMode === 'log') ? 'selected' : ''; ?>>Log only / development</option>
                    </select>
                    <p class="iph-hint">OTP and security emails stay immediate unless SMTP is disabled.</p>
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label">Sender Email (From)</label>
                        <input type="email" name="mail_from" class="iph-input" 
                            value="<?php echo htmlspecialchars($_ENV['MAIL_FROM'] ?? ''); ?>" 
                            placeholder="noreply@yourdomain.com">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">Sender Name</label>
                        <input type="text" name="mail_from_name" class="iph-input" 
                            value="<?php echo htmlspecialchars($_ENV['MAIL_FROM_NAME'] ?? ''); ?>" 
                            placeholder="e.g. ScholarAims Academy">
                    </div>
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label">SMTP Username</label>
                        <input type="text" name="mail_user" class="iph-input" 
                            value="<?php echo htmlspecialchars($_ENV['MAIL_USER'] ?? ''); ?>" 
                            placeholder="your_email@gmail.com">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">SMTP Password</label>
                        <div class="iph-password-wrap">
                            <input type="password" name="mail_pass" id="mail_pass" class="iph-input" 
                                placeholder="••••••••••••" value="<?php echo htmlspecialchars($_ENV['MAIL_PASS'] ?? ''); ?>">
                            <i class="fas fa-eye iph-password-eye" id="toggleSmtpPass" role="button" tabindex="0" aria-label="Show password"></i>
                        </div>
                        <p class="iph-hint iph-danger-hint"><i class="fas fa-exclamation-triangle"></i> For Gmail, use an <strong>App Password</strong>.</p>
                    </div>
                </div>

                <button type="submit" class="smtp-btn-save">
                    <i class="fas fa-paper-plane iph-btn-icon"></i> Save SMTP Configuration
                </button>

            </div>
        </div>
    </form>

    <div class="iph-grid-equal iph-mail-admin-grid">
        <div class="iph-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-smtp"><i class="fas fa-vial"></i></div>
                <h5 class="iph-panel-title">Test SMTP</h5>
            </div>
            <div class="iph-panel-body">
                <div class="iph-field">
                    <label class="iph-label">Recipient</label>
                    <input type="email" id="smtpTestEmail" class="iph-input" value="<?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?>" placeholder="admin@example.com">
                    <p class="iph-hint">Sends one immediate test email using the current saved SMTP settings.</p>
                </div>
                <button type="button" class="smtp-btn-save iph-mail-action-btn" id="smtpTestBtn">
                    <i class="fas fa-paper-plane iph-btn-icon"></i> Send Test Email
                </button>
            </div>
        </div>

        <div class="iph-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-smtp"><i class="fas fa-list-check"></i></div>
                <h5 class="iph-panel-title">Email Logs</h5>
            </div>
            <div class="iph-panel-body">
                <div class="iph-mail-log-filters">
                    <select id="emailLogStatus" class="iph-input">
                        <option value="">All statuses</option>
                        <option value="sent">Sent</option>
                        <option value="failed">Failed</option>
                        <option value="queued">Queued</option>
                        <option value="skipped">Skipped</option>
                    </select>
                    <input type="search" id="emailLogSearch" class="iph-input" placeholder="Search recipient, subject, template">
                    <button type="button" class="iph-mail-icon-btn" id="emailLogsRefresh" title="Refresh logs">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
                <div class="iph-mail-log-list" id="emailLogList">
                    <div class="iph-mail-empty">Loading email logs...</div>
                </div>
            </div>
        </div>
    </div>
</div>
