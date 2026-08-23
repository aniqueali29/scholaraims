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
        switchIphTab(savedTab);
    }

    function toggleGatewayFields(val) {
        ['twilio', 'aisms', 'telerivet', 'smsgate_cloud', 'smsgate_local'].forEach(function(key) {
            const el = document.getElementById(key + '_fields');
            if (el) el.hidden = (key !== val);
        });
    }

    function toggleAiSmsMode(val) {
        const field = document.getElementById('aisms_device_field');
        if (field) field.hidden = (val !== 'devices');
    }

    function updateMessagingModeUI(radio) {
        const isSms = (radio.value === 'sms');
        document.querySelectorAll('.mode-selector-card').forEach(function(card) {
            card.classList.remove('is-sms-active', 'is-wa-active');
        });
        const card = radio.closest('.iph-mode-label')?.querySelector('.mode-selector-card');
        if (card) card.classList.add(isSms ? 'is-sms-active' : 'is-wa-active');
        const svc = document.getElementById('messaging_service');
        if (svc && svc.value === 'aisms') {
            const smsLogic = document.getElementById('aisms_sms_logic');
            const waLogic = document.getElementById('aisms_whatsapp_logic');
            if (smsLogic) smsLogic.hidden = !isSms;
            if (waLogic) waLogic.hidden = isSms;
        }
    }

    function iphCsrfToken() {
        const token = document.querySelector('input[name="csrf_token"]');
        return token ? token.value : '';
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function statusClass(status) {
        return ['sent', 'failed', 'queued', 'skipped'].includes(status) ? status : 'failed';
    }

    function renderEmailLogs(logs) {
        const list = document.getElementById('emailLogList');
        if (!list) return;

        if (!logs || logs.length === 0) {
            list.innerHTML = '<div class="iph-mail-empty">No email logs found.</div>';
            return;
        }

        list.innerHTML = logs.map(function(log) {
            const status = escapeHtml(log.status || 'failed');
            const time = escapeHtml(log.sent_at || log.created_at || '');
            const error = log.error_message
                ? '<div class="iph-mail-log-error">' + escapeHtml(log.error_message) + '</div>'
                : '';
            return '<div class="iph-mail-log-item">'
                + '<div class="iph-mail-log-main">'
                + '<div class="iph-mail-log-subject">' + escapeHtml(log.subject || '(No subject)') + '</div>'
                + '<div class="iph-mail-log-meta">' + escapeHtml(log.recipient || '') + ' · ' + escapeHtml(log.template_key || '') + '</div>'
                + error
                + '</div>'
                + '<div class="iph-mail-log-side">'
                + '<span class="iph-mail-status iph-mail-status-' + statusClass(log.status) + '">' + status + '</span>'
                + '<span class="iph-mail-log-time">' + time + '</span>'
                + '</div>'
                + '</div>';
        }).join('');
    }

    function loadEmailLogs() {
        const list = document.getElementById('emailLogList');
        if (!list) return;

        const status = document.getElementById('emailLogStatus')?.value || '';
        const q = document.getElementById('emailLogSearch')?.value || '';
        const params = new URLSearchParams({ ajax_mail_action: 'email_logs', status: status, q: q });
        list.innerHTML = '<div class="iph-mail-empty">Loading email logs...</div>';

        fetch('institution_profile.php?' + params.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.success) {
                    list.innerHTML = '<div class="iph-mail-empty iph-mail-error-text">' + escapeHtml(data.message || 'Failed to load email logs.') + '</div>';
                    return;
                }
                renderEmailLogs(data.logs || []);
            })
            .catch(function() {
                list.innerHTML = '<div class="iph-mail-empty iph-mail-error-text">Failed to load email logs.</div>';
            });
    }

    function sendSmtpTest() {
        const btn = document.getElementById('smtpTestBtn');
        const email = document.getElementById('smtpTestEmail')?.value || '';
        if (!btn) return;

        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

        const fd = new FormData();
        fd.append('ajax_mail_action', 'test_smtp');
        fd.append('test_email', email);
        fd.append('csrf_token', iphCsrfToken());

        fetch('institution_profile.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (typeof showToast === 'function') {
                    showToast(data.message || (data.success ? 'Test email sent.' : 'Test email failed.'), data.success ? 'success' : 'error');
                }
                loadEmailLogs();
            })
            .catch(function() {
                if (typeof showToast === 'function') showToast('Test email request failed.', 'error');
            })
            .finally(function() {
                btn.disabled = false;
                btn.innerHTML = original;
            });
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
    window.toggleAiSmsMode = toggleAiSmsMode;
    window.updateMessagingModeUI = updateMessagingModeUI;
    window.loadEmailLogs = loadEmailLogs;
    window.ipPreviewLogo = ipPreviewLogo;
    window.ipPreviewSmallLogo = ipPreviewSmallLogo;
    window.ipPreviewFavicon = ipPreviewFavicon;

    // Initialize tabs
    initIphTabs();

    function toggleSecretVisibility(target, e) {
        const t = target.closest('#toggleSmtpPass, #toggleSmsToken, #toggleAiSmsSecret, #toggleTelerivetKey, #toggleTurnstileSecret, .toggleSmsgatePass');
        if (!t) return false;
        if (e) e.preventDefault();
        const wrap = t.closest('.iph-password-wrap');
        const inp = wrap ? wrap.querySelector('input') : null;
        if (!inp) return true;
        inp.type = inp.type === 'password' ? 'text' : 'password';
        t.classList.toggle('fa-eye');
        t.classList.toggle('fa-eye-slash');
        t.setAttribute('aria-label', inp.type === 'password' ? 'Show password' : 'Hide password');
        return true;
    }

    // Toggle Passwords/Tokens Visibility
    document.addEventListener('click', function(e) {
        toggleSecretVisibility(e.target, e);
    });

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const t = e.target.closest('#toggleSmtpPass, #toggleSmsToken, #toggleAiSmsSecret, #toggleTelerivetKey, #toggleTurnstileSecret, .toggleSmsgatePass');
        if (!t) return;
        toggleSecretVisibility(t, e);
    });

    const saveBtn = document.getElementById('ipSaveBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function(){
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            this.classList.add('disabled-btn');
        });
    }

    document.addEventListener('click', function(e) {
        const tabBtn = e.target.closest('.iph-tab-btn');
        if (tabBtn) {
            const tabId = tabBtn.dataset.tab;
            if (typeof switchIphTab === 'function') switchIphTab(tabId, tabBtn);
            if (tabId === 'tab-smtp') loadEmailLogs();
        }
    });

    document.getElementById('smtpTestBtn')?.addEventListener('click', sendSmtpTest);
    document.getElementById('emailLogsRefresh')?.addEventListener('click', loadEmailLogs);
    document.getElementById('emailLogStatus')?.addEventListener('change', loadEmailLogs);
    document.getElementById('emailLogSearch')?.addEventListener('input', function() {
        clearTimeout(window.__iphEmailLogTimer);
        window.__iphEmailLogTimer = setTimeout(loadEmailLogs, 350);
    });

    if (document.getElementById('tab-smtp')?.classList.contains('active')) {
        loadEmailLogs();
    }

    document.getElementById('ipLogoInput')?.addEventListener('change', function() {
        if (typeof ipPreviewLogo === 'function') ipPreviewLogo(this);
    });
    document.getElementById('ipLogoSmallInput')?.addEventListener('change', function() {
        if (typeof ipPreviewSmallLogo === 'function') ipPreviewSmallLogo(this);
    });
    document.getElementById('ipFaviconInput')?.addEventListener('change', function() {
        if (typeof ipPreviewFavicon === 'function') ipPreviewFavicon(this);
    });

    document.getElementById('btnStaffManagement')?.addEventListener('click', function() {
        if (typeof loadModule === 'function') loadModule('settings/staff_management.php');
    });
    document.getElementById('btnSetup2fa')?.addEventListener('click', function() {
        window.location.href = '../auth/setup_2fa.php';
    });

    document.getElementById('currencyPresetSelect')?.addEventListener('change', function() {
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

    document.querySelectorAll('input[name="messaging_mode"]').forEach(function(el) {
        el.addEventListener('change', function() {
            if (typeof updateMessagingModeUI === 'function') updateMessagingModeUI(this);
        });
    });

    document.getElementById('messaging_service')?.addEventListener('change', function() {
        if (typeof toggleGatewayFields === 'function') toggleGatewayFields(this.value);
    });

    document.querySelector('select[name="aisms_mode"]')?.addEventListener('change', function() {
        if (typeof toggleAiSmsMode === 'function') toggleAiSmsMode(this.value);
    });
})();
