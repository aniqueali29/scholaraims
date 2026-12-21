<?php
/**
 * Admission Lifecycle & Multi-Admission Timeline Modal View Partial
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */
?>

<style nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : '' ?>">
    .btn-lifecycle-action {
        background-color: #ffffff;
        border: 1.5px solid #e2e8f0;
        color: #1e293b;
        min-height: 94px;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .btn-lifecycle-action i {
        color: #475569;
        transition: color 0.2s ease-in-out, transform 0.2s ease-in-out;
    }
    .btn-lifecycle-action:hover {
        background-color: #f8fafc;
        border-color: #94a3b8;
        color: #0f172a;
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
    }
    .btn-lifecycle-action:hover i {
        color: #0f172a;
        transform: scale(1.08);
    }
    .btn-lifecycle-action.active,
    .btn-lifecycle-action:active {
        background-color: #f1f5f9;
        border-color: #334155;
        color: #0f172a;
        box-shadow: inset 0 2px 4px rgba(15, 23, 42, 0.06);
    }
    .btn-lifecycle-action.active i {
        color: #0f172a;
    }
    .lifecycle-money-field {
        display: flex;
        align-items: stretch;
        height: 42px;
        border: 1px solid #dbe3ef;
        border-radius: 8px;
        overflow: hidden;
        background: #fff;
    }
    .lifecycle-money-field__prefix {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 50px;
        padding: 0 12px;
        border-right: 1px solid #dbe3ef;
        background: #f8fafc;
        color: #334155;
        font-weight: 500;
    }
    .lifecycle-money-field__value {
        flex: 1 1 auto;
        min-width: 0;
        display: flex;
        align-items: center;
        padding: 0 14px;
        color: #0f172a;
        font-weight: 500;
    }
</style>

<!-- Admission Lifecycle Management & Timeline Modal -->
<div class="modal fade" id="admissionLifecycleModal" tabindex="-1" aria-labelledby="admissionLifecycleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header modal-header-clean d-flex align-items-center justify-content-between px-4 py-3 bg-white border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center shadow-xs flex-shrink-0" style="width: 44px; height: 44px; font-size: 1.25rem;">
                        <i class="fas fa-user-clock text-primary"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="modal-title fw-bold text-dark mb-0" id="admissionLifecycleModalLabel" style="font-size: 1.15rem; letter-spacing: -0.01em;">Admission Lifecycle &amp; History</h5>
                        </div>
                        <div class="text-muted small mt-1 d-flex align-items-center gap-2">
                            <span id="lifecycleModalStudentName" class="fw-bold text-dark">Student Name</span>
                            <span class="text-secondary">&bull;</span>
                            <span id="lifecycleModalRollNo" class="badge-pro badge-pro-blue">Roll</span>
                        </div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3 ms-auto">
                    <span id="lifecycleModalStatusPill" class="badge rounded-pill px-3 py-1.5 fw-bold bg-success text-white shadow-xs">ACTIVE</span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <!-- Modal Nav Tabs -->
            <ul class="nav nav-tabs px-3 pt-2 bg-light border-bottom" id="lifecycleTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-semibold" id="tab-actions-btn" data-bs-toggle="tab" data-bs-target="#tab-actions" type="button" role="tab">
                        <i class="fas fa-tasks me-1 text-primary"></i> Lifecycle Actions
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold" id="tab-admissions-btn" data-bs-toggle="tab" data-bs-target="#tab-admissions" type="button" role="tab">
                        <i class="fas fa-stream me-1 text-info"></i> Admissions Timeline
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold" id="tab-history-btn" data-bs-toggle="tab" data-bs-target="#tab-history" type="button" role="tab">
                        <i class="fas fa-history me-1 text-secondary"></i> Status Audit Log
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold" id="tab-rolls-btn" data-bs-toggle="tab" data-bs-target="#tab-rolls" type="button" role="tab">
                        <i class="fas fa-id-badge me-1 text-warning"></i> Roll History
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold" id="tab-refunds-btn" data-bs-toggle="tab" data-bs-target="#tab-refunds" type="button" role="tab">
                        <i class="fas fa-hand-holding-usd me-1 text-success"></i> Refunds
                    </button>
                </li>
            </ul>

            <div class="modal-body p-4">
                <div class="tab-content" id="lifecycleTabContent">

                    <!-- TAB 1: LIFECYCLE ACTIONS -->
                    <div class="tab-pane fade show active" id="tab-actions" role="tabpanel">
                        <div id="lifecycleActionButtons" class="row g-3 mb-4">
                            <!-- Action buttons dynamically filtered based on current state -->
                        </div>

                        <!-- Action Form Container -->
                        <div id="lifecycleActionFormContainer" class="p-3 border rounded-3 bg-light d-none">
                            <h6 id="lifecycleActionFormTitle" class="fw-bold text-primary mb-3">Action Title</h6>
                            <form id="lifecycleActionForm">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                                <input type="hidden" name="student_id" id="lifecycleFormStudentId" value="">
                                <input type="hidden" name="admission_id" id="lifecycleFormAdmissionId" value="">
                                <input type="hidden" name="action" id="lifecycleFormAction" value="">

                                <div id="lifecycleFormFields" class="row g-3">
                                    <!-- Injected dynamically based on selected action -->
                                </div>

                                <div class="d-flex justify-content-end gap-2 mt-4 pt-2 border-top">
                                    <button type="button" class="btn btn-secondary rounded-pill px-4" id="cancelLifecycleActionBtn">Cancel</button>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4" id="submitLifecycleActionBtn">Confirm Action</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- TAB 2: ADMISSIONS TIMELINE -->
                    <div class="tab-pane fade" id="tab-admissions" role="tabpanel">
                        <div id="lifecycleAdmissionsTimeline" class="position-relative ps-4 py-2">
                            <!-- Populated via AJAX -->
                        </div>
                    </div>

                    <!-- TAB 3: STATUS AUDIT LOG -->
                    <div class="tab-pane fade" id="tab-history" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle" id="lifecycleHistoryTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Date / Time</th>
                                        <th>Action</th>
                                        <th>Transition</th>
                                        <th>Reason / Remarks</th>
                                        <th>Changed By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Populated via AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 4: ROLL HISTORY -->
                    <div class="tab-pane fade" id="tab-rolls" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle" id="lifecycleRollTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Effective Date</th>
                                        <th>Old Roll</th>
                                        <th>New Roll</th>
                                        <th>Change Type</th>
                                        <th>Reason</th>
                                        <th>Changed By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Populated via AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 5: REFUNDS -->
                    <div class="tab-pane fade" id="tab-refunds" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle" id="lifecycleRefundTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Refund Date</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Reference No</th>
                                        <th>Reason</th>
                                        <th>Recorded By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Populated via AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Dynamic Script for Lifecycle Modal Interactions -->
<script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
(function() {
    let currentLifecycleData = null;

    window.__admissionLifecycleState = window.__admissionLifecycleState || { data: null };
    window.setupAdmissionLifecycleActionForm = setupActionForm;

    function setLifecycleData(data) {
        currentLifecycleData = data;
        window.__admissionLifecycleState.data = data;
    }

    function getLifecycleData() {
        return window.__admissionLifecycleState?.data || currentLifecycleData || {};
    }

    function getLifecycleEndpoint() {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl('student_lifecycle_ajax.php');
        }
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl('student_lifecycle_ajax.php');
        }
        return 'student_lifecycle_ajax.php';
    }

    function previewTechnologyTransferRoll(formEl, force = false) {
        if (!formEl || formEl.elements['action']?.value !== 'transfer_technology') return;
        const techSelect = formEl.elements['new_technology_id'];
        const rollInput = formEl.elements['new_roll_number'];
        const admissionInput = formEl.elements['admission_id'];
        const csrfInput = formEl.elements['csrf_token'];
        if (!techSelect || !rollInput || !admissionInput || !csrfInput || !techSelect.value) return;
        if (!force && rollInput.value.trim() !== '' && rollInput.dataset.autoGenerated !== '1') return;

        const formData = new FormData();
        formData.append('action', 'preview_transfer_technology_roll');
        formData.append('csrf_token', csrfInput.value);
        formData.append('admission_id', admissionInput.value);
        formData.append('new_technology_id', techSelect.value);

        rollInput.placeholder = 'Generating...';
        rollInput.dataset.autoGenerated = '1';
        fetch(getLifecycleEndpoint(), { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success && data.roll_no) {
                    rollInput.value = data.roll_no;
                    rollInput.dataset.previewRoll = data.roll_no;
                    rollInput.dataset.autoGenerated = '1';
                    const packagePreview = formEl.querySelector('[data-package-preview]');
                    if (packagePreview) {
                        const difference = Number(data.package_difference_amount || 0);
                        const change = Array.isArray(data.package_changes) ? data.package_changes[0] : null;
                        const direction = difference > 0 ? 'Additional receivable' : (difference < 0 ? 'Unbilled reduction' : 'No package price change');
                        packagePreview.className = `alert py-2 mb-0 small ${difference > 0 ? 'alert-warning' : 'alert-info'}`;
                        packagePreview.innerHTML = `<i class="fas fa-file-invoice-dollar me-1"></i> ${escapeLifecycleHtml(direction)}: <strong>Rs. ${Math.abs(difference).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</strong>${change ? ` (${escapeLifecycleHtml(change.old_plan_name)} → ${escapeLifecycleHtml(change.new_plan_name)})` : ''}.`;
                    }
                    return;
                }
                rollInput.value = '';
                rollInput.dataset.previewRoll = '';
                rollInput.dataset.autoGenerated = '';
                rollInput.placeholder = 'Enter roll manually';
                if (typeof showToast === 'function') {
                    showToast(data.message || 'Unable to preview roll number for selected technology.', 'warning');
                }
            })
            .catch(() => {
                rollInput.placeholder = 'Enter roll manually';
                rollInput.dataset.autoGenerated = '';
                if (typeof showToast === 'function') showToast('Unable to preview transfer roll number.', 'warning');
            });
    }

    function previewShiftTransferRoll(formEl, force = false) {
        if (!formEl || formEl.elements['action']?.value !== 'transfer_shift') return;
        const shiftSelect = formEl.elements['new_shift'];
        const rollInput = formEl.elements['new_roll_number'];
        const admissionInput = formEl.elements['admission_id'];
        const csrfInput = formEl.elements['csrf_token'];
        if (!shiftSelect || !rollInput || !admissionInput || !csrfInput || !shiftSelect.value) return;
        if (!force && rollInput.value.trim() !== '' && rollInput.dataset.autoGenerated !== '1') return;

        const formData = new FormData();
        formData.append('action', 'preview_transfer_shift_roll');
        formData.append('csrf_token', csrfInput.value);
        formData.append('admission_id', admissionInput.value);
        formData.append('new_shift', shiftSelect.value);
        const requestedShift = shiftSelect.value;

        rollInput.placeholder = 'Generating...';
        rollInput.dataset.autoGenerated = '1';
        fetch(getLifecycleEndpoint(), { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (shiftSelect.value !== requestedShift || rollInput.dataset.autoGenerated !== '1') return;
                if (data.success && data.roll_no) {
                    rollInput.value = data.roll_no;
                    rollInput.dataset.previewRoll = data.roll_no;
                    rollInput.dataset.autoGenerated = '1';
                    return;
                }
                rollInput.value = '';
                rollInput.dataset.previewRoll = '';
                rollInput.dataset.autoGenerated = '';
                rollInput.placeholder = 'Enter roll manually';
                if (typeof showToast === 'function') showToast(data.message || 'Unable to preview roll number for selected shift.', 'warning');
            })
            .catch(() => {
                rollInput.placeholder = 'Enter roll manually';
                rollInput.dataset.autoGenerated = '';
                if (typeof showToast === 'function') showToast('Unable to preview shift-transfer roll number.', 'warning');
            });
    }

    function previewHistoricalReadmissionRoll(formEl) {
        if (!formEl || formEl.elements['action']?.value !== 'correct_history_and_readmit') return;
        const rollInput = formEl.elements['roll_preview'];
        const csrfInput = formEl.elements['csrf_token'];
        const requiredNames = ['academic_session_id', 'department_id', 'class_name', 'section', 'shift'];
        if (!rollInput || !csrfInput || requiredNames.some(name => !formEl.elements[name]?.value)) return;

        const requestIdentity = requiredNames.concat(['technology_id'])
            .map(name => String(formEl.elements[name]?.value || ''))
            .join('|');
        rollInput.dataset.previewRequest = requestIdentity;
        rollInput.value = '';
        rollInput.placeholder = 'Generating expected roll...';

        const formData = new FormData();
        formData.append('action', 'preview_historical_readmission_roll');
        formData.append('csrf_token', csrfInput.value);
        requiredNames.concat(['technology_id']).forEach(name => formData.append(name, formEl.elements[name]?.value || ''));
        fetch(getLifecycleEndpoint(), { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (rollInput.dataset.previewRequest !== requestIdentity) return;
                if (data.success && data.roll_no) {
                    rollInput.value = data.roll_no;
                    rollInput.placeholder = '';
                    return;
                }
                rollInput.placeholder = 'Preview unavailable';
                if (typeof showToast === 'function') showToast(data.message || 'Unable to preview the readmission roll number.', 'warning');
            })
            .catch(() => {
                if (rollInput.dataset.previewRequest !== requestIdentity) return;
                rollInput.placeholder = 'Preview unavailable';
                if (typeof showToast === 'function') showToast('Unable to preview the readmission roll number.', 'warning');
            });
    }

    window.openLifecycleModal = function(studentId, studentName) {
        const modalEl = document.getElementById('admissionLifecycleModal');
        if (!modalEl) return;

        document.getElementById('lifecycleModalStudentName').textContent = studentName || 'Student';
        document.getElementById('lifecycleModalRollNo').textContent = 'Loading...';
        const pill = document.getElementById('lifecycleModalStatusPill');
        if (pill) {
            pill.textContent = '...';
            pill.className = 'badge rounded-pill px-3 py-1.5 fw-bold bg-light text-secondary border shadow-xs';
        }

        // Reset forms and tabs
        const formContainer = document.getElementById('lifecycleActionFormContainer');
        if (formContainer) formContainer.classList.add('d-none');
        const tabBtn = document.getElementById('tab-actions-btn');
        if (tabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
            bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else if (typeof $ !== 'undefined' && $.fn.modal) {
            $(modalEl).modal('show');
        }
        const modalBody = modalEl.querySelector('.modal-body');
        if (window.SAStudentModalLoaders) window.SAStudentModalLoaders.showLifecycle(modalBody);
        else if (window.SASkeleton) window.SASkeleton.show(modalBody, 'details', 'Loading admission lifecycle');

        // Fetch data
        const targetUrl = getLifecycleEndpoint() + `?action=get_admission_details&student_id=${encodeURIComponent(studentId)}`;
        fetch(targetUrl)
            .then(res => res.json())
            .then(data => {
                if (!data.success) {
                    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getInstance(modalEl)?.hide();
                    else if (typeof $ !== 'undefined' && $.fn.modal) $(modalEl).modal('hide');
                    if (typeof showToast === 'function') showToast(data.message || 'Error loading admission details', 'error');
                    return;
                }
                setLifecycleData(data);
                renderLifecycleModal(data);
            })
            .catch(err => {
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getInstance(modalEl)?.hide();
                else if (typeof $ !== 'undefined' && $.fn.modal) $(modalEl).modal('hide');
                console.error(err);
                if (typeof showToast === 'function') showToast('Failed to load admission details', 'error');
            })
            .finally(() => {
                if (window.SAStudentModalLoaders) window.SAStudentModalLoaders.hide(modalBody);
                else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
            });
    };

    // Prevent duplicate event binding on repeated SPA navigations
    if (!window.admissionLifecycleHandlersBound) {
        window.admissionLifecycleHandlersBound = true;

        // Handle Action Button Selection
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.js-lifecycle-act-btn');
            if (!btn) return;
            document.querySelectorAll('.js-lifecycle-act-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            const actId = btn.dataset.action;
            window.setupAdmissionLifecycleActionForm(actId);
        });

        // Handle Cancel Action Button
        document.addEventListener('click', function(e) {
            if (e.target && (e.target.id === 'cancelLifecycleActionBtn' || e.target.closest('#cancelLifecycleActionBtn'))) {
                const formContainer = document.getElementById('lifecycleActionFormContainer');
                if (formContainer) formContainer.classList.add('d-none');
                document.querySelectorAll('.js-lifecycle-act-btn').forEach(b => b.classList.remove('active'));
            }
        });

        document.addEventListener('change', function(e) {
            if (!e.target || !['new_technology_id', 'new_shift'].includes(e.target.name)) return;
            const formEl = e.target.closest('#lifecycleActionForm');
            if (!formEl) return;
            if (e.target.name === 'new_technology_id') previewTechnologyTransferRoll(formEl, true);
            else previewShiftTransferRoll(formEl, true);
        });

        document.addEventListener('input', function(e) {
            if (!e.target || e.target.name !== 'new_roll_number') return;
            const previewRoll = e.target.dataset.previewRoll || '';
            e.target.dataset.autoGenerated = (previewRoll !== '' && e.target.value === previewRoll) ? '1' : '';
        });

        document.addEventListener('click', function(e) {
            const editFeeBtn = e.target.closest('.js-edit-transfer-fee');
            if (!editFeeBtn) return;
            e.preventDefault();

            const formEl = editFeeBtn.closest('#lifecycleActionForm');
            const transferType = editFeeBtn.dataset.transferType || '';
            const admissionId = formEl?.elements['admission_id']?.value || '';
            const csrfToken = formEl?.elements['csrf_token']?.value || '';
            if (!formEl || !admissionId || !transferType || !csrfToken) {
                if (typeof showToast === 'function') showToast('Unable to request fee-edit verification.', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'request_transfer_fee_override_otp');
            formData.append('csrf_token', csrfToken);
            formData.append('admission_id', admissionId);
            formData.append('transfer_type', transferType);
            editFeeBtn.disabled = true;
            editFeeBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Sending...';

            fetch(getLifecycleEndpoint(), { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Unable to send verification code.');
                    const panel = formEl.querySelector(`.js-transfer-fee-edit[data-transfer-type="${transferType}"]`);
                    const feeInput = panel?.querySelector('[name="transfer_fee"]');
                    const otpInput = panel?.querySelector('[name="fee_override_otp"]');
                    if (panel) panel.classList.remove('d-none');
                    if (feeInput) feeInput.disabled = false;
                    if (otpInput) {
                        otpInput.disabled = false;
                        otpInput.focus();
                    }
                    editFeeBtn.classList.add('d-none');
                    if (typeof showToast === 'function') showToast(data.message || 'Verification code sent.', 'success');
                })
                .catch(err => {
                    editFeeBtn.disabled = false;
                    editFeeBtn.innerHTML = '<i class="fas fa-pen me-1"></i> Edit';
                    if (typeof showToast === 'function') showToast(err.message || 'Unable to request fee-edit verification.', 'error');
                });
        });

        document.addEventListener('click', function(e) {
            const cancelTransferBtn = e.target.closest('.js-cancel-pending-transfer');
            if (!cancelTransferBtn) return;
            e.preventDefault();

            const requestId = cancelTransferBtn.dataset.requestId || '';
            if (!requestId || typeof smartPrompt !== 'function') {
                if (typeof showToast === 'function') showToast('Unable to open the transfer cancellation form.', 'error');
                return;
            }

            smartPrompt(
                'Cancel Transfer Request',
                'Enter the reason for cancelling this unpaid transfer. The voucher and full audit history will be preserved.',
                '',
                function(reason) {
                    reason = String(reason || '').trim();
                    if (reason.length < 5) {
                        if (typeof showToast === 'function') showToast('Enter a cancellation reason of at least 5 characters.', 'warning');
                        return;
                    }

                    const formEl = document.getElementById('lifecycleActionForm');
                    const csrfToken = formEl?.elements['csrf_token']?.value || '';
                    const formData = new FormData();
                    formData.append('action', 'cancel_pending_transfer');
                    formData.append('csrf_token', csrfToken);
                    formData.append('request_id', requestId);
                    formData.append('reason', reason);
                    cancelTransferBtn.disabled = true;

                    fetch(getLifecycleEndpoint(), { method: 'POST', body: formData })
                        .then(res => res.json())
                        .then(data => {
                            if (!data.success) {
                                throw new Error(data.message || 'Transfer request could not be cancelled.');
                            }
                            if (typeof showToast === 'function') showToast(data.message, 'success');
                            const sid = document.getElementById('lifecycleFormStudentId')?.value;
                            const sname = document.getElementById('lifecycleModalStudentName')?.textContent;
                            if (sid) window.openLifecycleModal(sid, sname);
                            if (typeof window.filterStudents === 'function') window.filterStudents(1);
                        })
                        .catch(err => {
                            if (typeof showToast === 'function') showToast(err.message || 'Unable to cancel transfer request.', 'error');
                        })
                        .finally(() => { cancelTransferBtn.disabled = false; });
                }
            );
        });

        // Submit Lifecycle Form via delegated listener on document
        let isLifecycleSubmitting = false;

        document.addEventListener('submit', function(e) {
            if (!e.target || e.target.id !== 'lifecycleActionForm') return;
            e.preventDefault();

            if (isLifecycleSubmitting) {
                return;
            }
            isLifecycleSubmitting = true;

            const formEl = e.target;
            const submitBtn = document.getElementById('submitLifecycleActionBtn');
            const cancelBtn = document.getElementById('cancelLifecycleActionBtn');
            const origSubmitHtml = submitBtn ? submitBtn.innerHTML : 'Confirm Action';

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
            }
            const actionVal = formEl.elements['action']?.value;
            if (actionVal === 'transfer_shift') {
                const lifecycleData = getLifecycleData();
                if (lifecycleData?.pending_shift_transfer) {
                    if (typeof showToast === 'function') showToast('A shift transfer is already pending payment for this student.', 'warning');
                    isLifecycleSubmitting = false;
                    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origSubmitHtml; }
                    if (cancelBtn) { cancelBtn.disabled = false; }
                    setupActionForm('transfer_shift_pending');
                    return;
                }
                const newShift = formEl.elements['new_shift']?.value;
                const curShift = lifecycleData?.current_admission?.shift;
                if (newShift && curShift && normalizeLifecycleShift(newShift) === normalizeLifecycleShift(curShift)) {
                    if (typeof showToast === 'function') showToast('Please select a different shift than current shift.', 'warning');
                    isLifecycleSubmitting = false;
                    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origSubmitHtml; }
                    if (cancelBtn) { cancelBtn.disabled = false; }
                    return;
                }
            }
            if (actionVal === 'transfer_technology') {
                const lifecycleData = getLifecycleData();
                if (lifecycleData?.pending_technology_transfer) {
                    if (typeof showToast === 'function') showToast('A technology transfer is already pending payment for this student.', 'warning');
                    isLifecycleSubmitting = false;
                    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origSubmitHtml; }
                    if (cancelBtn) { cancelBtn.disabled = false; }
                    setupActionForm('transfer_tech_pending');
                    return;
                }
                const newTechId = formEl.elements['new_technology_id']?.value;
                const curTechId = lifecycleData?.current_admission?.technology_id;
                if (newTechId && curTechId && String(newTechId) === String(curTechId)) {
                    if (typeof showToast === 'function') showToast('Please select a different technology than current technology.', 'warning');
                    isLifecycleSubmitting = false;
                    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origSubmitHtml; }
                    if (cancelBtn) { cancelBtn.disabled = false; }
                    return;
                }
            }
            if (actionVal === 'transfer_previous_admission_credit') {
                const sourceSelect = formEl.elements['source_invoice_id'];
                const available = Number(sourceSelect?.selectedOptions?.[0]?.dataset?.credit || 0);
                const allocated = Array.from(formEl.querySelectorAll('[name="allocation_amounts[]"]'))
                    .reduce((sum, input) => sum + Number(input.value || 0), 0);
                if (available <= 0 || Math.abs(available - allocated) > 0.009) {
                    if (typeof showToast === 'function') showToast('Allocate the complete historical credit before confirming.', 'warning');
                    isLifecycleSubmitting = false;
                    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origSubmitHtml; }
                    if (cancelBtn) { cancelBtn.disabled = false; }
                    return;
                }
            }

            const formData = new FormData(formEl);
            const targetUrl = getLifecycleEndpoint();

            fetch(targetUrl, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                isLifecycleSubmitting = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origSubmitHtml;
                }
                if (cancelBtn) {
                    cancelBtn.disabled = false;
                }

                if (data.success) {
                    if (typeof showToast === 'function') showToast(data.message || 'Action completed successfully', 'success');

                    // If a transfer fee voucher was generated, prompt to print
                    if (data.voucher_created && data.voucher_print_url) {
                        if (typeof smartConfirm === 'function') {
                            smartConfirm(
                                'Fee Voucher Generated',
                                'A transfer fee voucher has been generated for this student. Would you like to print it now?',
                                function() {
                                    window.open(data.voucher_print_url, '_blank', 'noopener,noreferrer');
                                },
                                { confirmLabel: 'Print Voucher', cancelLabel: 'Not Now' }
                            );
                        } else {
                            window.open(data.voucher_print_url, '_blank', 'noopener,noreferrer');
                        }

                        const lifecycleData = { ...getLifecycleData() };
                        const pending = {
                            id: data.request_id,
                            invoice_id: data.invoice_id,
                            consumer_number: data.consumer_number,
                            voucher_print_url: data.voucher_print_url,
                            total_amount: data.voucher_total ?? data.administrative_fee ?? 0,
                            paid_amount: 0,
                            status: 'pending',
                            invoice_status: 'unpaid',
                            reason: String(formData.get('reason') || ''),
                        };
                        if (actionVal === 'transfer_technology') {
                            const selectedTechnology = formEl.elements['new_technology_id']?.selectedOptions?.[0];
                            pending.old_technology_name = lifecycleData.current_admission?.technology_name || '-';
                            pending.new_technology_name = selectedTechnology?.textContent?.trim() || '-';
                            lifecycleData.pending_technology_transfer = pending;
                        } else if (actionVal === 'transfer_shift') {
                            pending.old_shift = lifecycleData.current_admission?.shift || '-';
                            pending.new_shift = String(formData.get('new_shift') || '-');
                            lifecycleData.pending_shift_transfer = pending;
                        }
                        setLifecycleData(lifecycleData);
                        renderLifecycleModal(lifecycleData);
                    }

                    // Completed non-voucher actions need fresh server state. A newly
                    // created voucher is rendered above without navigation or refetch.
                    const sid = document.getElementById('lifecycleFormStudentId')?.value;
                    const sname = document.getElementById('lifecycleModalStudentName')?.textContent;
                    if (sid && !data.voucher_created) {
                        window.openLifecycleModal(sid, sname);
                    }
                    // A voucher leaves the transfer pending, so the student grid has not
                    // changed. Refreshing it here can trigger SPA fallback navigation and
                    // destroy the new voucher actions before the user can print them.
                    if (!data.voucher_created) {
                        if (typeof window.filterStudents === 'function') {
                            window.filterStudents(1);
                        } else if (typeof loadStudentsList === 'function') {
                            loadStudentsList();
                        }
                    }
                } else {
                    if (typeof showToast === 'function') showToast(data.message || 'Action failed', 'error');
                }
            })
            .catch(err => {
                isLifecycleSubmitting = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origSubmitHtml;
                }
                if (cancelBtn) {
                    cancelBtn.disabled = false;
                }
                console.error(err);
                if (typeof showToast === 'function') showToast('Network or server error during action execution', 'error');
            });
        });
    }

    function renderLifecycleModal(data) {
        const cur = data.current_admission || {};
        const status = (cur.status || 'active').toLowerCase();
        const effectiveStatus = (data.pending_shift_transfer || data.pending_technology_transfer) ? 'pending_transfer' : status;

        document.getElementById('lifecycleModalRollNo').textContent = cur.roll_number || 'No Roll';
        const pill = document.getElementById('lifecycleModalStatusPill');
        pill.textContent = getStatusLabel(effectiveStatus);
        pill.className = 'badge rounded-pill px-3 py-1.5 fw-bold shadow-xs ' + getStatusBadgeClass(effectiveStatus);

        document.getElementById('lifecycleFormStudentId').value = data.student_id;
        document.getElementById('lifecycleFormAdmissionId').value = cur.id || '';

        renderActionButtons(status, cur);
        renderAdmissionsTimeline(data.admissions || []);
        renderStatusHistory(data.status_history || []);
        renderRollHistory(data.roll_history || []);
        renderRefunds(data.refunds || []);

        if (data.pending_shift_transfer || data.pending_technology_transfer) {
            const pendingAction = data.pending_technology_transfer ? 'transfer_tech_pending' : 'transfer_shift_pending';
            const pendingBtn = document.querySelector(`.js-lifecycle-act-btn[data-action="${pendingAction}"]`);
            document.querySelectorAll('.js-lifecycle-act-btn').forEach(b => b.classList.remove('active'));
            if (pendingBtn) {
                pendingBtn.classList.add('active');
            }
            setupActionForm(pendingAction);
        } else {
            const activeAction = document.querySelector('.js-lifecycle-act-btn.active')?.dataset.action || '';
            if (activeAction === 'transfer_shift_pending' || activeAction === 'transfer_tech_pending') {
                const formContainer = document.getElementById('lifecycleActionFormContainer');
                if (formContainer) formContainer.classList.add('d-none');
            }
        }
    }

    function getStatusBadgeClass(status) {
        switch(status) {
            case 'pending_transfer': return 'bg-warning text-dark';
            case 'pending_payment': return 'bg-warning text-dark';
            case 'pending_confirmation': return 'bg-warning text-dark';
            case 'active': return 'bg-success text-white';
            case 'frozen': return 'bg-info text-white';
            case 'cancelled': return 'bg-danger text-white';
            case 'dropped_out': return 'bg-warning text-dark';
            case 'completed': return 'bg-dark text-white';
            case 'transferred': return 'bg-primary text-white';
            case 're_admitted': return 'bg-info text-white';
            default: return 'bg-secondary text-white';
        }
    }

    function getStatusLabel(status) {
        switch(status) {
            case 'pending_transfer': return 'PENDING TRANSFER';
            case 'pending_payment': return 'PENDING PAYMENT';
            case 'pending_confirmation': return 'PENDING CONFIRMATION';
            case 'dropped_out': return 'DROPPED OUT';
            case 're_admitted': return 'RE-ADMITTED';
            default: return String(status || 'active').replace(/_/g, ' ').toUpperCase();
        }
    }

    function renderActionButtons(status, cur) {
        const container = document.getElementById('lifecycleActionButtons');
        container.innerHTML = '';

        const actions = [];
        const lifecycleData = getLifecycleData();
        const hasPendingShift = !!lifecycleData?.pending_shift_transfer;
        const hasPendingTech = !!lifecycleData?.pending_technology_transfer;

        if (status === 'active') {
            actions.push({ id: 'freeze', label: 'Freeze Admission', icon: 'fa-snowflake' });
            actions.push({ id: 'cancel', label: 'Cancel Admission', icon: 'fa-times-circle' });
            actions.push({ id: 'dropout', label: 'Record Dropout', icon: 'fa-user-minus' });
            actions.push(hasPendingTech
                ? { id: 'transfer_tech_pending', label: 'Pending Technology', icon: 'fa-receipt' }
                : { id: 'transfer_tech', label: 'Transfer Technology', icon: 'fa-exchange-alt' });
            if (hasPendingShift) {
                actions.push({ id: 'transfer_shift_pending', label: 'Pending Transfer', icon: 'fa-receipt' });
            } else {
                actions.push({ id: 'transfer_shift', label: 'Transfer Shift', icon: 'fa-clock' });
            }
            if ((cur.admission_type || '') === 'direct_2nd_year') {
                actions.push({ id: 'direct_to_regular', label: 'Direct -> Regular', icon: 'fa-arrow-right' });
            }
            if (<?= checkPermission('roll_correction') && checkPermission('admission_lifecycle') ? 'true' : 'false' ?>) actions.push({ id: 'change_roll', label: 'Change Roll No', icon: 'fa-edit' });
            actions.push({ id: 'complete', label: 'Complete Admission', icon: 'fa-graduation-cap' });
            actions.push({ id: 'refund', label: 'Issue Refund', icon: 'fa-hand-holding-usd' });
        } else if (status === 'pending_confirmation') {
            if (<?= checkPermission('roll_correction') && checkPermission('admission_lifecycle') ? 'true' : 'false' ?>) actions.push({ id: 'change_roll', label: 'Change Roll No', icon: 'fa-edit' });
        } else if (status === 'frozen') {
            actions.push({ id: 'resume', label: 'Resume Admission', icon: 'fa-play' });
            actions.push({ id: 'cancel', label: 'Cancel Admission', icon: 'fa-times-circle' });
            actions.push({ id: 'dropout', label: 'Record Dropout', icon: 'fa-user-minus' });
            actions.push({ id: 'refund', label: 'Issue Refund', icon: 'fa-hand-holding-usd' });
        } else if (status === 'dropped_out') {
            actions.push({ id: 'rejoin', label: 'Rejoin Study', icon: 'fa-redo' });
            actions.push({ id: 'readmit', label: 'Re-Admit (New Session)', icon: 'fa-user-plus' });
            actions.push({ id: 'refund', label: 'Issue Refund', icon: 'fa-hand-holding-usd' });
        } else if (status === 'cancelled') {
            actions.push({ id: 'reinstate', label: 'Super Admin Reinstatement', icon: 'fa-shield-alt' });
            actions.push({ id: 'readmit', label: 'Re-Admit (New Session)', icon: 'fa-user-plus' });
            actions.push({ id: 'refund', label: 'Issue Refund', icon: 'fa-hand-holding-usd' });
        } else {
            actions.push({ id: 'readmit', label: 'Re-Admit (New Session)', icon: 'fa-user-plus' });
            actions.push({ id: 'refund', label: 'Issue Refund', icon: 'fa-hand-holding-usd' });
        }

        if (lifecycleData?.can_correct_history && (lifecycleData.admissions || []).length > 1) {
            actions.push({ id: 'correct_history_readmit', label: 'Correct History & Re-Admit', icon: 'fa-code-branch' });
        }
        if ((lifecycleData?.admission_credit?.source_invoices || []).length > 0 && (lifecycleData?.admission_credit?.target_invoices || []).length > 0) {
            actions.push({ id: 'transfer_admission_credit', label: 'Apply Previous Admission Credit', icon: 'fa-coins' });
        }

        actions.forEach(act => {
            const col = document.createElement('div');
            col.className = 'col-sm-6 col-md-4 col-lg-3';
            col.innerHTML = `
                <button type="button" class="btn btn-lifecycle-action w-100 py-3 d-flex flex-column align-items-center justify-content-center rounded-3 js-lifecycle-act-btn" data-action="${act.id}">
                    <i class="fas ${act.icon} fa-2x mb-2"></i>
                    <span class="fw-semibold">${act.label}</span>
                </button>
            `;
            container.appendChild(col);
        });
    }

    function setupActionForm(actId) {
        const formContainer = document.getElementById('lifecycleActionFormContainer');
        const formTitle = document.getElementById('lifecycleActionFormTitle');
        const fields = document.getElementById('lifecycleFormFields');
        const actionInput = document.getElementById('lifecycleFormAction');
        const submitBtn = document.getElementById('submitLifecycleActionBtn');
        const today = new Date().toISOString().split('T')[0];

        formContainer.classList.remove('d-none');
        fields.innerHTML = '';
        if (submitBtn) {
            submitBtn.classList.remove('d-none');
        }

        if (actId === 'freeze') {
            formTitle.textContent = 'Freeze Admission';
            actionInput.value = 'freeze_admission';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Expected Resume Date (Optional)</label>
                    <input type="date" name="expected_resume_date" class="form-control">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Fee Treatment *</label>
                    <select name="fee_treatment" class="form-select">
                        <option value="pause_future_billing" selected>Pause Future Billing (Recommended)</option>
                        <option value="continue_billing">Continue Scheduled Invoicing</option>
                        <option value="manual_review">Manual Review per Month</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason *</label>
                    <input type="text" name="reason" class="form-control" placeholder="e.g. Medical, Financial, Domestic" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2" placeholder="Additional freeze policy notes..."></textarea>
                </div>
            `;
        } else if (actId === 'resume') {
            formTitle.textContent = 'Resume Admission';
            actionInput.value = 'resume_admission';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Resume Date *</label>
                    <input type="date" name="resume_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Resumed studies" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2" placeholder="Academic / fee clearance confirmation..."></textarea>
                </div>
            `;
        } else if (actId === 'cancel') {
            formTitle.textContent = 'Cancel Admission (Irreversible without Super Admin Override)';
            actionInput.value = 'cancel_admission';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Cancellation Date *</label>
                    <input type="date" name="cancellation_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Mandatory Reason *</label>
                    <input type="text" name="cancellation_reason" class="form-control" placeholder="Reason for cancellation" required>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="toggleRefundFields">
                        <label class="form-check-label fw-semibold" for="toggleRefundFields">Issue Admission Fee Refund on Cancellation</label>
                    </div>
                </div>
                <div id="cancelRefundFields" class="row g-3 d-none">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Refund Amount (Rs.)</label>
                        <input type="number" step="0.01" name="refund_amount" class="form-control" placeholder="0.00">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Refund Method</label>
                        <select name="refund_method" class="form-select">
                            <option value="cheque">Cheque</option>
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Reference / Cheque No</label>
                        <input type="text" name="refund_reference_no" class="form-control" placeholder="CHQ-12345">
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2"></textarea>
                </div>
            `;

            setTimeout(() => {
                const tog = document.getElementById('toggleRefundFields');
                const rf = document.getElementById('cancelRefundFields');
                if (tog && rf) {
                    tog.addEventListener('change', () => rf.classList.toggle('d-none', !tog.checked));
                }
            }, 50);
        } else if (actId === 'reinstate') {
            formTitle.textContent = 'Administrative Reinstatement (Super Admin Only)';
            actionInput.value = 'administrative_reinstate';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold text-danger">Mandatory Super Admin Justification (min 10 chars) *</label>
                    <textarea name="justification" class="form-control" rows="3" placeholder="Provide full justification for rescinding the cancellation..." required minlength="10"></textarea>
                </div>
            `;
        } else if (actId === 'dropout') {
            formTitle.textContent = 'Record Student Dropout';
            actionInput.value = 'dropout_admission';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Dropout Reason *</label>
                    <input type="text" name="reason" class="form-control" placeholder="Left Institute / Personal / Employment" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2"></textarea>
                </div>
            `;
        } else if (actId === 'rejoin') {
            formTitle.textContent = 'Rejoin Same Admission';
            actionInput.value = 'rejoin_admission';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Student Rejoined Study" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2"></textarea>
                </div>
            `;
        } else if (actId === 'transfer_tech' || actId === 'transfer_tech_pending') {
            const lifecycleData = getLifecycleData();
            const pendingTech = lifecycleData?.pending_technology_transfer || null;
            formTitle.textContent = pendingTech ? 'Technology Transfer Pending' : 'Transfer Technology (Same Intake)';
            actionInput.value = pendingTech ? '' : 'transfer_technology';
            if (pendingTech) {
                if (submitBtn) {
                    submitBtn.classList.add('d-none');
                }
                const amount = parseFloat(pendingTech.total_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const paid = parseFloat(pendingTech.paid_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const invoiceStatus = String(pendingTech.invoice_status || pendingTech.status || 'pending').toLowerCase();
                const invoiceBadge = invoiceStatus === 'paid' ? 'text-bg-success' : (invoiceStatus === 'partial' ? 'text-bg-warning' : 'text-bg-danger');
                const collectRef = pendingTech.consumer_number || pendingTech.invoice_id || '';
                const collectUrl = collectRef ? `admission_collect_fees.php?ref=${encodeURIComponent(collectRef)}` : 'admission_collect_fees.php';
                fields.innerHTML = `
                    <div class="col-12">
                        <div class="alert alert-warning border-0 rounded-3 mb-0">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <div>
                                    <div class="fw-bold text-dark mb-1">Technology transfer is pending payment</div>
                                    <div class="small text-muted">
                                        ${escapeLifecycleHtml(pendingTech.old_technology_name || '-')} to ${escapeLifecycleHtml(pendingTech.new_technology_name || '-')}
                                        &bull; Voucher ${escapeLifecycleHtml(pendingTech.consumer_number || String(pendingTech.invoice_id || '-'))}
                                        &bull; Rs. ${amount} billed, Rs. ${paid} paid
                                        <span class="badge rounded-pill ${invoiceBadge} ms-1">${escapeLifecycleHtml(invoiceStatus.toUpperCase())}</span>
                                    </div>
                                    <div class="small text-muted mt-1">${escapeLifecycleHtml(pendingTech.reason || 'Technology Transfer Request')}</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    ${pendingTech.voucher_print_url ? `<a class="btn btn-outline-primary rounded-pill px-4" href="${escapeLifecycleHtml(pendingTech.voucher_print_url)}" target="_blank" rel="noopener"><i class="fas fa-print me-1"></i> Print Voucher</a>` : ''}
                                    <a class="btn btn-primary rounded-pill px-4" href="${escapeLifecycleHtml(collectUrl)}" data-module="${escapeLifecycleHtml(collectUrl)}"><i class="fas fa-cash-register me-1"></i> Collect Fee</a>
                                    ${parseFloat(pendingTech.paid_amount || 0) <= 0 ? `<button type="button" class="btn btn-outline-danger rounded-pill px-4 js-cancel-pending-transfer" data-request-id="${escapeLifecycleHtml(String(pendingTech.id || ''))}"><i class="fas fa-times-circle me-1"></i> Cancel Transfer Request</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                return;
            }
            const curTechId = lifecycleData?.current_admission?.technology_id;
            const techOptions = (lifecycleData?.technologies || []).map(t => {
                const isCurrent = (curTechId !== undefined && curTechId !== null && String(t.id) === String(curTechId));
                return `<option value="${t.id}" ${isCurrent ? 'disabled' : ''}>${escapeLifecycleHtml(t.name)} (${escapeLifecycleHtml(t.code || 'GEN')})${isCurrent ? ' - Current Technology' : ''}</option>`;
            }).join('');
            const techFee = lifecycleData?.transfer_fees?.technology_transfer_fee !== undefined
                ? parseFloat(lifecycleData.transfer_fees.technology_transfer_fee)
                : 0.00;
            const technologyDueDate = lifecycleData?.due_date_defaults?.technology_transfer_due_date || today;
            const feeOverrideAvailable = !!lifecycleData?.fee_override?.available;
            const feeOverrideEmail = lifecycleData?.fee_override?.otp_email || '';

            const feeHtml = `
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <label class="form-label fw-semibold mb-0">Technology Transfer Fee</label>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 js-edit-transfer-fee" data-transfer-type="technology" ${feeOverrideAvailable ? '' : 'disabled'}><i class="fas fa-pen me-1"></i> Edit</button>
                    </div>
                    <div class="lifecycle-money-field" aria-label="Technology Transfer Fee Rs. ${techFee.toFixed(2)}">
                        <span class="lifecycle-money-field__prefix">Rs.</span>
                        <span class="lifecycle-money-field__value">${techFee.toFixed(2)}</span>
                    </div>
                    <div class="form-text small text-muted">${feeOverrideAvailable ? `Editing requires a code sent to ${escapeLifecycleHtml(feeOverrideEmail)}.` : 'Registered license email is unavailable.'}</div>
                    <div class="js-transfer-fee-edit d-none mt-2" data-transfer-type="technology">
                        <div class="input-group mb-2">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" name="transfer_fee" class="form-control" min="0" max="99999999.99" step="0.01" value="${techFee.toFixed(2)}" disabled required>
                        </div>
                        <input type="text" name="fee_override_otp" class="form-control" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="Enter 6-digit verification code" disabled required>
                    </div>
                </div>
            `;

            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Target Technology *</label>
                    <select name="new_technology_id" class="form-select" required>
                        <option value="">-- Select Technology --</option>
                        ${techOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Roll Number</label>
                    <input type="text" name="new_roll_number" class="form-control" placeholder="Select technology to auto-generate">
                </div>
                ${feeHtml}
                <div class="col-12">
                    <div class="alert alert-light border py-2 mb-0 small" data-package-preview><i class="fas fa-file-invoice-dollar me-1"></i> Select the target technology to calculate its fee-package difference.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Voucher Due Date *</label>
                    <input type="date" name="due_date" class="form-control" value="${escapeLifecycleHtml(technologyDueDate)}" required>
                    <div class="form-text">Default from Finance Settings; editable for this voucher.</div>
                </div>
                <div class="col-12">
                    <div class="alert alert-info py-2 mb-0 small"><i class="fas fa-info-circle me-1"></i> The technology and roll number change automatically when the voucher is fully paid. The payment date becomes the official effective date.</div>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Technology Transfer Request" required>
                </div>
            `;
            const transferForm = document.getElementById('lifecycleActionForm');
            setTimeout(() => previewTechnologyTransferRoll(transferForm, false), 0);
        } else if (actId === 'transfer_shift' || actId === 'transfer_shift_pending') {
            const lifecycleData = getLifecycleData();
            const pendingShift = lifecycleData?.pending_shift_transfer || null;
            formTitle.textContent = pendingShift ? 'Shift Transfer Pending' : 'Transfer Shift (Morning <-> Evening)';
            actionInput.value = pendingShift ? '' : 'transfer_shift';
            if (pendingShift) {
                if (submitBtn) {
                    submitBtn.classList.add('d-none');
                }
                const amount = parseFloat(pendingShift.total_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const paid = parseFloat(pendingShift.paid_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const invoiceStatus = String(pendingShift.invoice_status || pendingShift.status || 'pending').toLowerCase();
                const invoiceBadge = invoiceStatus === 'paid' ? 'text-bg-success' : (invoiceStatus === 'partial' ? 'text-bg-warning' : 'text-bg-danger');
                const collectRef = pendingShift.consumer_number || pendingShift.invoice_id || '';
                const collectUrl = collectRef ? `admission_collect_fees.php?ref=${encodeURIComponent(collectRef)}` : 'admission_collect_fees.php';
                fields.innerHTML = `
                    <div class="col-12">
                        <div class="alert alert-warning border-0 rounded-3 mb-0">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <div>
                                    <div class="fw-bold text-dark mb-1">Shift transfer is pending payment</div>
                                    <div class="small text-muted">
                                        ${escapeLifecycleHtml(pendingShift.old_shift || '-')} to ${escapeLifecycleHtml(pendingShift.new_shift || '-')}
                                        &bull; Voucher ${escapeLifecycleHtml(pendingShift.consumer_number || String(pendingShift.invoice_id || '-'))}
                                        &bull; Rs. ${amount} billed, Rs. ${paid} paid
                                        <span class="badge rounded-pill ${invoiceBadge} ms-1">${escapeLifecycleHtml(invoiceStatus.toUpperCase())}</span>
                                    </div>
                                    <div class="small text-muted mt-1">${escapeLifecycleHtml(pendingShift.reason || 'Shift Transfer Request')}</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    ${pendingShift.voucher_print_url ? `<a class="btn btn-outline-primary rounded-pill px-4" href="${escapeLifecycleHtml(pendingShift.voucher_print_url)}" target="_blank" rel="noopener"><i class="fas fa-print me-1"></i> Print Voucher</a>` : ''}
                                    <a class="btn btn-primary rounded-pill px-4" href="${escapeLifecycleHtml(collectUrl)}" data-module="${escapeLifecycleHtml(collectUrl)}"><i class="fas fa-cash-register me-1"></i> Collect Fee</a>
                                    ${parseFloat(pendingShift.paid_amount || 0) <= 0 ? `<button type="button" class="btn btn-outline-danger rounded-pill px-4 js-cancel-pending-transfer" data-request-id="${escapeLifecycleHtml(String(pendingShift.id || ''))}"><i class="fas fa-times-circle me-1"></i> Cancel Transfer Request</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                return;
            }
            const curShift = normalizeLifecycleShift(lifecycleData?.current_admission?.shift || '');
            const targetShiftDefault = (curShift === 'morning') ? 'Evening' : (curShift === 'evening' ? 'Morning' : (curShift === 'weekend' ? 'Morning' : ''));
            const shiftOptions = [
                { value: 'Morning', label: 'Morning' },
                { value: 'Evening', label: 'Evening' },
                { value: 'Weekend', label: 'Weekend' }
            ].map(s => {
                const isCurrent = normalizeLifecycleShift(s.value) === curShift;
                const isSelected = !isCurrent && s.value === targetShiftDefault;
                return `<option value="${s.value}" ${isCurrent ? 'disabled' : ''} ${isSelected ? 'selected' : ''}>${s.label}${isCurrent ? ' - Current Shift' : ''}</option>`;
            }).join('');

            const shiftFee = lifecycleData?.transfer_fees?.shift_transfer_fee !== undefined
                ? parseFloat(lifecycleData.transfer_fees.shift_transfer_fee)
                : 3000.00;
            const shiftDueDate = lifecycleData?.due_date_defaults?.shift_transfer_due_date || today;
            const feeOverrideAvailable = !!lifecycleData?.fee_override?.available;
            const feeOverrideEmail = lifecycleData?.fee_override?.otp_email || '';

            const feeHtml = `
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <label class="form-label fw-semibold mb-0">Shift Transfer Fee</label>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 js-edit-transfer-fee" data-transfer-type="shift" ${feeOverrideAvailable ? '' : 'disabled'}><i class="fas fa-pen me-1"></i> Edit</button>
                    </div>
                    <div class="lifecycle-money-field" aria-label="Shift Transfer Fee Rs. ${shiftFee.toFixed(2)}">
                        <span class="lifecycle-money-field__prefix">Rs.</span>
                        <span class="lifecycle-money-field__value">${shiftFee.toFixed(2)}</span>
                    </div>
                    <div class="form-text small text-muted">${feeOverrideAvailable ? `Editing requires a code sent to ${escapeLifecycleHtml(feeOverrideEmail)}.` : 'Registered license email is unavailable.'}</div>
                    <div class="js-transfer-fee-edit d-none mt-2" data-transfer-type="shift">
                        <div class="input-group mb-2">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" name="transfer_fee" class="form-control" min="0" max="99999999.99" step="0.01" value="${shiftFee.toFixed(2)}" disabled required>
                        </div>
                        <input type="text" name="fee_override_otp" class="form-control" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="Enter 6-digit verification code" disabled required>
                    </div>
                </div>
            `;

            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Shift *</label>
                    <select name="new_shift" class="form-select" required>
                        <option value="">-- Select Shift --</option>
                        ${shiftOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Roll Number</label>
                    <input type="text" name="new_roll_number" class="form-control" placeholder="Select shift to auto-generate">
                </div>
                ${feeHtml}
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Voucher Due Date *</label>
                    <input type="date" name="due_date" class="form-control" value="${escapeLifecycleHtml(shiftDueDate)}" required>
                    <div class="form-text">Default from Finance Settings; editable for this voucher.</div>
                </div>
                <div class="col-12">
                    <div class="alert alert-info py-2 mb-0 small"><i class="fas fa-info-circle me-1"></i> The shift and any roll-number change apply automatically when the voucher is fully paid. The payment date becomes the official effective date.</div>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Shift Transfer Request" required>
                </div>
            `;
            const transferForm = document.getElementById('lifecycleActionForm');
            setTimeout(() => previewShiftTransferRoll(transferForm, false), 0);
        } else if (actId === 'direct_to_regular') {
            formTitle.textContent = 'Direct 2nd Year -> Regular Conversion';
            actionInput.value = 'direct_to_regular';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Target Class</label>
                    <input type="text" name="class_name" class="form-control" value="First Year" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Regular Roll No (Auto if blank)</label>
                    <input type="text" name="new_roll_number" class="form-control" placeholder="Auto-generate">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Converted from Direct 2nd Year to Regular" required>
                </div>
            `;
        } else if (actId === 'change_roll') {
            formTitle.textContent = 'Change / Correct Roll Number';
            actionInput.value = 'change_roll_number';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Roll Number *</label>
                    <input type="text" name="new_roll_number" class="form-control" placeholder="e.g. 26-SWT-05" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Change Type</label>
                    <select name="change_type" class="form-select">
                        <option value="roll correction">Roll Correction</option>
                        <option value="technology transfer">Technology Transfer</option>
                        <option value="shift transfer">Shift Transfer</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Reason *</label>
                    <input type="text" name="reason" class="form-control" placeholder="Reason for roll number change..." required>
                </div>
            `;
        } else if (actId === 'readmit') {
            formTitle.textContent = 'Re-Admission into New Session';
            actionInput.value = 'readmit_student';
            const lifecycleData = getLifecycleData();
            const sessOptions = (lifecycleData?.sessions || []).map(s => `<option value="${s.id}">${s.session_name} ${s.is_active == 1 ? '(Active)' : ''}</option>`).join('');
            const deptOptions = (lifecycleData?.departments || []).map(d => `<option value="${d.id}">${d.name}</option>`).join('');
            const techOptions = (lifecycleData?.technologies || []).map(t => `<option value="${t.id}">${t.name}</option>`).join('');
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Academic Session *</label>
                    <select name="academic_session_id" class="form-select" required>
                        <option value="">-- Select Session --</option>
                        ${sessOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Department *</label>
                    <select name="department_id" class="form-select" required>
                        <option value="">-- Select Department --</option>
                        ${deptOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Technology</label>
                    <select name="technology_id" class="form-select">
                        <option value="">-- None / General --</option>
                        ${techOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Class</label>
                    <input type="text" name="class_name" class="form-control" value="First Year" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Roll Number (Auto if empty)</label>
                    <input type="text" name="roll_number" class="form-control" placeholder="Auto-generate">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
            `;
        } else if (actId === 'correct_history_readmit') {
            formTitle.textContent = 'Correct Historical Chain & Create Readmission';
            actionInput.value = 'correct_history_and_readmit';
            const lifecycleData = getLifecycleData();
            const admissions = lifecycleData?.admissions || [];
            const current = lifecycleData?.current_admission || {};
            const candidateSources = admissions.slice(0, -1);
            const recommendedSourceIndex = Math.max(0, candidateSources.findIndex(adm => ['completed', 'dropped_out', 'cancelled', 're_admitted'].includes(String(adm.status || '').toLowerCase())));
            const sourceOptions = candidateSources.map((adm, index) => `<option value="${Number(adm.id)}" ${index === recommendedSourceIndex ? 'selected' : ''}>${escapeLifecycleHtml(adm.session_name || 'Session')} · ${escapeLifecycleHtml(adm.roll_number || '-')} · ${escapeLifecycleHtml(adm.status || '-')}${index === recommendedSourceIndex ? ' · Recommended' : ''}</option>`).join('');
            const activeSessions = (lifecycleData?.sessions || []).filter(s => Number(s.is_active) === 1);
            const sessOptions = activeSessions.map((s, index) => `<option value="${Number(s.id)}" ${index === 0 ? 'selected' : ''}>${escapeLifecycleHtml(s.session_name || s.name || 'Session')}</option>`).join('');
            const deptOptions = (lifecycleData?.departments || []).map(d => `<option value="${Number(d.id)}" ${Number(d.id) === Number(current.department_id || 0) ? 'selected' : ''}>${escapeLifecycleHtml(d.name)}</option>`).join('');
            const techOptions = (lifecycleData?.technologies || []).map(t => `<option value="${Number(t.id)}" ${Number(t.id) === Number(current.technology_id || 0) ? 'selected' : ''}>${escapeLifecycleHtml(t.name)}</option>`).join('');
            const classes = lifecycleData?.classes || [];
            const selectedClassIndex = Math.max(0, classes.findIndex(item => String(item.class_name || '').toLowerCase() === String(current.class_name || '').toLowerCase()));
            const classOptions = classes.map((item, index) => `<option value="${escapeLifecycleHtml(item.class_name || '')}" ${index === selectedClassIndex ? 'selected' : ''}>${escapeLifecycleHtml(item.class_name || '')}</option>`).join('');
            const currentShift = String(current.shift || 'Morning');
            fields.innerHTML = `
                <div class="col-12"><div class="alert alert-warning mb-0"><strong>Reviewed correction only.</strong> Select the genuine admission. The system will safely supersede every later erroneous admission while preserving the full audit history.</div></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Genuine Source Admission *</label><select name="source_admission_id" class="form-select" id="historyCorrectionSource" required>${sourceOptions}</select></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Target Active Session *</label><select name="academic_session_id" class="form-select" required>${sessOptions}</select></div>
                <div class="col-12"><label class="form-label fw-semibold">Records That Will Be Superseded</label><div class="list-group" id="historyCorrectionSuccessors"></div><div class="form-text">These records are selected automatically and cannot be partially corrected.</div></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Actual Dropout Date *</label><input type="date" name="dropout_date" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Readmission Date *</label><input type="date" name="effective_date" class="form-control" value="${today}" required></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Department *</label><select name="department_id" class="form-select" required>${deptOptions}</select></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Program</label><select name="technology_id" class="form-select"><option value="">-- General --</option>${techOptions}</select></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Class *</label><select name="class_name" class="form-select" id="historyCorrectionClass" required>${classOptions}</select></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Section *</label><select name="section" class="form-select" id="historyCorrectionSection" required></select></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Shift *</label><select name="shift" class="form-select" required><option ${currentShift === 'Morning' ? 'selected' : ''}>Morning</option><option ${currentShift === 'Evening' ? 'selected' : ''}>Evening</option><option ${currentShift === 'Weekend' ? 'selected' : ''}>Weekend</option></select></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Expected New Roll Number</label><input type="text" name="roll_preview" class="form-control fw-semibold text-primary" readonly placeholder="Generating expected roll..."><div class="form-text">The authoritative number is allocated automatically when you confirm.</div></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Correction Reason *</label><input type="text" name="reason" class="form-control" minlength="10" value="Correct historical dropout and create linked readmission" required></div>
                <div class="col-12"><label class="form-label fw-semibold">Remarks</label><textarea name="remarks" class="form-control" rows="2"></textarea></div>
            `;
            const sourceSelect = document.getElementById('historyCorrectionSource');
            const refreshSuccessors = () => {
                const sourceIndex = admissions.findIndex(adm => String(adm.id) === String(sourceSelect?.value || ''));
                const successors = admissions.filter((adm, index) => index > sourceIndex);
                document.getElementById('historyCorrectionSuccessors').innerHTML = successors.map(adm => `
                    <div class="list-group-item d-flex gap-2 align-items-start">
                        <input type="hidden" name="successor_admission_ids[]" value="${Number(adm.id)}">
                        <i class="fas fa-check-circle text-primary mt-1"></i>
                        <span><strong>${escapeLifecycleHtml(adm.session_name || 'Session')}</strong> · ${escapeLifecycleHtml(adm.roll_number || '-')}<small class="d-block text-muted">${escapeLifecycleHtml(adm.admission_date || '-')} · ${escapeLifecycleHtml(adm.status || '-')}</small></span>
                    </div>`).join('');
            };
            sourceSelect?.addEventListener('change', refreshSuccessors);
            refreshSuccessors();
            const correctionForm = document.getElementById('lifecycleActionForm');
            const classSelect = document.getElementById('historyCorrectionClass');
            const sectionSelect = document.getElementById('historyCorrectionSection');
            const refreshSections = (preferCurrent = false) => {
                const selectedClass = classes.find(item => String(item.class_name) === String(classSelect?.value));
                const sections = Array.isArray(selectedClass?.sections) ? selectedClass.sections : [];
                const currentSection = String(current.section || '');
                const selectedSection = preferCurrent && sections.some(section => String(section).toLowerCase() === currentSection.toLowerCase())
                    ? currentSection
                    : (sections[0] || '');
                sectionSelect.innerHTML = sections.map(section => `<option value="${escapeLifecycleHtml(section)}" ${String(section).toLowerCase() === selectedSection.toLowerCase() ? 'selected' : ''}>${escapeLifecycleHtml(section)}</option>`).join('');
            };
            refreshSections(true);
            classSelect?.addEventListener('change', () => {
                refreshSections(false);
                previewHistoricalReadmissionRoll(correctionForm);
            });
            ['academic_session_id', 'department_id', 'technology_id', 'section', 'shift'].forEach(name => {
                correctionForm?.elements[name]?.addEventListener('change', () => previewHistoricalReadmissionRoll(correctionForm));
            });
            setTimeout(() => previewHistoricalReadmissionRoll(correctionForm), 0);
        } else if (actId === 'transfer_admission_credit') {
            formTitle.textContent = 'Apply Previous Admission Credit';
            actionInput.value = 'transfer_previous_admission_credit';
            const credit = getLifecycleData()?.admission_credit || {};
            const requestKey = (window.crypto && typeof window.crypto.randomUUID === 'function')
                ? window.crypto.randomUUID()
                : `${Date.now()}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;
            const currency = escapeLifecycleHtml(window.INST_CURRENCY_SYMBOL || 'Rs.');
            const sourceOptions = (credit.source_invoices || []).map(invoice => `<option value="${Number(invoice.id)}" data-credit="${Number(invoice.paid_amount || 0).toFixed(2)}">#${Number(invoice.id)} · ${escapeLifecycleHtml(invoice.title)} · Paid credit ${currency} ${Number(invoice.paid_amount || 0).toFixed(2)}</option>`).join('');
            const targetRows = (credit.target_invoices || []).map(invoice => {
                const balance = Math.max(0, Number(invoice.total_amount || 0) - Number(invoice.paid_amount || 0));
                const due = invoice.due_date ? ` · Due ${escapeLifecycleHtml(invoice.due_date)}` : '';
                const purpose = invoice.financial_purpose ? ` · ${escapeLifecycleHtml(String(invoice.financial_purpose).replaceAll('_', ' '))}` : '';
                return `<div class="col-12"><div class="row g-2 align-items-center border rounded-3 bg-white p-2 mx-0">
                    <div class="col-md-8"><div class="fw-semibold">#${Number(invoice.id)} · ${escapeLifecycleHtml(invoice.title)}</div><div class="small text-muted">Balance ${currency} ${balance.toFixed(2)}${due}${purpose}</div></div>
                    <div class="col-md-4"><input type="hidden" name="target_invoice_ids[]" value="${Number(invoice.id)}"><label class="form-label small mb-1">Credit allocation</label><input type="number" name="allocation_amounts[]" class="form-control js-credit-allocation" min="0" max="${balance.toFixed(2)}" step="0.01" value="0.00" data-balance="${balance.toFixed(2)}"></div>
                </div></div>`;
            }).join('');
            fields.innerHTML = `
                <input type="hidden" name="request_key" value="${escapeLifecycleHtml(requestKey)}">
                <div class="col-12"><div class="alert alert-info mb-0"><strong>No new cash is recorded.</strong> Select the historical receipt, then allocate its complete credit across the current readmission invoices. Allocation starts with the earliest due invoice and remains editable.</div></div>
                <div class="col-12"><label class="form-label fw-semibold">Historical Paid Admission Invoice *</label><select name="source_invoice_id" class="form-select" required><option value="">-- Select historical invoice --</option>${sourceOptions}</select></div>
                <div class="col-12"><div class="d-flex justify-content-between align-items-center"><label class="form-label fw-semibold mb-0">Current Readmission Invoice Allocations *</label><span class="small fw-semibold js-credit-allocation-total">Allocated ${currency} 0.00 / Available ${currency} 0.00</span></div></div>
                ${targetRows}
                <div class="col-md-6"><label class="form-label fw-semibold">Transfer Date *</label><input type="date" name="transfer_date" class="form-control" value="${today}" required></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Reason *</label><input type="text" name="reason" class="form-control" minlength="10" value="Previous admission fee carried into linked readmission" required></div>
            `;
            const creditForm = document.getElementById('lifecycleActionForm');
            const sourceSelect = creditForm?.elements['source_invoice_id'];
            const allocationInputs = Array.from(creditForm?.querySelectorAll('.js-credit-allocation') || []);
            const renderAllocationTotal = () => {
                const available = Number(sourceSelect?.selectedOptions?.[0]?.dataset?.credit || 0);
                const allocated = allocationInputs.reduce((sum, input) => sum + Number(input.value || 0), 0);
                const total = creditForm?.querySelector('.js-credit-allocation-total');
                if (total) {
                    total.textContent = `Allocated ${window.INST_CURRENCY_SYMBOL || 'Rs.'} ${allocated.toFixed(2)} / Available ${window.INST_CURRENCY_SYMBOL || 'Rs.'} ${available.toFixed(2)}`;
                    total.classList.toggle('text-success', available > 0 && Math.abs(available - allocated) <= 0.009);
                    total.classList.toggle('text-danger', Math.abs(available - allocated) > 0.009);
                }
            };
            sourceSelect?.addEventListener('change', () => {
                let remaining = Number(sourceSelect.selectedOptions?.[0]?.dataset?.credit || 0);
                allocationInputs.forEach(input => {
                    const applied = Math.min(remaining, Number(input.dataset.balance || 0));
                    input.value = applied.toFixed(2);
                    remaining = Math.max(0, remaining - applied);
                });
                renderAllocationTotal();
            });
            allocationInputs.forEach(input => input.addEventListener('input', renderAllocationTotal));
            renderAllocationTotal();
        } else if (actId === 'complete') {
            formTitle.textContent = 'Complete Admission (Graduated)';
            actionInput.value = 'complete_admission';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Completion Date *</label>
                    <input type="date" name="completion_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Remarks</label>
                    <input type="text" name="remarks" class="form-control" value="Course Completed / Graduated">
                </div>
            `;
        } else if (actId === 'refund') {
            formTitle.textContent = 'Issue Admission Refund';
            actionInput.value = 'issue_refund';
            const refundRequestKey = (window.crypto && typeof window.crypto.randomUUID === 'function')
                ? window.crypto.randomUUID()
                : `${Date.now()}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;
            fields.innerHTML = `
                <input type="hidden" name="refund_request_key" value="${refundRequestKey}">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Refund Amount (Rs.) *</label>
                    <input type="number" step="0.01" name="amount" class="form-control" placeholder="0.00" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Refund Method *</label>
                    <select name="refund_method" class="form-select">
                        <option value="cheque" selected>Cheque</option>
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="adjustment">Adjustment Credit</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Reference No</label>
                    <input type="text" name="reference_no" class="form-control" placeholder="CHQ-98765">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Refund Date *</label>
                    <input type="date" name="refund_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason *</label>
                    <input type="text" name="reason" class="form-control" placeholder="Reason for issuing refund" required>
                </div>
            `;
        }
    }



    function escapeLifecycleHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (ch) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[ch];
        });
    }

    function normalizeLifecycleShift(value) {
        const text = String(value || '').toLowerCase().replace(/^shift\s+/, '').trim();
        if (text.includes('morning')) return 'morning';
        if (text.includes('evening')) return 'evening';
        if (text.includes('weekend')) return 'weekend';
        return text;
    }

    function renderAdmissionsTimeline(admissions) {
        const container = document.getElementById('lifecycleAdmissionsTimeline');
        if (!admissions || admissions.length === 0) {
            container.innerHTML = '<p class="text-muted">No admission history records found.</p>';
            return;
        }

        container.innerHTML = admissions.map((adm, idx) => `
            <div class="border-start border-3 border-primary ps-3 pb-4 position-relative">
                <div class="position-absolute translate-middle-x rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="left: -1px; top: 0; width: 22px; height: 22px; font-size: 0.75rem;">
                    ${idx + 1}
                </div>
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <h6 class="fw-bold text-dark mb-0">${escapeLifecycleHtml(adm.session_name || 'Academic Session')} &bull; <span class="text-primary">${escapeLifecycleHtml(adm.roll_number || '-')}</span></h6>
                    <span class="badge ${getStatusBadgeClass(adm.status)}">${escapeLifecycleHtml((adm.status || 'ACTIVE').toUpperCase())}</span>
                </div>
                <div class="text-muted small mb-2">
                    <span><i class="fas fa-microchip me-1"></i>${escapeLifecycleHtml(adm.technology_name || 'General')}</span> &bull;
                    <span><i class="fas fa-calendar-alt me-1"></i>Enrolled: ${escapeLifecycleHtml(adm.admission_date || '-')}</span> &bull;
                    <span><i class="fas fa-sun me-1"></i>${escapeLifecycleHtml(adm.shift || 'Morning')}</span> &bull;
                    <span><i class="fas fa-tag me-1"></i>Type: ${escapeLifecycleHtml(adm.admission_type || 'regular')}</span>${adm.concession_type && adm.concession_type !== 'None' ? ` <span class="ms-1 badge rounded-pill fw-semibold" style="font-size:0.7rem;background:#fef9c3;color:#854d0e;">&bull; ${escapeLifecycleHtml(adm.concession_type)}</span>` : ''}
                </div>
                ${adm.remarks ? `<div class="p-2 bg-white rounded border small text-secondary">${escapeLifecycleHtml(adm.remarks).replace(/\\n/g, '<br>')}</div>` : ''}
            </div>
        `).join('');
    }

    function renderStatusHistory(history) {
        const tbody = document.querySelector('#lifecycleHistoryTable tbody');
        if (!history || history.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No status events recorded.</td></tr>';
            return;
        }
        tbody.innerHTML = history.map(h => {
            const isPendingTransfer = isCurrentPendingShiftHistoryRow(h);
            const statusBefore = h.status_before || '-';
            const statusAfter = isPendingTransfer ? 'pending_payment' : (h.status_after || '-');
            return `
                <tr>
                    <td class="small text-nowrap">${formatLifecycleAuditDateTime(h)}</td>
                    <td><span class="badge bg-light text-dark border">${formatLifecycleActionLabel(h.action_type)}</span></td>
                    <td>
                        <span class="text-muted">${escapeLifecycleHtml(getStatusLabel(statusBefore.toLowerCase()))}</span>
                        <i class="fas fa-arrow-right mx-1 text-primary"></i>
                        <span class="fw-bold ${isPendingTransfer ? 'text-warning' : ''}">${escapeLifecycleHtml(getStatusLabel(statusAfter.toLowerCase()))}</span>
                    </td>
                    <td class="small">${formatLifecycleHistoryDetails(h, isPendingTransfer)}</td>
                    <td class="small text-muted">${escapeLifecycleHtml(h.changed_by_name || 'System')}</td>
                </tr>
            `;
        }).join('');
    }

    function isCurrentPendingShiftHistoryRow(h) {
        const pendingShift = getLifecycleData()?.pending_shift_transfer || null;
        if (!pendingShift || String(h.action_type || '') !== 'transfer_shift_request') {
            return false;
        }

        const rowOldShift = normalizeLifecycleShift(h.old_shift || '');
        const rowNewShift = normalizeLifecycleShift(h.new_shift || '');
        const pendingOldShift = normalizeLifecycleShift(pendingShift.old_shift || '');
        const pendingNewShift = normalizeLifecycleShift(pendingShift.new_shift || '');

        if (rowOldShift !== '' || rowNewShift !== '') {
            return rowOldShift === pendingOldShift && rowNewShift === pendingNewShift;
        }

        return false;
    }

    function formatLifecycleAuditDateTime(h) {
        const createdAt = String(h.created_at || '').trim();
        if (createdAt) {
            const parts = createdAt.replace('T', ' ').split(' ');
            const datePart = parts[0] || '';
            const timePart = parts[1] || '';
            if (datePart && timePart) {
                return `${escapeLifecycleHtml(datePart)}<br><span class="text-muted">${escapeLifecycleHtml(formatLifecycleTime(timePart))}</span>`;
            }
        }
        const effectiveDate = String(h.effective_date || '').trim();
        return effectiveDate
            ? `${escapeLifecycleHtml(effectiveDate)}<br><span class="text-muted">Time not recorded</span>`
            : '-';
    }

    function formatLifecycleTime(value) {
        const parts = String(value || '').split(':');
        let hour = parseInt(parts[0] || '0', 10);
        const minute = (parts[1] || '00').padStart(2, '0');
        const second = (parts[2] || '00').slice(0, 2).padStart(2, '0');
        const suffix = hour >= 12 ? 'PM' : 'AM';
        hour = hour % 12 || 12;
        return `${String(hour).padStart(2, '0')}:${minute}:${second} ${suffix}`;
    }

    function formatLifecycleActionLabel(actionType) {
        return escapeLifecycleHtml(String(actionType || '-').replace(/_/g, ' '));
    }

    function formatLifecycleHistoryDetails(h, isPendingTransfer) {
        const parts = [];
        const reason = String(h.reason || '').trim();
        if (reason !== '') {
            parts.push(`<div class="fw-semibold text-dark">${escapeLifecycleHtml(reason)}</div>`);
        }

        const actionType = String(h.action_type || '');
        if (actionType === 'transfer_shift_request' || actionType === 'transfer_shift') {
            const oldShift = String(h.old_shift || '').trim();
            const newShift = String(h.new_shift || '').trim();
            if (oldShift !== '' || newShift !== '') {
                parts.push(`
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                        <span class="badge rounded-pill bg-light text-muted border">Shift</span>
                        <span class="fw-semibold">${escapeLifecycleHtml(oldShift || '-')}</span>
                        <i class="fas fa-arrow-right text-primary"></i>
                        <span class="fw-bold text-primary">${escapeLifecycleHtml(newShift || '-')}</span>
                        ${getShiftHistoryStateBadge(actionType, isPendingTransfer)}
                    </div>
                `);
            }

            const oldRoll = String(h.old_roll_number || '').trim();
            const newRoll = String(h.new_roll_number || '').trim();
            if (oldRoll !== '' && newRoll !== '' && oldRoll !== newRoll) {
                parts.push(`
                    <div class="text-muted mt-1">
                        Roll: <span class="fw-semibold">${escapeLifecycleHtml(oldRoll)}</span>
                        <i class="fas fa-arrow-right mx-1 text-primary"></i>
                        <span class="fw-semibold">${escapeLifecycleHtml(newRoll)}</span>
                    </div>
                `);
            }
        }

        const remarks = String(h.remarks || '').trim();
        if (remarks !== '' && remarks !== '-') {
            parts.push(`<div class="text-muted mt-1">${escapeLifecycleHtml(remarks).replace(/\n/g, '<br>')}</div>`);
        }

        return parts.length ? parts.join('') : '-';
    }

    function getShiftHistoryStateBadge(actionType, isPendingTransfer) {
        if (isPendingTransfer) {
            return '<span class="badge rounded-pill text-bg-warning">Payment Pending</span>';
        }
        if (String(actionType || '') === 'transfer_shift') {
            return '<span class="badge rounded-pill text-bg-success">Applied</span>';
        }
        return '<span class="badge rounded-pill bg-light text-muted border">Requested</span>';
    }

    function renderRollHistory(rolls) {
        const tbody = document.querySelector('#lifecycleRollTable tbody');
        if (!rolls || rolls.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No roll number changes recorded.</td></tr>';
            return;
        }
        tbody.innerHTML = rolls.map(r => `
            <tr>
                <td class="small text-nowrap">${escapeLifecycleHtml(r.effective_date || '-')}</td>
                <td class="fw-semibold text-danger">${escapeLifecycleHtml(r.old_roll_number || 'Initial')}</td>
                <td class="fw-bold text-success">${escapeLifecycleHtml(r.new_roll_number || '-')}</td>
                <td><span class="badge bg-light text-dark border">${escapeLifecycleHtml(r.change_type || '-')}</span></td>
                <td class="small">${escapeLifecycleHtml(r.reason || '-')}</td>
                <td class="small text-muted">${escapeLifecycleHtml(r.changed_by_name || 'Admin')}</td>
            </tr>
        `).join('');
    }

    function renderRefunds(refunds) {
        const tbody = document.querySelector('#lifecycleRefundTable tbody');
        if (!refunds || refunds.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No refunds issued.</td></tr>';
            return;
        }
        tbody.innerHTML = refunds.map(rf => `
            <tr>
                <td class="small text-nowrap">${escapeLifecycleHtml(rf.refund_date || '-')}</td>
                <td class="fw-bold text-success">Rs. ${parseFloat(rf.amount).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><span class="badge bg-light text-dark border">${escapeLifecycleHtml(rf.refund_method || '-')}</span></td>
                <td class="small">${escapeLifecycleHtml(rf.reference_no || '-')}</td>
                <td class="small">${escapeLifecycleHtml(rf.reason || '-')}</td>
                <td class="small text-muted">${escapeLifecycleHtml(rf.created_by_name || 'Finance Admin')}</td>
            </tr>
        `).join('');
    }
})();
</script>
