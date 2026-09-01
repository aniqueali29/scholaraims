/**
 * ScholarAIMS - Subjects Management Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

(function() {
    'use strict';

    function notify(message, type = 'danger') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function filterSubjects() {
        const classEl = document.getElementById('classFilter');
        const techEl = document.getElementById('techFilter');
        const secEl = document.getElementById('sectionFilter');
        const archiveEl = document.getElementById('archiveFilter');
        const teacherEl = document.getElementById('teacherFilter');
        const searchEl = document.getElementById('subjectSearch');

        const classVal = classEl ? classEl.value : '';
        const techVal = techEl ? techEl.value : '';
        const secVal = secEl ? secEl.value : '';
        const archiveVal = archiveEl ? archiveEl.value : 'active';
        const teacherVal = teacherEl ? teacherEl.value : '';
        const searchVal = searchEl ? searchEl.value.trim() : '';
        let url = 'subjects.php?';

        const params = new URLSearchParams();
        if (classVal) params.append('class', classVal);
        if (techVal) params.append('technology', techVal);
        if (secVal) params.append('section', secVal);
        if (archiveVal === 'archived') params.append('archive', 'archived');
        if (teacherVal) params.append('assigned_teacher', teacherVal);
        if (searchVal) params.append('search', searchVal);

        url += params.toString();

        if (typeof window.loadModule === 'function') {
            window.loadModule(url);
        } else {
            window.location.href = url;
        }
    }

    function submitAddSubjectForm(event, form) {
        event.preventDefault();
        if (typeof event.stopPropagation === 'function') event.stopPropagation();

        if (form.getAttribute('data-submitting') === 'true') return;
        form.setAttribute('data-submitting', 'true');

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.innerHTML : 'Add Subject';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
        }

        const fd = new FormData(form);
        const isAjaxContext = typeof window.loadModule === 'function';
        const targetUrl = isAjaxContext ? 'subjects.php?ajax=1' : 'subjects.php';
        if (isAjaxContext) fd.append('ajax', '1');

        fetch(targetUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: fd
        })
        .then(r => {
            const contentType = r.headers.get('content-type');
            if (contentType && contentType.includes('application/json')) {
                return r.json().then(data => ({ json: data }));
            }
            return r.text().then(text => ({ text: text }));
        })
        .then(response => {
            if (response.json) {
                const data = response.json;
                if (data.status === 'success') {
                    notify(data.message, 'success');
                    form.reset();
                    if (isAjaxContext && typeof window.loadModule === 'function') {
                        window.loadModule('subjects.php');
                    }
                } else {
                    notify(data.message, 'danger');

                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalText;
                    }
                }
            } else {
                console.error("Received HTML instead of JSON");
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error('Submit error:', err);
            notify('Connection Error', 'danger');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        })
        .finally(() => {
            form.removeAttribute('data-submitting');
        });
    }

    function openEditSubject(button) {
        const modal = document.getElementById('editSubjectModal');
        if (!modal || !window.bootstrap) return notify('Edit form is unavailable.', 'danger');
        document.getElementById('editSubjectId').value = button.dataset.subjectId || '';
        document.getElementById('editSubjectName').value = button.dataset.subjectName || '';
        document.getElementById('editSubjectCode').value = button.dataset.subjectCode || '';
        document.getElementById('editSubjectType').value = button.dataset.subjectType || 'theory';
        document.getElementById('editSubjectCredits').value = button.dataset.creditHours || '';
        document.getElementById('editSubjectPeriods').value = button.dataset.weeklyPeriods || '';
        document.getElementById('editSubjectTeacher').value = button.dataset.teacherId || '';
        window.bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    function submitEditSubjectForm(event, form) {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (submit.disabled) return;
        submit.disabled = true;
        fetch('subjects.php?ajax=1', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
            .then(response => response.json())
            .then(data => {
                if (data.status !== 'success') return notify(data.message, 'danger');
                window.bootstrap.Modal.getInstance(document.getElementById('editSubjectModal'))?.hide();
                notify(data.message, 'success');
                if (typeof window.loadModule === 'function') window.loadModule('subjects.php'); else window.location.reload();
            })
            .catch(() => notify('Unable to update the subject.', 'danger'))
            .finally(() => { submit.disabled = false; });
    }

    function submitCloneSubjectForm(event, form) {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (submit.disabled) return;
        submit.disabled = true;
        fetch('subjects.php?ajax=1', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
            .then(response => response.json())
            .then(data => {
                notify(data.message, data.status === 'success' ? 'success' : 'danger');
                if (data.status !== 'success') return;
                window.bootstrap?.Modal.getInstance(document.getElementById('cloneSubjectsModal'))?.hide();
                if (typeof window.loadModule === 'function') window.loadModule('subjects.php'); else window.location.reload();
            })
            .catch(() => notify('Unable to clone subjects.', 'danger'))
            .finally(() => { submit.disabled = false; });
    }

    function submitImportSubjectForm(event, form) {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (submit.disabled) return;
        submit.disabled = true;
        fetch('subjects.php?ajax=1', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
            .then(response => response.json())
            .then(data => {
                notify(data.message, data.status === 'success' ? 'success' : 'danger');
                if (data.status !== 'success') return;
                window.bootstrap?.Modal.getInstance(document.getElementById('importSubjectsModal'))?.hide();
                form.reset();
                if (typeof window.loadModule === 'function') window.loadModule('subjects.php'); else window.location.reload();
            })
            .catch(() => notify('Unable to import subjects.', 'danger'))
            .finally(() => { submit.disabled = false; });
    }

    function confirmDeleteSubject(form) {
        if (!form) return;

        const executeDelete = function() {
            if (typeof window.loadModule === 'function') {
                if (typeof window.$ !== 'undefined') window.$('#loader').show();
                const fd = new FormData(form);
                fd.append('ajax', '1');

                fetch('subjects.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (typeof window.$ !== 'undefined') window.$('#loader').hide();
                    if (data.status === 'success') {
                        notify(data.message, 'success');
                        window.loadModule('subjects.php');
                    } else {
                        const isTimetableBlock = data.message && data.message.includes('timetable entries');
                        if (isTimetableBlock) {
                            showActionableToast(data.message, form);
                        } else {
                            notify(data.message, 'danger');
                        }
                    }
                })
                .catch(err => {
                    console.error('Delete error:', err);
                    if (typeof window.$ !== 'undefined') window.$('#loader').hide();
                    notify('Error connecting to server', 'danger');
                });
            } else {
                form.submit();
            }
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Subject', 'Are you sure you want to delete this subject? All related attendance and grade records for this subject will stay, but the link will be broken.', executeDelete);
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function setSubjectArchiveStatus(form, restoring, usageCount) {
        const action = restoring ? 'Restore Subject' : 'Archive Subject';
        const run = function() {
            fetch('subjects.php?ajax=1', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
                .then(response => response.json())
                .then(data => {
                    notify(data.message, data.status === 'success' ? 'success' : 'danger');
                    if (data.status === 'success') {
                        if (typeof window.loadModule === 'function') window.loadModule('subjects.php'); else window.location.reload();
                    }
                })
                .catch(() => notify('Unable to update the subject status.', 'danger'));
        };
        if (restoring) return run();
        if (typeof window.smartConfirm === 'function') {
            const dependencyNote = usageCount > 0 ? ` It has ${usageCount} linked academic record${usageCount === 1 ? '' : 's'}, which will be retained.` : '';
            window.smartConfirm(action, 'This hides the subject from active setup but keeps its historical records.' + dependencyNote, run);
        } else notify('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
    }

    function showActionableToast(message, form) {
        const existing = document.getElementById('actionable-toast');
        if (existing) existing.remove();

        const subjectId = form.querySelector('[name="subject_id"]')?.value || '';
        const csrfToken = form.querySelector('[name="csrf_token"]')?.value || '';

        const toast = document.createElement('div');
        toast.id = 'actionable-toast';
        const safeMessage = escapeHtml(message);
        toast.innerHTML = `
            <div style="display:flex;align-items:flex-start;gap:10px;">
                <span style="font-size:1.1rem;margin-top:2px;">⚠️</span>
                <div style="flex:1;font-size:0.88rem;line-height:1.4;">${safeMessage}</div>
                <button class="js-close-actionable-toast" style="background:none;border:none;color:#94a3b8;font-size:1.1rem;cursor:pointer;padding:0;line-height:1;">✕</button>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;">
                <button id="toast-cancel-btn" style="background:transparent;border:1px solid #475569;color:#94a3b8;border-radius:8px;padding:6px 14px;font-size:0.8rem;cursor:pointer;">Cancel</button>
                <button id="toast-force-btn" style="background:#ef4444;border:none;color:#fff;border-radius:8px;padding:6px 14px;font-size:0.8rem;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;">
                    <span>🗑</span> Remove from Timetable &amp; Delete
                </button>
            </div>
        `;
        document.body.appendChild(toast);

        const cancelBtn = document.getElementById('toast-cancel-btn');
        if (cancelBtn) cancelBtn.onclick = () => toast.remove();

        const forceBtn = document.getElementById('toast-force-btn');
        if (forceBtn) {
            forceBtn.onclick = () => {
                forceBtn.disabled = true;
                forceBtn.innerHTML = '<span style="display:inline-block;width:14px;height:14px;border:2px solid #fff;border-top-color:transparent;border-radius:50%;animation:spin 0.6s linear infinite;"></span> Deleting...';

                const fd = new FormData();
                fd.append('action', 'force_delete_subject');
                fd.append('subject_id', subjectId);
                fd.append('csrf_token', csrfToken);
                fd.append('ajax', '1');

                fetch('subjects.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    toast.remove();
                    if (data.status === 'success') {
                        notify(data.message, 'success');
                        if (typeof window.loadModule === 'function') window.loadModule('subjects.php');
                        else window.location.reload();
                    } else {
                        notify(data.message, 'danger');
                    }
                })
                .catch(() => {
                    toast.remove();
                    notify('Connection error', 'danger');
                });
            };
        }

        setTimeout(() => {
            const current = document.getElementById('actionable-toast');
            if (current) current.remove();
        }, 12000);
    }

    if (!window.subjectsDelegatedEventsBound) {
    window.subjectsDelegatedEventsBound = true;
    document.addEventListener('change', function(e) {
        if (e.target.closest('.js-filter-subjects')) filterSubjects();
    });
    document.addEventListener('search', function(e) {
        if (e.target.matches('#subjectSearch')) filterSubjects();
    });
    document.addEventListener('keydown', function(e) {
        if (e.target.matches('#subjectSearch') && e.key === 'Enter') {
            e.preventDefault();
            filterSubjects();
        }
    });

    document.addEventListener('submit', function(e) {
        const form = e.target.closest('.js-add-subject-form');
        if (form) submitAddSubjectForm(e, form);
        const editForm = e.target.closest('.js-edit-subject-form');
        if (editForm) submitEditSubjectForm(e, editForm);
        const cloneForm = e.target.closest('.js-clone-subject-form');
        if (cloneForm) submitCloneSubjectForm(e, cloneForm);
        const importForm = e.target.closest('.js-import-subject-form');
        if (importForm) submitImportSubjectForm(e, importForm);
    });

    document.addEventListener('click', function(e) {
        const editButton = e.target.closest('.js-edit-subject');
        if (editButton) {
            openEditSubject(editButton);
            return;
        }
        const timetableButton = e.target.closest('.btn-timetable[data-url]');
        if (timetableButton) {
            const url = timetableButton.dataset.url;
            if (typeof window.loadModule === 'function') window.loadModule(url);
            else window.location.href = url;
            return;
        }

        const deleteButton = e.target.closest('.js-delete-subject');
        if (deleteButton) {
            confirmDeleteSubject(deleteButton.closest('form'));
            return;
        }

        const archiveButton = e.target.closest('.js-archive-subject');
        if (archiveButton) {
            setSubjectArchiveStatus(archiveButton.closest('form'), false, Number(archiveButton.dataset.usageCount || 0));
            return;
        }
        const restoreButton = e.target.closest('.js-restore-subject');
        if (restoreButton) {
            setSubjectArchiveStatus(restoreButton.closest('form'), true);
            return;
        }

        if (e.target.closest('.js-close-actionable-toast')) {
            const toast = document.getElementById('actionable-toast');
            if (toast) toast.remove();
        }
    });
    }

    window.filterSubjects = filterSubjects;
    window.submitAddSubjectForm = submitAddSubjectForm;
    window.confirmDeleteSubject = confirmDeleteSubject;
})();
