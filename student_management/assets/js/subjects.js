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

    function applySubjectView(view) {
        const grid = document.getElementById('subjectsListGrid');
        if (!grid) return;
        const selectedView = view === 'list' ? 'list' : 'grid';
        grid.classList.toggle('is-list-view', selectedView === 'list');
        document.querySelectorAll('[data-subject-view]').forEach(button => {
            const active = button.dataset.subjectView === selectedView;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        try { window.localStorage.setItem('scholaraims-subject-view', selectedView); } catch (_) {}
    }

    function restoreSubjectView() {
        let view = 'grid';
        try { view = window.localStorage.getItem('scholaraims-subject-view') || 'grid'; } catch (_) {}
        applySubjectView(view);
    }

    function submitAddSubjectForm(event, form) {
        event.preventDefault();
        if (typeof event.stopPropagation === 'function') event.stopPropagation();

        if (form.getAttribute('data-submitting') === 'true') return;
        form.setAttribute('data-submitting', 'true');

        const submitBtn = form.querySelector('button[type="submit"]');
        const isCatalogForm = form.classList.contains('js-add-catalog-subject-form');
        const originalText = submitBtn ? submitBtn.innerHTML : (isCatalogForm ? 'Add to Catalog' : 'Add Academic Subject');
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
                    const refreshSubjects = () => {
                        if (isAjaxContext && typeof window.loadModule === 'function') {
                            window.loadModule('subjects.php');
                        } else {
                            window.location.reload();
                        }
                    };
                    const modalElement = document.getElementById(isCatalogForm ? 'addCatalogSubjectModal' : 'addSubjectModal');
                    const modal = modalElement && window.bootstrap
                        ? window.bootstrap.Modal.getInstance(modalElement)
                        : null;
                    if (modal && modalElement.classList.contains('show')) {
                        modalElement.addEventListener('hidden.bs.modal', refreshSubjects, { once: true });
                        modal.hide();
                    } else {
                        refreshSubjects();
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

    function fillMappingDetails(form, values) {
        form.elements.code.value = values.subjectCode ?? values.code ?? '';
        form.elements.subject_type.value = values.subjectType || values.type || 'theory';
        form.elements.credit_hours.value = Number(values.creditHours || values.credits) || '';
        form.elements.weekly_periods.value = Number(values.weeklyPeriods || values.periods) || '';
    }

    function openEditSubject(button) {
        const modal = document.getElementById('editSubjectModal');
        if (!modal || !window.bootstrap) return notify('Edit form is unavailable.', 'danger');
        fillMappingDetails(modal.querySelector('form'), button.dataset);
        document.getElementById('editSubjectId').value = button.dataset.subjectId || '';
        document.getElementById('editCatalogSubjectSelect').value = button.dataset.catalogId || '';
        document.getElementById('editSubjectClass').value = button.dataset.className || '';
        document.getElementById('editSubjectTeacher').value = button.dataset.teacherId || '';
        document.getElementById('editSubjectSection').value = button.dataset.section || '';
        const technology = document.getElementById('editSubjectTechnology');
        if (technology) technology.value = button.dataset.technologyId || '';
        const scope = [button.dataset.className, button.dataset.technologyName].filter(Boolean).join(' / ');
        document.getElementById('editSubjectScope').textContent = scope || 'Academic mapping';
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

    const subjectReviews = new WeakMap();
    const reviewLabels = { all: 'All rows', ready: 'Ready', warning: 'Updates', duplicate: 'Duplicates', error: 'Errors' };

    function resetSubjectReview(form) {
        subjectReviews.delete(form);
        form.reset();
        form.closest('.modal').classList.remove('is-reviewing');
        form.querySelector('[data-import-upload]').hidden = false;
        form.querySelector('[data-import-preview]').hidden = true;
        form.querySelector('[data-import-back]').hidden = true;
        form.querySelector('[data-import-step]').textContent = 'Step 1 of 2 · Choose a file to review';
        form.querySelector('[data-subject-import-result]').classList.add('d-none');
        form.querySelector('tbody').replaceChildren();
        const submit = form.querySelector('[type="submit"]');
        submit.hidden = false;
        submit.disabled = false;
        submit.textContent = 'Scan & Preview';
    }

    function updateImportCount(form) {
        const { counts } = subjectReviews.get(form);
        const count = counts.ready + (form.elements.apply_mapping_updates.checked ? counts.warning : 0);
        const submit = form.querySelector('[type="submit"]');
        submit.textContent = form.elements.apply_mapping_updates.checked ? 'Apply ' + count + (count === 1 ? ' change' : ' changes') : count ? 'Import ' + count + (count === 1 ? ' mapping' : ' mappings') : 'Nothing to import';
        submit.disabled = !count;
    }

    function filterPreview(form, status) {
        const review = subjectReviews.get(form);
        if (!review) return;
        if (status) review.filter = status;
        const query = form.querySelector('[data-import-search]').value.trim().toLowerCase();
        let shown = 0;
        form.querySelectorAll('[data-review-filter]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.reviewFilter === review.filter));
        });
        for (const tr of form.querySelectorAll('tbody tr')) {
            tr.hidden = (review.filter !== 'all' && review.filter !== tr.dataset.state)
                || !tr.textContent.toLowerCase().includes(query);
            if (!tr.hidden) shown++;
        }
        form.querySelector('[data-import-shown]').textContent = shown + ' of ' + review.rows.length + ' rows';
        form.querySelector('.subject-review-table').scrollTop = 0;
    }

    function showPreview(form, data, completed = false) {
        subjectReviews.set(form, data);
        form.closest('.modal').classList.add('is-reviewing');
        form.querySelector('[data-import-upload]').hidden = true;
        form.querySelector('[data-import-preview]').hidden = false;
        form.querySelector('[data-import-back]').hidden = completed;
        form.querySelector('[data-import-search]').value = '';
        form.querySelector('[data-import-step]').textContent = completed ? 'Import complete · Skipped rows'
            : 'Step 2 of 2 · ' + form.elements.subjects_csv.files[0].name + ' · No changes saved';
        form.querySelector('thead th:last-child').textContent = completed ? 'Why skipped' : 'Review';
        form.querySelector('[data-import-help]').hidden = completed;
        const counts = form.querySelector('.subject-review-counts');
        counts.classList.toggle('is-complete', completed);
        counts.replaceChildren();
        const labels = completed ? { all:'All skipped', duplicate:'Duplicates', error:'Errors', warning:'Updates skipped' } : reviewLabels;
        for (const [state, label] of Object.entries(labels)) {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.reviewFilter = state;
            const count = document.createElement('strong');
            count.textContent = state === 'all' ? data.rows.length : data.counts[state];
            button.append(count, label);
            counts.appendChild(button);
        }
        const body = form.querySelector('tbody');
        body.replaceChildren();
        for (const row of data.rows) {
            const tr = body.insertRow();
            tr.dataset.state = row.status;
            const cell = (text, detail) => {
                const td = tr.insertCell();
                td.textContent = text || '—';
                if (detail) {
                    const sub = document.createElement('small');
                    sub.textContent = detail;
                    td.appendChild(sub);
                }
            };
            cell(row.line);
            cell(row.name, row.code);
            cell([row.class, row.section].filter(Boolean).join(' / '), row.program || 'Common');
            cell(row.teacher || 'Unassigned', [row.type, row.credits && row.credits + ' credits', row.periods && row.periods + ' periods/week'].filter(Boolean).join(' · '));
            cell(({ ready:'Ready', warning:'Update', duplicate:'Duplicate', error:'Error' })[row.status], row.note);
        }
        form.querySelector('[data-warning-choice]').hidden = completed || !data.counts.warning;
        form.elements.apply_mapping_updates.checked = false;
        filterPreview(form, 'all');
        if (!completed) updateImportCount(form);
        counts.firstElementChild.focus();
    }

    async function submitImportSubjectForm(event, form) {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (submit.disabled || submit.hidden || form.hasAttribute('aria-busy')) return;
        const review = subjectReviews.get(form);
        const result = form.querySelector('[data-subject-import-result]');
        const showReport = (message, type) => {
            result.className = 'alert alert-' + type + ' mb-3 small';
            result.textContent = message;
            result.focus();
        };
        const file = form.elements.subjects_csv.files[0];
        if (!file || file.size > 2 * 1024 * 1024) {
            showReport('Choose a CSV file no larger than 2 MB.', 'danger');
            return;
        }
        const payload = new FormData(form);
        if (review) {
            payload.set('action', 'import_subjects');
            payload.set('review', review.review);
        }
        const back = form.querySelector('[data-import-back]');
        submit.disabled = back.disabled = form.elements.subjects_csv.disabled = form.elements.apply_mapping_updates.disabled = true;
        submit.textContent = review ? 'Importing…' : 'Scanning…';
        form.setAttribute('aria-busy', 'true');
        result.classList.add('d-none');
        try {
            const response = await fetch('subjects.php?ajax=1', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: payload });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') {
                if (review) resetSubjectReview(form);
                showReport(data.message || 'Check the CSV file and scan again.', 'danger');
            } else if (!review) {
                showPreview(form, data);
            } else {
                const skipped = data.skipped_rows.length;
                resetSubjectReview(form);
                form.querySelector('[data-import-upload]').hidden = true;
                form.querySelector('[data-import-step]').textContent = 'Import complete';
                submit.hidden = true;
                if (skipped) showPreview(form, { rows: data.skipped_rows, counts: data.skipped_counts }, true);
                showReport(data.created + ' imported · ' + (data.updated ? data.updated + ' updated · ' : '') + skipped + ' skipped. Close to refresh the subject list.', skipped ? 'warning' : 'success');
                form.closest('.modal').addEventListener('hidden.bs.modal', filterSubjects, { once: true });
            }
        } catch {
            resetSubjectReview(form);
            showReport(review ? 'Import could not be confirmed. Check the list before retrying.' : 'Scan failed. No changes saved. Choose the file again.', 'danger');
        } finally {
            back.disabled = form.elements.subjects_csv.disabled = form.elements.apply_mapping_updates.disabled = false;
            form.removeAttribute('aria-busy');
            if (!subjectReviews.has(form) && !submit.hidden) {
                submit.disabled = false;
                submit.textContent = 'Scan & Preview';
            }
        }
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
    document.addEventListener('hide.bs.modal', function(e) {
        if (e.target.id === 'importSubjectsModal' && e.target.querySelector('form[aria-busy="true"]')) e.preventDefault();
    });
    document.addEventListener('hidden.bs.modal', function(e) {
        if (e.target.id !== 'importSubjectsModal') return;
        resetSubjectReview(e.target.querySelector('form'));
    });
    document.addEventListener('click', function(e) {
        const button = e.target.closest('[data-import-back], [data-review-filter]');
        if (!button) return;
        if (button.hasAttribute('data-import-back')) resetSubjectReview(button.form);
        else filterPreview(button.form, button.dataset.reviewFilter);
    });
    document.addEventListener('input', function(e) {
        if (e.target.matches('[data-import-search]')) filterPreview(e.target.form);
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && e.target.matches('[data-import-search]')) e.preventDefault();
    });
    document.addEventListener('change', function(e) {
        if (e.target.matches('.js-import-subject-form [name="apply_mapping_updates"]')) updateImportCount(e.target.form);
        if (e.target.closest('.js-filter-subjects')) filterSubjects();
        if (e.target.matches('#catalogSubjectSelect, #editCatalogSubjectSelect')) {
            fillMappingDetails(e.target.form, e.target.selectedOptions[0]?.dataset || {});
        }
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
        const form = e.target.closest('.js-add-subject-form, .js-add-catalog-subject-form');
        if (form) submitAddSubjectForm(e, form);
        const editForm = e.target.closest('.js-edit-subject-form');
        if (editForm) submitEditSubjectForm(e, editForm);
        const importForm = e.target.closest('.js-import-subject-form');
        if (importForm) submitImportSubjectForm(e, importForm);
    });

    document.addEventListener('click', function(e) {
        const openCatalogButton = e.target.closest('.js-open-catalog-modal');
        if (openCatalogButton && window.bootstrap) {
            const mappingElement = openCatalogButton.closest('.modal');
            const catalogElement = document.getElementById('addCatalogSubjectModal');
            const mappingModal = mappingElement ? window.bootstrap.Modal.getInstance(mappingElement) : null;
            if (mappingModal && mappingElement.classList.contains('show')) {
                mappingElement.addEventListener('hidden.bs.modal', () => window.bootstrap.Modal.getOrCreateInstance(catalogElement).show(), { once: true });
                mappingModal.hide();
            } else if (catalogElement) {
                window.bootstrap.Modal.getOrCreateInstance(catalogElement).show();
            }
            return;
        }

        const clearFiltersButton = e.target.closest('.js-clear-subject-filters');
        if (clearFiltersButton) {
            const url = clearFiltersButton.dataset.url || 'subjects.php';
            if (typeof window.loadModule === 'function') window.loadModule(url);
            else window.location.href = url;
            return;
        }

        const viewButton = e.target.closest('[data-subject-view]');
        if (viewButton) {
            applySubjectView(viewButton.dataset.subjectView);
            return;
        }

        const editButton = e.target.closest('.js-edit-subject');
        if (editButton) {
            openEditSubject(editButton);
            return;
        }
        const timetableButton = e.target.closest('.js-view-timetable[data-url], .btn-timetable[data-url]');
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

    restoreSubjectView();

    window.filterSubjects = filterSubjects;
    window.submitAddSubjectForm = submitAddSubjectForm;
    window.confirmDeleteSubject = confirmDeleteSubject;
})();
