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
            const openRoster = e.target.closest('.js-open-dept-roster');
            if (openRoster) {
                e.preventDefault();
                openDepartmentRoster(openRoster.dataset.deptId, openRoster.dataset.deptName, openRoster.dataset.hodName);
                return;
            }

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

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function ucfirst(str) {
        if (!str) return '';
        return str.charAt(0).toUpperCase() + str.slice(1);
    }

    function openDepartmentRoster(deptId, deptName, hodName) {
        const modalEl = document.getElementById('departmentRosterModal');
        if (!modalEl || typeof bootstrap === 'undefined') return;

        const subTitle = document.getElementById('rosterDeptSubheading');
        const countFaculty = document.getElementById('rosterTotalFaculty');
        const countSubjects = document.getElementById('rosterTotalSubjects');
        const countPeriods = document.getElementById('rosterTotalPeriods');
        const tableBody = document.getElementById('rosterTableBody');
        const tableWrap = document.getElementById('rosterTableWrapper');
        const emptyState = document.getElementById('rosterEmptyState');

        if (subTitle) {
            subTitle.textContent = `${deptName} · Head of Department: ${hodName || 'None'}`;
        }
        if (tableBody) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center py-4 text-muted">
                        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                        Loading department faculty roster...
                    </td>
                </tr>`;
        }
        if (tableWrap) tableWrap.classList.remove('d-none');
        if (emptyState) emptyState.classList.add('d-none');

        const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        bsModal.show();

        fetch(`departments.php?action=get_dept_roster&dept_id=${encodeURIComponent(deptId)}&ajax=1`)
            .then(r => r.json())
            .then(d => {
                if (d.status !== 'success' || !Array.isArray(d.roster) || d.roster.length === 0) {
                    if (tableWrap) tableWrap.classList.add('d-none');
                    if (emptyState) emptyState.classList.remove('d-none');
                    if (countFaculty) countFaculty.textContent = '0';
                    if (countSubjects) countSubjects.textContent = '0';
                    if (countPeriods) countPeriods.textContent = '0';
                    return;
                }

                let totalSubj = 0;
                let totalPeriods = 0;
                let html = '';

                d.roster.forEach(staff => {
                    const subCount = parseInt(staff.subjects_count, 10) || 0;
                    const perCount = parseInt(staff.weekly_periods, 10) || 0;
                    totalSubj += subCount;
                    totalPeriods += perCount;

                    const roleBadge = staff.role === 'hod'
                        ? '<span class="badge bg-warning-subtle text-warning fw-bold">HOD</span>'
                        : (staff.role === 'coordinator'
                            ? '<span class="badge bg-info-subtle text-info fw-bold">Coordinator</span>'
                            : '<span class="badge bg-light text-dark fw-bold border">Teacher</span>');

                    const statusBadge = staff.status === 'blocked'
                        ? '<span class="badge bg-danger-subtle text-danger">Blocked</span>'
                        : '<span class="badge bg-success-subtle text-success">Active</span>';

                    const programs = staff.assigned_programs
                        ? staff.assigned_programs.split(', ').map(p => `<span class="badge bg-primary-subtle text-primary me-1 mb-1">${escapeHtml(p)}</span>`).join('')
                        : '<span class="text-muted small">General Dept</span>';

                    html += `
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="dept-avatar" style="width:34px;height:34px;font-size:0.85rem;background:#4f46e5;color:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;">
                                        ${escapeHtml(staff.name.charAt(0).toUpperCase())}
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark">${escapeHtml(staff.name)}</div>
                                        <div class="small text-muted">${escapeHtml(staff.email || '—')}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <div>${roleBadge} ${statusBadge}</div>
                                    <small class="text-muted">${escapeHtml(staff.designation || ucfirst(staff.role))}</small>
                                </div>
                            </td>
                            <td>${programs}</td>
                            <td class="text-center fw-bold text-primary">${subCount}</td>
                            <td class="text-center fw-bold text-info">${perCount}</td>
                            <td>
                                <div class="small"><i class="fas fa-phone text-muted me-1"></i>${escapeHtml(staff.phone || '—')}</div>
                            </td>
                        </tr>`;
                });

                if (countFaculty) countFaculty.textContent = d.roster.length;
                if (countSubjects) countSubjects.textContent = totalSubj;
                if (countPeriods) countPeriods.textContent = totalPeriods;
                if (tableBody) tableBody.innerHTML = html;
                if (tableWrap) tableWrap.classList.remove('d-none');
                if (emptyState) emptyState.classList.add('d-none');
            })
            .catch(err => {
                if (tableBody) {
                    tableBody.innerHTML = `
                        <tr>
                            <td colspan="6" class="text-center py-4 text-danger">
                                <i class="fas fa-exclamation-triangle me-1"></i> Failed to load faculty roster.
                            </td>
                        </tr>`;
                }
            });
    }

    window.openAddTech = openAddTech;
    window.openEditDept = openEditDept;
    window.openEditTech = openEditTech;
    window.openDepartmentRoster = openDepartmentRoster;
    window.confirmDeleteDept = confirmDeleteDept;
    window.confirmDeleteTech = confirmDeleteTech;
})();
