/**
 * ScholarAIMS - Subjects Management Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

(function() {
    'use strict';

    function filterSubjects() {
        const classEl = document.getElementById('classFilter');
        const techEl = document.getElementById('techFilter');
        const secEl = document.getElementById('sectionFilter');

        const classVal = classEl ? classEl.value : '';
        const techVal = techEl ? techEl.value : '';
        const secVal = secEl ? secEl.value : '';
        let url = 'subjects.php?';

        const params = new URLSearchParams();
        if (classVal) params.append('class', classVal);
        if (techVal) params.append('technology', techVal);
        if (secVal) params.append('section', secVal);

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
                    if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                    form.reset();
                    if (isAjaxContext) {
                        window.loadModule('subjects.php');
                    } else {
                        window.location.reload();
                    }
                } else {
                    if (typeof window.showToast === 'function') window.showToast(data.message, 'danger');
                    else alert(data.message);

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
            if (typeof window.showToast === 'function') window.showToast('Connection Error', 'danger');
            else alert('Connection Error');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        })
        .finally(() => {
            form.removeAttribute('data-submitting');
        });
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
                        if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                        window.loadModule('subjects.php');
                    } else {
                        const isTimetableBlock = data.message && data.message.includes('timetable entries');
                        if (isTimetableBlock) {
                            showActionableToast(data.message, form);
                        } else {
                            if (typeof window.showToast === 'function') window.showToast(data.message, 'danger');
                        }
                    }
                })
                .catch(err => {
                    console.error('Delete error:', err);
                    if (typeof window.$ !== 'undefined') window.$('#loader').hide();
                    if (typeof window.showToast === 'function') window.showToast('Error connecting to server', 'danger');
                });
            } else {
                form.submit();
            }
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Subject', 'Are you sure you want to delete this subject? All related attendance and grade records for this subject will stay, but the link will be broken.', executeDelete);
        } else if (confirm('Delete this subject?')) {
            executeDelete();
        }
    }

    function showActionableToast(message, form) {
        const existing = document.getElementById('actionable-toast');
        if (existing) existing.remove();

        const subjectId = form.querySelector('[name="subject_id"]')?.value || '';
        const csrfToken = form.querySelector('[name="csrf_token"]')?.value || '';

        const toast = document.createElement('div');
        toast.id = 'actionable-toast';
        toast.innerHTML = `
            <div style="display:flex;align-items:flex-start;gap:10px;">
                <span style="font-size:1.1rem;margin-top:2px;">⚠️</span>
                <div style="flex:1;font-size:0.88rem;line-height:1.4;">${message}</div>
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
                        if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                        if (typeof window.loadModule === 'function') window.loadModule('subjects.php');
                        else window.location.reload();
                    } else {
                        if (typeof window.showToast === 'function') window.showToast(data.message, 'danger');
                    }
                })
                .catch(() => {
                    toast.remove();
                    if (typeof window.showToast === 'function') window.showToast('Connection error', 'danger');
                });
            };
        }

        setTimeout(() => {
            const current = document.getElementById('actionable-toast');
            if (current) current.remove();
        }, 12000);
    }

    document.addEventListener('change', function(e) {
        if (e.target.closest('.js-filter-subjects')) filterSubjects();
    });

    document.addEventListener('submit', function(e) {
        const form = e.target.closest('.js-add-subject-form');
        if (form) submitAddSubjectForm(e, form);
    });

    document.addEventListener('click', function(e) {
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

        if (e.target.closest('.js-close-actionable-toast')) {
            const toast = document.getElementById('actionable-toast');
            if (toast) toast.remove();
        }
    });

    window.filterSubjects = filterSubjects;
    window.submitAddSubjectForm = submitAddSubjectForm;
    window.confirmDeleteSubject = confirmDeleteSubject;
})();
