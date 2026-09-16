/**
 * ScholarAIMS - Classes & Sections Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

(function() {
    'use strict';

    function notify(message, type = 'danger') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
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

    function openClassSectionModal(className) {
        const classInput = document.getElementById('newClassSetupInput');
        const sectionInput = document.getElementById('newSectionSetupInput');
        const yearInput = document.getElementById('newClassYearInput');
        const lockedNote = document.getElementById('newClassSetupLockedNote');

        if (classInput) {
            classInput.value = className || '';
            classInput.readOnly = !!className;
        }
        if (sectionInput) sectionInput.value = '';
        if (!className && yearInput) yearInput.value = '';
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
                openClassSectionModal(addSectionBtn.dataset.className || '');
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
    }

    window.openRenameModal = openRenameModal;
    window.processRenameClass = processRenameClass;
    window.openRenameSectionModal = openRenameSectionModal;
    window.processRenameSection = processRenameSection;
    window.openClassSectionModal = openClassSectionModal;
})();
