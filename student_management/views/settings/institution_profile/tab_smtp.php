<?php
/**
 * ScholarAIMS - Institution Profile Tab: SMTP Mail Configuration Partial
 */
if (!defined('CSP_NONCE')) exit;

require_once dirname(__DIR__, 4) . '/includes/Mail/MailTemplate.php';

$emailTemplateUsage = [
    'auth_verify' => ['channel' => 'Auth & Security', 'usage' => 'Account verification', 'tags' => ['institution_name', 'verify_url']],
    'welcome' => ['channel' => 'Auth & Security', 'usage' => 'Verified account welcome', 'tags' => ['institution_name', 'name', 'login_url']],
    'password_reset_otp' => ['channel' => 'Auth & Security', 'usage' => 'Password reset OTP', 'tags' => ['institution_name', 'otp', 'expires_in']],
    'password_changed' => ['channel' => 'Auth & Security', 'usage' => 'Password changed notice', 'tags' => ['institution_name', 'login_url']],
    'session_delete_otp' => ['channel' => 'Auth & Security', 'usage' => 'Session deletion OTP', 'tags' => ['institution_name', 'otp', 'expires_in']],
    'backup_restore_otp' => ['channel' => 'Auth & Security', 'usage' => 'Backup restore OTP', 'tags' => ['institution_name', 'filename', 'otp', 'expires_in']],
    'registration_received' => ['channel' => 'Online Admissions', 'usage' => 'Application receipt', 'tags' => ['name', 'program_title', 'tracking_id', 'track_url']],
    'admission_approved' => ['channel' => 'Online Admissions', 'usage' => 'Application approved', 'tags' => ['institution_name', 'name', 'username', 'setup_url', 'expires_in']],
    'admission_rejected' => ['channel' => 'Online Admissions', 'usage' => 'Application rejected', 'tags' => ['institution_name', 'name', 'reason']],
    'fee_invoice' => ['channel' => 'Fee & Finance', 'usage' => 'Fee invoice', 'tags' => ['institution_name', 'student_name', 'roll_no', 'invoice_id', 'invoice_title', 'amount', 'due_date', 'login_url']],
    'payment_confirmation' => ['channel' => 'Fee & Finance', 'usage' => 'Payment receipt', 'tags' => ['student_name', 'invoice_id', 'invoice_title', 'amount_paid', 'status', 'payment_date']],
    'library_reservation_available' => ['channel' => 'Library', 'usage' => 'Reserved book available', 'tags' => ['institution_name', 'patron_name', 'book_title', 'holding_hours', 'expires_at', 'library_url']],
    'library_book_due_tomorrow' => ['channel' => 'Library', 'usage' => 'Book due tomorrow', 'tags' => ['institution_name', 'patron_name', 'book_title', 'due_date', 'library_url']],
    'library_book_overdue' => ['channel' => 'Library', 'usage' => 'Book overdue', 'tags' => ['institution_name', 'patron_name', 'book_title', 'due_date', 'library_url']],
    'staff_credentials' => ['channel' => 'Staff Management', 'usage' => 'Staff onboarding', 'tags' => ['institution_name', 'name', 'role', 'username', 'email', 'setup_url', 'expires_in']],
    'staff_password_reset' => ['channel' => 'Staff Management', 'usage' => 'Staff password reset', 'tags' => ['institution_name', 'name', 'admin_name', 'email', 'reset_url', 'expires_in']],
    'custom_notification' => ['channel' => 'General', 'usage' => 'Manual/custom email', 'tags' => ['institution_name', 'subject', 'message_html']],
];

if (!function_exists('iph_email_template_tags')) {
    function iph_email_template_tags(array $template, array $extraTags): array {
        $text = implode("\n", [
            (string)($template['subject'] ?? ''),
            (string)($template['intro'] ?? ''),
            (string)($template['note'] ?? ''),
            (string)($template['button_text'] ?? ''),
            (string)($template['button_url'] ?? ''),
            implode("\n", array_map('strval', $template['rows'] ?? [])),
        ]);

        preg_match_all('/{{\s*([a-zA-Z0-9_]+)\s*}}/', $text, $matches);
        return array_values(array_unique(array_merge($extraTags, $matches[1] ?? [])));
    }
}

$emailTemplates = [];
$emailOverrides = (isset($conn, $institution_id) && $conn instanceof mysqli)
    ? MailTemplate::overrides($conn, (int)$institution_id)
    : [];
foreach ($emailTemplateUsage as $key => $meta) {
    $template = MailTemplate::loadDefault($key);
    $override = $emailOverrides[$key] ?? [];
    $defaultSubject = (string)($template['subject'] ?? $key);
    $defaultIntro = trim(strip_tags((string)($template['intro'] ?? '')));
    $defaultNote = trim(strip_tags((string)($template['note'] ?? '')));
    $defaultButtonText = (string)($template['button_text'] ?? '');
    $defaultButtonUrl = (string)($template['button_url'] ?? '');
    $emailTemplates[] = [
        'key' => $key,
        'channel' => $meta['channel'],
        'usage' => $meta['usage'],
        'subject' => (string)($override['subject'] ?? $defaultSubject),
        'intro' => trim(strip_tags((string)($override['intro'] ?? $defaultIntro))),
        'note' => trim(strip_tags((string)($override['note'] ?? $defaultNote))),
        'button_text' => (string)($override['button_text'] ?? $defaultButtonText),
        'button_url' => (string)($override['button_url'] ?? $defaultButtonUrl),
        'default_subject' => $defaultSubject,
        'default_intro' => $defaultIntro,
        'default_note' => $defaultNote,
        'default_button_text' => $defaultButtonText,
        'default_button_url' => $defaultButtonUrl,
        'tags' => iph_email_template_tags(array_merge($template, $override), $meta['tags']),
        'customized' => isset($emailOverrides[$key]),
    ];
}
?>
<!-- ════ TAB 4: SMTP CONFIGURATION ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-smtp') ? 'active' : ''; ?>" id="tab-smtp">
    <form method="POST" id="ipFormSmtp" autocomplete="off">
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
                                <div class="iph-toggle-title">Library</div>
                                <div class="iph-toggle-desc">Reservations, reminders</div>
                            </div>
                            <label class="global-toggle-switch iph-toggle-small">
                                <input type="checkbox" name="smtp_library" value="true" <?php echo (($_ENV['SMTP_LIBRARY'] ?? 'true') === 'true') ? 'checked' : ''; ?>>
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
                            placeholder="e.g. Your Institution Name">
                    </div>
                </div>

                <div class="iph-row-2">
                    <div class="iph-field">
                        <label class="iph-label">SMTP Username</label>
                        <input type="text" name="mail_user" class="iph-input" 
                            value="<?php echo htmlspecialchars($_ENV['MAIL_USER'] ?? ''); ?>" 
                            placeholder="your_email@gmail.com"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false">
                    </div>
                    <div class="iph-field">
                        <label class="iph-label">SMTP Password</label>
                        <div class="iph-password-wrap">
                            <input type="password" name="mail_pass" id="mail_pass" class="iph-input iph-secret-input"
                                placeholder="••••••••••••" value="<?php echo htmlspecialchars($_ENV['MAIL_PASS'] ?? ''); ?>"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false">
                            <i class="fas fa-eye iph-password-eye" id="toggleSmtpPass" role="button" tabindex="0" aria-label="Show password"></i>
                        </div>
                        <p class="iph-hint iph-danger-hint"><i class="fas fa-exclamation-triangle"></i> For Gmail, use an <strong>App Password</strong>.</p>
                    </div>
                </div>

                <div class="iph-template-header">
                    <h6 class="iph-section-title"><i class="fas fa-envelope-open-text text-primary"></i> Email Templates</h6>
                    <p class="iph-hint iph-hint-tight">Edit the subject, opening message, and footer note used by system emails.</p>
                </div>

                <div class="iph-template-grid iph-email-template-grid">
                    <?php foreach ($emailTemplates as $tpl): ?>
                        <div class="iph-template-card iph-email-template-card">
                            <div class="iph-template-row">
                                <label class="iph-label iph-label-compact"><?php echo htmlspecialchars($tpl['usage']); ?></label>
                                <div class="iph-template-badge-row">
                                    <button type="button" class="iph-template-badge iph-template-default-btn js-email-template-default">Default</button>
                                    <?php if ($tpl['customized']): ?>
                                        <span class="iph-template-badge is-custom">Customized</span>
                                    <?php endif; ?>
                                    <span class="iph-template-badge"><?php echo htmlspecialchars($tpl['channel']); ?></span>
                                </div>
                            </div>
                            <input type="text" name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][subject]" class="iph-input iph-template-input" value="<?php echo htmlspecialchars($tpl['subject']); ?>" maxlength="255" data-default-value="<?php echo htmlspecialchars($tpl['default_subject']); ?>">
                            <textarea name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][intro]" class="iph-textarea iph-template-preview" data-default-value="<?php echo htmlspecialchars($tpl['default_intro']); ?>"><?php echo htmlspecialchars($tpl['intro']); ?></textarea>
                            <textarea name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][note]" class="iph-textarea iph-template-note" placeholder="Footer note" data-default-value="<?php echo htmlspecialchars($tpl['default_note']); ?>"><?php echo htmlspecialchars($tpl['note']); ?></textarea>
                            <div class="iph-template-button-row">
                                <input type="text" name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][button_text]" class="iph-input iph-template-button-text" value="<?php echo htmlspecialchars($tpl['button_text']); ?>" maxlength="100" placeholder="Button text" data-default-value="<?php echo htmlspecialchars($tpl['default_button_text']); ?>">
                                <input type="text" name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][button_url]" class="iph-input iph-template-button-url" value="<?php echo htmlspecialchars($tpl['button_url']); ?>" placeholder="Button URL / variable" data-default-value="<?php echo htmlspecialchars($tpl['default_button_url']); ?>">
                            </div>
                            <div class="iph-email-template-footer">
                                <div class="iph-template-meta"><?php echo htmlspecialchars($tpl['key']); ?></div>
                                <details class="iph-template-vars">
                                    <summary>Variables</summary>
                                    <div class="iph-template-token-row">
                                        <?php foreach ($tpl['tags'] as $tag): ?>
                                            <span class="iph-template-token">{{<?php echo htmlspecialchars($tag); ?>}}</span>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <button type="submit" class="smtp-btn-save">
                    <i class="fas fa-paper-plane iph-btn-icon"></i> Save SMTP &amp; Email Templates
                </button>

            </div>
        </div>
    </form>

    <div class="iph-mail-admin-grid">
        <div class="iph-panel iph-smtp-test-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-smtp"><i class="fas fa-vial"></i></div>
                <div>
                    <h5 class="iph-panel-title">Test SMTP</h5>
                    <p class="iph-panel-subtitle">Send one immediate test email using the current saved SMTP settings.</p>
                </div>
            </div>
            <div class="iph-panel-body">
                <div class="iph-test-inline-row">
                    <div class="iph-field iph-test-input-col">
                        <label class="iph-label" for="smtpTestEmail">Recipient</label>
                        <input type="email" id="smtpTestEmail" class="iph-input" value="<?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?>" placeholder="admin@example.com">
                    </div>
                    <div class="iph-test-btn-col">
                        <button type="button" class="iph-test-action-btn" id="smtpTestBtn">
                            <i class="fas fa-paper-plane iph-btn-icon"></i> Send Test Email
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
