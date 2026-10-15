<?php
/** ScholarAIMS - Institution Profile: Messaging Configuration */
if (!defined('CSP_NONCE')) exit;

$is_addon_active = !empty($institution['has_pro_sms_addon']) && in_array('sms_pro', $enabled_modules);
$messaging_mode = $sms_settings['messaging_mode'] ?? 'sms';
$saved_sms_service = $sms_settings['messaging_service'] ?? 'twilio';
if (!$is_addon_active && $saved_sms_service !== 'twilio') $saved_sms_service = 'twilio';
$effective_service = $messaging_mode === 'whatsapp' ? 'twilio' : $saved_sms_service;
$gateway_labels = ['twilio' => 'Twilio', 'smsgate_cloud' => 'SMS Gate Cloud', 'smsgate_local' => 'SMS Gate Local'];
$credential_configured = !empty($messagingCredentialHealth['configured']);
$credential_label = (string)($messagingCredentialHealth['label'] ?? ($credential_configured ? 'Protected' : 'Setup required'));
$workerStatus = !empty($messagingWorkerHealth['healthy'])
    ? 'Active'
    : (($messagingWorkerHealth['status'] ?? 'never_run') === 'never_run' ? 'Not configured' : 'Stale');

$default_sms_templates = [
    'sms_template_checkin' => 'Hello [Student Name], you checked in at [Time].',
    'sms_template_checkout' => 'Hello [Student Name], you checked out at [Time].',
    'sms_template_absent' => 'Dear Parent, [Student Name] is absent today [Date].',
    'sms_template_announcement' => 'Important Notice: [Message] Date: [Date] Time: [Time]',
    'sms_template_fees' => 'Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due.',
];
$message_templates = [
    ['sms_template_checkin', 'enable_sms_checkin', 'Check-in Alert', 'Attendance', '[Student Name], [Time]', $sms_settings['enable_sms_checkin'] ?? 1],
    ['sms_template_checkout', 'enable_sms_checkout', 'Check-out Alert', 'Attendance', '[Student Name], [Time]', $sms_settings['enable_sms_checkout'] ?? 1],
    ['sms_template_absent', 'enable_sms_absent', 'Absence Alert', 'Attendance', '[Student Name], [Date]', $sms_settings['enable_sms_absent'] ?? 1],
    ['sms_template_announcement', 'enable_sms_announcement', 'General Announcement', 'Communication', '[Message], [Date], [Time]', $sms_settings['enable_sms_announcement'] ?? 1],
    ['sms_template_fees', 'enable_sms_fees', 'Fees & Invoices', 'Fee & Finance', '[Student Name], [Month], [Amount] — secure voucher link is appended automatically', $sms_settings['enable_sms_fees'] ?? 1],
];
foreach ($message_templates as &$template) {
    $template[] = trim((string)($sms_settings[$template[0]] ?? '')) !== '' ? $sms_settings[$template[0]] : $default_sms_templates[$template[0]];
}
unset($template);
?>
<div class="iph-tab-pane <?php echo $active_tab === 'tab-sms' ? 'active' : ''; ?>" id="tab-sms">
<form method="POST" id="ipFormSms" autocomplete="off">
    <?php echo getCSRFTokenField(); ?>
    <input type="hidden" name="active_tab" class="iph-active-tab-input" value="<?php echo htmlspecialchars($active_tab); ?>">
    <input type="hidden" name="update_sms" value="1">

    <div class="iph-panel">
        <div class="iph-panel-header iph-email-panel-header">
            <div class="iph-panel-icon iph-panel-icon-sms"><i class="fas fa-comment-dots"></i></div>
            <div class="iph-email-heading"><h5 class="iph-panel-title">Messaging Configuration</h5><p class="iph-panel-subtitle">SMS and WhatsApp delivery controls with protected gateway credentials.</p></div>
            <?php if (!empty($canManageMessagingTransport)): ?><button type="button" class="iph-outline-action" data-bs-toggle="modal" data-bs-target="#messagingSetupModal"><i class="fas fa-pen"></i> Edit Messaging Setup</button><?php endif; ?>
        </div>
        <div class="iph-panel-body">
            <div class="iph-section-toggle">
                <div><h6 class="iph-section-title"><i class="fas fa-tower-broadcast text-primary"></i> Messaging Service Status</h6><p class="iph-hint iph-hint-tight">Automated alerts for attendance, fees, and announcements.</p></div>
                <label class="global-toggle-switch"><input type="checkbox" name="sms_enabled" id="sms_enabled" value="true" <?php echo !empty($sms_settings['enable_sms']) ? 'checked' : ''; ?>><span class="global-toggle-slider"></span></label>
            </div>

            <div class="iph-email-summary" aria-label="Messaging setup summary">
                <?php
                $summaryItems = [
                    ['comments', 'Channel', $messaging_mode === 'whatsapp' ? 'WhatsApp' : 'Direct SMS'],
                    ['satellite-dish', 'Gateway', $gateway_labels[$effective_service] ?? ucfirst($effective_service)],
                    ['key', 'Credentials', $credential_label],
                    ['heartbeat', 'Worker', $workerStatus],
                ];
                foreach ($summaryItems as [$icon, $label, $value]): ?>
                    <div class="iph-email-summary-item"><span class="iph-email-summary-icon"><i class="fas fa-<?php echo $icon; ?>"></i></span><div><span><?php echo htmlspecialchars($label); ?></span><strong><?php echo htmlspecialchars($value); ?></strong></div></div>
                <?php endforeach; ?>
            </div>

            <div class="iph-email-actions">
                <?php if (!empty($canManageMessagingTransport)): ?><button type="button" class="iph-secondary-action" data-bs-toggle="modal" data-bs-target="#messagingTestModal"><i class="fas fa-paper-plane"></i> Test Message</button><?php endif; ?>
                <button type="submit" class="smtp-btn-save"><i class="fas fa-save iph-btn-icon"></i> Save Service Status</button>
            </div>
        </div>
    </div>

    <?php if (!empty($canManageMessagingTransport)): ?>
    <div class="iph-panel">
        <div class="iph-panel-header"><div class="iph-panel-icon iph-panel-icon-sms"><i class="fas fa-user-shield"></i></div><div><h5 class="iph-panel-title">Recipient Safety</h5><p class="iph-panel-subtitle">Recorded consent and active SMS or WhatsApp suppressions.</p></div><button type="button" class="iph-outline-action" data-bs-toggle="modal" data-bs-target="#recipientPolicyModal"><i class="fas fa-plus"></i> Add Policy</button></div>
        <div class="iph-template-table-wrap">
            <table class="iph-template-table">
                <thead><tr><th>Recipient</th><th>Channel</th><th>Consent</th><th>Suppression</th><th>Updated</th><th><span class="visually-hidden">Action</span></th></tr></thead>
                <tbody>
                <?php if (empty($messagingRecipientPolicies)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No recipient policies recorded.</td></tr>
                <?php else: foreach ($messagingRecipientPolicies as $policy):
                    $policyPhone = (string)$policy['phone_number'];
                    $maskedPhone = strlen($policyPhone) > 7 ? substr($policyPhone, 0, 4) . str_repeat('*', max(3, strlen($policyPhone) - 7)) . substr($policyPhone, -3) : $policyPhone;
                ?>
                    <tr>
                        <td data-label="Recipient"><strong><?php echo htmlspecialchars($maskedPhone); ?></strong></td>
                        <td data-label="Channel"><?php echo htmlspecialchars(strtoupper((string)$policy['channel'])); ?></td>
                        <td data-label="Consent"><?php echo htmlspecialchars(ucfirst((string)($policy['consent_status'] ?? 'Not recorded'))); ?></td>
                        <td data-label="Suppression"><?php echo htmlspecialchars((string)($policy['suppression_reason'] ?? 'None')); ?></td>
                        <td data-label="Updated"><?php echo htmlspecialchars((string)($policy['updated_at'] ?? '')); ?></td>
                        <td class="iph-template-action-cell"><?php if (!empty($policy['suppression_reason'])): ?><button type="button" class="iph-icon-action js-clear-recipient-suppression" data-phone="<?php echo htmlspecialchars($policyPhone); ?>" data-channel="<?php echo htmlspecialchars((string)$policy['channel']); ?>" title="Clear suppression" aria-label="Clear recipient suppression"><i class="fas fa-unlock"></i></button><?php endif; ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="iph-panel">
        <div class="iph-panel-header"><div class="iph-panel-icon iph-panel-icon-sms"><i class="fas fa-file-alt"></i></div><div><h5 class="iph-panel-title">Message Templates</h5><p class="iph-panel-subtitle">Control which alerts are active and edit their content.</p></div></div>
        <div class="iph-template-table-wrap">
            <table class="iph-template-table">
                <thead><tr><th>Template</th><th>Module</th><th>Message</th><th>Status</th><th><span class="visually-hidden">Action</span></th></tr></thead>
                <tbody>
                <?php foreach ($message_templates as [$field, $enabledField, $title, $module, $tags, $enabled, $value]): $modalId = 'messageTemplateModal_' . $field; ?>
                    <tr>
                        <td data-label="Template"><strong><?php echo htmlspecialchars($title); ?></strong><span><?php echo htmlspecialchars($field); ?></span></td>
                        <td data-label="Module"><?php echo htmlspecialchars($module); ?></td>
                        <td data-label="Message" class="iph-template-subject-cell"><?php echo htmlspecialchars($value); ?></td>
                        <td data-label="Status"><label class="global-toggle-switch iph-toggle-mini" title="Enable <?php echo htmlspecialchars($title); ?>"><input type="checkbox" name="<?php echo htmlspecialchars($enabledField); ?>" value="1" <?php echo $enabled ? 'checked' : ''; ?>><span class="global-toggle-slider"></span></label></td>
                        <td class="iph-template-action-cell"><button type="button" class="iph-icon-action" data-bs-toggle="modal" data-bs-target="#<?php echo htmlspecialchars($modalId); ?>" title="Edit template" aria-label="Edit <?php echo htmlspecialchars($title); ?> template"><i class="fas fa-pen"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!empty($canManageMessagingTransport)): ?>
    <div class="modal fade iph-email-modal" id="recipientPolicyModal" tabindex="-1" aria-labelledby="recipientPolicyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><div><h5 class="modal-title" id="recipientPolicyModalLabel">Recipient Messaging Policy</h5><p>Record consent or block delivery for one channel.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">
            <div class="iph-field"><label class="iph-label" for="recipientPolicyPhone">Phone Number</label><input type="tel" id="recipientPolicyPhone" class="iph-input" placeholder="+923001234567"></div>
            <div class="iph-row-2"><div class="iph-field"><label class="iph-label" for="recipientPolicyChannel">Channel</label><select id="recipientPolicyChannel" class="iph-input"><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option></select></div><div class="iph-field"><label class="iph-label" for="recipientPolicyStatus">Consent</label><select id="recipientPolicyStatus" class="iph-input"><option value="granted">Granted</option><option value="denied">Denied</option><option value="revoked">Revoked</option></select></div></div>
            <label class="d-flex align-items-center gap-2"><input type="checkbox" id="recipientPolicySuppress" value="1"><span>Suppress all delivery to this recipient and channel</span></label>
            <div class="iph-field mt-3"><label class="iph-label" for="recipientPolicyReason">Suppression Reason</label><input type="text" id="recipientPolicyReason" class="iph-input" maxlength="100" placeholder="Opt-out request, STOP, invalid number"></div>
        </div><div class="modal-footer"><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="button" class="smtp-btn-save" id="saveRecipientPolicyBtn"><i class="fas fa-save iph-btn-icon"></i> Save Policy</button></div></div></div>
    </div>

    <div class="modal fade iph-email-modal" id="messagingSetupModal" tabindex="-1" aria-labelledby="messagingSetupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title" id="messagingSetupModalLabel">Edit Messaging Setup</h5><p>Choose a channel and configure its gateway.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="alert alert-info">Saved tokens and passwords are encrypted and never displayed. Enter a new value only to replace an existing secret.</div>
                <?php if (!$credential_configured && !empty($messagingCredentialHealth['message'])): ?><div class="alert alert-warning"><i class="fas fa-triangle-exclamation me-2"></i><?php echo htmlspecialchars($messagingCredentialHealth['message']); ?></div><?php endif; ?>
                <div class="iph-field"><label class="iph-label">Messaging Mode</label><div class="iph-mode-grid">
                    <label class="iph-mode-label"><input type="radio" name="messaging_mode" value="sms" class="iph-mode-radio" <?php echo $messaging_mode === 'sms' ? 'checked' : ''; ?>><div class="mode-selector-card <?php echo $messaging_mode === 'sms' ? 'is-sms-active' : ''; ?>"><i class="fas fa-sms iph-mode-icon"></i><span class="iph-mode-title">Direct SMS</span></div></label>
                    <label class="iph-mode-label"><input type="radio" name="messaging_mode" value="whatsapp" class="iph-mode-radio" <?php echo $messaging_mode === 'whatsapp' ? 'checked' : ''; ?>><div class="mode-selector-card <?php echo $messaging_mode === 'whatsapp' ? 'is-wa-active' : ''; ?>"><i class="fab fa-whatsapp iph-mode-icon"></i><span class="iph-mode-title">WhatsApp</span></div></label>
                </div></div>
                <div class="iph-field"><label class="iph-label">Primary Gateway</label><select name="messaging_service" id="messaging_service" class="iph-input" data-has-addon="<?php echo $is_addon_active ? '1' : '0'; ?>" data-saved-service="<?php echo htmlspecialchars($saved_sms_service); ?>"><option value="twilio" <?php echo $effective_service === 'twilio' ? 'selected' : ''; ?>>Twilio (International) - Default</option><?php if ($messaging_mode !== 'whatsapp'): ?><?php if ($is_addon_active): ?><option value="smsgate_cloud" <?php echo $effective_service === 'smsgate_cloud' ? 'selected' : ''; ?>>SMS Gate App - Official Cloud</option><option value="smsgate_local" <?php echo $effective_service === 'smsgate_local' ? 'selected' : ''; ?>>SMS Gate App - Trusted LAN (Optional)</option><?php else: ?><optgroup label="SMS Gateways - Add-on Required" id="smsgate_optgroup"><option value="smsgate_cloud" disabled>SMS Gate App - Official Cloud - Premium</option><option value="smsgate_local" disabled>SMS Gate App - Trusted LAN - Premium</option></optgroup><?php endif; ?><?php endif; ?></select><p class="iph-hint iph-hint-tight <?php echo $messaging_mode === 'whatsapp' ? '' : 'd-none'; ?>" id="wa_gateway_hint"><i class="fab fa-whatsapp text-success"></i> WhatsApp mode exclusively uses Twilio.</p></div>

                <div id="twilio_sms_fields" <?php echo $messaging_mode !== 'sms' || $effective_service !== 'twilio' ? 'hidden' : ''; ?>>
                    <div class="iph-field"><label class="iph-label">Twilio Account SID</label><input type="text" name="twilio_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_sid'] ?? ''); ?>" placeholder="ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX"></div>
                    <div class="iph-row-2"><div class="iph-field"><label class="iph-label">Replace Twilio Auth Token</label><div class="iph-password-wrap"><input type="password" name="twilio_token" id="twilio_token" class="iph-input iph-secret-input" value="" placeholder="<?php echo !empty($sms_settings['twilio_token_configured']) ? 'Token is configured - type to replace' : 'Enter Twilio token'; ?>" autocomplete="new-password"><i class="fas fa-eye iph-password-eye" id="toggleSmsToken" role="button" tabindex="0" aria-label="Show password"></i></div></div><div class="iph-field"><label class="iph-label">Twilio SMS Number</label><input type="text" name="twilio_phone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_phone'] ?? ''); ?>" placeholder="+18596817023"></div></div>
                </div>
                <div id="twilio_wa_fields" <?php echo $messaging_mode !== 'whatsapp' ? 'hidden' : ''; ?>>
                    <div class="iph-field"><label class="iph-label">WhatsApp Account SID <span class="text-muted fw-normal">(optional if same as SMS)</span></label><input type="text" name="twilio_whatsapp_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_whatsapp_sid'] ?? ''); ?>" placeholder="<?php echo htmlspecialchars($sms_settings['twilio_sid'] ?? 'ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX'); ?>"></div>
                    <div class="iph-row-2"><div class="iph-field"><label class="iph-label">Replace WhatsApp Auth Token</label><div class="iph-password-wrap"><input type="password" name="twilio_whatsapp_token" id="twilio_whatsapp_token" class="iph-input iph-secret-input" value="" placeholder="<?php echo !empty($sms_settings['twilio_whatsapp_token_configured']) ? 'Token is configured - type to replace' : 'Leave blank to use main token'; ?>" autocomplete="new-password"><i class="fas fa-eye iph-password-eye" id="toggleSmsWaToken" role="button" tabindex="0" aria-label="Show password"></i></div></div><div class="iph-field"><label class="iph-label">WhatsApp Sender Number</label><input type="text" name="twilio_whatsapp_phone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_whatsapp_phone'] ?? ''); ?>" placeholder="+14155238886"></div></div>
                    <div class="iph-field"><label class="iph-label">Approved Content Template SID</label><input type="text" name="twilio_whatsapp_content_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_whatsapp_content_sid'] ?? ''); ?>" placeholder="HX00000000000000000000000000000000" pattern="HX[0-9A-Fa-f]{32}"><p class="iph-hint">The approved Twilio template must contain variable <code>{{1}}</code> for the rendered message.</p></div>
                </div>
                <div id="smsgate_cloud_fields" <?php echo $effective_service !== 'smsgate_cloud' ? 'hidden' : ''; ?>><div class="alert alert-info">Use the username and password shown in the Android app under <strong>Cloud Server</strong>. ScholarAIMS always connects to the fixed official HTTPS API.</div><div class="iph-row-2"><div class="iph-field"><label class="iph-label">Cloud Username</label><input type="text" name="smsgate_cloud_username" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_username'] ?? ''); ?>"></div><div class="iph-field"><label class="iph-label">Replace Cloud Password</label><div class="iph-password-wrap"><input type="password" name="smsgate_cloud_password" class="iph-input iph-secret-input" value="" placeholder="<?php echo !empty($sms_settings['smsgate_password_configured']) ? 'Saved password exists - type to replace' : 'Enter password from the app'; ?>" autocomplete="new-password"><i class="fas fa-eye toggleSmsgatePass iph-password-eye" role="button" tabindex="0" aria-label="Show password"></i></div></div></div><div class="iph-row-2"><div class="iph-field"><label class="iph-label">Official Cloud Server</label><input type="text" class="iph-input" value="api.sms-gate.app" readonly aria-readonly="true"><p class="iph-hint">Fixed HTTPS endpoint; it cannot be changed.</p></div><div class="iph-field"><label class="iph-label">Device ID <span class="text-muted fw-normal">(optional)</span></label><input type="text" name="smsgate_cloud_device_id" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_device_id'] ?? ''); ?>"></div></div></div>
                <div id="smsgate_local_fields" <?php echo $effective_service !== 'smsgate_local' ? 'hidden' : ''; ?>><div class="iph-row-2"><div class="iph-field"><label class="iph-label">Local Server Username</label><input type="text" name="smsgate_local_username" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_username'] ?? ''); ?>"></div><div class="iph-field"><label class="iph-label">Replace Local Password</label><div class="iph-password-wrap"><input type="password" name="smsgate_local_password" class="iph-input iph-secret-input" value="" placeholder="<?php echo !empty($sms_settings['smsgate_password_configured']) ? 'Password is configured - type to replace' : 'Enter password'; ?>" autocomplete="new-password"><i class="fas fa-eye toggleSmsgatePass iph-password-eye" role="button" tabindex="0" aria-label="Show password"></i></div></div></div><div class="iph-row-2"><div class="iph-field"><label class="iph-label">Device Local IP</label><input type="text" name="smsgate_local_ip" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_local_ip'] ?? ''); ?>" placeholder="192.168.1.100"></div><div class="iph-field"><label class="iph-label">Server Port</label><input type="number" name="smsgate_local_port" class="iph-input" min="1" max="65535" value="<?php echo htmlspecialchars($sms_settings['smsgate_local_port'] ?? '8080'); ?>"></div></div><label class="d-flex align-items-start gap-2 mt-3"><input type="checkbox" name="smsgate_allow_insecure_lan" value="1" <?php echo !empty($sms_settings['smsgate_allow_insecure_lan']) ? 'checked' : ''; ?>><span><strong>Allow HTTP on this trusted private LAN only.</strong><br><span class="iph-hint">Credentials are unencrypted in transit. Never expose this endpoint to the internet.</span></span></label></div>
                <div class="iph-template-variables"><span>Queue anti-spam speed</span><div class="iph-row-2 mt-2"><div class="iph-field"><label class="iph-label">Batch Size</label><input type="number" name="sms_batch_size" class="iph-input" min="1" max="100" value="<?php echo htmlspecialchars($sms_settings['sms_batch_size'] ?? '10'); ?>"></div><div class="iph-field"><label class="iph-label">Batch Delay (ms)</label><input type="number" name="sms_batch_delay" class="iph-input" min="100" max="30000" step="100" value="<?php echo htmlspecialchars($sms_settings['sms_batch_delay'] ?? '1500'); ?>"></div></div></div>
                <div class="iph-template-variables"><span>Recipient safety and cost limits</span><div class="iph-row-2 mt-2"><div class="iph-field"><label class="iph-label">Daily Segment Limit</label><input type="number" name="sms_daily_segment_limit" class="iph-input" min="1" max="1000000" value="<?php echo htmlspecialchars($sms_settings['sms_daily_segment_limit'] ?? '10000'); ?>"><small class="iph-help">Shared by attendance, finance, announcements, and every other SMS source.</small></div><div class="iph-field"><label class="iph-label">Max Segments per Message</label><input type="number" name="sms_max_segments_per_message" class="iph-input" min="1" max="20" value="<?php echo htmlspecialchars($sms_settings['sms_max_segments_per_message'] ?? '6'); ?>"></div></div><label class="d-flex align-items-center gap-2 mt-3"><input type="checkbox" name="sms_require_consent" value="1" <?php echo !empty($sms_settings['sms_require_consent']) ? 'checked' : ''; ?>><span>Require recorded consent unless an operational legal basis applies</span></label></div>
                <div class="iph-template-variables"><span>Country and quiet hours</span><div class="iph-row-2 mt-2"><div class="iph-field"><label class="iph-label">Default Country Calling Code</label><input type="text" name="sms_default_country_calling_code" class="iph-input" inputmode="numeric" pattern="[1-9][0-9]{0,3}" value="<?php echo htmlspecialchars($sms_settings['sms_default_country_calling_code'] ?? '92'); ?>" placeholder="92"><p class="iph-hint">Used only when a phone number has no + country code.</p></div><div class="iph-field"><label class="iph-label">Messaging Timezone</label><input type="text" name="sms_timezone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['sms_timezone'] ?? 'Asia/Karachi'); ?>" placeholder="Asia/Karachi"></div></div><label class="d-flex align-items-center gap-2 mt-3"><input type="checkbox" name="sms_quiet_hours_enabled" value="1" <?php echo !empty($sms_settings['sms_quiet_hours_enabled']) ? 'checked' : ''; ?>><span>Hold normal messages during quiet hours</span></label><div class="iph-row-2 mt-2"><div class="iph-field"><label class="iph-label">Quiet Hours Start</label><input type="time" name="sms_quiet_start" class="iph-input" value="<?php echo htmlspecialchars(substr((string)($sms_settings['sms_quiet_start'] ?? '21:00'), 0, 5)); ?>"></div><div class="iph-field"><label class="iph-label">Quiet Hours End</label><input type="time" name="sms_quiet_end" class="iph-input" value="<?php echo htmlspecialchars(substr((string)($sms_settings['sms_quiet_end'] ?? '07:00'), 0, 5)); ?>"></div></div><p class="iph-hint">Priority 9 emergency messages may bypass this window.</p></div>
            </div>
            <div class="modal-footer"><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="submit" class="smtp-btn-save"><i class="fas fa-save iph-btn-icon"></i> Save Setup</button></div>
        </div></div>
    </div>

    <div class="modal fade iph-email-modal" id="messagingTestModal" tabindex="-1" aria-labelledby="messagingTestModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><div><h5 class="modal-title" id="messagingTestModalLabel">Test Message</h5><p>Send one immediate message using the saved gateway.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><div class="iph-field"><label class="iph-label" for="smsProfileTestPhone">Recipient Phone</label><input type="tel" id="smsProfileTestPhone" class="iph-input" placeholder="+923001234567"><p class="iph-hint">Use international format when possible.</p></div><div id="smsProfileTestResult" class="iph-hint d-none" aria-live="polite"></div></div><div class="modal-footer"><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="button" class="smtp-btn-save" id="smsProfileTestBtn"><i class="fas fa-paper-plane iph-btn-icon"></i> Send Test Message</button></div></div></div>
    </div>
    <?php endif; ?>

    <?php foreach ($message_templates as [$field, $enabledField, $title, $module, $tags, $enabled, $value]): $modalId = 'messageTemplateModal_' . $field; ?>
    <div class="modal fade iph-email-modal" id="<?php echo htmlspecialchars($modalId); ?>" tabindex="-1" aria-labelledby="<?php echo htmlspecialchars($modalId); ?>Label" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content iph-template-card iph-sms-template-editor">
            <div class="modal-header"><div><h5 class="modal-title" id="<?php echo htmlspecialchars($modalId); ?>Label"><?php echo htmlspecialchars($title); ?></h5><p><?php echo htmlspecialchars($module); ?> message template</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div class="iph-field"><label class="iph-label">Message</label><textarea name="<?php echo htmlspecialchars($field); ?>" class="iph-textarea js-sms-template-counter" data-default-value="<?php echo htmlspecialchars($default_sms_templates[$field]); ?>" placeholder="<?php echo htmlspecialchars($default_sms_templates[$field]); ?>"><?php echo htmlspecialchars($value); ?></textarea><div class="iph-template-meta" aria-live="polite"></div></div><div class="iph-template-variables"><span>Available variables</span><div class="iph-template-token-row"><?php foreach (array_map('trim', explode(',', $tags)) as $tag): ?><code class="iph-template-token"><?php echo htmlspecialchars($tag); ?></code><?php endforeach; ?></div></div></div>
            <div class="modal-footer"><button type="button" class="iph-secondary-action js-sms-template-default" data-default="<?php echo htmlspecialchars($default_sms_templates[$field]); ?>"><i class="fas fa-undo"></i> Restore Default</button><button type="button" class="iph-secondary-action" data-bs-dismiss="modal">Cancel</button><button type="submit" class="smtp-btn-save"><i class="fas fa-save iph-btn-icon"></i> Save Template</button></div>
        </div></div>
    </div>
    <?php endforeach; ?>
</form>
</div>
