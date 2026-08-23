/**
 * ScholarAIMS - Academic Departments & Technology Programs Script
 * Handles CRUD operations, modal triggers, dynamic validations, and deletion guards.
 */

(function() {
    'use strict';

    function notify(message, type = 'error') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"], [data-csrf-token]');
        if (meta) {
            return meta.getAttribute('content') || meta.dataset.csrfToken || '';
        }
        const input = document.querySelector('input[name="csrf_token"]');
        if (input) {
            return input.value;
        }
        return window.currentCsrfToken || window.CSRF || '';
    }

    function getEndpoint(scriptName) {
        return scriptName;
    }

    function openAddTech(deptId, deptName) {
        const deptInput = document.getElementById('techDeptIdInput');
        const deptDisplay = document.getElementById('targetDeptNameDisplay');
        const form = document.getElementById('addTechModalForm');

        if (form) form.reset();
        if (deptInput) deptInput.value = deptId;
        if (deptDisplay) deptDisplay.textContent = deptName;

        const modalEl = document.getElementById('addTechModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }
    }

    function openEditDept(id, name, hodId, desc) {
        const idInput = document.getElementById('editDeptId');
        const nameInput = document.getElementById('editDeptName');
        const hodInput = document.getElementById('editDeptHod');
        const descInput = document.getElementById('editDeptDesc');

        if (idInput) idInput.value = id;
        if (nameInput) nameInput.value = name;
        if (hodInput) hodInput.value = hodId || '';
        if (descInput) descInput.value = desc || '';

        const modalEl = document.getElementById('editDeptModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }
    }

    function openEditTech(id, name, coordId, desc) {
        const idInput = document.getElementById('editTechId');
        const nameInput = document.getElementById('editTechName');
        const coordInput = document.getElementById('editTechCoord');
        const descInput = document.getElementById('editTechDesc');

        if (idInput) idInput.value = id;
        if (nameInput) nameInput.value = name;
        if (coordInput) coordInput.value = coordId || '';
        if (descInput) descInput.value = desc || '';

        const modalEl = document.getElementById('editTechModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }
    }

    function submitForm(e, form, action, modalId) {
        e.preventDefault();
        const fd = new FormData(form);
        fd.set('action', action);
        fd.append('ajax', '1');
        if (!fd.get('csrf_token')) {
            fd.set('csrf_token', getCsrfToken());
        }

        const btn = form.querySelector('[type=submit]');
        const origText = btn ? btn.innerHTML : 'Save';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" style="width:14px;height:14px;"></span>Saving…';
        }

        fetch(getEndpoint('departments.php'), { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    const el = document.getElementById(modalId);
                    if (el && typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(el).hide();
                    }
                    notify(d.message, 'success');
                    setTimeout(() => {
                        if (typeof loadModule === 'function') loadModule(window.currentModule || 'departments.php');
                        else window.location.reload();
                    }, 280);
                } else {
                    notify(d.message, 'error');
                }
            })
            .catch(() => {
                notify('Network error. Please try again.', 'error');
            })
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origText;
                }
            });
    }

    function confirmDeleteDept(id, name) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(
                'Delete Department?', 
                `Are you sure you want to remove "${name}" and all its data? All programs must be removed first.`, 
                () => processDeleteDept(id)
            );
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'error');
        }
    }

    function processDeleteDept(id) {
        const fd = new FormData();
        fd.append('action', 'delete_department');
        fd.append('dept_id', id);
        fd.append('csrf_token', getCsrfToken());
        fd.append('ajax', '1');

        fetch(getEndpoint('departments.php'), { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                notify(d.message, d.status === 'success' ? 'success' : 'error');
                if (d.status === 'success') {
                    setTimeout(() => {
                        if (typeof loadModule === 'function') loadModule(window.currentModule || 'departments.php');
                        else window.location.reload();
                    }, 280);
                }
            });
    }

    function confirmDeleteTech(id, name, studentCount) {
        if (studentCount > 0) {
            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm(
                    'Action Blocked', 
                    `There are ${studentCount} students currently enrolled in "${name}". You must reassign or remove them before deleting this program.`, 
                    null
                );
            } else {
                notify(`Cannot Delete: There are ${studentCount} student(s) enrolled in "${name}".`, 'error');
            }
            return;
        }

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(
                'Remove Program?', 
                `Are you sure you want to permanently remove the "${name}" program?`, 
                () => processDeleteTech(id)
            );
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'error');
        }
    }

    function processDeleteTech(id) {
        const fd = new FormData();
        fd.append('action', 'delete_technology');
        fd.append('tech_id', id);
        fd.append('csrf_token', getCsrfToken());
        fd.append('ajax', '1');

        fetch(getEndpoint('departments.php'), { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                notify(d.message, d.status === 'success' ? 'success' : 'error');
                if (d.status === 'success') {
                    setTimeout(() => {
                        if (typeof loadModule === 'function') loadModule(window.currentModule || 'departments.php');
                        else window.location.reload();
                    }, 280);
                }
            });
    }

    // Bind Delegated Events
    if (!window.departmentHandlersBound) {
        window.departmentHandlersBound = true;

        document.addEventListener('click', function(e) {
            const addTech = e.target.closest('.js-open-add-tech');
            if (addTech) {
                e.preventDefault();
                openAddTech(addTech.dataset.deptId, addTech.dataset.deptName);
                return;
            }

            const editDept = e.target.closest('.js-open-edit-dept');
            if (editDept) {
                e.preventDefault();
                openEditDept(editDept.dataset.deptId, editDept.dataset.deptName, editDept.dataset.hodId, editDept.dataset.description);
                return;
            }

            const deleteDept = e.target.closest('.js-delete-dept');
            if (deleteDept) {
                e.preventDefault();
                confirmDeleteDept(deleteDept.dataset.deptId, deleteDept.dataset.deptName);
                return;
            }

            const editTech = e.target.closest('.js-open-edit-tech');
            if (editTech) {
                e.preventDefault();
                openEditTech(editTech.dataset.techId, editTech.dataset.techName, editTech.dataset.coordinatorId, editTech.dataset.description);
                return;
            }

            const deleteTech = e.target.closest('.js-delete-tech');
            if (deleteTech) {
                e.preventDefault();
                confirmDeleteTech(deleteTech.dataset.techId, deleteTech.dataset.techName, parseInt(deleteTech.dataset.studentCount, 10) || 0);
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('form[data-ajax-self]');
            if (!form) return;
            submitForm(e, form, form.dataset.action, form.dataset.modalId);
        });
    }

    window.openAddTech = openAddTech;
    window.openEditDept = openEditDept;
    window.openEditTech = openEditTech;
    window.confirmDeleteDept = confirmDeleteDept;
    window.confirmDeleteTech = confirmDeleteTech;
})();
