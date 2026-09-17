/**
 * ScholarAIMS - Student Credentials & Security Policy Controller Scripts
 * Zero native browser dialogs standard (safeToast / safeConfirm).
 * SPA-friendly initialization compatible with app_router.js.
 */

function safeToast(msg, type = 'info') {
    if (typeof showToast === 'function') {
        showToast(msg, type);
    } else {
        console.log(`[Toast ${type}]:`, msg);
    }
}

function safeConfirm(title, message, onConfirm) {
    // Overload tolerance: if invoked as safeConfirm(message, callback)
    if (typeof message === 'function' && typeof onConfirm === 'undefined') {
        onConfirm = message;
        message = title;
        title = 'Confirmation';
    }

    if (typeof smartConfirm === 'function') {
        smartConfirm(title, message, onConfirm);
    } else if (typeof window.smartConfirm === 'function') {
        window.smartConfirm(title, message, onConfirm);
    } else {
        console.error('smartConfirm dialog is unavailable. Action cancelled for safety.');
        safeToast('Confirmation dialog is unavailable. Action cancelled for security.', 'danger');
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function initStudentCredentials() {
    const root = document.getElementById('studentCredentialsRoot');
    if (!root) return;

    // Prevent duplicate event binding on the same DOM element
    if (root.dataset.scInitialized === 'true') {
        return;
    }
    root.dataset.scInitialized = 'true';

    const csrfTokenEl = document.getElementById('scCsrfToken');
    const csrfToken = csrfTokenEl ? csrfTokenEl.value : '';

    // =========================================================================
    // 1. LIVE SANDBOX PREVIEW ENGINE
    // =========================================================================
    let previewDebounceTimer = null;

    function triggerLivePreview() {
        clearTimeout(previewDebounceTimer);
        previewDebounceTimer = setTimeout(function () {
            const patternEl = document.querySelector('input[name="password_pattern"]:checked');
            const pattern = patternEl ? patternEl.value : 'prefix_roll';
            const prefix = document.getElementById('sc_password_prefix') ? document.getElementById('sc_password_prefix').value : 'Std@';
            const transform = document.getElementById('sc_roll_transform') ? document.getElementById('sc_roll_transform').value : 'raw';
            const fixed = document.getElementById('sc_fixed_password') ? document.getElementById('sc_fixed_password').value : 'Scholar@123';
            const dobFmt = document.getElementById('sc_dob_format') ? document.getElementById('sc_dob_format').value : 'dmY';
            const uPattern = document.getElementById('sc_username_pattern') ? document.getElementById('sc_username_pattern').value : 'prefix_year_roll';
            const uPrefix = document.getElementById('sc_username_prefix') ? document.getElementById('sc_username_prefix').value : 'std';

            const payload = new URLSearchParams({
                action: 'preview_pattern',
                password_pattern: pattern,
                password_prefix: prefix,
                roll_transform: transform,
                fixed_password: fixed,
                dob_format: dobFmt,
                username_pattern: uPattern,
                username_prefix: uPrefix
            });

            fetch('student_credential_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: payload.toString()
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    const elPass = document.getElementById('prevGenPass');
                    const elUser = document.getElementById('prevGenUser');
                    if (elPass) elPass.textContent = data.generated_password;
                    if (elUser) elUser.textContent = data.generated_username;
                }
            })
            .catch(err => console.error('Preview error:', err));
        }, 150);
    }

    // Tile radio click triggers & visual active class toggling
    root.querySelectorAll('.sc-tile').forEach(tile => {
        tile.addEventListener('click', function () {
            root.querySelectorAll('.sc-tile').forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            const radio = this.querySelector('input[type="radio"]');
            if (radio && !radio.checked) {
                radio.checked = true;
                updatePatternFieldVisibility(radio.value);
                triggerLivePreview();
            }
        });
    });

    // Dynamic field visibility toggling based on chosen password structure
    function updatePatternFieldVisibility(pattern) {
        const wrapPrefix = document.getElementById('wrapPasswordPrefix');
        const wrapFixed = document.getElementById('wrapFixedPassword');
        const wrapDob = document.getElementById('wrapDobFormat');
        const wrapTransform = document.getElementById('wrapRollTransform');

        if (wrapPrefix) wrapPrefix.style.display = (pattern === 'prefix_roll') ? 'block' : 'none';
        if (wrapFixed) wrapFixed.style.display = (pattern === 'fixed') ? 'block' : 'none';
        if (wrapDob) wrapDob.style.display = (pattern === 'dob') ? 'block' : 'none';
        if (wrapTransform) wrapTransform.style.display = (pattern === 'prefix_roll' || pattern === 'roll_number') ? 'block' : 'none';
    }

    // Bind input change events to sandbox preview
    [
        'sc_password_prefix', 'sc_fixed_password', 'sc_dob_format',
        'sc_roll_transform', 'sc_username_pattern', 'sc_username_prefix'
    ].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', triggerLivePreview);
            el.addEventListener('change', triggerLivePreview);
        }
    });

    // Initial check for active tile
    const initChecked = root.querySelector('input[name="password_pattern"]:checked');
    if (initChecked) {
        updatePatternFieldVisibility(initChecked.value);
    }

    // =========================================================================
    // 2. AJAX FORM SUBMISSION HANDLERS
    // =========================================================================
    function handleFormSubmit(formId, buttonId, successMsg) {
        const form = document.getElementById(formId);
        if (!form) return;

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const btn = document.getElementById(buttonId);
            const originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
            }

            const formData = new FormData(form);

            fetch('student_credential_settings.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams(formData).toString()
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
                if (data.status === 'success') {
                    safeToast(data.message || successMsg, 'success');
                } else {
                    safeToast(data.message || 'Save failed', 'danger');
                }
            })
            .catch(err => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
                safeToast('Communication error occurred.', 'danger');
            });
        });
    }

    handleFormSubmit('scPolicyForm', 'btnSavePolicy', 'Credential policy updated successfully.');
    handleFormSubmit('scSecurityForm', 'btnSaveSecurity', 'Security rules updated successfully.');

    // =========================================================================
    // 3. BATCH OPERATIONS & PRINTABLE SLIPS
    // =========================================================================

    // A. Read-only print of current students (GET without resetting passwords)
    const btnBatchPrintCurrent = document.getElementById('btnBatchPrintCurrent');
    if (btnBatchPrintCurrent) {
        btnBatchPrintCurrent.addEventListener('click', function () {
            const form = document.getElementById('scBatchForm');
            if (!form) return;
            const params = new URLSearchParams(new FormData(form));
            params.set('action', 'print_slips');
            params.delete('override_password');
            params.delete('csrf_token');
            params.delete('download_csv');
            window.open('student_credential_settings.php?' + params.toString(), '_blank');
        });
    }

    // B. Reset passwords AND open printable distribution slips (POST + CSRF)
    const btnBatchResetAndPrint = document.getElementById('btnBatchResetAndPrint');
    if (btnBatchResetAndPrint) {
        btnBatchResetAndPrint.addEventListener('click', function (e) {
            e.preventDefault();
            const form = document.getElementById('scBatchForm');
            if (!form) return;

            const confirmTitle = "Reset & Print Slips";
            const confirmMsg = "Reset passwords for all matching students and open new printable distribution slips? This will overwrite active passwords.";
            safeConfirm(confirmTitle, confirmMsg, () => {
                const btn = btnBatchResetAndPrint;
                const orig = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generating Slips...';

                document.getElementById('batchDownloadCsv').value = '0';
                const formData = new FormData(form);

                fetch('student_credential_settings.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(formData).toString()
                })
                .then(res => res.json())
                .then(data => {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    if (data.status === 'success') {
                        safeToast(data.message || 'Slips generated successfully.', 'success');
                        triggerLookupSearch('');
                        if (data.print_url) {
                            window.open(data.print_url, '_blank');
                        }
                    } else {
                        safeToast(data.message || 'Batch slip generation failed.', 'danger');
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    safeToast('Batch execution error.', 'danger');
                });
            });
        });
    }

    // C. Reset passwords and download CSV roster
    const btnBatchCsv = document.getElementById('btnBatchDownloadCsv');
    if (btnBatchCsv) {
        btnBatchCsv.addEventListener('click', function () {
            const form = document.getElementById('scBatchForm');
            if (!form) return;

            const confirmTitle = "Reset & Download CSV";
            const confirmMsg = "Reset passwords for all matching students and download the credential CSV roster? This will overwrite active passwords.";
            safeConfirm(confirmTitle, confirmMsg, () => {
                document.getElementById('batchDownloadCsv').value = '1';
                form.submit();
                setTimeout(() => {
                    document.getElementById('batchDownloadCsv').value = '0';
                }, 1000);
            });
        });
    }

    // D. Apply Default Passwords Only (AJAX POST + CSRF)
    const btnBatchReset = document.getElementById('btnBatchResetOnly');
    if (btnBatchReset) {
        btnBatchReset.addEventListener('click', function (e) {
            e.preventDefault();
            const form = document.getElementById('scBatchForm');
            if (!form) return;

            const confirmTitle = "Apply Default Passwords";
            const confirmMsg = "Apply default institutional passwords to all matching students? This will overwrite their active passwords.";
            safeConfirm(confirmTitle, confirmMsg, () => {
                const btn = btnBatchReset;
                const orig = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing...';

                document.getElementById('batchDownloadCsv').value = '0';
                const formData = new FormData(form);

                fetch('student_credential_settings.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(formData).toString()
                })
                .then(res => res.json())
                .then(data => {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    if (data.status === 'success') {
                        safeToast(data.message || 'Batch reset completed.', 'success');
                        triggerLookupSearch('');
                    } else {
                        safeToast(data.message || 'Batch reset failed.', 'danger');
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    safeToast('Batch execution error.', 'danger');
                });
            });
        });
    }

    // =========================================================================
    // 4. LIVE STUDENT LOOKUP & SEARCH
    // =========================================================================
    let searchDebounceTimer = null;
    const lookupInput = document.getElementById('lookupSearchInput');
    const lookupTableBody = document.getElementById('lookupTableBody');
    const lookupCountBadge = document.getElementById('lookupCountBadge');

    function triggerLookupSearch(query) {
        fetch('student_credential_settings.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ action: 'search_students', query: query }).toString()
        })
        .then(res => res.json())
        .then(res => {
            if (res.status === 'success' && lookupTableBody) {
                renderLookupRows(res.data || []);
                if (lookupCountBadge) {
                    lookupCountBadge.textContent = 'Showing ' + (res.data || []).length + ' Students';
                }
            }
        })
        .catch(err => console.error('Search error:', err));
    }

    function renderLookupRows(students) {
        if (!lookupTableBody) return;
        if (!students.length) {
            lookupTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No student records found matching filter.</td></tr>';
            return;
        }

        let html = '';
        students.forEach(stu => {
            let statusBadge = '<span class="sc-badge sc-badge-active"><i class="ti ti-circle-check"></i> Active</span>';
            if (parseInt(stu.blocked) === 1) {
                statusBadge = '<span class="sc-badge sc-badge-blocked"><i class="ti ti-ban"></i> Suspended</span>';
            } else if (stu.status === 'pending_payment') {
                statusBadge = '<span class="sc-badge sc-badge-warning"><i class="ti ti-clock"></i> Pending Payment</span>';
            }

            const policyBadge = parseInt(stu.force_password_change) === 1
                ? '<span class="badge bg-warning-subtle text-warning small px-2 py-1"><i class="ti ti-rotate-clockwise-2 me-1"></i> Change on 1st Login</span>'
                : '<span class="text-muted small">Standard</span>';

            html += `
                <tr>
                    <td>
                        <span class="badge bg-light text-dark font-monospace fw-bold px-2 py-1">${escapeHtml(stu.roll_no)}</span>
                    </td>
                    <td>
                        <strong class="text-dark">${escapeHtml(stu.name)}</strong>
                        ${stu.phone ? `<div class="text-secondary small" style="font-size: 0.75rem;">${escapeHtml(stu.phone)}</div>` : ''}
                    </td>
                    <td>
                        ${escapeHtml(stu.class_name || 'N/A')}
                        ${stu.section ? `<span class="text-muted small ms-1">(Sec ${escapeHtml(stu.section)})</span>` : ''}
                    </td>
                    <td>
                        <span class="badge bg-purple-subtle text-purple font-monospace px-2 py-1">
                            ${escapeHtml(stu.username || 'Not Provisioned')}
                        </span>
                    </td>
                    <td>${statusBadge}</td>
                    <td>${policyBadge}</td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-primary btn-reset-pattern"
                                    data-id="${stu.id}"
                                    data-name="${escapeHtml(stu.name)}"
                                    data-roll="${escapeHtml(stu.roll_no)}"
                                    title="Reset to default institutional pattern">
                                <i class="ti ti-rotate-2"></i> Default
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-custom-pass"
                                    data-id="${stu.id}"
                                    data-name="${escapeHtml(stu.name)}"
                                    data-roll="${escapeHtml(stu.roll_no)}"
                                    title="Set custom password">
                                <i class="ti ti-edit"></i>
                            </button>
                            <a href="student_credential_settings.php?action=print_slips&student_id=${stu.id}"
                               target="_blank" class="btn btn-outline-secondary" title="Print admission credential slip">
                                <i class="ti ti-printer"></i>
                            </a>
                        </div>
                    </td>
                </tr>
            `;
        });

        lookupTableBody.innerHTML = html;
        bindLookupRowActions();
    }

    if (lookupInput) {
        lookupInput.addEventListener('input', function () {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(() => {
                triggerLookupSearch(this.value.trim());
            }, 250);
        });
    }

    const btnClearLookup = document.getElementById('btnClearLookup');
    if (btnClearLookup && lookupInput) {
        btnClearLookup.addEventListener('click', function () {
            lookupInput.value = '';
            triggerLookupSearch('');
        });
    }

    // =========================================================================
    // 5. SINGLE STUDENT PASSWORD RESET MODALS & ACTIONS
    // =========================================================================
    function bindLookupRowActions() {
        // Quick Reset to Default Pattern
        root.querySelectorAll('.btn-reset-pattern').forEach(btn => {
            btn.onclick = function () {
                const sid = this.dataset.id;
                const name = this.dataset.name;
                const roll = this.dataset.roll;

                const confirmTitle = "Reset Password";
                const confirmMsg = `Reset password for ${name} (${roll}) to the institutional default pattern?`;
                safeConfirm(confirmTitle, confirmMsg, () => {
                    fetch('student_credential_settings.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new URLSearchParams({
                            action: 'single_reset',
                            csrf_token: csrfToken,
                            student_id: sid,
                            use_pattern: '1'
                        }).toString()
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status === 'success') {
                            showCredentialSuccessModal(res);
                            triggerLookupSearch(lookupInput ? lookupInput.value.trim() : '');
                        } else {
                            safeToast(res.message || 'Reset failed', 'danger');
                        }
                    })
                    .catch(() => safeToast('Error executing reset.', 'danger'));
                });
            };
        });

        // Set Custom Password Modal
        root.querySelectorAll('.btn-custom-pass').forEach(btn => {
            btn.onclick = function () {
                const sid = this.dataset.id;
                const name = this.dataset.name;
                const roll = this.dataset.roll;

                document.getElementById('sr_student_id').value = sid;
                document.getElementById('sr_student_name').textContent = name;
                document.getElementById('sr_student_roll').textContent = roll;
                document.getElementById('sr_custom_password').value = '';
                document.getElementById('sr_use_pattern').checked = false;

                const modal = new bootstrap.Modal(document.getElementById('modalSingleReset'));
                modal.show();
            };
        });
    }

    bindLookupRowActions();

    // Random generator helper in modal
    const btnGenRandom = document.getElementById('btnGenerateRandom');
    if (btnGenRandom) {
        btnGenRandom.addEventListener('click', function () {
            const words = ['Alpha', 'Falcon', 'Delta', 'Eagle', 'Swift', 'Solar', 'Pulse', 'Cyber'];
            const w = words[Math.floor(Math.random() * words.length)];
            const digits = Math.floor(100 + Math.random() * 900);
            document.getElementById('sr_custom_password').value = `${w}#${digits}`;
        });
    }

    // Submit Custom Password Form
    const formSingleReset = document.getElementById('formSingleReset');
    if (formSingleReset) {
        formSingleReset.addEventListener('submit', function (e) {
            e.preventDefault();
            const sid = document.getElementById('sr_student_id').value;
            const pass = document.getElementById('sr_custom_password').value;
            const usePat = document.getElementById('sr_use_pattern').checked ? '1' : '0';

            fetch('student_credential_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    action: 'single_reset',
                    csrf_token: csrfToken,
                    student_id: sid,
                    custom_password: pass,
                    use_pattern: usePat
                }).toString()
            })
            .then(r => r.json())
            .then(res => {
                const modalEl = document.getElementById('modalSingleReset');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();

                if (res.status === 'success') {
                    showCredentialSuccessModal(res);
                    triggerLookupSearch(lookupInput ? lookupInput.value.trim() : '');
                } else {
                    safeToast(res.message || 'Update failed', 'danger');
                }
            })
            .catch(() => safeToast('Error saving custom password.', 'danger'));
        });
    }

    // Show credential ready modal
    function showCredentialSuccessModal(data) {
        const modalEl = document.getElementById('modalCredentialSuccess');
        if (!modalEl) return;

        const stu = data.student || {};
        document.getElementById('csMessage').textContent = data.message || 'Student credentials ready.';
        document.getElementById('csName').textContent = stu.name || '-';
        document.getElementById('csRoll').textContent = stu.roll_no || '-';
        document.getElementById('csUsername').textContent = data.username || '-';
        document.getElementById('csPassword').textContent = data.password || '-';

        const printBtn = document.getElementById('btnCsPrintSlip');
        if (printBtn) {
            printBtn.href = data.print_url || `student_credential_settings.php?action=print_slips&student_id=${stu.id || ''}`;
        }

        const modal = new bootstrap.Modal(modalEl);
        modal.show();
    }

    // Clipboard Copy Helper
    const btnCopy = document.getElementById('btnCopyPassword');
    if (btnCopy) {
        btnCopy.addEventListener('click', function () {
            const pass = document.getElementById('csPassword').textContent;
            navigator.clipboard.writeText(pass).then(() => {
                safeToast('Password copied to clipboard!', 'success');
            }).catch(() => {
                safeToast('Could not copy password.', 'warning');
            });
        });
    }
}

// Auto-run if DOM is already ready (SPA Ajax mount), or wait for DOMContentLoaded
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initStudentCredentials);
} else {
    initStudentCredentials();
}

// Export for SPA router re-evaluations
window.initStudentCredentials = initStudentCredentials;
