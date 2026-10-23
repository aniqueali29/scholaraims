<?php
/** ScholarAIMS - Institution Profile: Email Configuration */
if (!defined('CSP_NONCE')) exit;

require_once dirname(__DIR__, 4) . '/includes/Mail/MailTemplate.php';
require_once dirname(__DIR__, 4) . '/includes/Mail/MailConfig.php';

$smtp = MailConfig::smtp();
$smtpPasswordConfigured = $smtp['pass'] !== '';
$mailMode = MailConfig::mode();
$mailModeLabels = ['sync' => 'Send immediately', 'queue' => 'Queue emails', 'log' => 'Log only / development'];
$mailServerConfigured = $smtp['host'] !== '' && $smtp['from'] !== '' && $smtp['user'] !== '' && $smtpPasswordConfigured;
$brevoWebhookConfigured = MailConfig::value('BREVO_WEBHOOK_TOKEN') !== '' && MailConfig::value('BREVO_WEBHOOK_ID') !== '';

$emailTemplateUsage = [
    'auth_verify' => ['Auth & Security', 'Account verification', ['institution_name', 'verify_url']],
    'welcome' => ['Auth & Security', 'Verified account welcome', ['institution_name', 'name', 'login_url']],
    'password_reset_otp' => ['Auth & Security', 'Password reset OTP', ['institution_name', 'otp', 'expires_in']],
    'password_changed' => ['Auth & Security', 'Password changed notice', ['institution_name', 'login_url']],
    'student_email_change_otp' => ['Auth & Security', 'Student email change OTP', ['institution_name', 'otp', 'expires_in']],
    'session_delete_otp' => ['Auth & Security', 'Session deletion OTP', ['institution_name', 'otp', 'expires_in']],
    'backup_restore_otp' => ['Auth & Security', 'Backup restore OTP', ['institution_name', 'filename', 'otp', 'expires_in']],
    'student_permanent_delete_otp' => ['Auth & Security', 'Permanent student removal OTP', ['institution_name', 'student_name', 'roll_no', 'otp', 'expires_in']],
    'lifecycle_transfer_fee_override_otp' => ['Auth & Security', 'Lifecycle transfer fee edit OTP', ['institution_name', 'transfer_type', 'student_name', 'roll_no', 'otp', 'expires_in']],
    'fee_payment_override_otp' => ['Auth & Security', 'Exceptional payment amount OTP', ['institution_name', 'student_name', 'roll_no', 'voucher_reference', 'otp', 'expires_in']],
    'security_alert' => ['Auth & Security', 'Security alert notification', ['institution_name', 'alert_type', 'severity', 'account', 'ip_address', 'location', 'device', 'occurrences', 'detected_at', 'button_url']],
    'registration_received' => ['Online Admissions', 'Application receipt', ['name', 'program_title', 'tracking_id', 'track_url']],
    'admission_approved' => ['Online Admissions', 'Application approved', ['institution_name', 'name', 'username', 'setup_url', 'expires_in']],
    'admission_rejected' => ['Online Admissions', 'Application rejected', ['institution_name', 'name', 'reason']],
    'provisional_reserved' => ['Admissions', 'Provisional seat reserved', ['institution_name', 'name', 'provisional_reference', 'program_title', 'reservation_expires', 'challan_url']],
    'admission_confirmed' => ['Admissions', 'Final admission confirmed', ['institution_name', 'name', 'roll_no', 'username', 'setup_url', 'expires_in']],
    'fee_exemption_approval_request' => ['Admissions', 'Concession approval request', ['institution_name', 'approver_name', 'student_name', 'roll_no', 'request_number', 'concession_type', 'approval_url']],
    'fee_exemption_approved' => ['Admissions', 'Concession approved notice', ['institution_name', 'student_name', 'student_reference', 'request_number', 'concession_type', 'decision']],
    'fee_exemption_rejected' => ['Admissions', 'Concession rejected notice', ['institution_name', 'student_name', 'student_reference', 'request_number', 'concession_type', 'decision', 'rejection_reason']],
    'fee_invoice' => ['Fee & Finance', 'Fee invoice', ['institution_name', 'student_name', 'roll_no', 'invoice_id', 'invoice_title', 'amount', 'due_date', 'login_url']],
    'payment_confirmation' => ['Fee & Finance', 'Payment receipt', ['student_name', 'invoice_id', 'invoice_title', 'amount_paid', 'status', 'payment_date']],
    'library_reservation_available' => ['Library', 'Reserved book available', ['institution_name', 'patron_name', 'book_title', 'holding_hours', 'expires_at', 'library_url']],
    'library_book_due_tomorrow' => ['Library', 'Book due tomorrow', ['institution_name', 'patron_name', 'book_title', 'due_date', 'library_url']],
    'library_book_overdue' => ['Library', 'Book overdue', ['institution_name', 'patron_name', 'book_title', 'due_date', 'library_url']],
    'staff_credentials' => ['Staff Management', 'Staff onboarding', ['institution_name', 'name', 'role', 'username', 'email', 'setup_url', 'expires_in']],
    'staff_password_reset' => ['Staff Management', 'Staff password reset', ['institution_name', 'name', 'admin_name', 'email', 'reset_url', 'expires_in']],
    'custom_notification' => ['General', 'Manual/custom email', ['institution_name', 'subject', 'message_html']],
];

if (!function_exists('iph_email_template_tags')) {
    function iph_email_template_tags(array $template, array $extraTags): array {
        $text = implode("\n", [
            (string)($template['subject'] ?? ''), (string)($template['intro'] ?? ''),
            (string)($template['note'] ?? ''), (string)($template['button_text'] ?? ''),
            (string)($template['button_url'] ?? ''), implode("\n", array_map('strval', $template['rows'] ?? [])),
        ]);
        preg_match_all('/{{\s*([a-zA-Z0-9_]+)\s*}}/', $text, $matches);
        return array_values(array_unique(array_merge($extraTags, $matches[1] ?? [])));
    }
}

$emailTemplates = [];
$emailOverrides = (isset($conn, $institution_id) && $conn instanceof mysqli) ? MailTemplate::overrides($conn, (int)$institution_id) : [];
foreach ($emailTemplateUsage as $key => [$channel, $usage, $extraTags]) {
    $template = MailTemplate::loadDefault($key);
    $override = $emailOverrides[$key] ?? [];
    $defaults = [
        'subject' => (string)($template['subject'] ?? $key),
        'intro' => trim(strip_tags((string)($template['intro'] ?? ''))),
        'note' => trim(strip_tags((string)($template['note'] ?? ''))),
        'button_text' => (string)($template['button_text'] ?? ''),
        'button_url' => (string)($template['button_url'] ?? ''),
    ];
    $emailTemplates[] = array_merge([
        'key' => $key, 'channel' => $channel, 'usage' => $usage,
        'tags' => iph_email_template_tags(array_merge($template, $override), $extraTags),
        'customized' => isset($emailOverrides[$key]),
    ], array_map(static fn($value) => trim(strip_tags((string)$value)), array_merge($defaults, $override)), [
        'default_subject' => $defaults['subject'], 'default_intro' => $defaults['intro'],
        'default_note' => $defaults['note'], 'default_button_text' => $defaults['button_text'],
        'default_button_url' => $defaults['button_url'],
    ]);
}
?>
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-smtp') ? 'active' : ''; ?>" id="tab-smtp">
<form method="POST" id="ipFormSmtp" autocomplete="off">
    <?php echo getCSRFTokenField(); ?>
    <input type="hidden" name="active_tab" class="iph-active-tab-input" value="<?php echo htmlspecialchars($active_tab); ?>">
    <input type="hidden" name="update_smtp" value="1">

    <div class="iph-panel">
        <div class="iph-panel-header iph-email-panel-header">
            <div class="iph-panel-icon iph-panel-icon-smtp"><i class="fas fa-envelope-open-text"></i></div>
            <div class="iph-email-heading"><h5 class="iph-panel-title">Email Configuration</h5><p class="iph-panel-subtitle">Delivery controls and protected account setup.</p></div>
            <?php if (!empty($canManageGlobalSmtp)): ?>
                <button type="button" class="iph-outline-action" data-bs-toggle="modal" data-bs-target="#emailSetupModal"><i class="fas fa-pen"></i> Edit Email Setup</button>
            <?php endif; ?>
        </div>
        <div class="iph-panel-body">
            <?php if (empty($canManageGlobalSmtp)): ?>
                <div class="alert alert-info">System email settings are locked by the server administrator. You can still customize email templates.</div><fieldset disabled>
            <?php endif; ?>
            <div class="iph-section-toggle">
                <div><h6 class="iph-section-title"><i class="fas fa-power-off text-primary"></i> Email Service Status</h6><p class="iph-hint iph-hint-tight">Turn this off to pause all outgoing system email.</p></div>
                <label class="global-toggle-switch"><input type="checkbox" name="smtp_enabled" id="smtp_enabled" value="true" <?php echo MailConfig::isEnabled() ? 'checked' : ''; ?>><span class="global-toggle-slider"></span></label>
            </div>
            <div class="iph-email-summary" aria-label="Email setup summary">
                <?php
                $summaryItems = [
                    ['server', 'Mail server', $mailServerConfigured ? 'Configured' : 'Setup required'],
                    ['layer-group', 'Delivery mode', $mailModeLabels[$mailMode] ?? ucfirst($mailMode)],
                    ['key', 'SMTP password', $smtpPasswordConfigured ? 'Protected' : 'Not configured'],
                    ['link', 'Delivery tracking', $brevoWebhookConfigured ? 'Connected' : 'Not connected'],
                ];
                foreach ($summaryItems as [$icon, $label, $value]): ?>
                    <div class="iph-email-summary-item"><span class="iph-email-summary-icon"><i class="fas fa-<?php echo $icon; ?>"></i></span><div><span><?php echo htmlspecialchars($label); ?></span><strong><?php echo htmlspecialchars($value); ?></strong></div></div>
                <?php endforeach; ?>
            </div>
            <div class="iph-toggle-section">
                <h6 class="iph-subsection-title"><i class="fas fa-sliders-h"></i> Module-Specific Toggles</h6>
                <div class="iph-toggle-grid">
                    <?php
                    $moduleToggles = [
                        ['smtp_auth_sec', 'AUTH_SEC', 'Essential Security', 'OTPs, recovery and protected actions'],
                        ['smtp_enrollment', 'ENROLLMENT', 'Online Admissions', 'Registration receipts'],
                        ['smtp_admissions', 'ADMISSIONS', 'Admissions', 'Reservations, confirmations'],
                        ['smtp_finance', 'FINANCE', 'Fee & Finance', 'Invoices, receipts'],
                        ['smtp_library', 'LIBRARY', 'Library', 'Reservations, reminders'],
                        ['smtp_staff_mgmt', 'STAFF_MGMT', 'Staff Management', 'Onboarding information'],
                    ];
                    foreach ($moduleToggles as [$name, $scope, $title, $description]): ?>
                        <div class="iph-toggle-card"><div><div class="iph-toggle-title"><?php echo htmlspecialchars($title); ?></div><div class="iph-toggle-desc"><?php echo htmlspecialchars($description); ?></div></div><label class="global-toggle-switch iph-toggle-small"><input type="checkbox" name="<?php echo htmlspecialchars($name); ?>" value="true" <?php echo MailConfig::isEnabled($scope) ? 'checked' : ''; ?>><span class="global-toggle-slider"></span></label></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="iph-toggle-section">
                <div class="iph-section-toggle iph-security-email-master">
                    <div><h6 class="iph-section-title"><i class="fas fa-shield-alt text-primary"></i> Security Alert Emails</h6><p class="iph-hint iph-hint-tight">Controls alert notifications only. Security events are always recorded in Security Center.</p></div>
                    <label class="global-toggle-switch"><input type="checkbox" name="security_alert_emails_enabled" value="true" <?php echo MailConfig::value('SECURITY_ALERT_EMAILS_ENABLED', 'true') === 'true' ? 'checked' : ''; ?>><span class="global-toggle-slider"></span></label>
                </div>
                <div class="iph-email-summary" aria-label="Security email activity for the last 30 days">
                    <?php foreach ([
                        ['shield-alt', 'Alerts detected', $securityEmailSummary['detected']],
                        ['paper-plane', 'Email attempts', $securityEmailSummary['attempted']],
                        ['check-circle', 'Delivered', $securityEmailSummary['delivered']],
                        ['exclamation-triangle', 'Needs attention', $securityEmailSummary['attention']],
                    ] as [$icon, $label, $value]): ?>
                        <div class="iph-email-summary-item"><span class="iph-email-summary-icon"><i class="fas fa-<?php echo $icon; ?>"></i></span><div><span><?php echo htmlspecialchars($label); ?></span><strong><?php echo number_format((int)$value); ?> <small>last 30 days</small></strong></div></div>
                    <?php endforeach; ?>
                </div>
                <div class="iph-toggle-grid">
                    <?php foreach ([
                        ['security_alert_new_device', 'SECURITY_ALERT_NEW_DEVICE', 'New device', 'Affected verified user'],
                        ['security_alert_new_network', 'SECURITY_ALERT_NEW_NETWORK', 'New network / IP', 'Affected verified user'],
                        ['security_alert_repeated_login_failure', 'SECURITY_ALERT_REPEATED_LOGIN_FAILURE', 'Repeated login failures', 'Verified Super Administrators'],
                        ['security_alert_mass_export', 'SECURITY_ALERT_MASS_EXPORT', 'Mass data export', 'Verified Super Administrators'],
                        ['security_alert_permission_change', 'SECURITY_ALERT_PERMISSION_CHANGE', 'Permission or role change', 'Verified Super Administrators'],
                    ] as [$name, $key, $title, $recipient]): ?>
                        <div class="iph-toggle-card"><div><div class="iph-toggle-title"><?php echo htmlspecialchars($title); ?></div><div class="iph-toggle-desc">Recipient: <?php echo htmlspecialchars($recipient); ?></div></div><label class="global-toggle-switch iph-toggle-small"><input type="checkbox" name="<?php echo htmlspecialchars($name); ?>" value="true" <?php echo MailConfig::value($key, 'true') === 'true' ? 'checked' : ''; ?>><span class="global-toggle-slider"></span></label></div>
                    <?php endforeach; ?>
                </div>
                <p class="iph-hint iph-hint-spaced"><a href="security_center.php" class="js-load-module" data-module="security_center.php">Review security events</a> · <a href="email_center.php" class="js-load-module" data-module="email_center.php">Open delivery activity</a></p>
            </div>
            <?php if (empty($canManageGlobalSmtp)): ?></fieldset><?php endif; ?>
            <div class="iph-email-actions">
                <?php if (!empty($canManageGlobalSmtp)): ?>
                    <button type="button" class="iph-secondary-action" data-bs-toggle="modal" data-bs-target="#smtpTestModal"><i class="fas fa-paper-plane"></i> Test Email</button>
                    <button type="button" class="iph-secondary-action" data-bs-toggle="modal" data-bs-target="#brevoTrackingModal"><i class="fas fa-link"></i> Manage Delivery Tracking</button>
                <?php endif; ?>
                <button type="submit" class="smtp-btn-save"><i class="fas fa-save iph-btn-icon"></i> Save Module Settings</button>
            </div>
        </div>
    </div>

    <div class="iph-panel">
        <div class="iph-panel-header"><div class="iph-panel-icon iph-panel-icon-smtp"><i class="fas fa-file-alt"></i></div><div><h5 class="iph-panel-title">Email Templates</h5><p class="iph-panel-subtitle">Recipients are selected automatically by each system action.</p></div></div>
        <div class="iph-template-table-wrap">
            <table class="iph-template-table">
                <thead><tr><th>Template</th><th>Module</th><th>Subject</th><th>Status</th><th><span class="visually-hidden">Action</span></th></tr></thead>
                <tbody>
                <?php foreach ($emailTemplates as $tpl): $modalId = 'emailTemplateModal_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $tpl['key']); ?>
                    <tr>
                        <td data-label="Template"><strong><?php echo htmlspecialchars($tpl['usage']); ?></strong><span><?php echo htmlspecialchars($tpl['key']); ?></span></td>
                        <td data-label="Module"><?php echo htmlspecialchars($tpl['channel']); ?></td>
                        <td data-label="Subject" class="iph-template-subject-cell"><?php echo htmlspecialchars($tpl['subject']); ?></td>
                        <td data-label="Status"><span class="iph-template-status <?php echo $tpl['customized'] ? 'is-custom' : ''; ?>"><?php echo $tpl['customized'] ? 'Customized' : 'Default'; ?></span></td>
                        <td class="iph-template-action-cell"><button type="button" class="iph-icon-action" data-bs-toggle="modal" data-bs-target="#<?php echo htmlspecialchars($modalId); ?>" title="Edit template" aria-label="Edit <?php echo htmlspecialchars($tpl['usage']); ?> template"><i class="fas fa-pen"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!empty($canManageGlobalSmtp)): ?>
    <div class="modal fade iph-email-modal" id="emailSetupModal" tabindex="-1" aria-labelledby="emailSetupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title" id="emailSetupModalLabel">Edit Email Setup</h5><p>Credentials are protected and only available while editing.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="alert alert-info">The saved SMTP password is encrypted and never displayed. Enter a new password only when replacing it.</div>
                <div class="iph-row-2"><div class="iph-field"><label class="iph-label">SMTP Host</label><input type="text" name="mail_host" class="iph-input" value="<?php echo htmlspecialchars($smtp['host']); ?>" placeholder="e.g. smtp.gmail.com"></div><div class="iph-field"><label class="iph-label">SMTP Port</label><input type="number" name="mail_port" class="iph-input" value="<?php echo $smtp['port'] > 0 ? (int)$smtp['port'] : ''; ?>" placeholder="587 or 465"></div></div>
                <div class="iph-field"><label class="iph-label">Delivery Mode</label><select name="mail_mode" class="iph-input"><option value="sync" <?php echo $mailMode === 'sync' ? 'selected' : ''; ?>>Send immediately</option><option value="queue" <?php echo $mailMode === 'queue' ? 'selected' : ''; ?>>Queue emails</option><option value="log" <?php echo $mailMode === 'log' ? 'selected' : ''; ?>>Log only / development</option></select><p class="iph-hint">Password-reset OTP and ordinary email follow this mode. Other reviewed short-lived security and credential messages use the required immediate path.</p></div>
                <div class="iph-row-2"><div class="iph-field"><label class="iph-label">Sender Email (From)</label><input type="email" name="mail_from" class="iph-input" value="<?php echo htmlspecialchars($smtp['from']); ?>" placeholder="noreply@yourdomain.com"></div><div class="iph-field"><label class="iph-label">Sender Name</label><input type="text" name="mail_from_name" class="iph-input" value="<?php echo htmlspecialchars($smtp['from_name']); ?>" placeholder="Your institution name"></div></div>
                <div class="iph-row-2"><div class="iph-field"><label class="iph-label">SMTP Username</label><input type="text" name="mail_user" class="iph-input" value="<?php echo htmlspecialchars($smtp['user']); ?>" autocomplete="off" autocapitalize="none" spellcheck="false"></div><div class="iph-field"><label class="iph-label" for="smtp_password_replacement"><?php echo $smtpPasswordConfigured ? 'Replace SMTP Password' : 'SMTP Password'; ?></label><div class="iph-password-wrap"><input type="password" name="smtp_password_replacement" id="smtp_password_replacement" class="iph-input iph-secret-input" value="" placeholder="<?php echo $smtpPasswordConfigured ? 'Type a new password only to replace it' : 'Enter SMTP password'; ?>" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" autocapitalize="none" spellcheck="false"><i class="fas fa-eye iph-password-eye" id="toggleSmtpPass" role="button" tabindex="0" aria-label="Show password"></i></div><p class="iph-hint" role="status"><i class="fas fa-lock"></i> <?php echo $smtpPasswordConfigured ? 'Password is already configured. Type a new one only to replace it.' : 'No SMTP password is configured.'; ?></p></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="submit" class="smtp-btn-save"><i class="fas fa-save iph-btn-icon"></i> Save Setup</button></div>
        </div></div>
    </div>

    <div class="modal fade iph-email-modal" id="smtpTestModal" tabindex="-1" aria-labelledby="smtpTestModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title" id="smtpTestModalLabel">SMTP Diagnostic</h5><p>Send one immediate test email using the saved SMTP configuration.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div class="iph-field"><label class="iph-label" for="smtpProfileTestEmail">Recipient Email</label><input type="email" id="smtpProfileTestEmail" class="iph-input" placeholder="name@example.com" autocomplete="email"><p class="iph-hint">Use an inbox you can access.</p></div><div id="smtpProfileTestResult" class="iph-hint d-none" aria-live="polite"></div></div>
            <div class="modal-footer"><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="button" class="smtp-btn-save" id="smtpProfileTestBtn"><i class="fas fa-paper-plane iph-btn-icon"></i> Send Test Email</button></div>
        </div></div>
    </div>

    <div class="modal fade iph-email-modal" id="brevoTrackingModal" tabindex="-1" aria-labelledby="brevoTrackingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title" id="brevoTrackingModalLabel">Brevo Delivery Tracking</h5><p>Connect once to receive delivery and bounce updates.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div class="iph-field"><label class="iph-label" for="brevoPublicUrl">Public Portal URL</label><input type="url" id="brevoPublicUrl" class="iph-input" value="<?php echo htmlspecialchars(MailConfig::value('APP_URL', MailConfig::value('PUBLIC_APP_URL'))); ?>" placeholder="https://school.example.com/scholaraims" autocomplete="url" spellcheck="false"><p class="iph-hint"><i class="fas fa-globe"></i> Use the public HTTPS address. Brevo cannot connect to localhost.</p></div><div class="iph-field"><label class="iph-label" for="brevoApiKey">Brevo API Key (used once)</label><div class="iph-password-wrap"><input type="password" id="brevoApiKey" class="iph-input iph-secret-input" value="" placeholder="Enter Brevo API key" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" autocapitalize="none" spellcheck="false"><i class="fas fa-eye iph-password-eye" id="toggleBrevoApiKey" role="button" tabindex="0" aria-label="Show API key"></i></div><p class="iph-hint"><i class="fas fa-shield-alt"></i> <?php echo $brevoWebhookConfigured ? 'Tracking is connected. Enter a key only to reconnect.' : 'The API key is sent directly to Brevo and is not stored.'; ?></p></div></div>
            <div class="modal-footer"><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="button" class="smtp-btn-save" id="brevoConnectBtn"><i class="fas fa-plug iph-btn-icon"></i> <?php echo $brevoWebhookConfigured ? 'Reconnect Brevo' : 'Connect Brevo'; ?></button></div>
        </div></div>
    </div>
    <?php endif; ?>

    <?php foreach ($emailTemplates as $tpl): $modalId = 'emailTemplateModal_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $tpl['key']); ?>
    <div class="modal fade iph-email-modal" id="<?php echo htmlspecialchars($modalId); ?>" tabindex="-1" aria-labelledby="<?php echo htmlspecialchars($modalId); ?>Label" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content iph-email-template-card iph-template-editor">
            <div class="modal-header"><div><h5 class="modal-title" id="<?php echo htmlspecialchars($modalId); ?>Label"><?php echo htmlspecialchars($tpl['usage']); ?></h5><p><?php echo htmlspecialchars($tpl['channel']); ?> &middot; <?php echo htmlspecialchars($tpl['key']); ?></p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="iph-template-recipient-note"><i class="fas fa-user-check"></i><div><span>Recipients</span><strong>Selected automatically by the system action</strong></div></div>
                <div class="iph-field"><label class="iph-label">Subject</label><input type="text" name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][subject]" class="iph-input" value="<?php echo htmlspecialchars($tpl['subject']); ?>" maxlength="255" data-default-value="<?php echo htmlspecialchars($tpl['default_subject']); ?>"></div>
                <div class="iph-field"><label class="iph-label">Opening Message</label><textarea name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][intro]" class="iph-textarea" data-default-value="<?php echo htmlspecialchars($tpl['default_intro']); ?>"><?php echo htmlspecialchars($tpl['intro']); ?></textarea></div>
                <div class="iph-field"><label class="iph-label">Footer Note</label><textarea name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][note]" class="iph-textarea" placeholder="Footer note" data-default-value="<?php echo htmlspecialchars($tpl['default_note']); ?>"><?php echo htmlspecialchars($tpl['note']); ?></textarea></div>
                <div class="iph-row-2"><div class="iph-field"><label class="iph-label">Action Button Text</label><input type="text" name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][button_text]" class="iph-input" value="<?php echo htmlspecialchars($tpl['button_text']); ?>" maxlength="100" placeholder="Button text" data-default-value="<?php echo htmlspecialchars($tpl['default_button_text']); ?>"></div><div class="iph-field"><label class="iph-label">Action Button URL</label><input type="text" name="email_templates[<?php echo htmlspecialchars($tpl['key']); ?>][button_url]" class="iph-input" value="<?php echo htmlspecialchars($tpl['button_url']); ?>" placeholder="Button URL or variable" data-default-value="<?php echo htmlspecialchars($tpl['default_button_url']); ?>"></div></div>
                <div class="iph-template-variables"><span>Available variables</span><div class="iph-template-token-row"><?php foreach ($tpl['tags'] as $tag): ?><code class="iph-template-token">{{<?php echo htmlspecialchars($tag); ?>}}</code><?php endforeach; ?></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="iph-secondary-action js-email-template-default"><i class="fas fa-undo"></i> Restore Default</button><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="submit" class="smtp-btn-save"><i class="fas fa-save iph-btn-icon"></i> Save Template</button></div>
        </div></div>
    </div>
    <?php endforeach; ?>
</form>
</div>
