<style>
.sess-mgr-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    z-index: 100000;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.sess-mgr-overlay.active {
    display: flex;
    opacity: 1;
}

.sess-mgr-modal {
    background: #ffffff;
    border-radius: 16px;
    width: 90%;
    max-width: 380px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.2);
    transform: translateY(-20px);
    transition: transform 0.3s ease;
    overflow: visible;
    font-family: 'Inter', 'Segoe UI', sans-serif;
    border: 1px solid #f0f0f0;
    position: relative;
}

.sess-mgr-overlay.active .sess-mgr-modal {
    transform: translateY(0);
}

.sess-mgr-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 24px;
    border-bottom: 1px solid #f0f0f0;
}

.sess-mgr-title {
    margin: 0;
    font-size: 18px;
    font-weight: 700;
    color: #1a1a1a;
}

.sess-mgr-close-btn {
    background: transparent;
    border: none;
    font-size: 24px;
    line-height: 1;
    color: #999;
    cursor: pointer;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    transition: all 0.2s;
}
.sess-mgr-close-btn:hover {
    background: #f5f5f5;
    color: #333;
}

.sess-mgr-body {
    padding: 24px;
}

/* Custom Select Styling */
.sess-custom-select-wrapper {
    position: relative;
    user-select: none;
    margin-bottom: 20px;
}

.sess-label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #666;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.sess-select-trigger {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 16px;
    font-size: 15px;
    font-weight: 500;
    color: #333;
    background: #fff;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.2s;
}

.sess-select-trigger:hover {
    border-color: #b0b0b0;
}

.sess-select-trigger.open {
    border-color: #5d87ff;
    box-shadow: 0 0 0 4px rgba(93, 135, 255, 0.1);
}

.sess-select-arrow {
    width: 0; 
    height: 0; 
    border-left: 5px solid transparent;
    border-right: 5px solid transparent;
    border-top: 5px solid #666;
    transition: transform 0.2s;
}

.sess-select-trigger.open .sess-select-arrow {
    transform: rotate(180deg);
}

.sess-options-list {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    width: 100%;
    background: #fff;
    border: 1px solid #f0f0f0;
    border-radius: 12px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.15);
    z-index: 999;
    max-height: 250px;
    overflow-y: auto;
    opacity: 0;
    visibility: hidden;
    transform: translateY(-10px);
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}

.sess-options-list.show {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

.sess-option {
    padding: 12px 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    cursor: pointer;
    transition: background 0.1s;
    border-bottom: 1px solid #f9f9f9;
}

.sess-option:last-child {
    border-bottom: none;
}

.sess-option:hover {
    background-color: #f8faff;
    color: #5d87ff;
}

.sess-option.selected {
    background-color: #f0f5ff;
    color: #5d87ff;
    font-weight: 600;
}

.sess-opt-name {
    flex-grow: 1;
}

.sess-opt-delete {
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    color: #ff6b6b;
    opacity: 0.6;
    transition: all 0.2s;
    margin-left: 10px;
}

.sess-opt-delete:hover {
    background-color: #fff0f0;
    opacity: 1;
}

/* Helpers */
.d-none-custom { display: none !important; }

/* Buttons & Inputs (Reusing cleaner styles) */
.sess-btn {
    width: 100%;
    padding: 12px;
    border-radius: 12px;
    border: none;
    font-weight: 600;
    font-size: 15px;
    cursor: pointer;
    transition: transform 0.1s, box-shadow 0.2s;
    text-align: center;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.sess-btn:active { transform: scale(0.98); }

.sess-primary-btn {
    background: #4A90E2; /* Professional Blue */
    color: white;
    box-shadow: 0 4px 12px rgba(74, 144, 226, 0.3);
    margin-bottom: 12px;
}
.sess-primary-btn:hover { background: #357ABD; }

.sess-secondary-btn {
    background: #fff;
    border: 2px solid #f0f0f0;
    color: #555;
    margin-bottom: 12px;
}
.sess-secondary-btn:hover { border-color: #d0d0d0; color: #333; }

.sess-danger-btn {
    background: #ff6b6b;
    color: white;
    box-shadow: 0 4px 12px rgba(255, 107, 107, 0.3);
}

.sess-input {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    font-size: 15px;
    outline: none;
    transition: border-color 0.2s;
    box-sizing: border-box; 
    margin-bottom: 12px;
}
.sess-input:focus { border-color: #4A90E2; }

.sess-panel {
    background: #f9f9f9;
    border-radius: 12px;
    padding: 16px;
    margin-top: 10px;
    border: 1px solid #eee;
}

.sess-warning {
    color: #e67e22;
    font-size: 13px;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 6px;
}
</style>

<!-- Structure -->
<div id="sessMgrOverlay" class="sess-mgr-overlay">
    <div class="sess-mgr-modal js-sess-stop-click">
        
        <div class="sess-mgr-header">
            <h3 class="sess-mgr-title">Session</h3>
            <button type="button" class="sess-mgr-close-btn js-sess-close">&times;</button>
        </div>

        <div class="sess-mgr-body">
            
            <!-- Session Selector Dropdown -->
            <div class="sess-custom-select-wrapper" id="sessSelectWrapper">
                <label class="sess-label">Active Session</label>
                
                <div class="sess-select-trigger js-sess-toggle">
                    <span id="sessTriggerText">Loading...</span>
                    <div class="sess-select-arrow"></div>
                </div>
                
                <div class="sess-options-list" id="sessOptionsList">
                    <!-- JS Injected Options -->
                </div>
                <!-- Hidden Input -->
                <input type="hidden" id="sessSelectedId">
            </div>

            <div style="margin:-10px 0 16px; padding:10px 12px; background:#f0f5ff; border:1px solid #d0e1ff; border-radius:10px; font-size:12px; color:#2563eb; line-height:1.4;">
                <i class="fas fa-clock" style="margin-right:4px;"></i> <strong>Temporary Switch:</strong> Session selected here remains active during your current login and automatically returns to your <strong>Permanent Default Session</strong> upon logout.
            </div>

            <!-- Main Actions -->
            <div id="sessMainActions">
                <button class="sess-btn sess-primary-btn js-sess-switch">Switch Session</button>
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
                <button class="sess-btn sess-secondary-btn js-sess-reset" style="margin-top:8px; border:none; padding:8px; height:auto; font-size:13px;">Cancel</button>
            </div>

            <!-- Delete Panel -->
            <div id="sessDeletePanel" class="sess-panel d-none-custom" style="background: #fff5f5; border-color: #fee;">
                <div class="sess-warning">
                    <i class="fas fa-exclamation-circle"></i> Permanent Deletion
                </div>
                
                <!-- Step 1: Request OTP -->
                <div id="sessOtpRequestDiv">
                    <label class="sess-label" style="color: #e74c3c;">Verify it's you</label>
                    <p style="font-size: 13px; color: #555; margin-bottom: 5px;">
                        We will send a one-time verification code to confirm deletion.
                    </p>
                    <p style="font-size: 13px; color: #d32f2f; margin-bottom: 15px; background: #fff0f0; padding: 8px; border-radius: 6px; border: 1px solid #ffcccc;">
                        <strong>Warning:</strong> Deleting this session will <strong>permanently delete ALL</strong> related data (Students, Grades, Attendance, etc.). This action cannot be undone.
                    </p>
                    <button class="sess-btn sess-primary-btn js-sess-send-otp">Send Verification Code</button>
                    <button class="sess-btn sess-secondary-btn js-sess-reset" style="margin-top:8px; border:none; padding:8px; height:auto; font-size:13px; background:transparent;">Cancel</button>
                </div>

                <!-- Step 2: Verify OTP -->
                <div id="sessOtpVerifyDiv" class="d-none-custom">
                    <label class="sess-label" style="color: #e74c3c;">Enter Verification Code</label>
                    <div class="sess-input-group">
                        <input type="text" id="sessOtpInput" class="sess-input" placeholder="Enter 6-digit code..." style="border-color:#ffcccc; letter-spacing: 2px; text-align: center; font-weight: bold;">
                        <button class="sess-btn sess-danger-btn js-sess-delete">Delete</button>
                    </div>
                     <p style="font-size: 11px; color: #888; text-align: center; margin-top: 5px;">Code sent. Check your inbox (and spam).</p>
                    <button class="sess-btn sess-secondary-btn js-sess-reset" style="margin-top:8px; border:none; padding:8px; height:auto; font-size:13px; background:transparent;">Cancel</button>
                </div>

                <input type="hidden" id="sessDeleteId">
            </div>

        </div>
    </div>
</div>

<script>
(function(){
    // Utility references
    const overlay = document.getElementById('sessMgrOverlay');
    const optionsList = document.getElementById('sessOptionsList');
    const trigger = document.querySelector('.sess-select-trigger');
    
    // FIX: Injection of CSRF Token for Global Access
    // We prioritize window.currentCsrfToken if it exists (sync with fees.php), otherwise fall back to PHP session
    const getCsrf = () => window.currentCsrfToken || "<?php echo $_SESSION['csrf_token'] ?? ''; ?>";
    const escapeHtml = (text) => String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    
    // -- Global API --
    window.openSessionModal = function() {
        if(overlay) {
            overlay.classList.add('active');
            resetSessPanels();
            sessMgrLoad();
        }
    };

    window.closeSessionModal = function() {
        if(overlay) overlay.classList.remove('active');
        if(optionsList) optionsList.classList.remove('show');
        if(trigger) trigger.classList.remove('open');
    };

    // Close on overlay click
    if(overlay) {
        overlay.addEventListener('click', function(e) {
             if(e.target === overlay) closeSessionModal();
        });

        overlay.addEventListener('click', function(e) {
            if (e.target.closest('.js-sess-stop-click')) e.stopPropagation();

            const closeBtn = e.target.closest('.js-sess-close');
            if (closeBtn) closeSessionModal();

            const toggleBtn = e.target.closest('.js-sess-toggle');
            if (toggleBtn) toggleSessDropdown();

            const selected = e.target.closest('.js-sess-option');
            if (selected && !e.target.closest('.js-sess-delete-option')) {
                selectSessItem(selected.dataset.id, selected.dataset.name);
            }

            const deleteOption = e.target.closest('.js-sess-delete-option');
            if (deleteOption) confirmSessDelete(e, deleteOption.dataset.id);

            const panelBtn = e.target.closest('.js-sess-panel');
            if (panelBtn) toggleSessPanel(panelBtn.dataset.panel);

            if (e.target.closest('.js-sess-switch')) sessMgrSwitch();
            if (e.target.closest('.js-sess-create')) sessMgrCreate();
            if (e.target.closest('.js-sess-reset')) resetSessPanels();
            if (e.target.closest('.js-sess-send-otp')) sessMgrSendOtp();
            if (e.target.closest('.js-sess-delete')) sessMgrDelete();
        });
    }

    // Close dropdown on outside click
    window.addEventListener('click', function(e) {
        const wrapper = document.getElementById('sessSelectWrapper');
        if(wrapper && !wrapper.contains(e.target)) {
            optionsList.classList.remove('show');
            trigger.classList.remove('open');
        }
    });

    // -- Dropdown Logic --
    window.toggleSessDropdown = function() {
        optionsList.classList.toggle('show');
        trigger.classList.toggle('open');
    };

    window.selectSessItem = function(id, name) {
        document.getElementById('sessSelectedId').value = id;
        document.getElementById('sessTriggerText').textContent = name;
        
        optionsList.classList.remove('show');
        trigger.classList.remove('open');
        
        // Update selection styles
        document.querySelectorAll('.sess-option').forEach(el => el.classList.remove('selected'));
        // (Visual update relies on reload mostly, but we can do instant feedback)
    };

    window.toggleSessPanel = function(type) {
        document.getElementById('sessMainActions').classList.add('d-none-custom');
        if(type === 'create') {
            document.getElementById('sessCreatePanel').classList.remove('d-none-custom');
            document.getElementById('sessDeletePanel').classList.add('d-none-custom');
        } else if (type === 'delete') {
            document.getElementById('sessDeletePanel').classList.remove('d-none-custom');
            document.getElementById('sessCreatePanel').classList.add('d-none-custom');
            
            // Reset delete flow
            document.getElementById('sessOtpRequestDiv').classList.remove('d-none-custom');
            document.getElementById('sessOtpVerifyDiv').classList.add('d-none-custom');
            document.getElementById('sessOtpInput').value = '';
        }
    };

    window.resetSessPanels = function() {
        document.getElementById('sessMainActions').classList.remove('d-none-custom');
        document.getElementById('sessCreatePanel').classList.add('d-none-custom');
        document.getElementById('sessDeletePanel').classList.add('d-none-custom');
        // Clear inputs
        document.getElementById('sessNewName').value = '';
        document.getElementById('sessOtpInput').value = '';
    };

    window.confirmSessDelete = function(e, id) {
        e.stopPropagation(); // Stop dropdown selection
        document.getElementById('sessDeleteId').value = id;
        toggleSessPanel('delete');
        optionsList.classList.remove('show'); // correct UI behavior
        trigger.classList.remove('open');
    };

    // -- AJAX --
    window.sessMgrLoad = function() {
        const list = document.getElementById('sessOptionsList');
        const trigText = document.getElementById('sessTriggerText');
        list.innerHTML = ''; 

        const fd = new FormData();
        fd.append('action', 'get_all_sessions');
        fd.append('csrf_token', getCsrf());
        let url = '<?php echo $basePath; ?>student_management/session_manager_ajax.php';

        fetch(url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            const activeId = data.active_id;
            let html = '';

            // 1. All Time
            const isAllTime = (activeId == -1);
            if(isAllTime) {
                trigText.textContent = 'All Time';
                document.getElementById('sessSelectedId').value = -1;
            }
            html += `
                <div class="sess-option js-sess-option ${isAllTime ? 'selected' : ''}" data-id="-1" data-name="All Time">
                    <span class="sess-opt-name">All Time</span>
                </div>
            `;

            if(data.sessions) {
                data.sessions.forEach(s => {
                    const isActive = s.is_active == 1;
                    const isSel = (s.id == activeId);
                    const label = String(s.name || '') + (isActive ? ' (Active)' : '');
                    const safeLabel = escapeHtml(label);

                    if(isSel && !isAllTime) {
                         trigText.textContent = label;
                         document.getElementById('sessSelectedId').value = s.id;
                    }

                    let delIcon = '';
                    if(!isActive) {
                        delIcon = `<div class="sess-opt-delete js-sess-delete-option" data-id="${parseInt(s.id, 10) || 0}"><i class="fas fa-trash-alt"></i></div>`;
                    }

                    html += `
                        <div class="sess-option js-sess-option ${isSel ? 'selected' : ''}" data-id="${parseInt(s.id, 10) || 0}" data-name="${safeLabel}">
                            <span class="sess-opt-name">${safeLabel}</span>
                            ${delIcon}
                        </div>
                    `;
                });
            }
            list.innerHTML = html;
        });
    };

    window.sessMgrSwitch = function() {
        const id = document.getElementById('sessSelectedId').value;
        if(!id) return;
        
        const fd = new FormData();
        fd.append('action', 'switch_session');
        fd.append('session_id', id);
        fd.append('csrf_token', getCsrf());
        let url = '<?php echo $basePath; ?>student_management/session_manager_ajax.php';
        
        fetch(url, { method: 'POST', body: fd }).then(r=>r.json()).then(res=>{
             if(res.success) location.reload();
             else {
                 if (typeof showToast === 'function') showToast(res.message, 'error');
                 else alert(res.message);
             }
        });
    };

    window.sessMgrCreate = function() {
        const name = document.getElementById('sessNewName').value;
        if(!name) { 
            if (typeof showToast === 'function') showToast("Please enter a session name", "warning");
            else alert("Enter Name"); 
            return; 
        }
        
        const fd = new FormData();
        fd.append('action', 'create_session');
        fd.append('name', name);
        fd.append('csrf_token', getCsrf());
        let url = '<?php echo $basePath; ?>student_management/session_manager_ajax.php';
        
        fetch(url, { method: 'POST', body: fd }).then(r=>r.json()).then(res=>{
             if(res.success) {
                 if (typeof showToast === 'function') showToast("Session created successfully!", "success");
                 resetSessPanels();
                 sessMgrLoad();
             } else {
                 if (typeof showToast === 'function') showToast(res.message, 'error');
                 else alert(res.message);
             }
        });
    };
    
    // New: Send OTP
    window.sessMgrSendOtp = function() {
        const id = document.getElementById('sessDeleteId').value;
        if(!id) return;

        // Visual loading state
        const btn = document.querySelector('#sessOtpRequestDiv .sess-primary-btn');
        const originalText = btn.textContent;
        btn.textContent = 'Sending...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'send_delete_otp');
        fd.append('session_id', id);
        fd.append('csrf_token', getCsrf());
        let url = '<?php echo $basePath; ?>student_management/session_manager_ajax.php';
        
        fetch(url, { method: 'POST', body: fd }).then(r=>r.json()).then(res=>{
             btn.textContent = originalText;
             btn.disabled = false;
             
             if(res.success) {
                 if(res.debug_otp) console.log("DEV OTP: " + res.debug_otp);
                 if (typeof showToast === 'function') showToast("Verification code sent to your email.", "success");
                 // Switch to enter code view
                 document.getElementById('sessOtpRequestDiv').classList.add('d-none-custom');
                 document.getElementById('sessOtpVerifyDiv').classList.remove('d-none-custom');
             } else {
                 if (typeof showToast === 'function') showToast(res.message, 'error');
                 else alert(res.message);
             }
        });
    };

    window.sessMgrDelete = function() {
        const id = document.getElementById('sessDeleteId').value;
        const otp = document.getElementById('sessOtpInput').value;
        
        if(!id || !otp) { 
             if(typeof showToast === 'function') showToast("Please enter the code", "error");
             else alert("Please enter the code");
             return; 
        }

        const fd = new FormData();
        fd.append('action', 'delete_session');
        fd.append('session_id', id);
        fd.append('otp', otp);
        fd.append('csrf_token', getCsrf());
        let url = '<?php echo $basePath; ?>student_management/session_manager_ajax.php';
        
        fetch(url, { method: 'POST', body: fd }).then(r=>r.json()).then(res=>{
             if(res.success) {
                 if(typeof showToast === 'function') showToast("Session Deleted Successfully", "success");
                 else alert("Session Deleted Successfully");
                 
                 resetSessPanels();
                 sessMgrLoad();
             } else {
                 if(typeof showToast === 'function') showToast(res.message, "error");
                 else alert(res.message);
             }
        });
    };

})(); 
</script>
