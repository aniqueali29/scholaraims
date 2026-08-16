/**
 * ScholarAIMS - Grade & Class Management Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

(function() {
    'use strict';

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
                if (typeof window.showToast === 'function') {
                    window.showToast(d.message, 'success');
                } else {
                    alert(d.message);
                }
                setTimeout(() => {
                    if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                    else window.location.reload();
                }, 500);
            } else {
                if (typeof window.showToast === 'function') window.showToast(d.message, 'danger');
                else alert(d.message);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error('Rename error:', err);
            alert('Network error during update.');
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
                if (typeof window.showToast === 'function') window.showToast(d.message, 'success');
                else alert(d.message);
                setTimeout(() => {
                    if (typeof window.loadModule === 'function') window.loadModule('manage_classes.php');
                    else window.location.reload();
                }, 500);
            } else {
                if (typeof window.showToast === 'function') window.showToast(d.message, 'danger');
                else alert(d.message);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error('Section rename error:', err);
            alert('Network error.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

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
    });

    window.openRenameModal = openRenameModal;
    window.processRenameClass = processRenameClass;
    window.openRenameSectionModal = openRenameSectionModal;
    window.processRenameSection = processRenameSection;
})();
