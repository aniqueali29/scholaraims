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
                                        <th>Date</th>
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

    function getLifecycleEndpoint() {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl('student_lifecycle_ajax.php');
        }
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl('student_lifecycle_ajax.php');
        }
        return 'student_lifecycle_ajax.php';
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

        // Fetch data
        const targetUrl = getLifecycleEndpoint() + `?action=get_admission_details&student_id=${encodeURIComponent(studentId)}`;
        fetch(targetUrl)
            .then(res => res.json())
            .then(data => {
                if (!data.success) {
                    if (typeof showToast === 'function') showToast(data.message || 'Error loading admission details', 'error');
                    return;
                }
                currentLifecycleData = data;
                renderLifecycleModal(data);
            })
            .catch(err => {
                console.error(err);
                if (typeof showToast === 'function') showToast('Failed to load admission details', 'error');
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
            setupActionForm(actId);
        });

        // Handle Cancel Action Button
        document.addEventListener('click', function(e) {
            if (e.target && (e.target.id === 'cancelLifecycleActionBtn' || e.target.closest('#cancelLifecycleActionBtn'))) {
                const formContainer = document.getElementById('lifecycleActionFormContainer');
                if (formContainer) formContainer.classList.add('d-none');
                document.querySelectorAll('.js-lifecycle-act-btn').forEach(b => b.classList.remove('active'));
            }
        });

        // Submit Lifecycle Form via delegated listener on document
        document.addEventListener('submit', function(e) {
            if (!e.target || e.target.id !== 'lifecycleActionForm') return;
            e.preventDefault();
            const formEl = e.target;
            const formData = new FormData(formEl);

            const targetUrl = getLifecycleEndpoint();
            fetch(targetUrl, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof showToast === 'function') showToast(data.message || 'Action completed successfully', 'success');
                    // Refresh modal
                    const sid = document.getElementById('lifecycleFormStudentId')?.value;
                    const sname = document.getElementById('lifecycleModalStudentName')?.textContent;
                    if (sid) {
                        window.openLifecycleModal(sid, sname);
                    }
                    // Refresh main students grid if present
                    if (typeof window.filterStudents === 'function') {
                        window.filterStudents(1);
                    } else if (typeof loadStudentsList === 'function') {
                        loadStudentsList();
                    }
                } else {
                    if (typeof showToast === 'function') showToast(data.message || 'Action failed', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof showToast === 'function') showToast('Network or server error during action execution', 'error');
            });
        });
    }

    function renderLifecycleModal(data) {
        const cur = data.current_admission || {};
        const status = (cur.status || 'active').toLowerCase();

        document.getElementById('lifecycleModalRollNo').textContent = cur.roll_number || 'No Roll';
        const pill = document.getElementById('lifecycleModalStatusPill');
        pill.textContent = status.toUpperCase();
        pill.className = 'badge rounded-pill px-3 py-1.5 fw-bold shadow-xs ' + getStatusBadgeClass(status);

        document.getElementById('lifecycleFormStudentId').value = data.student_id;
        document.getElementById('lifecycleFormAdmissionId').value = cur.id || '';

        renderActionButtons(status, cur);
        renderAdmissionsTimeline(data.admissions || []);
        renderStatusHistory(data.status_history || []);
        renderRollHistory(data.roll_history || []);
        renderRefunds(data.refunds || []);
    }

    function getStatusBadgeClass(status) {
        switch(status) {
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

    function renderActionButtons(status, cur) {
        const container = document.getElementById('lifecycleActionButtons');
        container.innerHTML = '';

        const actions = [];

        if (status === 'active') {
            actions.push({ id: 'freeze', label: 'Freeze Admission', icon: 'fa-snowflake' });
            actions.push({ id: 'cancel', label: 'Cancel Admission', icon: 'fa-times-circle' });
            actions.push({ id: 'dropout', label: 'Record Dropout', icon: 'fa-user-minus' });
            actions.push({ id: 'transfer_tech', label: 'Transfer Technology', icon: 'fa-exchange-alt' });
            actions.push({ id: 'transfer_shift', label: 'Transfer Shift', icon: 'fa-clock' });
            if ((cur.admission_type || '') === 'direct_2nd_year') {
                actions.push({ id: 'direct_to_regular', label: 'Direct -> Regular', icon: 'fa-arrow-right' });
            }
            actions.push({ id: 'change_roll', label: 'Change Roll No', icon: 'fa-edit' });
            actions.push({ id: 'complete', label: 'Complete Admission', icon: 'fa-graduation-cap' });
            actions.push({ id: 'refund', label: 'Issue Refund', icon: 'fa-hand-holding-usd' });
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
        const today = new Date().toISOString().split('T')[0];

        formContainer.classList.remove('d-none');
        fields.innerHTML = '';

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
        } else if (actId === 'transfer_tech') {
            formTitle.textContent = 'Transfer Technology (Same Intake)';
            actionInput.value = 'transfer_technology';
            const techOptions = (currentLifecycleData?.technologies || []).map(t => `<option value="${t.id}">${t.name} (${t.code || 'GEN'})</option>`).join('');
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Target Technology *</label>
                    <select name="new_technology_id" class="form-select" required>
                        <option value="">-- Select Technology --</option>
                        ${techOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Roll Number (Leave blank to auto-generate)</label>
                    <input type="text" name="new_roll_number" class="form-control" placeholder="Auto-allot if empty">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Technology Transfer Request" required>
                </div>
            `;
        } else if (actId === 'transfer_shift') {
            formTitle.textContent = 'Transfer Shift (Morning <-> Evening)';
            actionInput.value = 'transfer_shift';
            fields.innerHTML = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Shift *</label>
                    <select name="new_shift" class="form-select" required>
                        <option value="Morning">Morning</option>
                        <option value="Evening">Evening</option>
                        <option value="Weekend">Weekend</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">New Roll Number (Optional)</label>
                    <input type="text" name="new_roll_number" class="form-control" placeholder="Leave empty to retain">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Effective Date *</label>
                    <input type="date" name="effective_date" class="form-control" value="${today}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reason</label>
                    <input type="text" name="reason" class="form-control" value="Shift Transfer Request" required>
                </div>
            `;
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
            const sessOptions = (currentLifecycleData?.sessions || []).map(s => `<option value="${s.id}">${s.session_name} ${s.is_active == 1 ? '(Active)' : ''}</option>`).join('');
            const deptOptions = (currentLifecycleData?.departments || []).map(d => `<option value="${d.id}">${d.name}</option>`).join('');
            const techOptions = (currentLifecycleData?.technologies || []).map(t => `<option value="${t.id}">${t.name}</option>`).join('');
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
            fields.innerHTML = `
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
                    <h6 class="fw-bold text-dark mb-0">${adm.session_name || 'Academic Session'} &bull; <span class="text-primary">${adm.roll_number}</span></h6>
                    <span class="badge ${getStatusBadgeClass(adm.status)}">${(adm.status || 'ACTIVE').toUpperCase()}</span>
                </div>
                <div class="text-muted small mb-2">
                    <span><i class="fas fa-microchip me-1"></i>${adm.technology_name || 'General'}</span> &bull;
                    <span><i class="fas fa-calendar-alt me-1"></i>Enrolled: ${adm.admission_date || '-'}</span> &bull;
                    <span><i class="fas fa-sun me-1"></i>${adm.shift || 'Morning'}</span> &bull;
                    <span><i class="fas fa-tag me-1"></i>Type: ${escapeLifecycleHtml(adm.admission_type || 'regular')}</span>${adm.concession_type && adm.concession_type !== 'None' ? ` <span class="ms-1 badge rounded-pill fw-semibold" style="font-size:0.7rem;background:#fef9c3;color:#854d0e;">&bull; ${escapeLifecycleHtml(adm.concession_type)}</span>` : ''}
                </div>
                ${adm.remarks ? `<div class="p-2 bg-white rounded border small text-secondary">${adm.remarks.replace(/\\n/g, '<br>')}</div>` : ''}
            </div>
        `).join('');
    }

    function renderStatusHistory(history) {
        const tbody = document.querySelector('#lifecycleHistoryTable tbody');
        if (!history || history.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No status events recorded.</td></tr>';
            return;
        }
        tbody.innerHTML = history.map(h => `
            <tr>
                <td class="small text-nowrap">${h.effective_date}</td>
                <td><span class="badge bg-light text-dark border">${h.action_type}</span></td>
                <td>
                    <span class="text-muted">${h.status_before}</span>
                    <i class="fas fa-arrow-right mx-1 text-primary"></i>
                    <span class="fw-bold">${h.status_after}</span>
                </td>
                <td class="small">${h.reason ? '<strong>' + h.reason + '</strong>: ' : ''}${h.remarks || '-'}</td>
                <td class="small text-muted">${h.changed_by_name || 'System'}</td>
            </tr>
        `).join('');
    }

    function renderRollHistory(rolls) {
        const tbody = document.querySelector('#lifecycleRollTable tbody');
        if (!rolls || rolls.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No roll number changes recorded.</td></tr>';
            return;
        }
        tbody.innerHTML = rolls.map(r => `
            <tr>
                <td class="small text-nowrap">${r.effective_date}</td>
                <td class="fw-semibold text-danger">${r.old_roll_number || 'Initial'}</td>
                <td class="fw-bold text-success">${r.new_roll_number}</td>
                <td><span class="badge bg-light text-dark border">${r.change_type}</span></td>
                <td class="small">${r.reason || '-'}</td>
                <td class="small text-muted">${r.changed_by_name || 'Admin'}</td>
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
                <td class="small text-nowrap">${rf.refund_date}</td>
                <td class="fw-bold text-success">Rs. ${parseFloat(rf.amount).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><span class="badge bg-light text-dark border">${rf.refund_method}</span></td>
                <td class="small">${rf.reference_no || '-'}</td>
                <td class="small">${rf.reason || '-'}</td>
                <td class="small text-muted">${rf.created_by_name || 'Finance Admin'}</td>
            </tr>
        `).join('');
    }
})();
</script>
