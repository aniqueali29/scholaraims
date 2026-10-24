/**
 * ScholarAIMS - Classes & Sections Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

(function() {
    'use strict';

    function notify(message, type = 'danger') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    const sectionState = {
        className: '',
        step: 1,
        sections: [],
        technologies: [],
        students: [],
        assignments: []
    };

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = String(value ?? '');
        return div.innerHTML;
    }

    function classCsrfToken() {
        return window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    function postSectionAction(action, payload = {}) {
        const data = new FormData();
        data.append('action', action);
        data.append('ajax', '1');
        data.append('csrf_token', classCsrfToken());
        Object.entries(payload).forEach(([key, value]) => data.append(key, value));
        return fetch('manage_classes.php', { method: 'POST', body: data })
            .then(response => response.json());
    }

    function setSectionLoading(loading) {
        const next = document.getElementById('sectionManagementNext');
        const confirm = document.getElementById('sectionManagementConfirm');
        if (next) next.disabled = loading;
        if (confirm) confirm.disabled = loading;
    }

    function showSectionStep(step) {
        sectionState.step = step;
        document.querySelectorAll('[data-section-step]').forEach(pane => {
            pane.classList.toggle('d-none', Number(pane.dataset.sectionStep) !== step);
        });
        document.querySelectorAll('.section-step').forEach(item => {
            const itemStep = Number(item.dataset.step);
            item.classList.toggle('is-active', itemStep === step);
            item.classList.toggle('is-complete', itemStep < step);
        });
        document.getElementById('sectionManagementBack')?.classList.toggle('d-none', step === 1);
        document.getElementById('sectionManagementNext')?.classList.toggle('d-none', step === 3);
        document.getElementById('sectionManagementConfirm')?.classList.toggle('d-none', step !== 3);
    }

    function renderTechnologyChoices() {
        const host = document.getElementById('sectionTechnologyChoices');
        const empty = document.getElementById('sectionTechnologyEmpty');
        const allWrap = document.getElementById('sectionTechnologyAllWrap');
        if (!host) return;
        host.innerHTML = sectionState.technologies.map(technology => `
            <label class="technology-choice">
                <input type="checkbox" class="js-section-technology" value="${Number(technology.id)}">
                <span class="technology-choice-mark"><i class="fas fa-microchip"></i></span>
                <span>${escapeHtml(technology.name)}</span>
            </label>
        `).join('');
        empty?.classList.toggle('d-none', sectionState.technologies.length > 0);
        allWrap?.classList.toggle('d-none', sectionState.technologies.length < 2);
        const all = document.getElementById('sectionTechnologyAll');
        if (all) all.checked = false;
    }

    function selectedTechnologyIds() {
        return Array.from(document.querySelectorAll('.js-section-technology:checked'))
            .map(input => Number(input.value))
            .filter(Number.isInteger);
    }

    function sectionOptions(selected, includeBlank = false) {
        const hasSelectedSection = sectionState.sections.includes(selected);
        const blankOption = includeBlank && !hasSelectedSection
            ? '<option value="" selected>Choose section</option>'
            : '';
        return blankOption + sectionState.sections.map(section =>
            `<option value="${escapeHtml(section)}"${section === selected ? ' selected' : ''}>Section ${escapeHtml(section)}</option>`
        ).join('');
    }

    function renderSectionStudents() {
        const rows = document.getElementById('sectionStudentRows');
        const empty = document.getElementById('sectionStudentsEmpty');
        const bulk = document.getElementById('sectionBulkDestination');
        if (!rows || !bulk) return;

        bulk.innerHTML = '<option value="">Set selected section</option>' + sectionOptions('');
        rows.innerHTML = sectionState.students.map(student => `
            <tr data-student-id="${Number(student.id)}" data-search="${escapeHtml(`${student.name} ${student.roll_no} ${student.technology_name}`.toLowerCase())}">
                <td class="section-check-col"><input type="checkbox" class="js-section-student-check" aria-label="Select ${escapeHtml(student.name)}"></td>
                <td><strong>${escapeHtml(student.name)}</strong><span>${escapeHtml(student.roll_no || 'No roll number')}</span></td>
                <td><span class="section-technology-tag">${escapeHtml(student.technology_name)}</span></td>
                <td><span class="section-current-value">${escapeHtml(student.section || 'Unassigned')}</span></td>
                <td><select class="form-select js-student-section" data-original="${escapeHtml(student.section || '')}" aria-label="Destination section for ${escapeHtml(student.name)}">${sectionOptions(student.section || '', true)}</select></td>
            </tr>
        `).join('');
        empty?.classList.toggle('d-none', sectionState.students.length > 0);
        const selectAll = document.getElementById('sectionSelectAllStudents');
        if (selectAll) selectAll.checked = false;
        updateSectionCounts();
    }

    function updateSectionCounts() {
        const strip = document.getElementById('sectionCountStrip');
        if (!strip) return;
        const selected = document.querySelectorAll('.js-section-student-check:checked').length;
        const counts = {};
        sectionState.students.forEach(student => {
            const section = student.section || 'Unassigned';
            counts[section] = (counts[section] || 0) + 1;
        });
        const items = [`<span><strong>${sectionState.students.length}</strong> Loaded</span>`, `<span><strong>${selected}</strong> Selected</span>`];
        Object.entries(counts).forEach(([section, count]) => items.push(`<span><strong>${count}</strong> ${escapeHtml(section === 'Unassigned' ? section : `Section ${section}`)}</span>`));
        strip.innerHTML = items.join('');
    }

    function collectSectionAssignments() {
        return Array.from(document.querySelectorAll('#sectionStudentRows tr')).map(row => {
            const select = row.querySelector('.js-student-section');
            return {
                student_id: Number(row.dataset.studentId),
                section: select?.value || '',
                original: select?.dataset.original || ''
            };
        }).filter(item => item.section && item.section !== item.original);
    }

    function renderSectionReview() {
        sectionState.assignments = collectSectionAssignments();
        if (!sectionState.assignments.length) {
            notify('Choose at least one different destination section.', 'danger');
            return false;
        }
        const byId = new Map(sectionState.students.map(student => [Number(student.id), student]));
        const grouped = {};
        sectionState.assignments.forEach(assignment => {
            const student = byId.get(assignment.student_id);
            const key = `${student?.technology_name || 'Technology'}|${assignment.section}`;
            grouped[key] = (grouped[key] || 0) + 1;
        });
        const summary = document.getElementById('sectionReviewSummary');
        const list = document.getElementById('sectionReviewList');
        if (summary) summary.innerHTML = `<strong>${sectionState.assignments.length}</strong><span>student${sectionState.assignments.length === 1 ? '' : 's'} will move to a new section.</span>`;
        if (list) list.innerHTML = Object.entries(grouped).map(([key, count]) => {
            const [technology, section] = key.split('|');
            return `<div class="section-review-row"><span>${escapeHtml(technology)}</span><strong>${count} to Section ${escapeHtml(section)}</strong></div>`;
        }).join('');
        return true;
    }

    function openSectionManagement(className) {
        sectionState.className = className;
        sectionState.sections = [];
        sectionState.technologies = [];
        sectionState.students = [];
        sectionState.assignments = [];
        const label = document.getElementById('sectionManagementClassLabel');
        if (label) label.textContent = className;
        document.getElementById('sectionTechnologyChoices')?.replaceChildren();
        document.getElementById('sectionStudentRows')?.replaceChildren();
        const search = document.getElementById('sectionStudentSearch');
        if (search) search.value = '';
        showSectionStep(1);

        const modal = document.getElementById('manageStudentSectionsModal');
        if (modal && typeof bootstrap !== 'undefined') bootstrap.Modal.getOrCreateInstance(modal).show();
        const sectionBody = modal?.querySelector('.section-management-body');
        setSectionLoading(true);
        if (sectionBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showClassSectionScope(sectionBody);
        else if (sectionBody && window.SASkeleton) window.SASkeleton.show(sectionBody, 'form', 'Loading class section scope');
        postSectionAction('section_management_scope', { class_name: className })
            .then(data => {
                if (data.status !== 'success') throw new Error(data.message || 'Section scope could not be loaded.');
                sectionState.sections = data.sections || [];
                sectionState.technologies = data.technologies || [];
                renderTechnologyChoices();
            })
            .catch(error => notify(error.message, 'danger'))
            .finally(() => {
                if (sectionBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(sectionBody);
                else if (sectionBody && window.SASkeleton) window.SASkeleton.hide(sectionBody);
                setSectionLoading(false);
            });
    }

    function loadSectionStudents() {
        const technologyIds = selectedTechnologyIds();
        if (!technologyIds.length) {
            notify('Select at least one technology.', 'danger');
            return;
        }
        const sectionBody = document.querySelector('#manageStudentSectionsModal .section-management-body');
        setSectionLoading(true);
        if (sectionBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showClassSectionRoster(sectionBody);
        else if (sectionBody && window.SASkeleton) window.SASkeleton.show(sectionBody, 'ledger', 'Loading class student roster');
        postSectionAction('section_management_students', {
            class_name: sectionState.className,
            technology_ids: JSON.stringify(technologyIds)
        }).then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Student roster could not be loaded.');
            sectionState.students = data.students || [];
            sectionState.sections = data.sections || sectionState.sections;
            renderSectionStudents();
            showSectionStep(2);
        }).catch(error => notify(error.message, 'danger'))
          .finally(() => {
              if (sectionBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(sectionBody);
              else if (sectionBody && window.SASkeleton) window.SASkeleton.hide(sectionBody);
              setSectionLoading(false);
          });
    }

    function confirmSectionAssignments() {
        const confirm = document.getElementById('sectionManagementConfirm');
        if (confirm) confirm.textContent = 'Saving...';
        setSectionLoading(true);
        postSectionAction('assign_student_sections', {
            class_name: sectionState.className,
            assignments: JSON.stringify(sectionState.assignments.map(({student_id, section}) => ({student_id, section})))
        }).then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Sections could not be updated.');
            const modal = document.getElementById('manageStudentSectionsModal');
            if (modal && typeof bootstrap !== 'undefined') bootstrap.Modal.getInstance(modal)?.hide();
            notify(data.message, 'success');
            setTimeout(() => {
                if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                else window.location.reload();
            }, 350);
        }).catch(error => notify(error.message, 'danger'))
          .finally(() => {
              setSectionLoading(false);
              if (confirm) confirm.textContent = 'Confirm Changes';
          });
    }

    function openRenameModal(oldName) {
        const oldClassInput = document.getElementById('oldClassInput');
        const displayOldName = document.getElementById('displayOldName');
        const newClassInput = document.getElementById('newClassInput');

        if (oldClassInput) oldClassInput.value = oldName;
        if (displayOldName) displayOldName.value = oldName;
        if (newClassInput) newClassInput.value = oldName;

        setTimeout(() => {
            if (newClassInput) {
                newClassInput.focus();
                newClassInput.setSelectionRange(0, newClassInput.value.length);
            }
        }, 400);

        const modalEl = document.getElementById('renameClassModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }
    }

    function processRenameClass(e, form) {
        e.preventDefault();

        const btn = document.getElementById('btnRenameSubmit');
        const orig = btn ? btn.innerHTML : 'Apply Globally';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating everywhere...';
        }

        const fd = new FormData(form);
        fd.append('ajax', '1');

        fetch('manage_classes.php', {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                const modalEl = document.getElementById('renameClassModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) inst.hide();
                }
                notify(d.message, 'success');
                setTimeout(() => {
                    if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                    else window.location.reload();
                }, 500);
            } else {
                notify(d.message, 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error('Rename error:', err);
            notify('Network error during update.', 'danger');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function openRenameSectionModal(oldName) {
        const oldSecInput = document.getElementById('oldSecInput');
        const displayOldSecName = document.getElementById('displayOldSecName');
        const newSecInput = document.getElementById('newSecInput');

        if (oldSecInput) oldSecInput.value = oldName;
        if (displayOldSecName) displayOldSecName.value = oldName;
        if (newSecInput) newSecInput.value = oldName;

        setTimeout(() => {
            if (newSecInput) {
                newSecInput.focus();
                newSecInput.setSelectionRange(0, newSecInput.value.length);
            }
        }, 400);

        const modalEl = document.getElementById('renameSectionModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }
    }

    function openClassSectionModal(className, academicYearNo = 0) {
        const classInput = document.getElementById('newClassSetupInput');
        const sectionInput = document.getElementById('newSectionSetupInput');
        const yearInput = document.getElementById('newClassYearInput');
        const lockedNote = document.getElementById('newClassSetupLockedNote');

        if (classInput) {
            classInput.value = className || '';
            classInput.readOnly = !!className;
        }
        if (sectionInput) sectionInput.value = '';
        if (yearInput) {
            yearInput.value = academicYearNo > 0 ? String(academicYearNo) : '';
            yearInput.readOnly = !!className && academicYearNo > 0;
        }
        if (lockedNote) lockedNote.classList.toggle('d-none', !className);

        const modalEl = document.getElementById('addClassModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }

        setTimeout(() => {
            if (className && sectionInput) sectionInput.focus();
            else if (classInput) classInput.focus();
        }, 400);
    }

    function processRenameSection(e, form) {
        e.preventDefault();
        const btn = document.getElementById('btnRenameSecSubmit');
        const orig = btn ? btn.innerHTML : 'Update Section';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating sections...';
        }

        const fd = new FormData(form);
        fd.append('ajax', '1');

        fetch('manage_classes.php', {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                const modalEl = document.getElementById('renameSectionModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) inst.hide();
                }
                notify(d.message, 'success');
                setTimeout(() => {
                    if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                    else window.location.reload();
                }, 500);
            } else {
                notify(d.message, 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error('Section rename error:', err);
            notify('Network error.', 'danger');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function processCreateClassSection(e, form) {
        e.preventDefault();

        const btn = document.getElementById('btnCreateClassSection');
        const orig = btn ? btn.innerHTML : 'Save Class';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';
        }

        const fd = new FormData(form);
        fd.append('ajax', '1');

        fetch('manage_classes.php', {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                const modalEl = document.getElementById('addClassModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) inst.hide();
                }
                notify(d.message, 'success');
                setTimeout(() => {
                    if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                    else window.location.reload();
                }, 500);
            } else {
                notify(d.message || 'Class setup could not be saved.', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error('Class setup error:', err);
            notify('Network error.', 'danger');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function postClassSetupRemoval(action, payload) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('ajax', '1');
        fd.append('csrf_token', window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '');

        Object.keys(payload).forEach(key => fd.append(key, payload[key]));

        fetch('manage_classes.php', {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                notify(d.message, 'success');
                setTimeout(() => {
                    if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                    else window.location.reload();
                }, 500);
            } else {
                notify(d.message || 'Setup could not be removed.', 'danger');
            }
        })
        .catch(err => {
            console.error('Class setup removal error:', err);
            notify('Network error.', 'danger');
        });
    }

    function confirmRemoveClass(className) {
        if (typeof window.smartConfirm !== 'function') {
            notify('Confirmation dialog is not available. Please reload the page.', 'danger');
            return;
        }
        window.smartConfirm('Remove Class', 'Remove "' + className + '" from setup dropdowns? This will only work if no active students are assigned to it.', function () {
            postClassSetupRemoval('remove_class_setup', { class_name: className });
        });
    }

    function confirmRemoveSection(className, sectionName) {
        if (typeof window.smartConfirm !== 'function') {
            notify('Confirmation dialog is not available. Please reload the page.', 'danger');
            return;
        }
        window.smartConfirm('Remove Section', 'Remove section "' + sectionName + '" from "' + className + '" setup dropdowns? This will only work if no active students are assigned to it.', function () {
            postClassSetupRemoval('remove_class_section_setup', { class_name: className, section: sectionName });
        });
    }

    const addClassModal = document.getElementById('addClassModal');
    if (addClassModal) {
        addClassModal.addEventListener('show.bs.modal', function (e) {
            if (e.relatedTarget && e.relatedTarget.matches('[data-bs-target="#addClassModal"]')) {
                const classInput = document.getElementById('newClassSetupInput');
                const sectionInput = document.getElementById('newSectionSetupInput');
                const yearInput = document.getElementById('newClassYearInput');
                const lockedNote = document.getElementById('newClassSetupLockedNote');

                if (classInput) {
                    classInput.value = '';
                    classInput.readOnly = false;
                }
                if (sectionInput) sectionInput.value = '';
                if (yearInput) yearInput.value = '';
                if (yearInput) yearInput.readOnly = false;
                if (lockedNote) lockedNote.classList.add('d-none');
            }
        });
    }

    if (!window.classesDelegatedEventsBound) {
        window.classesDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const classBtn = e.target.closest('.js-btn-rename-class[data-class-name]');
            if (classBtn) {
                const className = classBtn.dataset.className;
                openRenameModal(className);
                return;
            }

            const secBtn = e.target.closest('.js-btn-rename-section[data-section-name]');
            if (secBtn) {
                const secName = secBtn.dataset.sectionName;
                openRenameSectionModal(secName);
                return;
            }

            const addSectionBtn = e.target.closest('.js-btn-add-section[data-class-name]');
            if (addSectionBtn) {
                openClassSectionModal(addSectionBtn.dataset.className || '', Number(addSectionBtn.dataset.academicYear || 0));
                return;
            }

            const manageSectionsBtn = e.target.closest('.js-btn-manage-sections[data-class-name]');
            if (manageSectionsBtn) {
                openSectionManagement(manageSectionsBtn.dataset.className || '');
                return;
            }

            if (e.target.closest('#sectionManagementNext')) {
                if (sectionState.step === 1) loadSectionStudents();
                else if (sectionState.step === 2 && renderSectionReview()) showSectionStep(3);
                return;
            }

            if (e.target.closest('#sectionManagementBack')) {
                showSectionStep(Math.max(1, sectionState.step - 1));
                return;
            }

            if (e.target.closest('#sectionApplyBulk')) {
                const destination = document.getElementById('sectionBulkDestination')?.value || '';
                if (!destination) {
                    notify('Choose a destination section.', 'danger');
                    return;
                }
                document.querySelectorAll('.js-section-student-check:checked').forEach(checkbox => {
                    const select = checkbox.closest('tr')?.querySelector('.js-student-section');
                    if (select) select.value = destination;
                });
                return;
            }

            if (e.target.closest('#sectionManagementConfirm')) {
                confirmSectionAssignments();
                return;
            }

            const removeClassBtn = e.target.closest('.js-btn-remove-class[data-class-name]');
            if (removeClassBtn) {
                confirmRemoveClass(removeClassBtn.dataset.className || '');
                return;
            }

            const removeSectionBtn = e.target.closest('.js-btn-remove-section[data-class-name][data-section-name]');
            if (removeSectionBtn) {
                confirmRemoveSection(removeSectionBtn.dataset.className || '', removeSectionBtn.dataset.sectionName || '');
                return;
            }
        });

        document.addEventListener('submit', function(e) {
            const classForm = e.target.closest('#formRenameClass');
            if (classForm) {
                processRenameClass(e, classForm);
                return;
            }

            const secForm = e.target.closest('#formRenameSection');
            if (secForm) {
                processRenameSection(e, secForm);
                return;
            }

            const setupForm = e.target.closest('#formCreateClassSection');
            if (setupForm) {
                processCreateClassSection(e, setupForm);
                return;
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target.matches('#sectionTechnologyAll')) {
                document.querySelectorAll('.js-section-technology').forEach(input => { input.checked = e.target.checked; });
                return;
            }
            if (e.target.matches('.js-section-technology')) {
                const options = Array.from(document.querySelectorAll('.js-section-technology'));
                const all = document.getElementById('sectionTechnologyAll');
                if (all) all.checked = options.length > 0 && options.every(input => input.checked);
                return;
            }
            if (e.target.matches('#sectionSelectAllStudents')) {
                document.querySelectorAll('#sectionStudentRows tr:not(.d-none) .js-section-student-check').forEach(input => { input.checked = e.target.checked; });
                updateSectionCounts();
                return;
            }
            if (e.target.matches('.js-section-student-check')) updateSectionCounts();
        });

        document.addEventListener('input', function(e) {
            if (!e.target.matches('#sectionStudentSearch')) return;
            const term = e.target.value.trim().toLowerCase();
            document.querySelectorAll('#sectionStudentRows tr').forEach(row => {
                row.classList.toggle('d-none', term !== '' && !(row.dataset.search || '').includes(term));
            });
            const visible = document.querySelectorAll('#sectionStudentRows tr:not(.d-none)').length;
            document.getElementById('sectionStudentsEmpty')?.classList.toggle('d-none', visible > 0);
        });
    }

    window.openRenameModal = openRenameModal;
    window.processRenameClass = processRenameClass;
    window.openRenameSectionModal = openRenameSectionModal;
    window.processRenameSection = processRenameSection;
    window.openClassSectionModal = openClassSectionModal;
})();
