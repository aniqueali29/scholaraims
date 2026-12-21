(function() {
    'use strict';

    if (window.admissionsEventController) {
        window.admissionsEventController.abort();
    }
    const admissionsEventController = new AbortController();
    window.admissionsEventController = admissionsEventController;
    const admissionsEventOptions = { signal: admissionsEventController.signal };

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
        const form = document.querySelector('form#filterForm.filter-bar');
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
                previewForm.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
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
                addInput('csrf_token', getAdmissionsCsrfToken());
                addInput('status', formData.get('status') || '');
                addInput('search', formData.get('search') || '');
                addInput('session_id', formData.get('session_id') || '');
                ['archive', 'assignee', 'document_status', 'date_from', 'date_to', 'score_min', 'score_max'].forEach(name => addInput(name, formData.get(name) || ''));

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

    function renderAdmissionActivity(items) {
        const list = document.getElementById('admissionActivityList');
        if (!list) return;
        if (!Array.isArray(items) || items.length === 0) {
            list.innerHTML = '<div class="text-muted small">No review activity recorded yet.</div>';
            return;
        }
        list.innerHTML = items.map(item => `
            <div class="admission-activity-item">
                <div><strong>${escapeHtml(String(item.event_type || 'activity').replace(/_/g, ' '))}:</strong> ${escapeHtml(item.message || '')}</div>
                <div class="admission-activity-meta">${escapeHtml(item.actor_email || 'System')} · ${escapeHtml(item.created_at || '')}</div>
            </div>
        `).join('');
    }

    function renderAdmissionDuplicates(items) {
        const panel = document.getElementById('admissionDuplicatePanel');
        if (!panel) return;
        if (!Array.isArray(items) || items.length === 0) {
            panel.innerHTML = '';
            hideElement(panel);
            return;
        }
        panel.innerHTML = `
            <div class="admission-duplicate-title"><i class="fas fa-triangle-exclamation"></i> Possible duplicate applicant</div>
            <div class="admission-duplicate-list">${items.map(item => `
                <div class="admission-duplicate-item">
                    <strong>${escapeHtml(item.label || 'Unknown')}</strong> · ${escapeHtml(item.reference || '')}
                    <div class="small">${escapeHtml(String(item.source || '').replace('_', ' '))} · ${escapeHtml(String(item.status || '').replace('_', ' '))} · matched ${escapeHtml((item.fields || []).join(', '))}</div>
                </div>
            `).join('')}</div>`;
        showElement(panel);
    }

    window.downloadAttachments = async function(id, refId, btn) {
        if (btn && btn.dataset.admissionsDownloadBusy === '1') return;

        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.dataset.admissionsDownloadBusy = '1';
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        }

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
                delete btn.dataset.admissionsDownloadBusy;
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }
    };

    window.viewSubmissionDetails = async function(id, refId, status) {
        const content = document.getElementById('modalDataContent');
        if (content && window.SAOperationalLoaders) window.SAOperationalLoaders.showAdmissionDetails(content);
        else if (content && window.SASkeleton) window.SASkeleton.replace(content, 'details', 'Loading admission application details');
        
        const modalRefEl = document.getElementById('modalRefId');
        if (modalRefEl) modalRefEl.textContent = refId;
        const currentSubIdEl = document.getElementById('currentSubId');
        if (currentSubIdEl) currentSubIdEl.value = id;
        const detailsModal = document.getElementById('detailsModal');
        if (detailsModal) {
            detailsModal.dataset.refId = refId || '';
            detailsModal.dataset.status = status || '';
        }
        showElement(detailsModal);

        const btnRejectInit = document.getElementById('btnRejectInit');
        const btnConvert = document.getElementById('btnConvert');
        const btnStartReview = document.getElementById('btnStartReview');
        const btnApprove = document.getElementById('btnApprove');
        const btnMarkDuplicate = document.getElementById('btnMarkDuplicate');
        
        window.cancelRejectFlow();
        
        [btnStartReview, btnApprove, btnMarkDuplicate, btnRejectInit, btnConvert].forEach(hideElement);
        if (status === 'pending') {
            showElement(btnStartReview);
            showElement(btnRejectInit);
        } else if (status === 'under_review') {
            showElement(btnApprove);
            showElement(btnRejectInit);
        } else if (status === 'approved') {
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
                const documentStatus = document.getElementById('documentStatus');
                if (documentStatus) documentStatus.value = result.submission?.document_status || 'pending';
                const reviewer = document.getElementById('admissionReviewer');
                if (reviewer) reviewer.value = String(result.submission?.assigned_to_user_id || 0);
                renderAdmissionActivity(result.activity || []);
                renderAdmissionDuplicates(result.duplicates || []);
                if ((status === 'pending' || status === 'under_review') && (result.duplicates || []).length > 0) showElement(btnMarkDuplicate);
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

                if (uniqueFields.size === 0) {
                    html += '<div class="col-12"><div class="text-muted small py-2">No custom form fields recorded for this applicant.</div></div>';
                }
                html += '</div>';
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
                else if (window.SASkeleton) window.SASkeleton.hide(content);
                content.innerHTML = html;

                // Render documents panel if documents exist
                const docsPanel = document.getElementById('modalDocumentsPanel');
                const docsList = document.getElementById('modalDocumentsList');
                const docsCountEl = document.getElementById('modalDocumentsCount');
                if (docsPanel && docsList) {
                    const docs = result.documents || [];
                    if (docs.length > 0) {
                        if (docsCountEl) docsCountEl.textContent = `${docs.length} File${docs.length > 1 ? 's' : ''}`;
                        docsList.innerHTML = docs.map(d => {
                            const isImg = d.is_image;
                            const isPdf = d.is_pdf;
                            const icon = isImg ? 'fa-file-image text-primary' : (isPdf ? 'fa-file-pdf text-danger' : 'fa-file-lines text-secondary');
                            const viewUrl = `../api/view_attachment.php?file=${encodeURIComponent(d.file_path)}`;
                            return `
                                <div class="col-md-6">
                                    <div class="card p-2 border rounded-3 h-100 bg-light-subtle d-flex flex-row align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-2 text-truncate me-2">
                                            <i class="fas ${icon} fa-2x"></i>
                                            <div class="text-truncate">
                                                <div class="fw-bold small text-truncate" title="${escapeHtml(d.label)}">${escapeHtml(d.label)}</div>
                                                <div class="text-muted" style="font-size: 0.72rem;">${escapeHtml((d.extension || 'file').toUpperCase())}</div>
                                            </div>
                                        </div>
                                        <a href="${viewUrl}" target="_blank" class="btn btn-sm btn-outline-primary px-2 py-1 text-nowrap" style="font-size: 0.75rem;">
                                            <i class="fas fa-arrow-up-right-from-square me-1"></i>Inspect
                                        </a>
                                    </div>
                                </div>`;
                        }).join('');
                        showElement(docsPanel);
                    } else {
                        hideElement(docsPanel);
                    }
                }

                // Render program quota banner if available
                const quotaBanner = document.getElementById('modalQuotaBanner');
                const progNameEl = document.getElementById('modalQuotaProgramName');
                const progStatusEl = document.getElementById('modalQuotaStatus');
                const progBadgeEl = document.getElementById('modalQuotaAvailableBadge');
                if (quotaBanner && result.program_quota) {
                    const pq = result.program_quota;
                    if (progNameEl) progNameEl.textContent = `${pq.technology_name} (Program Intake)`;
                    if (progStatusEl) {
                        if (pq.seat_capacity > 0) {
                            progStatusEl.textContent = `Year 1 capacity: ${pq.seat_capacity} | Enrolled: ${pq.enrolled_count} | Reserved: ${pq.reserved_count}`;
                        } else {
                            progStatusEl.textContent = `Year 1 enrolled: ${pq.enrolled_count} | Open Enrollment (No Seat Cap)`;
                        }
                    }
                    if (progBadgeEl) {
                        if (pq.seat_capacity > 0) {
                            if (pq.is_at_capacity) {
                                progBadgeEl.className = 'badge bg-danger text-white border px-2 py-1 fw-bold';
                                progBadgeEl.innerHTML = '<i class="fas fa-lock me-1"></i>Intake Full (0 Seats)';
                            } else {
                                progBadgeEl.className = 'badge bg-white text-success border border-success-subtle px-2 py-1 fw-bold';
                                progBadgeEl.textContent = `${pq.available_seats} Seats Available (${pq.occupancy_pct}% Filled)`;
                            }
                        } else {
                            progBadgeEl.className = 'badge bg-white text-primary border px-2 py-1 fw-bold';
                            progBadgeEl.textContent = 'Unlimited Capacity';
                        }
                    }
                    showElement(quotaBanner);
                } else if (quotaBanner) {
                    hideElement(quotaBanner);
                }
            } else {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
                else if (window.SASkeleton) window.SASkeleton.hide(content);
                content.innerHTML = `<div class="alert alert-danger rounded-4">${escapeHtml(result.message || 'Failed to load details')}</div>`;
            }
        } catch (e) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
            else if (window.SASkeleton) window.SASkeleton.hide(content);
            content.innerHTML = `<div class="alert alert-danger rounded-4">Transmission Error: ${escapeHtml(e.message)}</div>`;
        }
    };

    window.closeDetailsModal = function() {
        const detailsModal = document.getElementById('detailsModal');
        const content = document.getElementById('modalDataContent');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
        else if (window.SASkeleton) window.SASkeleton.hide(content);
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
        const allowedStatuses = ['pending', 'under_review', 'approved', 'rejected', 'withdrawn', 'duplicate'];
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

    window.setApplicationArchived = async function(id, archived) {
        id = Number(id) || 0;
        if (!id) return;
        const isArchiving = String(archived) === '1';
        confirmAction(isArchiving ? 'Archive Application' : 'Restore Application', isArchiving ? 'Move this application to archived records?' : 'Restore this application to active records?', async function() {
            const formData = new FormData();
            formData.append('action', 'set_archived');
            formData.append('id', id);
            formData.append('archived', isArchiving ? '1' : '0');
            attachAdmissionsCsrf(formData);

            try {
                const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
                const result = await res.json();
                if (result.success) {
                    showToastMsg(isArchiving ? 'Application archived' : 'Application restored', 'success');
                    window.refreshAdmissions();
                } else {
                    showToastMsg(result.message || 'Archive update failed', 'error');
                }
            } catch (e) {
                showToastMsg("Connection Error: " + e.message, 'error');
            }
        });
    };

    window.saveDocumentStatus = async function() {
        const id = Number(document.getElementById('currentSubId')?.value) || 0;
        const status = document.getElementById('documentStatus')?.value || 'pending';
        if (!id) return;
        const formData = new FormData();
        formData.append('action', 'update_document_status');
        formData.append('id', id);
        formData.append('document_status', status);
        attachAdmissionsCsrf(formData);
        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            if (!result.success) throw new Error(result.message || 'Document update failed');
            showToastMsg('Document status updated', 'success');
            window.refreshAdmissions();
        } catch (e) {
            showToastMsg(e.message, 'error');
        }
    };

    window.addAdmissionInternalNote = async function() {
        const id = Number(document.getElementById('currentSubId')?.value) || 0;
        const noteInput = document.getElementById('admissionInternalNote');
        const note = noteInput?.value.trim() || '';
        if (!id || !note) {
            showToastMsg('Enter an internal note first.', 'warning');
            return;
        }
        const formData = new FormData();
        formData.append('action', 'add_internal_note');
        formData.append('id', id);
        formData.append('note', note);
        attachAdmissionsCsrf(formData);
        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            if (!result.success) throw new Error(result.message || 'Unable to save note');
            if (noteInput) noteInput.value = '';
            showToastMsg('Internal note added', 'success');
            const modal = document.getElementById('detailsModal');
            await window.viewSubmissionDetails(id, modal?.dataset.refId || '', modal?.dataset.status || '');
        } catch (e) {
            showToastMsg(e.message, 'error');
        }
    };

    window.saveAdmissionReviewer = async function() {
        const id = Number(document.getElementById('currentSubId')?.value) || 0;
        const reviewerId = Number(document.getElementById('admissionReviewer')?.value) || 0;
        if (!id) return;
        const formData = new FormData();
        formData.append('action', 'assign_reviewer');
        formData.append('id', id);
        formData.append('reviewer_id', String(reviewerId));
        attachAdmissionsCsrf(formData);
        try {
            const res = await fetch('student_admissions.php?ajax=1', { method: 'POST', body: formData });
            const result = await res.json();
            if (!result.success) throw new Error(result.message || 'Assignment failed');
            showToastMsg(reviewerId ? 'Reviewer assigned' : 'Reviewer assignment removed', 'success');
            const modal = document.getElementById('detailsModal');
            await window.viewSubmissionDetails(id, modal?.dataset.refId || '', modal?.dataset.status || '');
        } catch (e) {
            showToastMsg(e.message, 'error');
        }
    };

    window.applyFilters = function(e) {
        if (e && typeof e.preventDefault === 'function') e.preventDefault();
        const form = (e && e.target && e.target.tagName === 'FORM') ? e.target : document.querySelector('form#filterForm.filter-bar');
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

    window.resetAdmissionFilters = function() {
        if (typeof window.loadModule === 'function') {
            window.loadModule('student_admissions.php', null, true);
        } else {
            window.location.href = 'student_admissions.php';
        }
    };

    window.openEnrollmentModal = async function() {
        const id = Number(document.getElementById('currentSubId')?.value) || 0;
        if (!id) return;
        const enrollModal = document.getElementById('enrollModal');
        const enrollModalBody = enrollModal?.querySelector('.details-body');
        showElement(enrollModal);
        if (enrollModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showEnrollment(enrollModalBody);
        else if (enrollModalBody && window.SASkeleton) window.SASkeleton.show(enrollModalBody, 'form', 'Loading enrollment form');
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
                
                let name = result.applicant_identity?.name || result.submission.applicant_name || '';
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
                if (efRoll) efRoll.value = '';
                
                const efPhone = document.getElementById('ef_phone');
                if (efPhone) efPhone.value = result.data.phone || result.data.phonenumber || result.data.contact || result.data['phone number'] || '';
                
                const efEmail = document.getElementById('ef_email');
                if (efEmail) efEmail.value = result.applicant_identity?.email || result.data.email || result.data.emailaddress || result.data['email address'] || '';
                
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

                const admissionType = String((result.data && (result.data.admission_type || result.data.admissiontype || result.data['admission type'])) || 'regular').toLowerCase();
                const efAdmissionType = document.getElementById('ef_admission_type');
                if (efAdmissionType && ['regular', 'direct_2nd_year', 'transfer', 'readmission'].includes(admissionType)) {
                    efAdmissionType.value = admissionType;
                }

                const shiftValue = String((result.data && (result.data.shift || result.data.session_shift || result.data['shift'])) || 'Morning').toLowerCase();
                const efShift = document.getElementById('ef_shift');
                if (efShift) {
                    if (shiftValue === 'evening') efShift.value = 'Evening';
                    else if (shiftValue === 'weekend') efShift.value = 'Weekend';
                    else efShift.value = 'Morning';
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
                const ensureClassOption = (value) => {
                    if (!efClass || !value) return;
                    const exists = Array.from(efClass.options).some(opt => opt.value === value);
                    if (!exists) {
                        const opt = document.createElement('option');
                        opt.value = value;
                        opt.textContent = value;
                        efClass.appendChild(opt);
                    }
                    efClass.value = value;
                };
                const submittedClass = String((result.data && (result.data.class_name || result.data.class || result.data['class name'])) || '');
                if (submittedClass) {
                    ensureClassOption(submittedClass);
                }
                if (efAdmissionType && efClass) {
                    efAdmissionType.addEventListener('change', function() {
                        if (this.value === 'direct_2nd_year' && !efClass.value) {
                            ensureClassOption('2nd Year');
                        }
                    });
                    efAdmissionType.dispatchEvent(new Event('change'));
                }

                let deptHtml = '<option value="">Select Program Group</option>';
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
                    'program', 'course', 'technology', 'department', 'dept',
                    'admission_type', 'admissiontype', 'admission type', 'shift', 'session_shift'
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

                const quotaOverride = document.getElementById('ef_override_quota');
                const quotaOverrideReason = document.getElementById('ef_override_quota_reason');
                const quotaOverrideWrap = document.getElementById('enrollSeatQuotaOverrideWrap');
                if (quotaOverride) quotaOverride.checked = false;
                if (quotaOverrideReason) quotaOverrideReason.value = '';
                if (quotaOverrideWrap) hideElement(quotaOverrideWrap);

                function updateEnrollQuotaNotice() {
                    const noticeEl = document.getElementById('enrollSeatQuotaNotice');
                    const textEl = document.getElementById('enrollSeatQuotaText');
                    const badgeEl = document.getElementById('enrollSeatQuotaBadge');
                    const overrideWrap = document.getElementById('enrollSeatQuotaOverrideWrap');
                    const selTechId = Number(techSelect?.value) || 0;
                    if (!selTechId || !window.allAdmissionsTechs) {
                        if (noticeEl) hideElement(noticeEl);
                        if (overrideWrap) hideElement(overrideWrap);
                        return;
                    }
                    const t = window.allAdmissionsTechs.find(item => item.id == selTechId);
                    if (noticeEl && t) {
                        showElement(noticeEl);
                        const cap = Number(t.seat_capacity) || 0;
                        if (cap > 0) {
                            textEl.textContent = `Annual Year 1 intake: ${cap} Seats Maximum`;
                            badgeEl.className = 'badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1';
                            badgeEl.textContent = `${cap} Max Seats`;
                        } else {
                            textEl.textContent = 'Open Intake (No Program Seat Limit)';
                            badgeEl.className = 'badge bg-secondary-subtle text-secondary border px-2 py-1';
                            badgeEl.textContent = 'Unlimited';
                        }
                    }
                }
                if (techSelect) {
                    techSelect.addEventListener('change', updateEnrollQuotaNotice);
                    updateEnrollQuotaNotice();
                }

                if (enrollModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(enrollModalBody);
                else if (enrollModalBody && window.SASkeleton) window.SASkeleton.hide(enrollModalBody);
            } else {
                if (enrollModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(enrollModalBody);
                else if (enrollModalBody && window.SASkeleton) window.SASkeleton.hide(enrollModalBody);
                hideElement(enrollModal);
                showToastMsg(result.message || 'Failed to prepare enrollment data', 'error');
            }
        } catch (e) {
            if (enrollModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(enrollModalBody);
            else if (enrollModalBody && window.SASkeleton) window.SASkeleton.hide(enrollModalBody);
            hideElement(enrollModal);
            showToastMsg("Transmission Error: " + e.message, 'error');
        }
    };

    window.closeEnrollModal = function() {
        const enrollModal = document.getElementById('enrollModal');
        const enrollModalBody = enrollModal?.querySelector('.details-body');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(enrollModalBody);
        else if (window.SASkeleton) window.SASkeleton.hide(enrollModalBody);
        hideElement(enrollModal);
    };

    window.submitEnrollment = async function() {
        const btn = document.getElementById('btnSubmitEnroll');
        if (!btn) return;
        const overrideCheckbox = document.getElementById('ef_override_quota');
        const overrideReason = document.getElementById('ef_override_quota_reason');
        if (overrideCheckbox?.checked && !overrideReason?.value.trim()) {
            showToastMsg('Enter a reason for overriding the program seat capacity.', 'error');
            overrideReason?.focus();
            return;
        }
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
                const delivery = result.email_delivery?.status || 'skipped';
                const deliveryMessages = {
                    sent: 'A secure password setup link was emailed to the student.',
                    queued: 'The secure password setup email is queued for delivery.',
                    simulated: 'Email delivery is in simulation mode; no message reached the student.',
                    skipped: 'Email delivery is disabled; no message reached the student.',
                    failed: 'The account was created, but the setup email failed.',
                };
                showToastMsg(`
                    <div class="text-start">
                        <strong>Student Enrolled Successfully!</strong><br>
                        <small class="d-block mt-2">Student account created:</small>
                        <div class="credentials-box">
                            <strong>Username:</strong> ${escapeHtml(result.username)}
                        </div>
                        <p class="credentials-note">${deliveryMessages[delivery] || deliveryMessages.failed}</p>
                    </div>
                `, 'success', 15000);
                window.closeEnrollModal();
                window.closeDetailsModal();
                window.refreshAdmissions();
            } else {
                showToastMsg(result.message || 'Enrollment failed', 'error');
                if (result.message && result.message.includes('capacity')) {
                    const overrideWrap = document.getElementById('enrollSeatQuotaOverrideWrap');
                    if (overrideWrap) showElement(overrideWrap);
                }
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
        const kpi = e.target.closest('[data-admissions-status-filter]');
        if (kpi) {
            const status = document.querySelector('#filterForm select[name="status"]');
            if (status) status.value = kpi.dataset.admissionsStatusFilter || '';
            window.applyFilters();
            return;
        }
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
        else if (action === 'reset-filters') window.resetAdmissionFilters();
        else if (action === 'view-submission') window.viewSubmissionDetails(actionEl.dataset.id, actionEl.dataset.refId, actionEl.dataset.status);
        else if (action === 'view-student') {
            const url = 'students.php?search_roll=' + encodeURIComponent(actionEl.dataset.roll || '');
            if (typeof window.loadModule === 'function') window.loadModule(url, null, true);
            else window.location.href = url;
        }
        else if (action === 'set-archived') window.setApplicationArchived(actionEl.dataset.id, actionEl.dataset.archived);
        else if (action === 'close-details') window.closeDetailsModal();
        else if (action === 'trigger-reject') window.triggerRejectFlow();
        else if (action === 'cancel-reject') window.cancelRejectFlow();
        else if (action === 'show-reject') window.showRejectDropdown();
        else if (action === 'start-review') window.updateSubStatus('under_review');
        else if (action === 'approve-application') window.updateSubStatus('approved');
        else if (action === 'save-document-status') window.saveDocumentStatus();
        else if (action === 'add-internal-note') window.addAdmissionInternalNote();
        else if (action === 'save-reviewer') window.saveAdmissionReviewer();
        else if (action === 'mark-duplicate') window.updateSubStatus('duplicate');
        else if (action === 'open-enrollment') window.openEnrollmentModal();
        else if (action === 'close-enroll') window.closeEnrollModal();
        else if (action === 'submit-enrollment') window.submitEnrollment();
    }, admissionsEventOptions);

    document.addEventListener('submit', function(e) {
        if (e.target && e.target.matches('form#filterForm.filter-bar')) {
            window.applyFilters(e);
        }
    }, admissionsEventOptions);

    document.addEventListener('keydown', function(e) {
        const kpi = e.target.closest?.('[data-admissions-status-filter]');
        if (kpi && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            kpi.click();
        }
    }, admissionsEventOptions);

    // ────────────────────────────────────────────────────────────────
    // Program Seat Quotas Interactive Controls (Search, Filter, Expand)
    // ────────────────────────────────────────────────────────────────
    function initQuotaWidgetControls() {
        const searchInput = document.getElementById('quotaProgramSearch');
        const clearBtn = document.getElementById('quotaSearchClear');
        const toggleBtn = document.getElementById('toggleAllQuotasBtn');
        const resetBtn = document.getElementById('quotaResetFiltersBtn');
        const filterBtns = document.querySelectorAll('[data-quota-filter]');
        const cardCols = document.querySelectorAll('.quota-card-col');
        const noMatch = document.getElementById('quotaNoMatchState');
        if (!cardCols.length) return;

        let currentFilter = 'all';
        let currentQuery = '';
        let isExpanded = false;

        function applyQuotaFiltering() {
            let visibleCount = 0;
            const query = currentQuery.toLowerCase().trim();

            cardCols.forEach(col => {
                const techName = col.dataset.techName || '';
                const deptName = col.dataset.deptName || '';
                const cap = parseInt(col.dataset.cap || '0', 10);
                const alloc = parseInt(col.dataset.alloc || '0', 10);
                const pct = parseFloat(col.dataset.pct || '0');
                const isFull = col.dataset.isFull === '1';
                const isExtra = col.classList.contains('quota-card-extra');

                // Check text query
                const matchesQuery = !query || techName.includes(query) || deptName.includes(query);

                // Check chip filter
                let matchesChip = true;
                if (currentFilter === 'limited') {
                    matchesChip = cap > 0;
                } else if (currentFilter === 'near_capacity') {
                    matchesChip = isFull || (cap > 0 && pct >= 80);
                } else if (currentFilter === 'active') {
                    matchesChip = alloc > 0;
                }

                const matchesCriteria = matchesQuery && matchesChip;

                // Collapsed state logic: If searching or filtering, reveal all matches; otherwise obey isExpanded
                let shouldShow = false;
                if (matchesCriteria) {
                    if (query || currentFilter !== 'all' || isExpanded || !isExtra) {
                        shouldShow = true;
                    }
                }

                if (shouldShow) {
                    col.classList.remove('is-hidden');
                    visibleCount++;
                } else {
                    col.classList.add('is-hidden');
                }
            });

            if (noMatch) {
                if (visibleCount === 0) {
                    noMatch.classList.remove('is-hidden');
                } else {
                    noMatch.classList.add('is-hidden');
                }
            }

            if (toggleBtn) {
                if (query || currentFilter !== 'all') {
                    toggleBtn.style.display = 'none';
                } else {
                    toggleBtn.style.display = '';
                    const textEl = toggleBtn.querySelector('.quota-toggle-text');
                    const iconEl = toggleBtn.querySelector('i');
                    if (isExpanded) {
                        if (textEl) textEl.textContent = 'Show Less';
                        if (iconEl) iconEl.className = 'fas fa-angles-up me-1';
                    } else {
                        if (textEl) textEl.textContent = `Show All (${cardCols.length})`;
                        if (iconEl) iconEl.className = 'fas fa-angles-down me-1';
                    }
                }
            }

            if (clearBtn) {
                if (query) clearBtn.classList.remove('is-hidden');
                else clearBtn.classList.add('is-hidden');
            }
        }

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                currentQuery = this.value;
                applyQuotaFiltering();
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                if (searchInput) searchInput.value = '';
                currentQuery = '';
                applyQuotaFiltering();
                if (searchInput) searchInput.focus();
            });
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function() {
                isExpanded = !isExpanded;
                toggleBtn.dataset.expanded = isExpanded ? '1' : '0';
                applyQuotaFiltering();
            });
        }

        filterBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                filterBtns.forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                currentFilter = this.dataset.quotaFilter || 'all';
                applyQuotaFiltering();
            });
        });

        if (resetBtn) {
            resetBtn.addEventListener('click', function() {
                if (searchInput) searchInput.value = '';
                currentQuery = '';
                currentFilter = 'all';
                filterBtns.forEach(b => {
                    if (b.dataset.quotaFilter === 'all') b.classList.add('active');
                    else b.classList.remove('active');
                });
                isExpanded = false;
                applyQuotaFiltering();
            });
        }

        applyQuotaFiltering();
    }

    initQuotaWidgetControls();

})();


