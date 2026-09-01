<?php
/**
 * ScholarAIMS - Institution Profile Tab: Messaging (SMS & WhatsApp) Configuration Partial
 */
if (!defined('CSP_NONCE')) exit;

$is_addon_active = !empty($institution['has_pro_sms_addon']) && in_array('sms_pro', $enabled_modules);
$messaging_mode = $sms_settings['messaging_mode'] ?? 'sms';
$saved_sms_service = $sms_settings['messaging_service'] ?? 'twilio';
if (!$is_addon_active && $saved_sms_service !== 'twilio') {
    $saved_sms_service = 'twilio';
}
$effective_service = ($messaging_mode === 'whatsapp') ? 'twilio' : $saved_sms_service;
?>
<!-- ════ TAB 5: MESSAGING (SMS & WHATSAPP) ════ -->
<div class="iph-tab-pane <?php echo ($active_tab === 'tab-sms') ? 'active' : ''; ?>" id="tab-sms">
    <form method="POST" id="ipFormSms" autocomplete="off">
        <?php echo getCSRFTokenField(); ?>
        <input type="hidden" name="active_tab" class="iph-active-tab-input" value="<?php echo htmlspecialchars($active_tab); ?>">
        <input type="hidden" name="update_sms" value="1">

        <div class="iph-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-sms"><i class="fab fa-whatsapp"></i></div>
                <h5 class="iph-panel-title">SMS &amp; WhatsApp API Configuration</h5>
            </div>
            <div class="iph-panel-body">
                
                <div class="iph-section-toggle">
                    <div>
                        <h6 class="iph-section-title"><i class="fas fa-tower-broadcast text-primary"></i> Messaging Service Status</h6>
                        <p class="iph-hint iph-hint-tight">Automated SMS &amp; WhatsApp alerts for attendance, fees, and announcements.</p>
                    </div>
                    <label class="global-toggle-switch">
                        <input type="checkbox" name="sms_enabled" id="sms_enabled" value="true" <?php echo (($sms_settings['enable_sms'] ?? 0)) ? 'checked' : ''; ?>>
                        <span class="global-toggle-slider"></span>
                    </label>
                </div>

                <div class="iph-field">
                    <label class="iph-label">Messaging Mode</label>
                    <div class="iph-mode-grid">
                        <label class="iph-mode-label">
                            <input type="radio" name="messaging_mode" value="sms" class="iph-mode-radio" 
                                   <?php echo ($messaging_mode == 'sms') ? 'checked' : ''; ?>>
                            <div class="mode-selector-card <?php echo ($messaging_mode == 'sms') ? 'is-sms-active' : ''; ?>">
                                <i class="fas fa-sms iph-mode-icon"></i>
                                <span class="iph-mode-title">Direct SMS</span>
                            </div>
                        </label>
                        <label class="iph-mode-label">
                            <input type="radio" name="messaging_mode" value="whatsapp" class="iph-mode-radio" 
                                   <?php echo ($messaging_mode == 'whatsapp') ? 'checked' : ''; ?>>
                            <div class="mode-selector-card <?php echo ($messaging_mode == 'whatsapp') ? 'is-wa-active' : ''; ?>">
                                <i class="fab fa-whatsapp iph-mode-icon"></i>
                                <span class="iph-mode-title">WhatsApp</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="iph-field">
                    <label class="iph-label">Select Primary Gateway</label>
                    <select name="messaging_service" id="messaging_service" class="iph-input" data-has-addon="<?php echo $is_addon_active ? '1' : '0'; ?>" data-saved-service="<?php echo htmlspecialchars($saved_sms_service); ?>">
                        <option value="twilio" <?php echo ($effective_service == 'twilio') ? 'selected' : ''; ?>>Twilio (International) - Default</option>
                        <?php if ($messaging_mode !== 'whatsapp'): ?>
                            <?php if ($is_addon_active): ?>
                                <option value="smsgate_cloud" <?php echo ($effective_service == 'smsgate_cloud') ? 'selected' : ''; ?>>SMS Gate App - Cloud Server</option>
                                <option value="smsgate_local" <?php echo ($effective_service == 'smsgate_local') ? 'selected' : ''; ?>>SMS Gate App - Local Server</option>
                            <?php else: ?>
                                <optgroup label="SMS Gateways - Add-on Required" id="smsgate_optgroup">
                                    <option value="smsgate_cloud" disabled>SMS Gate App - Cloud Server - Premium</option>
                                    <option value="smsgate_local" disabled>SMS Gate App - Local Server - Premium</option>
                                </optgroup>
                            <?php endif; ?>
                        <?php endif; ?>
                    </select>
                    <p class="iph-hint iph-hint-tight <?php echo ($messaging_mode === 'whatsapp') ? '' : 'd-none'; ?>" id="wa_gateway_hint">
                        <i class="fab fa-whatsapp text-success"></i> WhatsApp mode exclusively uses Twilio.
                    </p>
                </div>

                <!-- Twilio Direct SMS Specific Fields -->
                <div id="twilio_sms_fields" <?php echo ($messaging_mode !== 'sms' || $effective_service !== 'twilio') ? 'hidden' : ''; ?>>
                    <div class="iph-field">
                        <label class="iph-label">Twilio Account SID (Direct SMS)</label>
                        <input type="text" name="twilio_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_sid'] ?? ''); ?>" placeholder="ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX">
                    </div>

                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Twilio Auth Token</label>
                            <div class="iph-password-wrap">
                                <input type="password" name="twilio_token" id="twilio_token" class="iph-input iph-secret-input" placeholder="Enter Twilio Token" value="<?php echo !empty($sms_settings['twilio_token']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['twilio_token'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                                <i class="fas fa-eye iph-password-eye" id="toggleSmsToken" role="button" tabindex="0" aria-label="Show password"></i>
                            </div>
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Twilio SMS Phone / Number</label>
                            <input type="text" name="twilio_phone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_phone'] ?? ''); ?>" placeholder="+18596817023">
                        </div>
                    </div>
                </div>

                <!-- Twilio WhatsApp Specific Fields -->
                <div id="twilio_wa_fields" <?php echo ($messaging_mode !== 'whatsapp') ? 'hidden' : ''; ?>>
                    <div class="iph-field">
                        <label class="iph-label">Twilio WhatsApp Account SID <span class="text-muted fw-normal">(Optional if same as SMS)</span></label>
                        <input type="text" name="twilio_whatsapp_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_whatsapp_sid'] ?? ''); ?>" placeholder="<?php echo htmlspecialchars($sms_settings['twilio_sid'] ?? 'ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX'); ?>">
                    </div>

                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Twilio WhatsApp Auth Token <span class="text-muted fw-normal">(Optional if same)</span></label>
                            <div class="iph-password-wrap">
                                <input type="password" name="twilio_whatsapp_token" id="twilio_whatsapp_token" class="iph-input iph-secret-input" placeholder="Leave empty to use main Auth Token" value="<?php echo !empty($sms_settings['twilio_whatsapp_token']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['twilio_whatsapp_token'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                                <i class="fas fa-eye iph-password-eye" id="toggleSmsWaToken" role="button" tabindex="0" aria-label="Show password"></i>
                            </div>
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Twilio WhatsApp Sender Number</label>
                            <input type="text" name="twilio_whatsapp_phone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_whatsapp_phone'] ?? ''); ?>" placeholder="+14155238886 (Sandbox) or Approved Sender">
                        </div>
                    </div>
                    <p class="iph-hint iph-hint-tight">
                        <i class="fas fa-info-circle text-primary"></i> <strong>Note:</strong> For Twilio Sandbox testing, enter <code>+14155238886</code>. For live WhatsApp broadcasting, enter your approved Twilio WhatsApp Sender number.
                    </p>
                </div>

                <!-- SMS Gate (Cloud Server) Fields -->
                <div id="smsgate_cloud_fields" <?php echo ($effective_service !== 'smsgate_cloud') ? 'hidden' : ''; ?>>
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Username</label>
                            <input type="text" name="smsgate_cloud_username" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_username'] ?? ''); ?>" placeholder="Username">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Password</label>
                            <div class="iph-password-wrap">
                                <input type="password" name="smsgate_cloud_password" class="iph-input iph-secret-input" placeholder="Password" value="<?php echo !empty($sms_settings['smsgate_password']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['smsgate_password'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                                <i class="fas fa-eye toggleSmsgatePass iph-password-eye" role="button" tabindex="0" aria-label="Show password"></i>
                            </div>
                        </div>
                    </div>
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Server Address</label>
                            <input type="text" name="smsgate_cloud_url" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443'); ?>" placeholder="api.sms-gate.app:443">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Device ID</label>
                            <input type="text" name="smsgate_cloud_device_id" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_device_id'] ?? ''); ?>" placeholder="Device ID">
                        </div>
                    </div>
                </div>

                <!-- SMS Gate (Local Server) Fields -->
                <div id="smsgate_local_fields" <?php echo ($effective_service !== 'smsgate_local') ? 'hidden' : ''; ?>>
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Local Server Username</label>
                            <input type="text" name="smsgate_local_username" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_username'] ?? ''); ?>" placeholder="Username">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Local Server Password</label>
                            <div class="iph-password-wrap">
                                <input type="password" name="smsgate_local_password" class="iph-input iph-secret-input" placeholder="Password" value="<?php echo !empty($sms_settings['smsgate_password']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['smsgate_password'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                                <i class="fas fa-eye toggleSmsgatePass iph-password-eye" role="button" tabindex="0" aria-label="Show password"></i>
                            </div>
                        </div>
                    </div>
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Device Local IP</label>
                            <input type="text" name="smsgate_local_ip" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_local_ip'] ?? ''); ?>" placeholder="192.168.1.100">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Server Port</label>
                            <input type="number" name="smsgate_local_port" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['smsgate_local_port'] ?? '8080'); ?>" placeholder="8080">
                        </div>
                    </div>
                </div>

<?php
$default_sms_templates = [
    'sms_template_checkin' => 'Hello [Student Name], you checked in at [Time].',
    'sms_template_checkout' => 'Hello [Student Name], you checked out at [Time].',
    'sms_template_absent' => 'Dear Parent, [Student Name] is absent today [Date].',
    'sms_template_announcement' => 'Important Notice: [Message] Date: [Date] Time: [Time]',
    'sms_template_fees' => 'Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due.'
];

$tpl_checkin = (isset($sms_settings['sms_template_checkin']) && trim((string)$sms_settings['sms_template_checkin']) !== '')
    ? $sms_settings['sms_template_checkin']
    : $default_sms_templates['sms_template_checkin'];

$tpl_checkout = (isset($sms_settings['sms_template_checkout']) && trim((string)$sms_settings['sms_template_checkout']) !== '')
    ? $sms_settings['sms_template_checkout']
    : $default_sms_templates['sms_template_checkout'];

$tpl_absent = (isset($sms_settings['sms_template_absent']) && trim((string)$sms_settings['sms_template_absent']) !== '')
    ? $sms_settings['sms_template_absent']
    : $default_sms_templates['sms_template_absent'];

$tpl_announcement = (isset($sms_settings['sms_template_announcement']) && trim((string)$sms_settings['sms_template_announcement']) !== '')
    ? $sms_settings['sms_template_announcement']
    : $default_sms_templates['sms_template_announcement'];

$tpl_fees = (isset($sms_settings['sms_template_fees']) && trim((string)$sms_settings['sms_template_fees']) !== '')
    ? $sms_settings['sms_template_fees']
    : $default_sms_templates['sms_template_fees'];
?>
                <!-- Message Templates Header -->
                <div class="iph-template-header">
                    <h6 class="iph-section-title"><i class="fas fa-comment-dots text-primary"></i> Message Templates</h6>
                </div>

                <div class="iph-template-grid">
                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Check-in Template</label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="iph-template-badge iph-template-default-btn js-sms-template-default" data-default="<?php echo htmlspecialchars($default_sms_templates['sms_template_checkin']); ?>">Default</button>
                                <label class="global-toggle-switch iph-toggle-mini">
                                    <input type="checkbox" name="enable_sms_checkin" value="1" <?php echo (($sms_settings['enable_sms_checkin'] ?? 1)) ? 'checked' : ''; ?>>
                                    <span class="global-toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <textarea name="sms_template_checkin" class="iph-textarea js-sms-template-counter" data-default-value="<?php echo htmlspecialchars($default_sms_templates['sms_template_checkin']); ?>" placeholder="<?php echo htmlspecialchars($default_sms_templates['sms_template_checkin']); ?>"><?php echo htmlspecialchars($tpl_checkin); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Check-out Template</label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="iph-template-badge iph-template-default-btn js-sms-template-default" data-default="<?php echo htmlspecialchars($default_sms_templates['sms_template_checkout']); ?>">Default</button>
                                <label class="global-toggle-switch iph-toggle-mini">
                                    <input type="checkbox" name="enable_sms_checkout" value="1" <?php echo (($sms_settings['enable_sms_checkout'] ?? 1)) ? 'checked' : ''; ?>>
                                    <span class="global-toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <textarea name="sms_template_checkout" class="iph-textarea js-sms-template-counter" data-default-value="<?php echo htmlspecialchars($default_sms_templates['sms_template_checkout']); ?>" placeholder="<?php echo htmlspecialchars($default_sms_templates['sms_template_checkout']); ?>"><?php echo htmlspecialchars($tpl_checkout); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Absence Alert Template</label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="iph-template-badge iph-template-default-btn js-sms-template-default" data-default="<?php echo htmlspecialchars($default_sms_templates['sms_template_absent']); ?>">Default</button>
                                <label class="global-toggle-switch iph-toggle-mini">
                                    <input type="checkbox" name="enable_sms_absent" value="1" <?php echo (($sms_settings['enable_sms_absent'] ?? 1)) ? 'checked' : ''; ?>>
                                    <span class="global-toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <textarea name="sms_template_absent" class="iph-textarea js-sms-template-counter" data-default-value="<?php echo htmlspecialchars($default_sms_templates['sms_template_absent']); ?>" placeholder="<?php echo htmlspecialchars($default_sms_templates['sms_template_absent']); ?>"><?php echo htmlspecialchars($tpl_absent); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">General Announcements</label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="iph-template-badge iph-template-default-btn js-sms-template-default" data-default="<?php echo htmlspecialchars($default_sms_templates['sms_template_announcement']); ?>">Default</button>
                                <label class="global-toggle-switch iph-toggle-mini">
                                    <input type="checkbox" name="enable_sms_announcement" value="1" <?php echo (($sms_settings['enable_sms_announcement'] ?? 1)) ? 'checked' : ''; ?>>
                                    <span class="global-toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <textarea name="sms_template_announcement" class="iph-textarea js-sms-template-counter" data-default-value="<?php echo htmlspecialchars($default_sms_templates['sms_template_announcement']); ?>" placeholder="<?php echo htmlspecialchars($default_sms_templates['sms_template_announcement']); ?>"><?php echo htmlspecialchars($tpl_announcement); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card iph-template-card-wide">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Fees &amp; Invoices</label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="iph-template-badge iph-template-default-btn js-sms-template-default" data-default="<?php echo htmlspecialchars($default_sms_templates['sms_template_fees']); ?>">Default</button>
                                <label class="global-toggle-switch iph-toggle-mini">
                                    <input type="checkbox" name="enable_sms_fees" value="1" <?php echo (($sms_settings['enable_sms_fees'] ?? 1)) ? 'checked' : ''; ?>>
                                    <span class="global-toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <textarea name="sms_template_fees" class="iph-textarea js-sms-template-counter" data-default-value="<?php echo htmlspecialchars($default_sms_templates['sms_template_fees']); ?>" placeholder="<?php echo htmlspecialchars($default_sms_templates['sms_template_fees']); ?>"><?php echo htmlspecialchars($tpl_fees); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>
                </div>

                <div class="iph-hint mb-4">
                    <i class="fas fa-info-circle"></i> Dynamic Tags: <strong>[Student Name]</strong>, <strong>[Student Class/Year]</strong>, <strong>[Roll No]</strong>, <strong>[Time]</strong>, <strong>[Date]</strong>
                </div>

                <!-- Queue Speed -->
                <div class="iph-toggle-section">
                    <h6 class="iph-section-title mb-3">
                        <i class="fas fa-shield-alt text-primary"></i> Queue Anti-Spam Speed
                    </h6>
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Batch Size (Messages / chunk)</label>
                            <input type="number" name="sms_batch_size" class="iph-input" min="1" max="100"
                                value="<?php echo htmlspecialchars($sms_settings['sms_batch_size'] ?? '10'); ?>">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Batch Delay (ms)</label>
                            <input type="number" name="sms_batch_delay" class="iph-input" min="0" max="30000" step="100"
                                value="<?php echo htmlspecialchars($sms_settings['sms_batch_delay'] ?? '1500'); ?>">
                        </div>
                    </div>
                </div>

                <button type="submit" class="smtp-btn-save">
                    <i class="fas fa-save iph-btn-icon"></i> Save Messaging Configuration
                </button>

            </div>
        </div>
    </form>

    <div class="iph-mail-admin-grid">
        <div class="iph-panel iph-message-test-panel">
            <div class="iph-panel-header">
                <div class="iph-panel-icon iph-panel-icon-sms"><i class="fas fa-vial"></i></div>
                <div>
                    <h5 class="iph-panel-title">Test Message</h5>
                    <p class="iph-panel-subtitle">Send one immediate test message using the current saved SMS or WhatsApp gateway settings.</p>
                </div>
            </div>
            <div class="iph-panel-body">
                <div class="iph-test-inline-row">
                    <div class="iph-field iph-test-input-col">
                        <label class="iph-label" for="smsProfileTestPhone">Recipient Phone</label>
                        <input type="tel" id="smsProfileTestPhone" class="iph-input" placeholder="+923001234567">
                        <p class="iph-hint mb-0">Use international format when possible.</p>
                    </div>
                    <div class="iph-test-btn-col">
                        <button type="button" class="iph-test-action-btn" id="smsProfileTestBtn">
                            <i class="fas fa-paper-plane iph-btn-icon"></i> Send Test Message
                        </button>
                    </div>
                </div>
                <div id="smsProfileTestResult" class="iph-hint mt-3 d-none"></div>
            </div>
        </div>
    </div>
</div>