<?php
/**
 * ScholarAIMS - Institution Profile Tab: Messaging (SMS & WhatsApp) Configuration Partial
 */
if (!defined('CSP_NONCE')) exit;

$is_addon_active = !empty($institution['has_pro_sms_addon']) && in_array('sms_pro', $enabled_modules);
$effective_service = $sms_settings['messaging_service'] ?? 'twilio';
if (!$is_addon_active && $effective_service !== 'twilio') {
    $effective_service = 'twilio';
}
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
                                   <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? 'checked' : ''; ?>>
                            <div class="mode-selector-card <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'sms') ? 'is-sms-active' : ''; ?>">
                                <i class="fas fa-sms iph-mode-icon"></i>
                                <span class="iph-mode-title">Direct SMS</span>
                            </div>
                        </label>
                        <label class="iph-mode-label">
                            <input type="radio" name="messaging_mode" value="whatsapp" class="iph-mode-radio" 
                                   <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? 'checked' : ''; ?>>
                            <div class="mode-selector-card <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? 'is-wa-active' : ''; ?>">
                                <i class="fab fa-whatsapp iph-mode-icon"></i>
                                <span class="iph-mode-title">WhatsApp</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="iph-field">
                    <label class="iph-label">Select Primary Gateway</label>
                    <select name="messaging_service" id="messaging_service" class="iph-input">
                        <option value="twilio" <?php echo ($effective_service == 'twilio') ? 'selected' : ''; ?>>Twilio (International) - Default</option>
                        <?php if ($is_addon_active): ?>
                            <option value="telerivet" <?php echo ($effective_service == 'telerivet') ? 'selected' : ''; ?>>Telerivet (Standard)</option>
                            <option value="aisms" <?php echo ($effective_service == 'aisms') ? 'selected' : ''; ?>>AiSMS.pk (Pakistan / Android)</option>
                            <option value="smsgate_cloud" <?php echo ($effective_service == 'smsgate_cloud') ? 'selected' : ''; ?>>SMS Gate App - Cloud Server</option>
                            <option value="smsgate_local" <?php echo ($effective_service == 'smsgate_local') ? 'selected' : ''; ?>>SMS Gate App - Local Server</option>
                        <?php else: ?>
                            <optgroup label="Premium SMS Gateways - Add-on Required">
                                <option value="telerivet" disabled>Telerivet (Standard) - Premium</option>
                                <option value="aisms" disabled>AiSMS.pk (Pakistan / Android) - Premium</option>
                                <option value="smsgate_cloud" disabled>SMS Gate App - Cloud Server - Premium</option>
                                <option value="smsgate_local" disabled>SMS Gate App - Local Server - Premium</option>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- Twilio Specific Fields -->
                <div id="twilio_fields" <?php echo ($effective_service !== 'twilio') ? 'hidden' : ''; ?>>
                    <div class="iph-field">
                        <label class="iph-label">Twilio Account SID</label>
                        <input type="text" name="twilio_sid" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_sid'] ?? ''); ?>" placeholder="ACXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX">
                    </div>

                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Auth Token</label>
                            <div class="iph-password-wrap">
                                <input type="password" name="twilio_token" id="twilio_token" class="iph-input iph-secret-input" placeholder="Enter Twilio Token" value="<?php echo !empty($sms_settings['twilio_token']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['twilio_token'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                                <i class="fas fa-eye iph-password-eye" id="toggleSmsToken" role="button" tabindex="0" aria-label="Show password"></i>
                            </div>
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Twilio Phone / Number</label>
                            <input type="text" name="twilio_phone" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['twilio_phone'] ?? ''); ?>" placeholder="+1234567890">
                        </div>
                    </div>
                </div>

                <!-- AiSMS Specific Fields -->
                <div id="aisms_fields" <?php echo ($effective_service !== 'aisms') ? 'hidden' : ''; ?>>
                    <div class="iph-field">
                        <label class="iph-label">AiSMS API Secret</label>
                        <div class="iph-password-wrap">
                            <input type="password" name="aisms_secret" id="aisms_secret" class="iph-input iph-secret-input" placeholder="Enter AiSMS Secret" value="<?php echo !empty($sms_settings['aisms_secret']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['aisms_secret'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                            <i class="fas fa-eye iph-password-eye" id="toggleAiSmsSecret" role="button" tabindex="0" aria-label="Show password"></i>
                        </div>
                    </div>
                    <div class="iph-row-2" id="aisms_sms_logic" <?php echo (($sms_settings['messaging_mode'] ?? 'sms') == 'whatsapp') ? 'hidden' : ''; ?>>
                        <div class="iph-field">
                            <label class="iph-label">AiSMS Mode</label>
                            <select name="aisms_mode" class="iph-input">
                                <option value="devices" <?php echo (($sms_settings['aisms_mode'] ?? 'devices') == 'devices') ? 'selected' : ''; ?>>Android Devices</option>
                                <option value="credits" <?php echo (($sms_settings['aisms_mode'] ?? 'devices') == 'credits') ? 'selected' : ''; ?>>Credit Gateways</option>
                            </select>
                        </div>
                        <div class="iph-field" id="aisms_device_field" <?php echo (($sms_settings['aisms_mode'] ?? 'devices') !== 'devices') ? 'hidden' : ''; ?>>
                            <label class="iph-label">Device ID</label>
                            <input type="text" name="aisms_device" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['aisms_device'] ?? ''); ?>" placeholder="e.g. 123">
                        </div>
                    </div>
                    <div class="iph-field" id="aisms_whatsapp_logic" <?php echo (($sms_settings['messaging_mode'] ?? 'sms') !== 'whatsapp') ? 'hidden' : ''; ?>>
                        <label class="iph-label">WhatsApp Account ID</label>
                        <input type="text" name="aisms_whatsapp_account" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['aisms_whatsapp_account'] ?? ''); ?>" placeholder="e.g. 50">
                    </div>
                </div>

                <!-- Telerivet Specific Fields -->
                <div id="telerivet_fields" <?php echo ($effective_service !== 'telerivet') ? 'hidden' : ''; ?>>
                    <div class="iph-field">
                        <label class="iph-label">Telerivet API Key</label>
                        <div class="iph-password-wrap">
                            <input type="password" name="telerivet_api_key" id="telerivet_api_key" class="iph-input iph-secret-input" placeholder="Enter Telerivet Key" value="<?php echo !empty($sms_settings['telerivet_api_key']) ? htmlspecialchars(SecurityHelper::decrypt($sms_settings['telerivet_api_key'])) : ''; ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
                            <i class="fas fa-eye iph-password-eye" id="toggleTelerivetKey" role="button" tabindex="0" aria-label="Show password"></i>
                        </div>
                    </div>
                    <div class="iph-row-2">
                        <div class="iph-field">
                            <label class="iph-label">Project ID</label>
                            <input type="text" name="telerivet_project_id" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['telerivet_project_id'] ?? ''); ?>" placeholder="PJxxxxxxxxxxxx">
                        </div>
                        <div class="iph-field">
                            <label class="iph-label">Phone ID (Optional)</label>
                            <input type="text" name="telerivet_phone_id" class="iph-input" value="<?php echo htmlspecialchars($sms_settings['telerivet_phone_id'] ?? ''); ?>" placeholder="PHxxxxxxxxxxxx">
                        </div>
                    </div>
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

                <!-- Message Templates Header -->
                <div class="iph-template-header">
                    <h6 class="iph-section-title"><i class="fas fa-comment-dots text-primary"></i> Message Templates</h6>
                </div>

                <div class="iph-template-grid">
                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Check-in Template</label>
                            <label class="global-toggle-switch iph-toggle-mini">
                                <input type="checkbox" name="enable_sms_checkin" value="1" <?php echo (($sms_settings['enable_sms_checkin'] ?? 1)) ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                        <textarea name="sms_template_checkin" class="iph-textarea js-sms-template-counter" placeholder="Hello [Student Name], you checked in at [Time]."><?php echo htmlspecialchars($sms_settings['sms_template_checkin'] ?? ''); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Check-out Template</label>
                            <label class="global-toggle-switch iph-toggle-mini">
                                <input type="checkbox" name="enable_sms_checkout" value="1" <?php echo (($sms_settings['enable_sms_checkout'] ?? 1)) ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                        <textarea name="sms_template_checkout" class="iph-textarea js-sms-template-counter" placeholder="Hello [Student Name], you checked out at [Time]."><?php echo htmlspecialchars($sms_settings['sms_template_checkout'] ?? ''); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Absence Alert Template</label>
                            <label class="global-toggle-switch iph-toggle-mini">
                                <input type="checkbox" name="enable_sms_absent" value="1" <?php echo (($sms_settings['enable_sms_absent'] ?? 1)) ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                        <textarea name="sms_template_absent" class="iph-textarea js-sms-template-counter" placeholder="Dear Parent, [Student Name] is absent today [Date]."><?php echo htmlspecialchars($sms_settings['sms_template_absent'] ?? ''); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">General Announcements</label>
                            <label class="global-toggle-switch iph-toggle-mini">
                                <input type="checkbox" name="enable_sms_announcement" value="1" <?php echo (($sms_settings['enable_sms_announcement'] ?? 1)) ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                        <textarea name="sms_template_announcement" class="iph-textarea js-sms-template-counter" placeholder="Important Notice: [Message] Date: [Date] Time: [Time]"><?php echo htmlspecialchars($sms_settings['sms_template_announcement'] ?? ''); ?></textarea>
                        <div class="iph-template-meta" aria-live="polite"></div>
                    </div>

                    <div class="iph-template-card iph-template-card-wide">
                        <div class="iph-template-row">
                            <label class="iph-label iph-label-compact">Fees &amp; Invoices</label>
                            <label class="global-toggle-switch iph-toggle-mini">
                                <input type="checkbox" name="enable_sms_fees" value="1" <?php echo (($sms_settings['enable_sms_fees'] ?? 1)) ? 'checked' : ''; ?>>
                                <span class="global-toggle-slider"></span>
                            </label>
                        </div>
                        <textarea name="sms_template_fees" class="iph-textarea js-sms-template-counter" placeholder="Fee Alert: [Student Name], your invoice for [Month] of [Amount] is due."><?php echo htmlspecialchars($sms_settings['sms_template_fees'] ?? ''); ?></textarea>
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
            <div class="iph-panel-body iph-smtp-test-body">
                <div class="iph-field iph-smtp-test-field">
                    <label class="iph-label" for="smsProfileTestPhone">Recipient Phone</label>
                    <input type="tel" id="smsProfileTestPhone" class="iph-input" placeholder="+923001234567">
                    <p class="iph-hint">Use international format when possible.</p>
                </div>
                <button type="button" class="smtp-btn-save iph-mail-action-btn iph-smtp-test-btn" id="smsProfileTestBtn">
                    <i class="fas fa-paper-plane iph-btn-icon"></i> Send Test Message
                </button>
                <div id="smsProfileTestResult" class="iph-hint mt-3 d-none"></div>
            </div>
        </div>
    </div>
</div>
