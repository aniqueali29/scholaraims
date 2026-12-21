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
            const uPattern = document.getElementById('sc_username_pattern') ? document.getElementById('sc_username_pattern').value : 'tech_short_year_roll';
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

    function updateUsernamePrefixState() {
        const pattern = document.getElementById('sc_username_pattern');
        const prefix = document.getElementById('sc_username_prefix');
        if (!pattern || !prefix) return;
        const legacy = pattern.value === 'prefix_year_roll';
        prefix.readOnly = !legacy;
        const wrapper = prefix.closest('.col-md-6');
        if (wrapper) wrapper.classList.toggle('opacity-50', !legacy);
    }

    // Bind input change events to sandbox preview
    [
        'sc_password_prefix', 'sc_fixed_password', 'sc_dob_format',
        'sc_roll_transform', 'sc_username_pattern', 'sc_username_prefix'
    ].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', triggerLivePreview);
            el.addEventListener('change', function () {
                updateUsernamePrefixState();
                triggerLivePreview();
            });
        }
    });

    // Initial check for active tile
    const initChecked = root.querySelector('input[name="password_pattern"]:checked');
    if (initChecked) {
        updatePatternFieldVisibility(initChecked.value);
    }
    updateUsernamePrefixState();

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
                    'Content-Type': 'application/x-www-form-urlencoded',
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
    // 3. BATCH OPERATIONS & PRINTABLE SLIPS / PREVIEW
    // =========================================================================
    let currentBatchKey = null;

    function openBatchCsvPreview() {
        const form = document.getElementById('scBatchForm');
        if (!form) return;
        const formData = new FormData(form);
        const params = new URLSearchParams();
        params.set('source', 'student_credentials');
        params.set('doc_type', 'csv');
        if (formData.get('session_id')) params.set('session_id', formData.get('session_id'));
        if (formData.get('technology_id')) params.set('technology_id', formData.get('technology_id'));
        if (formData.get('class_name')) params.set('class_name', formData.get('class_name'));
        if (formData.get('section')) params.set('section', formData.get('section'));
        if (formData.get('status')) params.set('status', formData.get('status'));
        if (currentBatchKey) params.set('batch', currentBatchKey);

        const previewTarget = (window.SAUrls ? window.SAUrls.appPath('preview') : 'preview') + '?' + params.toString();
        window.open(previewTarget, '_blank');
    }

    function openBatchPrintSlips() {
        const form = document.getElementById('scBatchForm');
        if (!form) return;
        const formData = new FormData(form);
        const params = new URLSearchParams();
        if (formData.get('session_id')) params.set('session_id', formData.get('session_id'));
        if (formData.get('technology_id')) params.set('technology_id', formData.get('technology_id'));
        if (formData.get('class_name')) params.set('class_name', formData.get('class_name'));
        if (formData.get('section')) params.set('section', formData.get('section'));
        if (formData.get('status')) params.set('status', formData.get('status'));
        if (currentBatchKey) params.set('batch', currentBatchKey);

        const printTarget = (window.SAUrls ? window.SAUrls.appPath('print-credential-slips') : 'print-credential-slips') + '?' + params.toString();
        window.open(printTarget, '_blank');
    }

    // Attach Export CSV listener (Green Success Panel)
    const btnBatchSuccessCsv = document.getElementById('btnBatchSuccessCsv');
    if (btnBatchSuccessCsv) {
        btnBatchSuccessCsv.addEventListener('click', openBatchCsvPreview);
    }

    // Attach Print Slips listener (Green Success Panel)
    const btnBatchSuccessPrint = document.getElementById('btnBatchSuccessPrint');
    if (btnBatchSuccessPrint) {
        btnBatchSuccessPrint.addEventListener('click', openBatchPrintSlips);
    }

    const slipRoster = document.getElementById('slipRoster');
    const slipActions = document.getElementById('slipRosterActions');
    const selectedSlipIds = () => Array.from(slipRoster?.querySelectorAll('.slip-student:checked') || []).map(input => input.value);
    const slipRequest = (action, extra = {}) => {
        const data = new FormData(document.getElementById('scBatchForm'));
        data.set('action', action);
        data.set('csrf_token', csrfToken);
        data.set('slip_status', extra.status || document.getElementById('slipStatusFilter').value);
        if (extra.preview) data.set('preview', '1');
        (extra.ids || []).forEach(id => data.append('student_ids[]', id));
        return fetch('student_credential_settings.php', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams(data)
        }).then(res => res.json());
    };
    const loadSlipRoster = () => {
        if (!slipRoster) return;
        slipRoster.classList.remove('d-none');
        slipRoster.textContent = 'Loading students...';
        slipRequest('slip_roster').then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Could not load students.');
            const students = data.students || [];
            slipActions.classList.toggle('d-none', students.length === 0);
            slipActions.classList.toggle('d-flex', students.length > 0);
            slipRoster.innerHTML = students.length ? `<div class="p-2 bg-light border-bottom sticky-top"><label><input type="checkbox" id="selectAllSlips"> Select all</label> <span class="small text-muted">${students.length === 500 ? 'First 500 students; narrow the filters for more' : students.length + ' students'}</span></div>`
                + students.map(stu => `<label class="d-flex align-items-center gap-2 p-2 border-bottom"><input type="checkbox" class="slip-student" value="${Number(stu.id)}"><span class="flex-grow-1"><strong>${escapeHtml(stu.name)}</strong><br><small>${escapeHtml(stu.roll_no)}</small></span><span class="badge text-bg-secondary">${escapeHtml(stu.slip_status)}</span></label>`).join('')
                : '<p class="p-3 small text-muted mb-0">No matching students.</p>';
        }).catch(error => { slipRoster.textContent = error.message; safeToast(error.message, 'danger'); });
    };
    document.getElementById('loadSlipRoster')?.addEventListener('click', loadSlipRoster);
    document.getElementById('copyIdCardSlipStatus')?.addEventListener('click', () => {
        slipRequest('copy_id_card_status', { preview: true }).then(data => {
            if (data.status !== 'success') throw new Error(data.message);
            if (!data.count) return safeToast('No unmarked slips have an ID card status in this cohort.', 'info');
            safeConfirm('Same as ID Card', `Copy ${data.count} ID card statuses to unmarked credential slips? Confirm those slips have the same physical print or delivery status.`, () => {
                slipRequest('copy_id_card_status').then(result => {
                    safeToast(result.message, result.status === 'success' ? 'success' : 'danger');
                    if (result.status === 'success' && slipRoster?.textContent) loadSlipRoster();
                }).catch(() => safeToast('Could not copy statuses.', 'danger'));
            });
        }).catch(error => safeToast(error.message || 'Could not preview statuses.', 'danger'));
    });
    document.getElementById('slipStatusFilter')?.addEventListener('change', loadSlipRoster);
    slipRoster?.addEventListener('change', event => {
        if (event.target.id === 'selectAllSlips') slipRoster.querySelectorAll('.slip-student').forEach(input => { input.checked = event.target.checked; });
    });
    slipActions?.addEventListener('click', event => {
        const mark = event.target.closest('.slip-mark');
        if (mark) {
            const ids = selectedSlipIds();
            if (!ids.length) return safeToast('Select students first.', 'warning');
            safeConfirm('Update slip status', `Mark ${ids.length} selected slips as ${mark.dataset.status}?`, () => {
                slipRequest('mark_slip_status', { status: mark.dataset.status, ids }).then(data => {
                    safeToast(data.message, data.status === 'success' ? 'success' : 'danger');
                    if (data.status === 'success') loadSlipRoster();
                }).catch(() => safeToast('Could not update slip status.', 'danger'));
            });
        }
        if (event.target.closest('#printSelectedSlips')) {
            const ids = selectedSlipIds();
            if (!ids.length) return safeToast('Select students first.', 'warning');
            const params = new URLSearchParams();
            ids.forEach(id => params.append('selected_ids[]', id));
            window.open((window.SAUrls ? window.SAUrls.appPath('print-credential-slips') : 'print-credential-slips') + '?' + params.toString(), '_blank');
        }
    });

    // Live Cohort Count Preview & Large Cohort Warning
    let cohortCountTimer = null;
    let lastCohortCounts = null;

    function refreshBatchCohortCount() {
        const form = document.getElementById('scBatchForm');
        if (!form) return;

        const banner = document.getElementById('batchCohortBanner');
        const summaryText = document.getElementById('batchCohortSummaryText');
        const subtext = document.getElementById('batchCohortSubtext');
        const warning = document.getElementById('batchCohortWarning');
        if (!banner || !summaryText) return;

        banner.style.display = 'block';
        summaryText.innerHTML = '<i class="ti ti-loader rotate me-1"></i> Calculating matching students...';

        const formData = new FormData(form);
        formData.set('action', 'count_batch');

        fetch('student_credential_settings.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams(formData).toString()
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                const total = parseInt(data.total) || 0;
                const uninit = parseInt(data.uninitialized) || 0;
                const init = parseInt(data.initialized) || 0;
                const isUninitOnly = document.getElementById('batch_uninitialized_only')?.checked;
                const effective = isUninitOnly ? uninit : total;

                lastCohortCounts = {
                    total: total,
                    uninitialized: uninit,
                    initialized: init,
                    effective: effective
                };

                if (isUninitOnly) {
                    summaryText.textContent = `${uninit} uninitialized students targeted`;
                    if (subtext) subtext.textContent = `${init} already initialized students will be skipped (${total} total matching cohort)`;
                } else {
                    summaryText.textContent = `${total} matching students in cohort`;
                    if (subtext) subtext.textContent = `Breakdown: ${init} already initialized, ${uninit} uninitialized`;
                }

                if (warning) {
                    if (effective > 50) {
                        warning.classList.remove('d-none');
                        warning.innerHTML = `<i class="ti ti-alert-triangle me-1"></i> Large cohort (${effective}). Processing runs in safe chunks with progress feedback.`;
                    } else {
                        warning.classList.add('d-none');
                    }
                }
            } else {
                summaryText.textContent = 'Unable to calculate student count';
            }
        })
        .catch(() => {
            summaryText.textContent = 'Cohort count unavailable';
        });
    }

    // Reset workflow and debounce cohort count calculation when filter selections change
    const scBatchForm = document.getElementById('scBatchForm');
    if (scBatchForm) {
        scBatchForm.querySelectorAll('select, input').forEach(el => {
            el.addEventListener('change', function () {
                if (currentBatchKey !== null) {
                    currentBatchKey = null;
                    const successCard = document.getElementById('batchSuccessCard');
                    if (successCard) successCard.style.display = 'none';
                    const btn = document.getElementById('btnBatchResetOnly');
                    if (btn) {
                        btn.innerHTML = '<i class="ti ti-key me-1"></i> Apply Passwords';
                    }
                }
                clearTimeout(cohortCountTimer);
                cohortCountTimer = setTimeout(refreshBatchCohortCount, 200);
            });
        });

        // Initialize cohort count on tab load
        refreshBatchCohortCount();
    }

    // Apply Passwords (Chunked Background Execution with Progress Feedback)
    function triggerConfirmedBatchReset() {
        const form = document.getElementById('scBatchForm');
        if (!form) return;

        const isUninitOnly = document.getElementById('batch_uninitialized_only')?.checked;
        const targetCount = lastCohortCounts ? lastCohortCounts.effective : null;

        if (targetCount === 0) {
            safeToast('No students match the selected cohort criteria.', 'warning');
            return;
        }

        const confirmTitle = "Apply Cohort Passwords";
        let confirmMsg = targetCount !== null
            ? `Apply passwords to ${targetCount} students? This updates active credentials immediately.`
            : `Apply default institutional or override passwords to all matching students? This updates active credentials immediately.`;

        if (isUninitOnly) {
            confirmMsg += ` (Only students without initialized credentials will be reset).`;
        }
        if (targetCount !== null && targetCount > 50) {
            confirmMsg += ` Note: Large cohort selected (${targetCount} students) — processing will run smoothly in chunks with live progress.`;
        }

        safeConfirm(confirmTitle, confirmMsg, () => {
            const btn = document.getElementById('btnBatchResetOnly');
            const orig = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing...';
            }

            const progressCard = document.getElementById('batchProgressCard');
            const progressBar = document.getElementById('batchProgressBar');
            const progressPct = document.getElementById('batchProgressPct');
            const progressStatus = document.getElementById('batchProgressStatus');
            const progressDetails = document.getElementById('batchProgressDetails');

            if (progressCard) progressCard.style.display = 'block';
            if (progressBar) progressBar.style.width = '5%';
            if (progressPct) progressPct.textContent = '0%';
            if (progressStatus) progressStatus.innerHTML = '<i class="ti ti-loader rotate me-1"></i> Initializing cohort batch...';
            if (progressDetails) progressDetails.textContent = 'Preparing student records...';

            document.getElementById('batchDownloadCsv').value = '0';
            const activeCsrfToken = csrfToken || (typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '');
            const initData = new FormData(form);
            initData.set('action', 'batch_init');
            if (activeCsrfToken && !initData.has('csrf_token')) {
                initData.set('csrf_token', activeCsrfToken);
            }

            // 1. Init Phase
            fetch('student_credential_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams(initData).toString()
            })
            .then(res => res.json())
            .then(initRes => {
                if (initRes.status !== 'success' || !initRes.student_ids || !initRes.student_ids.length) {
                    throw new Error(initRes.message || 'Failed to initialize batch.');
                }

                const jobId = initRes.job_id;
                const studentIds = initRes.student_ids;
                const chunkSize = initRes.chunk_size || 20;
                const totalStudents = studentIds.length;

                // Split into chunks of chunkSize
                const chunks = [];
                for (let i = 0; i < studentIds.length; i += chunkSize) {
                    chunks.push(studentIds.slice(i, i + chunkSize));
                }

                let chunkIndex = 0;
                let processedStudents = 0;

                function executeNextChunk() {
                    if (chunkIndex >= chunks.length) {
                        // 3. Finalize Phase
                        if (progressStatus) progressStatus.innerHTML = '<i class="ti ti-loader rotate me-1"></i> Finalizing batch...';
                        if (progressDetails) progressDetails.textContent = `All ${totalStudents} students hashed. Generating distribution slips...`;

                        const finalData = new URLSearchParams();
                        finalData.set('action', 'batch_finalize');
                        finalData.set('job_id', jobId);
                        if (activeCsrfToken) finalData.set('csrf_token', activeCsrfToken);

                        fetch('student_credential_settings.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: finalData.toString()
                        })
                        .then(r => r.json())
                        .then(finalRes => {
                            if (btn) {
                                btn.disabled = false;
                                btn.innerHTML = '<i class="ti ti-check me-1"></i> Re-apply Passwords';
                            }
                            if (progressCard) progressCard.style.display = 'none';

                            if (finalRes.status === 'success') {
                                currentBatchKey = finalRes.print_key || null;
                                safeToast(finalRes.message || 'Passwords applied successfully.', 'success');

                                const successCard = document.getElementById('batchSuccessCard');
                                if (successCard) successCard.style.display = 'block';

                                const successTitle = document.getElementById('batchSuccessTitle');
                                if (successTitle) {
                                    successTitle.textContent = `Passwords Applied Successfully (${finalRes.count || totalStudents} Students)`;
                                }

                                const lookupBody = document.getElementById('lookupTableBody');
                                if (lookupBody) triggerLookupSearch('');

                                refreshBatchCohortCount();
                            } else {
                                safeToast(finalRes.message || 'Finalizing batch failed.', 'danger');
                            }
                        })
                        .catch(() => {
                            if (btn) {
                                btn.disabled = false;
                                btn.innerHTML = orig;
                            }
                            if (progressCard) progressCard.style.display = 'none';
                            safeToast('Batch finalization error.', 'danger');
                        });
                        return;
                    }

                    // 2. Chunk Phase
                    const currentChunk = chunks[chunkIndex];
                    const chunkData = new URLSearchParams();
                    chunkData.set('action', 'batch_chunk');
                    chunkData.set('job_id', jobId);
                    currentChunk.forEach(id => chunkData.append('chunk_ids[]', id));
                    if (activeCsrfToken) chunkData.set('csrf_token', activeCsrfToken);

                    const pct = Math.round((processedStudents / totalStudents) * 100);
                    if (progressBar) progressBar.style.width = Math.max(pct, 5) + '%';
                    if (progressPct) progressPct.textContent = pct + '%';
                    if (progressStatus) progressStatus.innerHTML = `<i class="ti ti-loader rotate me-1"></i> Processing chunk ${chunkIndex + 1} of ${chunks.length}...`;
                    if (progressDetails) progressDetails.textContent = `Processed ${processedStudents} of ${totalStudents} students`;

                    fetch('student_credential_settings.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: chunkData.toString()
                    })
                    .then(r => r.json())
                    .then(chunkRes => {
                        if (chunkRes.status !== 'success') {
                            throw new Error(chunkRes.message || 'Chunk processing failed.');
                        }
                        processedStudents += currentChunk.length;
                        chunkIndex++;

                        const newPct = Math.round((processedStudents / totalStudents) * 100);
                        if (progressBar) progressBar.style.width = newPct + '%';
                        if (progressPct) progressPct.textContent = newPct + '%';

                        executeNextChunk();
                    })
                    .catch(err => {
                        if (btn) {
                            btn.disabled = false;
                            btn.innerHTML = orig;
                        }
                        if (progressCard) progressCard.style.display = 'none';
                        safeToast(err.message || 'Chunk processing failed.', 'danger');
                    });
                }

                executeNextChunk();
            })
            .catch(err => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
                if (progressCard) progressCard.style.display = 'none';
                safeToast(err.message || 'Batch initialization failed.', 'danger');
            });
        });
    }

    const btnBatchReset = document.getElementById('btnBatchResetOnly');
    if (btnBatchReset) {
        btnBatchReset.addEventListener('click', function (e) {
            e.preventDefault();
            triggerConfirmedBatchReset();
        });
    }

    // Intercept native form submission (e.g. Enter key pressed in input fields)
    if (scBatchForm) {
        scBatchForm.addEventListener('submit', function (e) {
            // Allow intentional CSV export form submit to proceed
            if (document.getElementById('batchDownloadCsv')?.value === '1') {
                return;
            }
            e.preventDefault();
            triggerConfirmedBatchReset();
        });
    }

    // =========================================================================
    // 4. LIVE STUDENT LOOKUP & SEARCH (Search-Only Mode)
    // =========================================================================
    let searchDebounceTimer = null;
    const lookupInput = document.getElementById('lookupSearchInput');
    const lookupTableBody = document.getElementById('lookupTableBody');
    const lookupCountBadge = document.getElementById('lookupCountBadge');

    const EMPTY_HELP_STATE_HTML = '<tr><td colspan="7" class="text-center py-5 text-muted"><i class="ti ti-search fs-2 opacity-50 d-block mb-2"></i><span>Search by name, roll no, phone, email, username, or class.</span></td></tr>';
    const SHORT_HINT_STATE_HTML = '<tr><td colspan="7" class="text-center py-5 text-muted"><i class="ti ti-keyboard fs-2 opacity-50 d-block mb-2"></i><span>Type 4+ characters or press Enter to search.</span></td></tr>';

    function resetLookupToEmptyState() {
        clearTimeout(searchDebounceTimer);
        if (lookupTableBody) {
            lookupTableBody.innerHTML = EMPTY_HELP_STATE_HTML;
        }
        if (lookupCountBadge) {
            lookupCountBadge.textContent = 'Showing 0 Students';
        }
    }

    function triggerLookupSearch(query) {
        const cleanQuery = (query || '').trim();
        if (!cleanQuery) {
            resetLookupToEmptyState();
            return;
        }

        if (lookupTableBody) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.showStudentCredentialLookupRows(lookupTableBody);
            else if (window.SASkeleton) window.SASkeleton.showRows(lookupTableBody, 7, 'Searching student records', 5);
        }

        fetch('student_credential_settings.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ action: 'search_students', query: cleanQuery }).toString()
        })
        .then(res => res.json())
        .then(res => {
            if (lookupTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(lookupTableBody);
            else if (lookupTableBody && window.SASkeleton) window.SASkeleton.hideRows(lookupTableBody);
            if (res.status === 'success' && lookupTableBody) {
                renderLookupRows(res.data || []);
                if (lookupCountBadge) {
                    lookupCountBadge.textContent = 'Showing ' + (res.data || []).length + ' Students';
                }
            } else if (res.message && lookupTableBody) {
                lookupTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-danger">' + escapeHtml(res.message) + '</td></tr>';
            }
        })
        .catch(err => {
            console.error('Search error:', err);
            if (lookupTableBody) {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(lookupTableBody);
                else if (window.SASkeleton) window.SASkeleton.hideRows(lookupTableBody);
                lookupTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-danger">An error occurred while loading students. Please try again.</td></tr>';
            }
        });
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

            const printSlipUrl = (window.SAUrls ? window.SAUrls.appPath('print-credential-slips') : 'print-credential-slips') + `?student_id=${encodeURIComponent(stu.id)}`;

            html += `
                <tr>
                    <td>
                        <span class="badge bg-light text-dark font-monospace fw-bold px-2 py-1">${escapeHtml(stu.roll_no)}</span>
                    </td>
                    <td>
                        <strong class="text-dark">${escapeHtml(stu.name)}</strong>
                        ${stu.phone ? `<div class="text-secondary small" style="font-size: 0.75rem;">${escapeHtml(stu.phone)}</div>` : ''}
                        ${stu.email ? `<div class="text-muted small text-truncate" style="font-size: 0.75rem; max-width: 240px;" title="${escapeHtml(stu.email)}"><i class="ti ti-mail me-1"></i>${escapeHtml(stu.email)}</div>` : ''}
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
                            <a href="${printSlipUrl}"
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
        lookupInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(searchDebounceTimer);
                const val = this.value.trim();
                if (val.length > 0) {
                    triggerLookupSearch(val);
                } else {
                    resetLookupToEmptyState();
                }
            }
        });

        lookupInput.addEventListener('input', function () {
            clearTimeout(searchDebounceTimer);
            const val = this.value.trim();
            if (val.length === 0) {
                resetLookupToEmptyState();
            } else if (val.length < 4) {
                if (lookupTableBody) {
                    lookupTableBody.innerHTML = SHORT_HINT_STATE_HTML;
                }
                if (lookupCountBadge) {
                    lookupCountBadge.textContent = 'Showing 0 Students';
                }
            } else {
                searchDebounceTimer = setTimeout(() => {
                    triggerLookupSearch(val);
                }, 400);
            }
        });
    }

    const btnClearLookup = document.getElementById('btnClearLookup');
    if (btnClearLookup && lookupInput) {
        btnClearLookup.addEventListener('click', function () {
            lookupInput.value = '';
            lookupInput.focus();
            resetLookupToEmptyState();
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
            const defPrintUrl = (window.SAUrls ? window.SAUrls.appPath('print-credential-slips') : 'print-credential-slips') + `?student_id=${stu.id || ''}`;
            printBtn.href = data.print_url || defPrintUrl;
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

    // =========================================================================
    // 6. TAB STATE SYNCHRONIZATION & DEEP LINKING
    // =========================================================================
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');
    const hashParam = window.location.hash.replace('#', '').replace('-pane', '');
    const targetTab = tabParam || hashParam;
    if (targetTab) {
        const tabBtn = document.getElementById(`${targetTab}-tab`) || root.querySelector(`[data-bs-target="#${targetTab}-pane"]`);
        if (tabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
            const bTab = bootstrap.Tab.getInstance(tabBtn) || new bootstrap.Tab(tabBtn);
            bTab.show();
        }
    }

    const tabButtons = root.querySelectorAll('#scTabs button[data-bs-toggle="pill"]');
    tabButtons.forEach(btn => {
        btn.addEventListener('shown.bs.tab', function (e) {
            const target = e.target.getAttribute('data-bs-target') || '';
            const cleanName = target.replace('#', '').replace('-pane', '');
            if (cleanName && history.replaceState) {
                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('tab', cleanName);
                history.replaceState(null, '', currentUrl.toString());
            }
        });
    });
}

// Auto-run if DOM is already ready (SPA Ajax mount), or wait for DOMContentLoaded
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initStudentCredentials);
} else {
    initStudentCredentials();
}

// Export for SPA router re-evaluations
window.initStudentCredentials = initStudentCredentials;
