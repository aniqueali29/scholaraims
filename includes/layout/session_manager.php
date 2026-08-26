<style>
.sess-mgr-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.45);
    z-index: 100000;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.25s ease;
}

.sess-mgr-overlay.active {
    display: flex;
    opacity: 1;
}

.sess-mgr-modal {
    background: #ffffff;
    border-radius: 16px;
    width: 90%;
    max-width: 390px;
    box-shadow: 0 24px 48px rgba(0,0,0,0.18);
    transform: translateY(-16px);
    transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1);
    overflow: visible;
    font-family: 'Inter', 'Segoe UI', sans-serif;
    border: 1px solid #ebebeb;
    position: relative;
}

.sess-mgr-overlay.active .sess-mgr-modal {
    transform: translateY(0);
}

.sess-mgr-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid #f0f0f0;
}

.sess-mgr-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #111827;
    letter-spacing: -0.2px;
}

.sess-mgr-close-btn {
    background: transparent;
    border: none;
    font-size: 20px;
    line-height: 1;
    color: #9ca3af;
    cursor: pointer;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    transition: background 0.15s, color 0.15s;
}
.sess-mgr-close-btn:hover {
    background: #f3f4f6;
    color: #374151;
}

.sess-mgr-body {
    padding: 20px;
}

/* ── Dropdown trigger ─────────────────────────────── */
.sess-custom-select-wrapper {
    position: relative;
    user-select: none;
    margin-bottom: 16px;
}

.sess-label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #9ca3af;
    margin-bottom: 7px;
    text-transform: uppercase;
    letter-spacing: 0.6px;
}

.sess-select-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 14px;
    font-size: 14px;
    font-weight: 500;
    color: #111827;
    background: #fff;
    border: 1.5px solid #e5e7eb;
    border-radius: 10px;
    cursor: pointer;
    transition: border-color 0.15s, box-shadow 0.15s;
    gap: 8px;
}

.sess-select-trigger:hover {
    border-color: #9ca3af;
}

.sess-select-trigger.open {
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.12);
}

.sess-select-arrow {
    width: 0;
    height: 0;
    border-left: 4px solid transparent;
    border-right: 4px solid transparent;
    border-top: 5px solid #9ca3af;
    transition: transform 0.18s;
    flex-shrink: 0;
}

.sess-select-trigger.open .sess-select-arrow {
    transform: rotate(180deg);
}

/* ── Dropdown list ────────────────────────────────── */
.sess-options-list {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    width: 100%;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.11);
    z-index: 9999;
    max-height: 268px;
    overflow-y: auto;
    opacity: 0;
    visibility: hidden;
    transform: translateY(-6px);
    transition: opacity 0.16s ease, transform 0.16s cubic-bezier(0.16, 1, 0.3, 1), visibility 0s linear 0.16s;
    padding: 4px 0;
}

.sess-options-list.show {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
    transition: opacity 0.16s ease, transform 0.16s cubic-bezier(0.16, 1, 0.3, 1);
}

/* thin scrollbar */
.sess-options-list::-webkit-scrollbar { width: 4px; }
.sess-options-list::-webkit-scrollbar-track { background: transparent; }
.sess-options-list::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 4px; }

/* divider between "system" options and named sessions */
.sess-opt-divider {
    height: 1px;
    background: #f3f4f6;
    margin: 4px 8px;
}

/* ── Each option row ──────────────────────────────── */
.sess-option {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    margin: 1px 4px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 13.5px;
    color: #374151;
    transition: background 0.1s;
    position: relative;
}

.sess-option:hover {
    background: #f5f6ff;
}

.sess-option.selected {
    background: #eef2ff;
    color: #4f46e5;
    font-weight: 600;
}

/* System-active row */
.sess-option.sess-system-active {}

/* ── Text + badge area ───────────────────────────── */
.sess-opt-body {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 6px;
    overflow: hidden;
}

.sess-opt-label {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
}

/* "Active" pill badge */
.sess-badge-active {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 2px 7px;
    background: #d1fae5;
    color: #065f46;
    border-radius: 99px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.2px;
    white-space: nowrap;
    flex-shrink: 0;
    text-transform: uppercase;
    line-height: 1.4;
}

/* ── Hover-reveal action buttons ─────────────────── */
.sess-opt-actions {
    display: flex;
    align-items: center;
    gap: 1px;
    opacity: 0;
    transition: opacity 0.15s;
    flex-shrink: 0;
    margin-left: 2px;
}

.sess-option:hover .sess-opt-actions {
    opacity: 1;
}

.sess-act-btn {
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 5px;
    font-size: 10.5px;
    cursor: pointer;
    transition: background 0.12s, color 0.12s;
    flex-shrink: 0;
    color: #d1d5db;
}

.sess-act-btn-star:hover { background: #fef3c7; color: #b45309; }
.sess-act-btn-del:hover  { background: #fee2e2; color: #dc2626; }

/* ── Helpers ──────────────────────────────────────── */
.d-none-custom { display: none !important; }
.sess-opt-name { flex-grow: 1; } /* legacy compat */
.sess-opt-delete { display: none; } /* legacy compat — replaced by sess-act-btn-del */

/* ── Buttons & Inputs ─────────────────────────────── */
.sess-btn {
    width: 100%;
    padding: 11px;
    border-radius: 10px;
    border: none;
    font-weight: 600;
    font-size: 14px;
    cursor: pointer;
    transition: transform 0.1s, box-shadow 0.2s, background 0.15s;
    text-align: center;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
}
.sess-btn:active { transform: scale(0.985); }

.sess-primary-btn {
    background: #4f46e5;
    color: white;
    box-shadow: 0 3px 10px rgba(79, 70, 229, 0.28);
    margin-bottom: 10px;
}
.sess-primary-btn:hover { background: #4338ca; }

.sess-secondary-btn {
    background: #fff;
    border: 1.5px solid #e5e7eb;
    color: #374151;
    margin-bottom: 10px;
}
.sess-secondary-btn:hover { border-color: #9ca3af; color: #111827; }

.sess-danger-btn {
    background: #ef4444;
    color: white;
    box-shadow: 0 3px 10px rgba(239, 68, 68, 0.25);
}
.sess-danger-btn:hover { background: #dc2626; }

.sess-input {
    width: 100%;
    padding: 10px 14px;
    border: 1.5px solid #e5e7eb;
    border-radius: 10px;
    font-size: 14px;
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s;
    box-sizing: border-box;
    margin-bottom: 10px;
    color: #111827;
}
.sess-input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,0.1); }

.sess-panel {
    background: #f9fafb;
    border-radius: 10px;
    padding: 14px;
    margin-top: 10px;
    border: 1px solid #e5e7eb;
}

.sess-warning {
    color: #d97706;
    font-size: 13px;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
}

/* Info banner */
.sess-info-banner {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 9px 12px;
    background: #f0f5ff;
    border: 1px solid #c7d7fd;
    border-radius: 8px;
    font-size: 12px;
    color: #3730a3;
    line-height: 1.5;
    margin-bottom: 14px;
}
.sess-info-banner i { margin-top: 1px; flex-shrink: 0; opacity: 0.8; }
</style>

<!-- Structure -->
<div id="sessMgrOverlay" class="sess-mgr-overlay">
    <div class="sess-mgr-modal js-sess-stop-click">

        <div class="sess-mgr-header">
            <h3 class="sess-mgr-title">Switch Session</h3>
            <button type="button" class="sess-mgr-close-btn js-sess-close">&times;</button>
        </div>

        <div class="sess-mgr-body">

            <!-- Session Selector Dropdown -->
            <div class="sess-custom-select-wrapper" id="sessSelectWrapper">
                <label class="sess-label">View Session</label>

                <div class="sess-select-trigger js-sess-toggle">
                    <span id="sessTriggerText">Loading...</span>
                    <div class="sess-select-arrow"></div>
                </div>

                <div class="sess-options-list" id="sessOptionsList">
                    <!-- JS Injected Options -->
                </div>
                <input type="hidden" id="sessSelectedId">
            </div>

            <!-- Info banner -->
            <div class="sess-info-banner">
                <i class="fas fa-clock"></i>
                <span><strong>Temporary:</strong> This view is only active during your current login. It resets automatically on logout.</span>
            </div>

            <!-- Main Actions -->
            <div id="sessMainActions">
                <button class="sess-btn sess-primary-btn js-sess-switch">Apply Session</button>
                <button class="sess-btn sess-secondary-btn js-sess-panel" data-panel="create">
                    <i class="fas fa-plus"></i> Create New Session
                </button>
            </div>

            <!-- Create Panel -->
            <div id="sessCreatePanel" class="sess-panel d-none-custom">
                <div class="sess-input-group">
                    <input type="text" id="sessNewName" class="sess-input" placeholder="e.g. 2026-2027">
                    <button class="sess-btn sess-primary-btn js-sess-create">Save</button>
                </div>
                <button class="sess-btn sess-secondary-btn js-sess-reset" style="margin-top:6px; border:none; padding:8px; height:auto; font-size:13px;">Cancel</button>
            </div>

            <!-- Delete Panel -->
            <div id="sessDeletePanel" class="sess-panel d-none-custom" style="background:#fff5f5; border-color:#fecaca;">
                <div class="sess-warning">
                    <i class="fas fa-exclamation-circle"></i> Permanent Deletion
                </div>

                <!-- Step 1: Request OTP -->
                <div id="sessOtpRequestDiv">
                    <label class="sess-label" style="color:#ef4444;">Verify it's you</label>
                    <p style="font-size:13px; color:#555; margin-bottom:5px;">
                        We will send a one-time code to confirm this deletion.
                    </p>
                    <p style="font-size:12px; color:#b91c1c; margin-bottom:14px; background:#fee2e2; padding:8px 10px; border-radius:7px; border:1px solid #fca5a5;">
                        <strong>Warning:</strong> Deleting this session will <strong>permanently remove ALL</strong> related data (Students, Grades, Attendance, etc.). This cannot be undone.
                    </p>
                    <button class="sess-btn sess-primary-btn js-sess-send-otp">Send Verification Code</button>
                    <button class="sess-btn sess-secondary-btn js-sess-reset" style="margin-top:6px; border:none; padding:8px; height:auto; font-size:13px; background:transparent;">Cancel</button>
                </div>

                <!-- Step 2: Verify OTP -->
                <div id="sessOtpVerifyDiv" class="d-none-custom">
                    <label class="sess-label" style="color:#ef4444;">Enter Verification Code</label>
                    <input type="text" id="sessOtpInput" class="sess-input" placeholder="6-digit code" style="border-color:#fca5a5; letter-spacing:3px; text-align:center; font-weight:700;">
                    <button class="sess-btn sess-danger-btn js-sess-delete">Delete Session</button>
                    <p style="font-size:11px; color:#9ca3af; text-align:center; margin-top:8px;">Code sent. Check your inbox and spam folder.</p>
                    <button class="sess-btn sess-secondary-btn js-sess-reset" style="margin-top:6px; border:none; padding:8px; height:auto; font-size:13px; background:transparent;">Cancel</button>
                </div>

                <input type="hidden" id="sessDeleteId">
            </div>

        </div>
    </div>
</div>

<script>
(function(){
    const overlay     = document.getElementById('sessMgrOverlay');
    const optionsList = document.getElementById('sessOptionsList');
    const trigger     = document.querySelector('.sess-select-trigger');

    const getCsrf    = () => window.currentCsrfToken || "<?php echo $_SESSION['csrf_token'] ?? ''; ?>";
    const escapeHtml = t => String(t ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    const isAdmin = <?php echo in_array($_SESSION['role'] ?? '', ['admin', 'super_admin', 'institution_admin']) ? 'true' : 'false'; ?>;
    const AJAX_URL = '<?php echo $basePath; ?>student_management/session_manager_ajax.php';
    const ALL_TIME_ID = -1;

    // ── Global API ────────────────────────────────────────────
    window.openSessionModal = function() {
        if (overlay) {
            resetSessPanels();
            overlay.classList.add('active');
            sessMgrLoad();
        }
    };

    window.closeSessionModal = function() {
        resetSessPanels();
        if (overlay)      overlay.classList.remove('active');
        if (optionsList)  optionsList.classList.remove('show');
        if (trigger)      trigger.classList.remove('open');
    };

    // ── Event delegation ─────────────────────────────────────
    if (overlay) {
        overlay.addEventListener('click', e => {
            if (e.target === overlay) closeSessionModal();
        });

        overlay.addEventListener('click', e => {
            if (e.target.closest('.js-sess-stop-click')) e.stopPropagation();

            if (e.target.closest('.js-sess-close'))     closeSessionModal();
            if (e.target.closest('.js-sess-toggle'))    toggleSessDropdown();

            const opt = e.target.closest('.js-sess-option');
            if (opt && !e.target.closest('.js-sess-delete-option') && !e.target.closest('.js-sess-activate-option')) {
                selectSessItem(opt.dataset.id, opt.dataset.name);
            }

            const delOpt = e.target.closest('.js-sess-delete-option');
            if (delOpt) confirmSessDelete(e, delOpt.dataset.id);

            const actOpt = e.target.closest('.js-sess-activate-option');
            if (actOpt) sessMgrActivate(e, actOpt.dataset.id, actOpt.dataset.name);

            const panelBtn = e.target.closest('.js-sess-panel');
            if (panelBtn) toggleSessPanel(panelBtn.dataset.panel);

            if (e.target.closest('.js-sess-switch'))   sessMgrSwitch();
            if (e.target.closest('.js-sess-create'))   sessMgrCreate();
            if (e.target.closest('.js-sess-reset'))    resetSessPanels();
            if (e.target.closest('.js-sess-send-otp')) sessMgrSendOtp();
            if (e.target.closest('.js-sess-delete'))   sessMgrDelete();
        });
    }

    // Close dropdown on outside click
    window.addEventListener('click', e => {
        const wrapper = document.getElementById('sessSelectWrapper');
        if (wrapper && !wrapper.contains(e.target)) {
            optionsList.classList.remove('show');
            trigger.classList.remove('open');
        }
    });

    // ── Dropdown helpers ──────────────────────────────────────
    window.toggleSessDropdown = () => {
        optionsList.classList.toggle('show');
        trigger.classList.toggle('open');
    };

    window.selectSessItem = (id, name) => {
        document.getElementById('sessSelectedId').value = id;
        document.getElementById('sessTriggerText').textContent = name;
        optionsList.classList.remove('show');
        trigger.classList.remove('open');
        document.querySelectorAll('.sess-option').forEach(el => el.classList.remove('selected'));
    };

    window.toggleSessPanel = type => {
        resetSessDeleteState();
        document.getElementById('sessMainActions').classList.add('d-none-custom');
        if (type === 'create') {
            document.getElementById('sessCreatePanel').classList.remove('d-none-custom');
            document.getElementById('sessDeletePanel').classList.add('d-none-custom');
        } else if (type === 'delete') {
            document.getElementById('sessDeletePanel').classList.remove('d-none-custom');
            document.getElementById('sessCreatePanel').classList.add('d-none-custom');
            document.getElementById('sessOtpRequestDiv').classList.remove('d-none-custom');
            document.getElementById('sessOtpVerifyDiv').classList.add('d-none-custom');
            document.getElementById('sessOtpInput').value = '';
        }
    };

    window.resetSessDeleteState = () => {
        document.getElementById('sessDeleteId').value = '';
        document.getElementById('sessOtpInput').value = '';
        document.getElementById('sessOtpRequestDiv').classList.remove('d-none-custom');
        document.getElementById('sessOtpVerifyDiv').classList.add('d-none-custom');

        const sendBtn = document.querySelector('#sessOtpRequestDiv .sess-primary-btn');
        if (sendBtn) {
            sendBtn.textContent = 'Send Verification Code';
            sendBtn.disabled = false;
        }
    };

    window.resetSessPanels = () => {
        document.getElementById('sessMainActions').classList.remove('d-none-custom');
        document.getElementById('sessCreatePanel').classList.add('d-none-custom');
        document.getElementById('sessDeletePanel').classList.add('d-none-custom');
        document.getElementById('sessNewName').value = '';
        resetSessDeleteState();
    };

    window.confirmSessDelete = (e, id) => {
        e.stopPropagation();
        toggleSessPanel('delete');
        document.getElementById('sessDeleteId').value = id;
        optionsList.classList.remove('show');
        trigger.classList.remove('open');
    };

    // ── AJAX: Load sessions ───────────────────────────────────
    window.sessMgrLoad = () => {
        const list    = document.getElementById('sessOptionsList');
        const trigText = document.getElementById('sessTriggerText');
        list.innerHTML = '<div style="padding:14px 16px;text-align:center;color:#9ca3af;font-size:13px;">Loading...</div>';

        const fd = new FormData();
        fd.append('action', 'get_all_sessions');
        fd.append('csrf_token', getCsrf());

        fetch(AJAX_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            const activeId = parseInt(data.active_id ?? 0, 10);
            let html = '';

            // ── Auto Active ──
            const isAuto = (activeId === 0);
            if (isAuto) {
                trigText.textContent = 'Auto Active';
                document.getElementById('sessSelectedId').value = 0;
            }
            html += `
                <div class="sess-option js-sess-option${isAuto ? ' selected' : ''}" data-id="0" data-name="Auto Active">
                    <div class="sess-opt-body"><span class="sess-opt-label">Auto Active</span></div>
                </div>`;

            // All Time is disabled — it causes data display issues across the system
            const isAllTime = false;

            // ── Named sessions ──
            if (data.sessions && data.sessions.length > 0) {
                html += '<div class="sess-opt-divider"></div>';

                data.sessions.forEach(s => {
                    const sid        = parseInt(s.id, 10);
                    const isSysActive = s.is_active == 1;
                    const isSel      = (sid === activeId && !isAllTime && activeId !== 0);
                    const safeName   = escapeHtml(String(s.name || ''));

                    if (isSel) {
                        trigText.textContent = String(s.name || '');
                        document.getElementById('sessSelectedId').value = s.id;
                    }

                    const badge = isSysActive
                        ? `<span class="sess-badge-active">Active</span>`
                        : '';

                    const actions = (!isSysActive && isAdmin) ? `
                        <div class="sess-opt-actions">
                            <div class="sess-act-btn sess-act-btn-star js-sess-activate-option"
                                data-id="${sid}" data-name="${safeName}" title="Set as System Active">
                                <i class="fas fa-star"></i>
                            </div>
                            <div class="sess-act-btn sess-act-btn-del js-sess-delete-option"
                                data-id="${sid}" title="Delete session">
                                <i class="fas fa-trash"></i>
                            </div>
                        </div>` : '';

                    html += `
                        <div class="sess-option js-sess-option${isSel ? ' selected' : ''}${isSysActive ? ' sess-system-active' : ''}"
                            data-id="${sid}" data-name="${safeName}">
                            <div class="sess-opt-body">
                                <span class="sess-opt-label">${safeName}</span>
                                ${badge}
                            </div>
                            ${actions}
                        </div>`;
                });
            }

            list.innerHTML = html;
        })
        .catch(() => {
            list.innerHTML = '<div style="padding:14px 16px;text-align:center;color:#ef4444;font-size:13px;">Failed to load sessions.</div>';
        });
    };

    // ── AJAX: Switch session ──────────────────────────────────
    window.sessMgrSwitch = () => {
        const id = document.getElementById('sessSelectedId').value;
        if (!id && id !== '0') return;

        const fd = new FormData();
        fd.append('action', 'switch_session');
        fd.append('session_id', id);
        fd.append('csrf_token', getCsrf());

        fetch(AJAX_URL, { method: 'POST', body: fd }).then(r => r.json()).then(res => {
            if (res.success) location.reload();
            else {
                if (typeof showToast === 'function') showToast(res.message || 'Error switching session.', 'error');
                else console.error(res.message);
            }
        });
    };

    // ── AJAX: Create session ──────────────────────────────────
    window.sessMgrCreate = () => {
        const name = document.getElementById('sessNewName').value.trim();
        if (!name) {
            if (typeof showToast === 'function') showToast('Please enter a session name', 'warning');
            return;
        }
        const fd = new FormData();
        fd.append('action', 'create_session');
        fd.append('name', name);
        fd.append('csrf_token', getCsrf());

        fetch(AJAX_URL, { method: 'POST', body: fd }).then(r => r.json()).then(res => {
            if (res.success) {
                if (typeof showToast === 'function') showToast('Session created!', 'success');
                resetSessPanels();
                sessMgrLoad();
            } else {
                if (typeof showToast === 'function') showToast(res.message || 'Failed to create session.', 'error');
                else console.error(res.message);
            }
        });
    };

    // ── AJAX: Send delete OTP ─────────────────────────────────
    window.sessMgrSendOtp = () => {
        const id  = document.getElementById('sessDeleteId').value;
        if (!id) return;

        const btn = document.querySelector('#sessOtpRequestDiv .sess-primary-btn');
        const orig = btn.textContent;
        btn.textContent = 'Sending...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'send_delete_otp');
        fd.append('session_id', id);
        fd.append('csrf_token', getCsrf());

        fetch(AJAX_URL, { method: 'POST', body: fd }).then(r => r.json()).then(res => {
            btn.textContent = orig;
            btn.disabled = false;
            if (res.success) {
                if (res.debug_otp) console.log('DEV OTP:', res.debug_otp);
                if (typeof showToast === 'function') showToast('Verification code sent to your email.', 'success');
                document.getElementById('sessOtpRequestDiv').classList.add('d-none-custom');
                document.getElementById('sessOtpVerifyDiv').classList.remove('d-none-custom');
            } else {
                if (typeof showToast === 'function') showToast(res.message || 'Failed to send verification code.', 'error');
                else console.error(res.message);
            }
        });
    };

    // ── AJAX: Delete session ──────────────────────────────────
    window.sessMgrDelete = () => {
        const id  = document.getElementById('sessDeleteId').value;
        const otp = document.getElementById('sessOtpInput').value.trim();
        if (!id || !otp) {
            if (typeof showToast === 'function') showToast('Please enter the code', 'error');
            return;
        }
        const fd = new FormData();
        fd.append('action', 'delete_session');
        fd.append('session_id', id);
        fd.append('otp', otp);
        fd.append('csrf_token', getCsrf());

        fetch(AJAX_URL, { method: 'POST', body: fd }).then(r => r.json()).then(res => {
            if (res.success) {
                if (typeof showToast === 'function') showToast('Session deleted successfully', 'success');
                resetSessPanels();
                sessMgrLoad();
            } else {
                if (typeof showToast === 'function') showToast(res.message || 'Failed to delete session.', 'error');
                else console.error(res.message);
            }
        });
    };

    // ── AJAX: Set System Active ───────────────────────────────
    window.sessMgrActivate = (e, id, name) => {
        e.stopPropagation();
        closeSessionModal();

        let didConfirm = false;

        const doActivate = () => {
            didConfirm = true;
            const fd = new FormData();
            fd.append('action', 'activate_session');
            fd.append('session_id', id);
            fd.append('csrf_token', getCsrf());

            fetch(AJAX_URL, { method: 'POST', body: fd }).then(r => r.json()).then(res => {
                if (res.success) {
                    if (typeof showToast === 'function') showToast(res.message, 'success');
                    setTimeout(() => location.reload(), 800);
                } else {
                    if (typeof showToast === 'function') showToast(res.message || 'Failed to activate session.', 'error');
                    openSessionModal();
                }
            });
        };

        const confirmMsg = `Are you sure you want to set <strong>"${escapeHtml(name || 'this session')}"</strong> as the <strong>System Active</strong> session?<br><span class="text-muted small mt-2 d-block">This will become the permanent default session for the entire institution.</span>`;

        if (typeof smartConfirm === 'function') {
            const modalEl = document.getElementById('smartConfirmModal');
            if (modalEl) {
                // If user dismisses/cancels without confirming, re-open the session modal
                const onHidden = function() {
                    modalEl.removeEventListener('hidden.bs.modal', onHidden);
                    if (!didConfirm) {
                        openSessionModal();
                    }
                };
                modalEl.addEventListener('hidden.bs.modal', onHidden);
            }
            smartConfirm('Set System Active', confirmMsg, doActivate);
        } else {
            doActivate();
        }
    };

})();
</script>
