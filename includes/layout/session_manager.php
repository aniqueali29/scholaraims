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
                <button class="sess-btn sess-secondary-btn js-sess-reset sess-btn-cancel">Cancel</button>
            </div>

            <!-- Delete Panel -->
            <div id="sessDeletePanel" class="sess-panel sess-panel-delete d-none-custom">
                <div class="sess-warning">
                    <i class="fas fa-exclamation-circle"></i> Permanent Deletion
                </div>

                <!-- Step 1: Request OTP -->
                <div id="sessOtpRequestDiv">
                    <label class="sess-label sess-label-danger">Verify it's you</label>
                    <p class="sess-text-muted">
                        We will send a one-time code to confirm this deletion.
                    </p>
                    <p class="sess-warning-box">
                        <strong>Warning:</strong> Deleting this session will <strong>permanently remove ALL</strong> related data (Students, Grades, Attendance, etc.). This cannot be undone.
                    </p>
                    <button class="sess-btn sess-primary-btn js-sess-send-otp">Send Verification Code</button>
                    <button class="sess-btn sess-secondary-btn js-sess-reset sess-btn-cancel">Cancel</button>
                </div>

                <!-- Step 2: Verify OTP -->
                <div id="sessOtpVerifyDiv" class="d-none-custom">
                    <label class="sess-label sess-label-danger">Enter Verification Code</label>
                    <input type="text" id="sessOtpInput" class="sess-input sess-otp-input" placeholder="6-digit code">
                    <button class="sess-btn sess-danger-btn js-sess-delete">Delete Session</button>
                    <p class="sess-subtext">Code sent. Check your inbox and spam folder.</p>
                    <button class="sess-btn sess-secondary-btn js-sess-reset sess-btn-cancel">Cancel</button>
                </div>

                <input type="hidden" id="sessDeleteId">
            </div>

        </div>
    </div>
</div>

<script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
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
        list.innerHTML = '<div class="sess-msg-loading">Loading...</div>';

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
            list.innerHTML = '<div class="sess-msg-error">Failed to load sessions.</div>';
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
