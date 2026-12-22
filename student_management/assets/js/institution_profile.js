/**
 * ScholarAIMS - Institution Profile Client Script
 * Handles tab persistence, instant AJAX image uploads, password visibility toggles,
 * and gateway configuration switcher.
 */
(function() {
    'use strict';

    // ── Tab Switching & Instant Persistence Logic ─────────────────
    function switchIphTab(tabId, btn) {
        if (!tabId) return;
        document.querySelectorAll('.iph-tab-pane, .iph-tab-btn').forEach(function(el) {
            el.classList.remove('active');
        });
        const target = document.getElementById(tabId);
        btn = btn || document.querySelector('.iph-tab-btn[data-tab="' + tabId + '"]');
        if (target) target.classList.add('active');
        if (btn) btn.classList.add('active');
        try { localStorage.setItem('iph_active_tab', tabId); } catch(e) {}
        document.querySelectorAll('.iph-active-tab-input').forEach(function(inp) {
            inp.value = tabId;
        });
        if (window.history && window.history.replaceState) {
            window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + '#' + tabId);
        }
    }

    function initIphTabs() {
        let savedTab = (location.hash && location.hash.startsWith('#tab-')) 
            ? location.hash.substring(1) 
            : (localStorage.getItem('iph_active_tab') || (document.querySelector('.iph-tab-pane.active') || {}).id || 'tab-branding');
        if (!document.getElementById(savedTab) || !document.querySelector('.iph-tab-btn[data-tab="' + savedTab + '"]')) {
            savedTab = (document.querySelector('.iph-tab-pane.active') || {}).id || 'tab-branding';
        }
        switchIphTab(savedTab);
    }

    function toggleGatewayFields(val) {
        const isSms = document.querySelector('input[name="messaging_mode"]:checked')?.value === 'sms';
        const twilioSms = document.getElementById('twilio_sms_fields');
        const twilioWa = document.getElementById('twilio_wa_fields');
        const sgCloud = document.getElementById('smsgate_cloud_fields');
        const sgLocal = document.getElementById('smsgate_local_fields');

        if (twilioSms) twilioSms.hidden = !(isSms && val === 'twilio');
        if (twilioWa) twilioWa.hidden = isSms;
        if (sgCloud) sgCloud.hidden = !(isSms && val === 'smsgate_cloud');
        if (sgLocal) sgLocal.hidden = !(isSms && val === 'smsgate_local');
    }

    let lastSmsService = null;

    function getSavedSmsService() {
        if (lastSmsService) return lastSmsService;
        const svc = document.getElementById('messaging_service');
        if (svc) {
            lastSmsService = svc.getAttribute('data-saved-service') || svc.value || 'twilio';
        }
        return lastSmsService || 'twilio';
    }

    function updateMessagingModeUI(radio) {
        const isSms = (radio.value === 'sms');
        document.querySelectorAll('.mode-selector-card').forEach(function(card) {
            card.classList.remove('is-sms-active', 'is-wa-active');
        });
        const card = radio.closest('.iph-mode-label')?.querySelector('.mode-selector-card');
        if (card) card.classList.add(isSms ? 'is-sms-active' : 'is-wa-active');

        const waHint = document.getElementById('wa_gateway_hint');
        if (waHint) {
            waHint.classList.toggle('d-none', isSms);
        }

        const svc = document.getElementById('messaging_service');
        if (svc) {
            const hasAddon = svc.getAttribute('data-has-addon') === '1';

            // Rebuild option tree cleanly so Chrome/Edge cannot show hidden options
            svc.innerHTML = '';

            const optTwilio = document.createElement('option');
            optTwilio.value = 'twilio';
            optTwilio.textContent = 'Twilio (International) - Default';
            svc.appendChild(optTwilio);

            if (isSms) {
                if (hasAddon) {
                    const optCloud = document.createElement('option');
                    optCloud.value = 'smsgate_cloud';
                    optCloud.textContent = 'SMS Gate App - Official Cloud';
                    svc.appendChild(optCloud);

                    const optLocal = document.createElement('option');
                    optLocal.value = 'smsgate_local';
                    optLocal.textContent = 'SMS Gate App - Trusted LAN (Optional)';
                    svc.appendChild(optLocal);
                } else {
                    const optgroup = document.createElement('optgroup');
                    optgroup.label = 'SMS Gateways - Add-on Required';
                    optgroup.id = 'smsgate_optgroup';

                    const optCloud = document.createElement('option');
                    optCloud.value = 'smsgate_cloud';
                    optCloud.textContent = 'SMS Gate App - Official Cloud - Premium';
                    optCloud.disabled = true;
                    optgroup.appendChild(optCloud);

                    const optLocal = document.createElement('option');
                    optLocal.value = 'smsgate_local';
                    optLocal.textContent = 'SMS Gate App - Trusted LAN - Premium';
                    optLocal.disabled = true;
                    optgroup.appendChild(optLocal);

                    svc.appendChild(optgroup);
                }

                const targetVal = getSavedSmsService();
                if (targetVal && ['twilio', 'smsgate_cloud', 'smsgate_local'].includes(targetVal)) {
                    svc.value = targetVal;
                } else {
                    svc.value = 'twilio';
                }
            } else {
                // WhatsApp mode: strictly Twilio
                svc.value = 'twilio';
            }

            toggleGatewayFields(svc.value);
        }
    }

    function iphCsrfToken() {
        const token = document.querySelector('input[name="csrf_token"]');
        return token ? token.value : '';
    }

    function connectBrevoWebhook() {
        const btn = document.getElementById('brevoConnectBtn');
        const keyInput = document.getElementById('brevoApiKey');
        const urlInput = document.getElementById('brevoPublicUrl');
        const apiKey = (keyInput?.value || '').trim();
        const publicUrl = (urlInput?.value || '').trim();
        if (!btn) return;
        if (!publicUrl || !urlInput.checkValidity()) {
            if (typeof showToast === 'function') showToast('Enter the public HTTPS URL of this portal.', 'error');
            urlInput?.focus();
            return;
        }
        if (!apiKey) {
            if (typeof showToast === 'function') showToast('Enter your Brevo API key.', 'error');
            keyInput?.focus();
            return;
        }

        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Connecting...';
        const fd = new FormData();
        fd.append('ajax_mail_action', 'connect_brevo_webhook');
        fd.append('brevo_api_key', apiKey);
        fd.append('public_app_url', publicUrl);
        fd.append('csrf_token', iphCsrfToken());

        fetch('institution_profile.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (keyInput) keyInput.value = '';
                if (typeof showToast === 'function') {
                    showToast(data.message || (data.success ? 'Brevo connected.' : 'Brevo connection failed.'), data.success ? 'success' : 'error');
                }
                if (data.success) window.location.reload();
            })
            .catch(function() {
                if (keyInput) keyInput.value = '';
                if (typeof showToast === 'function') showToast('Brevo connection request failed.', 'error');
            })
            .finally(function() {
                btn.disabled = false;
                btn.innerHTML = original;
            });
    }

    function sendSmsTest() {
        const btn = document.getElementById('smsProfileTestBtn');
        const phoneInput = document.getElementById('smsProfileTestPhone');
        const resultBox = document.getElementById('smsProfileTestResult');
        const phone = (phoneInput?.value || '').trim();
        if (!btn) return;

        if (!phone) {
            if (typeof showToast === 'function') showToast('Enter a recipient phone number.', 'error');
            if (phoneInput) phoneInput.focus();
            return;
        }

        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        if (resultBox) {
            resultBox.classList.remove('d-none');
            resultBox.textContent = 'Sending test message...';
        }

        const fd = new FormData();
        fd.append('ajax_sms_action', 'test_message');
        fd.append('test_phone', phone);
        fd.append('csrf_token', iphCsrfToken());

        fetch('institution_profile.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                const message = data.message || (data.success ? 'Test message sent.' : 'Test message failed.');
                if (resultBox) resultBox.textContent = message;
                if (typeof showToast === 'function') {
                    showToast(message, data.success ? 'success' : 'error');
                }
            })
            .catch(function() {
                if (resultBox) resultBox.textContent = 'Test message request failed.';
                if (typeof showToast === 'function') showToast('Test message request failed.', 'error');
            })
            .finally(function() {
                btn.disabled = false;
                btn.innerHTML = original;
            });
    }

    function sendSmtpTest() {
        const btn = document.getElementById('smtpProfileTestBtn');
        const emailInput = document.getElementById('smtpProfileTestEmail');
        const resultBox = document.getElementById('smtpProfileTestResult');
        const email = (emailInput?.value || '').trim();
        if (!btn) return;

        if (!email || !emailInput.checkValidity()) {
            if (typeof showToast === 'function') showToast('Enter a valid recipient email address.', 'error');
            emailInput?.focus();
            return;
        }

        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        if (resultBox) {
            resultBox.classList.remove('d-none');
            resultBox.textContent = 'Sending diagnostic email...';
        }

        const fd = new FormData();
        fd.append('ajax_mail_action', 'test_smtp');
        fd.append('test_email', email);
        fd.append('csrf_token', iphCsrfToken());

        fetch('institution_profile.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                const message = data.message || (data.success ? 'Diagnostic email accepted by the provider.' : 'SMTP diagnostic failed.');
                if (resultBox) resultBox.textContent = message;
                if (typeof showToast === 'function') showToast(message, data.success ? 'success' : 'error');
            })
            .catch(function() {
                if (resultBox) resultBox.textContent = 'SMTP diagnostic request failed.';
                if (typeof showToast === 'function') showToast('SMTP diagnostic request failed.', 'error');
            })
            .finally(function() {
                btn.disabled = false;
                btn.innerHTML = original;
            });
    }

    function postRecipientPolicy(data, button) {
        const original = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
        }
        data.append('csrf_token', iphCsrfToken());
        fetch('institution_profile.php', { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(result) {
                if (typeof showToast === 'function') showToast(result.message || (result.success ? 'Recipient policy saved.' : 'Unable to save recipient policy.'), result.success ? 'success' : 'error');
                if (result.success) window.location.reload();
            })
            .catch(function() {
                if (typeof showToast === 'function') showToast('Recipient policy request failed.', 'error');
            })
            .finally(function() {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = original;
                }
            });
    }

    function saveRecipientPolicy() {
        const button = document.getElementById('saveRecipientPolicyBtn');
        const phone = (document.getElementById('recipientPolicyPhone')?.value || '').trim();
        if (!phone) {
            if (typeof showToast === 'function') showToast('Enter a recipient phone number.', 'error');
            return;
        }
        const data = new FormData();
        data.append('ajax_sms_action', 'save_recipient_policy');
        data.append('phone_number', phone);
        data.append('channel', document.getElementById('recipientPolicyChannel')?.value || 'sms');
        data.append('consent_status', document.getElementById('recipientPolicyStatus')?.value || 'granted');
        if (document.getElementById('recipientPolicySuppress')?.checked) data.append('suppress_recipient', '1');
        data.append('suppression_reason', (document.getElementById('recipientPolicyReason')?.value || '').trim());
        postRecipientPolicy(data, button);
    }

    function clearRecipientSuppression(button) {
        const run = function() {
            const data = new FormData();
            data.append('ajax_sms_action', 'clear_recipient_suppression');
            data.append('phone_number', button.dataset.phone || '');
            data.append('channel', button.dataset.channel || 'sms');
            postRecipientPolicy(data, button);
        };
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Clear Suppression', 'Allow this recipient to be evaluated by the normal consent policy again?', run);
        } else {
            if (typeof showToast === 'function') showToast('Confirmation dialog is unavailable. Reload and try again.', 'error');
        }
    }

    function updateSmsTemplateCounter(textarea) {
        const meta = textarea.closest('.iph-template-card')?.querySelector('.iph-template-meta');
        if (!meta) return;

        const text = textarea.value || '';
        const gsmBasic = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        const gsmExtended = '^{}\\\\[~]|€';
        const isGsm = Array.from(text).every(function(ch) {
            return gsmBasic.indexOf(ch) !== -1 || gsmExtended.indexOf(ch) !== -1;
        });
        const chars = Array.from(text).length;
        const singleLimit = isGsm ? 160 : 70;
        const partLimit = isGsm ? 153 : 67;
        const units = isGsm ? Array.from(text).reduce(function(total, ch) {
            return total + (gsmExtended.indexOf(ch) !== -1 ? 2 : 1);
        }, 0) : chars;
        const parts = units === 0 ? 0 : (units <= singleLimit ? 1 : Math.ceil(units / partLimit));

        meta.textContent = chars + ' chars | ' + parts + ' SMS part' + (parts === 1 ? '' : 's') + ' | ' + (isGsm ? 'English/GSM' : 'Unicode');
        meta.classList.toggle('is-warning', parts > 1 || !isGsm);
    }

    function initSmsTemplateCounters() {
        document.querySelectorAll('.js-sms-template-counter').forEach(function(textarea) {
            updateSmsTemplateCounter(textarea);
            textarea.addEventListener('input', function() {
                updateSmsTemplateCounter(textarea);
            });
        });
    }

    function resetEmailTemplateCard(btn) {
        const card = btn.closest('.iph-template-editor');
        if (!card) return;

        card.querySelectorAll('[data-default-value]').forEach(function(field) {
            field.value = field.dataset.defaultValue || '';
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });

        if (typeof showToast === 'function') {
            showToast('Template restored to default. Save changes to apply.', 'info');
        }
    }

    function resetSmsTemplateCard(btn) {
        const card = btn.closest('.iph-sms-template-editor');
        const textarea = card ? card.querySelector('.js-sms-template-counter') : null;
        if (!textarea) return;

        const defaultVal = btn.dataset.default || textarea.dataset.defaultValue || '';
        textarea.value = defaultVal;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));

        if (typeof showToast === 'function') {
            showToast('Template restored to default. Save changes to apply.', 'info');
        }
    }

    // ── Auto-upload helpers ───────────────────────────────────────
    function ipAutoUpload(type, fileInput, btnEl) {
        if (!fileInput.files || !fileInput.files[0]) return;

        var origHTML = btnEl.innerHTML;
        btnEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
        btnEl.classList.add('iph-upload-disabled');

        var fd = new FormData();
        fd.append('ajax_brand_upload', type);
        fd.append(type, fileInput.files[0]);
        fd.append('csrf_token', iphCsrfToken());

        fetch('institution_profile.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                btnEl.innerHTML = origHTML;
                btnEl.classList.remove('iph-upload-disabled');
                if (data.success) {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    setTimeout(function() { 
                        if (typeof loadModule === 'function') {
                            loadModule('institution_profile.php');
                        } else {
                            window.location.reload();
                        }
                    }, 1200);
                } else {
                    if (typeof showToast === 'function') showToast(data.message, 'error');
                }
            })
            .catch(function() {
                btnEl.innerHTML = origHTML;
                btnEl.classList.remove('iph-upload-disabled');
                if (typeof showToast === 'function') showToast('Upload failed. Please try again.', 'error');
            });
    }

    function removeBrandAsset(btn) {
        var type = btn.dataset.brandType;
        var label = btn.dataset.brandLabel || 'branding image';
        var run = function() {
            btn.disabled = true;
            var fd = new FormData();
            fd.append('ajax_brand_remove', type);
            fd.append('csrf_token', iphCsrfToken());

            fetch('institution_profile.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) {
                        btn.disabled = false;
                        if (typeof showToast === 'function') showToast(data.message, 'error');
                        return;
                    }
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    if (typeof loadModule === 'function') {
                        loadModule('institution_profile.php');
                    } else {
                        window.location.reload();
                    }
                })
                .catch(function() {
                    btn.disabled = false;
                    if (typeof showToast === 'function') showToast('Unable to restore the default image. Please try again.', 'error');
                });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Use Default Branding', 'Remove the custom ' + label + ' and restore the ScholarAIMS default?', run);
        } else {
            run();
        }
    }

    function ipPreviewLogo(input) {
        if (!input.files || !input.files[0]) return;
        var r = new FileReader();
        r.onload = function(e) {
            var lp = document.getElementById('ipLogoPreview');
            var lpp = document.getElementById('ipLogoPanelPreview');
            if (lp) lp.src = e.target.result;
            if (lpp) lpp.src = e.target.result;
        };
        r.readAsDataURL(input.files[0]);

        var btn = document.querySelector('label[for="ipLogoInput"].iph-upload-btn');
        if (btn) ipAutoUpload('logo', input, btn);
    }

    function ipPreviewFavicon(input) {
        if (!input.files || !input.files[0]) return;
        var r2 = new FileReader();
        r2.onload = function(e) {
            var img = document.getElementById('ipFaviconPreview');
            var placeholder = document.getElementById('ipFaviconPlaceholder');
            if (placeholder) placeholder.hidden = true;
            if (img) { img.src = e.target.result; img.classList.remove('iph-hidden'); }
        };
        r2.readAsDataURL(input.files[0]);

        var btn2 = document.querySelector('label[for="ipFaviconInput"].iph-upload-btn');
        if (btn2) ipAutoUpload('favicon', input, btn2);
    }

    function ipPreviewSmallLogo(input) {
        if (!input.files || !input.files[0]) return;
        var r = new FileReader();
        r.onload = function(e) {
            var p = document.getElementById('ipLogoSmallPanelPreview');
            if (p) p.src = e.target.result;
        };
        r.readAsDataURL(input.files[0]);

        var btn = document.querySelector('label[for="ipLogoSmallInput"].iph-upload-btn');
        if (btn) ipAutoUpload('logo_small', input, btn);
    }

    window.switchIphTab = switchIphTab;
    window.toggleGatewayFields = toggleGatewayFields;
    window.updateMessagingModeUI = updateMessagingModeUI;
    window.ipPreviewLogo = ipPreviewLogo;
    window.ipPreviewSmallLogo = ipPreviewSmallLogo;
    window.ipPreviewFavicon = ipPreviewFavicon;

    // Initialize tabs
    initIphTabs();

    // Initialize active messaging mode options on load
    const activeModeRadio = document.querySelector('input[name="messaging_mode"]:checked');
    if (activeModeRadio && typeof updateMessagingModeUI === 'function') {
        updateMessagingModeUI(activeModeRadio);
    }

    function toggleSecretVisibility(target, e) {
        const t = target.closest('#toggleSmtpPass, #toggleBrevoApiKey, #toggleSmsToken, #toggleSmsWaToken, #toggleTurnstileSecret, .toggleSmsgatePass');
        if (!t) return false;
        if (e) e.preventDefault();
        const wrap = t.closest('.iph-password-wrap');
        const inp = wrap ? wrap.querySelector('input') : null;
        if (!inp) return true;
        inp.type = inp.type === 'password' ? 'text' : 'password';
        t.classList.toggle('fa-eye', inp.type === 'password');
        t.classList.toggle('fa-eye-slash', inp.type === 'text');
        t.setAttribute('aria-label', inp.type === 'password' ? 'Show password' : 'Hide password');
        return true;
    }

    if (typeof $ !== 'undefined') {
        $(document).off('.institutionProfile');

        // Toggle Passwords/Tokens Visibility
        $(document).on('click.institutionProfile', function(e) {
            toggleSecretVisibility(e.target, e);
        });

        $(document).on('keydown.institutionProfile', function(e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const t = e.target.closest('#toggleSmtpPass, #toggleBrevoApiKey, #toggleSmsToken, #toggleSmsWaToken, #toggleTurnstileSecret, .toggleSmsgatePass');
            if (!t) return;
            toggleSecretVisibility(t, e);
        });

        $('.iph-section-form, #tab-academic #academicRiskSettingsForm').off('submit.institutionProfile').on('submit.institutionProfile', async function(event) {
            event.preventDefault();
            event.stopPropagation();
            const button = this.querySelector('button[type=submit]');
            if (button.disabled) return;
            const fields = new FormData(this);
            const icon = button.querySelector('i');
            const originalIcon = icon.className;
            button.disabled = true;
            icon.className = 'fas fa-spinner fa-spin';
            try {
                const response = await fetch(this.getAttribute('action'), { method: 'POST', body: fields, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    showToast(result.message || 'Could not save this section.', 'error');
                    return;
                }
                if (fields.get('profile_section') === 'details') {
                    document.querySelector('.iph-eyebrow span').textContent = fields.get('institution_name').trim();
                }
                showToast(result.message, 'success');
            } catch {
                showToast('Unable to confirm the save. Please try again.', 'error');
            } finally {
                button.disabled = false;
                icon.className = originalIcon;
            }
        });

        $(document).on('click.institutionProfile', '.iph-tab-btn', function() {
            const tabId = this.dataset.tab;
            if (typeof switchIphTab === 'function') switchIphTab(tabId, this);
        });

        $(document).on('click.institutionProfile', '.js-email-template-default', function(e) {
            e.preventDefault();
            resetEmailTemplateCard(this);
        });

        $(document).on('click.institutionProfile', '.js-sms-template-default', function(e) {
            e.preventDefault();
            resetSmsTemplateCard(this);
        });

        $(document).on('click.institutionProfile', '#brevoConnectBtn', connectBrevoWebhook);
        $(document).on('click.institutionProfile', '#smtpProfileTestBtn', sendSmtpTest);
        $(document).on('click.institutionProfile', '#smsProfileTestBtn', sendSmsTest);
        $(document).on('click.institutionProfile', '#saveRecipientPolicyBtn', saveRecipientPolicy);
        $(document).on('click.institutionProfile', '.js-clear-recipient-suppression', function() { clearRecipientSuppression(this); });

        $(document).on('change.institutionProfile', '#ipLogoInput', function() {
            if (typeof ipPreviewLogo === 'function') ipPreviewLogo(this);
        });

        $(document).on('change.institutionProfile', '#ipLogoSmallInput', function() {
            if (typeof ipPreviewSmallLogo === 'function') ipPreviewSmallLogo(this);
        });

        $(document).on('change.institutionProfile', '#ipFaviconInput', function() {
            if (typeof ipPreviewFavicon === 'function') ipPreviewFavicon(this);
        });

        $(document).on('click.institutionProfile', '.js-brand-remove', function() {
            removeBrandAsset(this);
        });

        $(document).on('click.institutionProfile', '#btnStaffManagement', function() {
            if (typeof loadModule === 'function') loadModule('settings/staff_management.php');
        });

        $(document).on('click.institutionProfile', '#btnSetup2fa', function() {
            window.location.href = '../auth/setup_2fa.php';
        });

        $(document).on('change.institutionProfile', '#currencyPresetSelect', function() {
            const sym = this.value;
            const opt = this.options[this.selectedIndex];
            if (opt) {
                const code = opt.getAttribute('data-code') || '';
                const name = opt.getAttribute('data-name') || '';
                const symInput = document.getElementById('curr_sym');
                const codeInput = document.getElementById('curr_code');
                const nameInput = document.getElementById('curr_name');
                if (symInput) symInput.value = sym;
                if (codeInput) codeInput.value = code;
                if (nameInput) nameInput.value = name;
            }
        });

        $(document).on('change.institutionProfile', 'input[name="messaging_mode"]', function() {
            if (typeof updateMessagingModeUI === 'function') updateMessagingModeUI(this);
        });

        $(document).on('change.institutionProfile', '#messaging_service', function() {
            const isSms = document.querySelector('input[name="messaging_mode"]:checked')?.value === 'sms';
            if (isSms) {
                lastSmsService = this.value;
                this.setAttribute('data-saved-service', this.value);
            }
            if (typeof toggleGatewayFields === 'function') toggleGatewayFields(this.value);
        });

        // Academic Risk Policy: Auto-check custom radio when input is focused
        $(document).on('focusin.institutionProfile', function(e) {
            if (!e.target) return;
            if (e.target.id === 'custom_min_average' || e.target.id === 'custom_min_average_card') {
                const radio = document.getElementById(e.target.id === 'custom_min_average_card' ? 'avg_source_custom_card' : 'avg_source_custom');
                if (radio) radio.checked = true;
            } else if (e.target.id === 'custom_min_attendance' || e.target.id === 'custom_min_attendance_card') {
                const radio = document.getElementById(e.target.id === 'custom_min_attendance_card' ? 'att_source_custom_card' : 'att_source_custom');
                if (radio) radio.checked = true;
            }
        });
    }

    initSmsTemplateCounters();
})();
