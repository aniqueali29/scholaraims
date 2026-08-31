(function() {
    'use strict';

    function getAdmissionsCsrfToken() {
        const container = document.querySelector('.admissions-container[data-csrf-token]');
        if (container && container.dataset.csrfToken) {
            return container.dataset.csrfToken;
        }
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) {
            return meta.getAttribute('content');
        }
        return window.currentCsrfToken || '';
    }

    function attachAdmissionsCsrf(formData) {
        formData.set('csrf_token', getAdmissionsCsrfToken());
        return formData;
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

    function showToastMsg(msg, type = 'info', duration = 3000) {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type, duration);
        }
    }

    function confirmAction(title, message, onConfirm) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(title, message, onConfirm);
        } else {
            showToastMsg('Confirmation dialog is unavailable. Please refresh and try again.', 'warning');
        }
    }

    window.refreshAdmissions = function(url = 'student_admissions.php') {
        if (typeof window.loadModule === 'function') {
            window.loadModule(url, null, false);
        } else {
            window.location.href = url;
        }
    };

    window.exportCSV = function(format = 'csv') {
        const form = document.getElementById('filterForm');
        const formData = new FormData(form);
        
        let statusStr = formData.get('status') ? escapeHtml(formData.get('status').toUpperCase()) : '<span class="export-filter-primary">All Statuses</span>';
        let searchStr = formData.get('search') ? escapeHtml(formData.get('search')) : '<span class="export-filter-danger">None (Exporting Everyone)</span>';
        let sessStr = formData.get('session_id') ? escapeHtml(formData.get('session_id')) : '<span class="export-filter-primary">All Sessions</span>';

        confirmAction(
            'Confirm Data Export',
            `You are requesting an export with the following filters explicitly applied:<br><br>
            <div class="export-confirm-box">
                <b>Name/Ref ID:</b> ${searchStr}<br>
                <b>Status Filter:</b> ${statusStr}<br>
                <b>Session ID:</b> ${sessStr}
            </div><br>
            <i>Note: If you expected a filter but it says 'None' above, please type it into the Search box first!</i>`,
            function() {
                const previewForm = document.createElement('form');
                previewForm.method = 'POST';
                previewform.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
                previewForm.target = 'scholaraims_admissions_preview';

                const addInput = (name, value) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = value;
                    previewForm.appendChild(input);
                };

                addInput('source', 'admissions');
                addInput('doc_type', format);
                addInput('csrf_token', getCsrfToken());
                addInput('status', formData.get('status') || '');
                addInput('search', formData.get('search') || '');
                addInput('session_id', formData.get('session_id') || '');

                document.body.appendChild(previewForm);
                previewForm.submit();
                document.body.removeChild(previewForm);

                if (typeof showToast === 'function') {
                    const msg = format === 'pdf'
                        ? 'Opening PDF document preview in new tab...'
                        : 'Opening CSV preview in new tab...';
                    showToast(msg, 'success');
                }
            }
        );
    };

    function downloadBlob(blob, filename) {
        const blobUrl = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.hidden = true;
        a.href = blobUrl;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        setTimeout(() => {
            document.body.removeChild(a);
            window.URL.revokeObjectURL(blobUrl);
        }, 500);
    }

    function showElement(el) {
        if (!el) return;
        el.classList.remove('is-hidden');
        el.classList.add('is-open');
    }

    function hideElement(el) {
        if (!el) return;
        el.classList.remove('is-open');
        el.classList.add('is-hidden');
    }

    window.downloadAttachments = async function(id, refId, btn) {
        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        }
        showToastMsg("Packaging applicant attachments...", "info");

        try {
            const formData = new FormData();
            formData.set('id', id);
            attachAdmissionsCsrf(formData);

            const response = await fetch('../api/export_attachments.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            });

            const contentType = response.headers.get('content-type') || '';

            if (contentType.includes('application/zip') || contentType.includes('application/octet-stream')) {
                const blob = await response.blob();
                let filename = 'Attachments_' + (refId || id) + '.zip';
                const disposition = response.headers.get('content-disposition');
                if (disposition && disposition.includes('filename=')) {
                    const match = disposition.match(/filename="?([^"]+)"?/);
                    if (match && match[1]) filename = match[1];
                }
                downloadBlob(blob, filename);
                showToastMsg("Attachments downloaded successfully!", "success");
            } else {
                let errorMsg = "No attachments found for this applicant.";
                try {
                    const resJson = await response.json();
                    if (resJson.message) errorMsg = resJson.message;
                } catch (e) {}
                showToastMsg(errorMsg, "warning");
            }
        } catch (err) {
            console.error('Download error:', err);
            showToastMsg("Failed to download attachments: " + err.message, "error");
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }
    };

    window.viewSubmissionDetails = async function(id, refId, status) {
        const content = document.getElementById('modalDataContent');
        content.innerHTML = `
            <div class="admissions-loading-box">
                <i class="fas fa-spinner fa-spin fa-3x admissions-spinner"></i>
                <p class="admissions-loading-text">Syncing applicant data...</p>
            </div>`;
        
        const modalRefEl = document.getElementById('modalRefId');
        if (modalRefEl) modalRefEl.textContent = refId;
        const currentSubIdEl = document.getElementById('currentSubId');
        if (currentSubIdEl) currentSubIdEl.value = id;
        const detailsModal = document.getElementById('detailsModal');
        showElement(detailsModal);

        const btnRejectInit = document.getElementById('btnRejectInit');
        const btnConvert = document.getElementById('btnConvert');
        
        window.cancelRejectFlow();
        
        if (status === 'approved' || status === 'rejected') {
            hideElement(btnRejectInit);
            hideElement(btnConvert);
        } else {
            showElement(btnRejectInit);
            showElement(btnConvert);
        }

        const formData = new FormData();
        formData.append('action', 'view_details');
        formData.append('id', id);
        attachAdmissionsCsrf(formData);

        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            
            if (result.success) {
                let html = '<div class="row g-3">';
                
                const uniqueFields = new Map();
                result.data.forEach(item => {
                    const key = (item.field_name || '').toLowerCase().trim();
                    if (!uniqueFields.has(key) || (uniqueFields.get(key).value === '' && item.field_value !== '')) {
                        uniqueFields.set(key, { name: item.field_name, value: item.field_value });
                    }
                });

                uniqueFields.forEach((field) => {
                    const rawVal = field.value || '';
                    const isFile = rawVal && typeof rawVal === 'string' && (rawVal.includes('reg_uploads/') || rawVal.match(/\.(jpg|jpeg|png|pdf|doc|docx)$/i));
                    const safeName = escapeHtml((field.name || '').replace(/_/g, ' '));
                    const safeVal = escapeHtml(rawVal);
                    const fileName = escapeHtml(rawVal.split('/').pop());
                    
                    html += `
                        <div class="col-md-6">
                            <div class="detail-item">
                                <span class="detail-label">${safeName}</span>
                                ${isFile ? `
                                    <a href="../api/view_attachment.php?file=${encodeURIComponent(rawVal)}" target="_blank" class="detail-value file-link">
                                        <i class="fas fa-file-invoice"></i> ${fileName}
                                    </a>
                                ` : `<span class="detail-value">${safeVal || '<span class="admissions-not-provided">Not Provided</span>'}</span>`}
                            </div>
                        </div>`;
                });
                html += '</div>';
                content.innerHTML = html;
            } else {
                content.innerHTML = `<div class="alert alert-danger rounded-4">${escapeHtml(result.message || 'Failed to load details')}</div>`;
            }
        } catch (e) {
            content.innerHTML = `<div class="alert alert-danger rounded-4">Transmission Error: ${escapeHtml(e.message)}</div>`;
        }
    };

    window.closeDetailsModal = function() {
        const detailsModal = document.getElementById('detailsModal');
        hideElement(detailsModal);
        window.cancelRejectFlow();
    };

    window.showRejectDropdown = function() {
        const btnRejectInit = document.getElementById('btnRejectInit');
        const rejectActionBlock = document.getElementById('rejectActionBlock');
        hideElement(btnRejectInit);
        showElement(rejectActionBlock);
    };

    window.cancelRejectFlow = function() {
        const rejectActionBlock = document.getElementById('rejectActionBlock');
        const rejectionReason = document.getElementById('rejectionReason');
        const btnRejectInit = document.getElementById('btnRejectInit');
        const currentId = document.getElementById('currentSubId')?.value;

        hideElement(rejectActionBlock);
        if (rejectionReason) rejectionReason.value = '';
        if (currentId && btnRejectInit) {
            showElement(btnRejectInit);
        }
    };

    window.triggerRejectFlow = function() {
        const reason = document.getElementById('rejectionReason')?.value;
        if (!reason) {
            showToastMsg('Please select a rejection reason from the dropdown.', 'warning');
            return;
        }
        window.updateSubStatus('rejected', reason);
    };

    window.updateSubStatus = async function(status, reason = '') {
        const allowedStatuses = ['pending', 'approved', 'rejected'];
        status = allowedStatuses.includes(String(status || '').toLowerCase()) ? String(status).toLowerCase() : 'pending';
        const titleText = status === 'rejected' ? 'Confirm Rejection' : `Confirm ${status.toUpperCase()}`;
        const bodyText = status === 'rejected' 
            ? `Are you sure you want to mark this application as <strong>REJECTED</strong> with the reason:<br><br><i>"${escapeHtml(reason)}"</i> ?<br><br>An email explicitly stating this reason will be sent to the applicant.`
            : `Are you sure you want to mark this application as <strong>${escapeHtml(status.toUpperCase())}</strong>?`;
            
        confirmAction(titleText, bodyText, async function() {
            const id = Number(document.getElementById('currentSubId')?.value) || 0;
            const formData = new FormData();
            formData.append('action', 'update_status');
            formData.append('id', id);
            formData.append('status', status);
            if (reason) formData.append('reason', reason);
            attachAdmissionsCsrf(formData);

            try {
                const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    showToastMsg(`Application ${status} successfully`, 'success');
                    window.closeDetailsModal();
                    window.refreshAdmissions();
                } else {
                    showToastMsg(result.message || 'Operation failed', 'error');
                }
            } catch (e) {
                showToastMsg("Connection Error: " + e.message, 'error');
            }
        });
    };

    window.deleteSubmission = async function(id) {
        id = Number(id) || 0;
        if (!id) return;
        confirmAction('Permanent Deletion', 'Are you sure you want to remove this application record? This action cannot be undone.', async function() {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);
            attachAdmissionsCsrf(formData);

            try {
                const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
                const result = await res.json();
                if (result.success) {
                    showToastMsg('Application deleted successfully', 'success');
                    window.refreshAdmissions();
                } else {
                    showToastMsg(result.message || 'Delete failed', 'error');
                }
            } catch (e) {
                showToastMsg("Connection Error: " + e.message, 'error');
            }
        });
    };

    window.applyFilters = function(e) {
        if (e && typeof e.preventDefault === 'function') e.preventDefault();
        const form = (e && e.target && e.target.tagName === 'FORM') ? e.target : document.getElementById('filterForm');
        if (!form) return;
        const formData = new FormData(form);
        const params = new URLSearchParams(formData);
        const url = 'student_admissions.php?' + params.toString();
        
        if (typeof window.loadModule === 'function') {
            window.loadModule(url, null, true);
        } else {
            window.location.search = params.toString();
        }
    };

    window.resetFilters = function() {
        if (typeof window.loadModule === 'function') {
            window.loadModule('student_admissions.php', null, true);
        } else {
            window.location.href = 'student_admissions.php';
        }
    };

    window.openEnrollmentModal = async function() {
        const id = Number(document.getElementById('currentSubId')?.value) || 0;
        if (!id) return;
        const formData = new FormData();
        formData.append('action', 'prepare_enrollment');
        formData.append('id', id);
        attachAdmissionsCsrf(formData);

        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            if (result.success) {
                const enrollSubIdEl = document.getElementById('enrollSubId');
                if (enrollSubIdEl) enrollSubIdEl.value = id;
                
                let name = result.submission.applicant_name || '';
                if (!name) {
                    const possibleNames = ['fullname', 'full name', 'name', 'firstname', 'full_name'];
                    for (const key of possibleNames) {
                        if (result.data && result.data[key]) {
                            name = result.data[key];
                            break;
                        }
                    }
                }
                const efName = document.getElementById('ef_name');
                if (efName) efName.value = name;
                
                const efRoll = document.getElementById('ef_roll');
                if (efRoll) efRoll.value = result.suggested_roll || '';
                
                const efPhone = document.getElementById('ef_phone');
                if (efPhone) efPhone.value = result.data.phone || result.data.phonenumber || result.data.contact || result.data['phone number'] || '';
                
                const efEmail = document.getElementById('ef_email');
                if (efEmail) efEmail.value = result.data.email || result.data.emailaddress || result.data['email address'] || '';
                
                const gender = ((result.data && (result.data.gender || result.data.sex)) || '').toLowerCase();
                const photo = (result.data && (result.data.profile_photo || result.data.photo || result.data.profilepic || result.data.profile_pic || result.data.image)) || 'placeholder.png';
                
                let imgInput = document.getElementById('ef_image');
                if (!imgInput) {
                    imgInput = document.createElement('input');
                    imgInput.type = 'hidden';
                    imgInput.name = 'student_image';
                    imgInput.id = 'ef_image';
                    document.getElementById('enrollForm')?.appendChild(imgInput);
                }
                imgInput.value = photo;
                
                const efGender = document.getElementById('ef_gender');
                if (efGender) {
                    if (['male', 'm'].includes(gender)) efGender.value = 'male';
                    else if (['female', 'f'].includes(gender)) efGender.value = 'female';
                }

                let sessHtml = '';
                (result.sessions || []).forEach(s => {
                    sessHtml += `<option value="${escapeHtml(s.id)}" ${s.id == result.active_session_id ? 'selected' : ''}>${escapeHtml(s.name)}</option>`;
                });
                const efSession = document.getElementById('ef_session');
                if (efSession) efSession.innerHTML = sessHtml;

                let classHtml = '<option value="">Select Class</option>';
                (result.classes || []).forEach(c => {
                    classHtml += `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`;
                });
                const efClass = document.getElementById('ef_class');
                if (efClass) efClass.innerHTML = classHtml;

                let deptHtml = '<option value="">Select Department</option>';
                (result.depts || []).forEach(d => {
                    deptHtml += `<option value="${escapeHtml(d.id)}" ${d.id == result.dept_id ? 'selected' : ''}>${escapeHtml(d.name)}</option>`;
                });
                const efDept = document.getElementById('ef_dept');
                if (efDept) efDept.innerHTML = deptHtml;

                window.allAdmissionsTechs = result.techs || [];
                const techSelect = document.getElementById('ef_tech');
                
                if (efDept) {
                    efDept.onchange = function() {
                        const did = this.value;
                        let techHtml = '<option value="">Select Technology</option>';
                        (window.allAdmissionsTechs || []).filter(t => t.dept_id == did).forEach(t => {
                            techHtml += `<option value="${escapeHtml(t.id)}">${escapeHtml(t.name)}</option>`;
                        });
                        if (techSelect) techSelect.innerHTML = techHtml;
                    };
                }
                
                if (result.dept_id > 0) {
                    if (efDept) {
                        efDept.value = result.dept_id;
                        efDept.dispatchEvent(new Event('change'));
                    }
                    if (result.tech_id > 0 && techSelect) {
                        techSelect.value = result.tech_id;
                    }
                } else if (result.tech_id > 0) {
                    const matchedTech = (result.techs || []).find(t => t.id == result.tech_id);
                    if (matchedTech && efDept) {
                        efDept.value = matchedTech.dept_id;
                        efDept.dispatchEvent(new Event('change'));
                        if (techSelect) techSelect.value = result.tech_id;
                    }
                } else {
                    let techHtml = '<option value="">Select Technology</option>';
                    (result.techs || []).forEach(t => {
                        techHtml += `<option value="${escapeHtml(t.id)}">${escapeHtml(t.name)}</option>`;
                    });
                    if (techSelect) techSelect.innerHTML = techHtml;
                }

                const standardKeys = [
                    'fullname', 'full name', 'name', 'firstname', 'full_name', 
                    'phone', 'phonenumber', 'contact', 'phone number', 
                    'email', 'emailaddress', 'email address', 
                    'gender', 'sex', 'session_id', 'class_name', 'department_id', 'technology_id',
                    'program', 'course', 'technology', 'department', 'dept'
                ];
                if (result.tech_matched_key) {
                    standardKeys.push(result.tech_matched_key);
                }
                if (result.dept_matched_key) {
                    standardKeys.push(result.dept_matched_key);
                }
                
                let extraHtml = '';
                if (result.data) {
                    for (const [key, val] of Object.entries(result.data)) {
                        if (!standardKeys.includes(key)) {
                            const label = escapeHtml(key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()));
                            const safeKey = escapeHtml(key);
                            const safeVal = escapeHtml(val || '');
                            extraHtml += `
                                <div class="enroll-input-group">
                                    <label class="enroll-label">${label} <span class="badge bg-primary bg-opacity-10 text-primary ms-1 badge-custom-field">Custom</span></label>
                                    <input type="text" name="${safeKey}" value="${safeVal}" class="enroll-input">
                                </div>
                            `;
                        }
                    }
                }
                const dynamicContainer = document.getElementById('dynamicFieldsContainer');
                if (dynamicContainer) dynamicContainer.innerHTML = extraHtml;

                const enrollModal = document.getElementById('enrollModal');
                showElement(enrollModal);
            } else {
                showToastMsg(result.message || 'Failed to prepare enrollment data', 'error');
            }
        } catch (e) {
            showToastMsg("Transmission Error: " + e.message, 'error');
        }
    };

    window.closeEnrollModal = function() {
        const enrollModal = document.getElementById('enrollModal');
        hideElement(enrollModal);
    };

    window.submitEnrollment = async function() {
        const btn = document.getElementById('btnSubmitEnroll');
        if (!btn) return;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing Enrollment...';

        const form = document.getElementById('enrollForm');
        const formData = new FormData(form);
        formData.append('action', 'complete_enrollment');
        attachAdmissionsCsrf(formData);

        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            
            if (result.success) {
                showToastMsg(`
                    <div class="text-start">
                        <strong>Student Enrolled Successfully!</strong><br>
                        <small class="d-block mt-2">Credentials Generated:</small>
                        <div class="credentials-box">
                            <strong>Username:</strong> ${escapeHtml(result.username)}<br>
                            <strong>Password:</strong> ${escapeHtml(result.password)}
                        </div>
                        <p class="credentials-note">Please save these for the student.</p>
                    </div>
                `, 'success', 15000);
                window.closeEnrollModal();
                window.closeDetailsModal();
                window.refreshAdmissions();
            } else {
                showToastMsg(result.message || 'Enrollment failed', 'error');
                btn.disabled = false;
                btn.innerHTML = original;
            }
        } catch (e) {
            showToastMsg("Connection Error: " + e.message, 'error');
            btn.disabled = false;
            btn.innerHTML = original;
        }
    };

    document.addEventListener('click', function(e) {
        const pageBtn = e.target.closest('[data-admissions-page-url]');
        if (pageBtn) {
            e.preventDefault();
            window.refreshAdmissions(pageBtn.dataset.admissionsPageUrl || 'student_admissions.php');
            return;
        }

        const actionEl = e.target.closest('[data-admissions-action]');
        if (!actionEl) return;
        const action = actionEl.dataset.admissionsAction;

        if (action === 'download-attachments') window.downloadAttachments(actionEl.dataset.id, actionEl.dataset.refId, actionEl);
        else if (action === 'export') window.exportCSV(actionEl.dataset.format || 'csv');
        else if (action === 'refresh') window.refreshAdmissions();
        else if (action === 'reset-filters') window.resetFilters();
        else if (action === 'view-submission') window.viewSubmissionDetails(actionEl.dataset.id, actionEl.dataset.refId, actionEl.dataset.status);
        else if (action === 'delete-submission') window.deleteSubmission(actionEl.dataset.id);
        else if (action === 'close-details') window.closeDetailsModal();
        else if (action === 'trigger-reject') window.triggerRejectFlow();
        else if (action === 'cancel-reject') window.cancelRejectFlow();
        else if (action === 'show-reject') window.showRejectDropdown();
        else if (action === 'open-enrollment') window.openEnrollmentModal();
        else if (action === 'close-enroll') window.closeEnrollModal();
        else if (action === 'submit-enrollment') window.submitEnrollment();
    });

    document.addEventListener('submit', function(e) {
        if (e.target && e.target.id === 'filterForm') {
            window.applyFilters(e);
        }
    });

})();


