/**
 * ScholarAIMS - Academic Programs & Technology Programs Script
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
        const capInput = document.getElementById('addTechSeatCapacity');
        if (capInput) capInput.value = '0';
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

    function openEditTech(id, name, coordId, desc, seatCapacity, code) {
        const idInput = document.getElementById('editTechId');
        const nameInput = document.getElementById('editTechName');
        const coordInput = document.getElementById('editTechCoord');
        const descInput = document.getElementById('editTechDesc');
        const capInput = document.getElementById('editTechSeatCapacity');

        if (idInput) idInput.value = id;
        if (nameInput) nameInput.value = name;
        document.getElementById('editProgramCode').value = code || '';
        if (coordInput) coordInput.value = coordId || '';
        if (descInput) descInput.value = desc || '';
        if (capInput) capInput.value = (seatCapacity !== undefined && seatCapacity !== null) ? seatCapacity : '0';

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
                'Delete Program Group?',
                `Remove the program group "${name}"? Groups with programs or linked records cannot be removed.`,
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
                `Permanently remove "${name}"? Programs with linked records cannot be removed.`,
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

    function openDeptRoster(deptId, deptName) {
        const titleEl = document.getElementById('deptRosterTitle');
        const contentEl = document.getElementById('deptRosterContent');
        if (titleEl) titleEl.textContent = (deptName || 'Program Group') + ' — Staff Roster';
        if (contentEl && window.SAOperationalLoaders) window.SAOperationalLoaders.showProgramFacultyRoster(contentEl);
        else if (contentEl && window.SASkeleton) window.SASkeleton.replace(contentEl, 'ledger', 'Loading program staff roster');

        const modalEl = document.getElementById('departmentRosterModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        fetch(getEndpoint('departments.php?ajax=1&action=get_dept_roster&dept_id=' + encodeURIComponent(deptId)))
            .then(r => r.json())
            .then(data => {
                if (!contentEl) return;
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(contentEl);
                else if (window.SASkeleton) window.SASkeleton.hide(contentEl);
                const roster = data.roster || [];
                if (!roster.length) {
                    contentEl.innerHTML = `
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-users-slash fs-2 text-slate-300 mb-2 d-block"></i>
                            <h6 class="fw-bold text-slate-700">No Staff Assigned</h6>
                            <p class="small text-muted mb-0">No staff members are currently associated with this program group.</p>
                        </div>
                    `;
                    return;
                }

                let html = `
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="bg-light text-slate-600 small fw-bold">
                                <tr>
                                    <th class="ps-4">Staff Member</th>
                                    <th>Account Role</th>
                                    <th>Assigned Programs</th>
                                    <th>Weekly Load</th>
                                    <th class="pe-4 text-end">Contact</th>
                                </tr>
                            </thead>
                            <tbody>
                `;

                roster.forEach(m => {
                    const name = escapeHtml(m.name || 'Unknown');
                    const desig = escapeHtml(m.designation || (m.role ? ucfirst(m.role) : 'Staff Member'));
                    const role = escapeHtml(ucfirst(m.role || 'staff'));
                    const email = escapeHtml(m.email || '');
                    const phone = escapeHtml(m.phone && m.phone !== '---' ? m.phone : 'Not Set');
                    const programs = escapeHtml(m.assigned_programs || 'General');
                    const load = `${parseInt(m.subjects_count, 10) || 0} Subj · ${parseInt(m.weekly_periods, 10) || 0} Periods`;

                    html += `
                        <tr class="border-bottom">
                            <td class="ps-4 py-3">
                                <div class="fw-bold text-slate-900">${name}</div>
                                <div class="small fw-semibold text-primary"><i class="fas fa-briefcase me-1" style="font-size:0.75rem;"></i>${desig}</div>
                                <div class="text-muted small" style="font-size:0.75rem;">${email}</div>
                            </td>
                            <td>
                                <span class="roster-tag">
                                    ${role}
                                </span>
                            </td>
                            <td>
                                <span class="small text-slate-600">${programs}</span>
                            </td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 small">
                                    ${load}
                                </span>
                            </td>
                            <td class="pe-4 text-end small text-muted">
                                ${phone}
                            </td>
                        </tr>
                    `;
                });

                html += `
                            </tbody>
                        </table>
                    </div>
                `;
                contentEl.innerHTML = html;
            })
            .catch(() => {
                if (contentEl) {
                    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(contentEl);
                    else if (window.SASkeleton) window.SASkeleton.hide(contentEl);
                    contentEl.innerHTML = `
                        <div class="alert alert-danger m-4">Failed to load program roster.</div>
                    `;
                }
            });
    }

    function filterPrograms() {
        const query = document.getElementById('programSearch').value.trim().toLowerCase();
        const filter = document.getElementById('programFilter').value;
        const sort = document.getElementById('programSort').value;
        let count = 0;
        document.querySelectorAll('.dept-container .dept-card-horizontal').forEach(group => {
            const grid = group.querySelector('.tech-grid-responsive');
            const matchesGroup = group.querySelector('h4').textContent.toLowerCase().includes(query);
            if (!grid) {
                group.hidden = !!filter || !matchesGroup;
                return;
            }
            const cards = Array.from(grid.querySelectorAll('[data-program]'));
            cards.sort((a,b) => {
                const diff = sort === 'name' ? 0 : Number(b.dataset[sort]) - Number(a.dataset[sort]);
                return diff || a.dataset.program.localeCompare(b.dataset.program);
            });
            let visible = 0;
            for (const card of cards) {
                const text = card.querySelector('.program-name').textContent + ' ' + card.querySelector('.program-detail').textContent;
                const match = filter === 'vacant' ? card.dataset.vacant === '1' : !filter || card.dataset.state === filter;
                card.hidden = !match || !(matchesGroup || text.toLowerCase().includes(query));
                if (!card.hidden) visible++;
                grid.appendChild(card);
            }
            group.hidden = !visible;
            count += visible;
        });
        document.getElementById('programReset').hidden = !query && !filter && sort === 'name';
        document.getElementById('programMatches').textContent = count ? count + (count === 1 ? ' program shown' : ' programs shown') : 'No matching programs';
    }

    // Bind Delegated Events
    if (!window.departmentHandlersBound) {
        window.departmentHandlersBound = true;
        document.addEventListener('input', e => {
            if (e.target.id === 'programSearch') filterPrograms();
        });
        document.addEventListener('change', e => {
            if (e.target.matches('#programFilter, #programSort')) filterPrograms();
        });

        document.addEventListener('click', function(e) {
            if (e.target.closest('#programReset')) {
                const search = document.getElementById('programSearch');
                search.value = '';
                document.getElementById('programFilter').value = '';
                document.getElementById('programSort').value = 'name';
                filterPrograms();
                search.focus();
                return;
            }
            const view = e.target.closest('.program-views [data-program-view]');
            if (view) {
                document.getElementById('programDirectoryCards').classList.toggle('is-program-list', view.dataset.programView === 'list');
                view.parentElement.querySelectorAll('button').forEach(btn => btn.setAttribute('aria-pressed', String(btn === view)));
                return;
            }
            const state = e.target.closest('.js-program-state');
            if (state) {
                const {action, id} = state.dataset;
                const group = action.endsWith('_department');
                const archive = action.startsWith('archive_');
                const label = group ? 'program group' : 'program';
                const message = archive
                    ? 'This hides the ' + label + ' across sessions and preserves its history. You can restore it later.'
                    : 'This reopens the ' + label + ' across sessions.' + (group ? ' Archived programs stay archived.' : '');
                if (!window.smartConfirm) return notify('Confirmation unavailable. Reload and try again.', 'error');
                window.smartConfirm((archive ? 'Archive ' : 'Restore ') + label + '?', message, async () => {
                    const body = new FormData();
                    body.set('action', action);
                    body.set(group ? 'dept_id' : 'tech_id', id);
                    body.set('csrf_token', getCsrfToken());
                    body.set('ajax', '1');
                    state.disabled = true;
                    try {
                        const response = await fetch(getEndpoint('departments.php'), {method:'POST', body});
                        const result = await response.json();
                        notify(result.message, result.status === 'success' ? 'success' : 'error');
                        if (result.status === 'success') {
                            if (window.loadModule) window.loadModule('departments.php');
                            else window.location.reload();
                        }
                    } catch {
                        notify('Could not verify the change. Reload to check its status.', 'error');
                    } finally {
                        state.disabled = false;
                    }
                });
                return;
            }
            const rosterBtn = e.target.closest('.js-view-dept-roster');
            if (rosterBtn) {
                e.preventDefault();
                openDeptRoster(rosterBtn.dataset.deptId, rosterBtn.dataset.deptName);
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
                openEditTech(editTech.dataset.techId, editTech.dataset.techName, editTech.dataset.coordinatorId, editTech.dataset.description, editTech.dataset.seatCapacity, editTech.dataset.code);
                return;
            }

            const deleteTech = e.target.closest('.js-delete-tech');
            if (deleteTech) {
                e.preventDefault();
                confirmDeleteTech(deleteTech.dataset.techId, deleteTech.dataset.techName, parseInt(deleteTech.dataset.studentCount, 10) || 0);
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('form[data-ajax-self][data-action][data-modal-id]');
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

    window.openDeptRoster = openDeptRoster;
    window.openAddTech = openAddTech;
    window.openEditDept = openEditDept;
    window.openEditTech = openEditTech;
    window.confirmDeleteDept = confirmDeleteDept;
    window.confirmDeleteTech = confirmDeleteTech;
})();
