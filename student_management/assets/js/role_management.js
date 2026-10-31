/**
 * ScholarAIMS - Role & Permission Manager Client Controller
 * Handles dynamic role creation, slug generation, permission modal rendering,
 * and AJAX deletions with single-binding delegated event listeners.
 */

(function() {
    function notify(message, type = 'danger') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function getCsrfToken() {
        const wrap = document.querySelector('[data-csrf-token]');
        return wrap ? (wrap.dataset.csrfToken || '') : (window.roleCsrfToken || '');
    }

    function syncSlug(input) {
        if (!input) return;
        const slug = input.value.toLowerCase().replace(/[^a-z0-9]/g, '_').replace(/_+/g, '_');
        const target = document.getElementById('new_role_slug');
        if (target) {
            target.value = slug;
        }
    }

    function submitAddRole(e) {
        if (e) e.preventDefault();
        const form = e ? e.target : document.getElementById('addRoleForm');
        if (!form) return;

        const formData = new FormData(form);
        formData.append('action', 'add_role');
        formData.append('csrf_token', getCsrfToken());

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl('settings/save_role_ajax.php')
            : 'settings/save_role_ajax.php';

        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notify(data.message, 'success');

                if (window.jQuery && $('#addRoleModal').length) {
                    $('#addRoleModal').modal('hide');
                } else {
                    const modalEl = document.getElementById('addRoleModal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                        instance.hide();
                    }
                }

                if (typeof loadModule === 'function') {
                    loadModule('settings/role_management.php');
                } else {
                    window.location.reload();
                }
            } else {
                notify(data.message, 'danger');
            }
        })
        .catch(err => {
            console.error('Add role error:', err);
            notify('Failed to create role.', 'danger');
        });
    }

    function editRole(id) {
        const idInput = document.getElementById('edit_role_id_val');
        if (idInput) idInput.value = id;

        // UI Configuration for Roles & Designations
        const modalTitle = document.querySelector('#editRoleModal h5');
        const saveBtn = document.querySelector('#editRoleForm button[type="submit"]');

        if (modalTitle) {
            modalTitle.innerHTML = '<i class="ti ti-shield-cog me-2 text-primary"></i>Configure Role & Designation';
        }
        if (saveBtn) {
            saveBtn.classList.remove('d-none');
            saveBtn.innerText = 'Save Role & Designation';
        }

        const roleContent = document.getElementById('roleEditContent');
        if (roleContent && window.SAOperationalLoaders) window.SAOperationalLoaders.showRolePermissions(roleContent);

        if (window.jQuery && $('#editRoleModal').length) {
            $('#editRoleModal').modal('show');
        } else {
            const modalEl = document.getElementById('editRoleModal');
            if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                const instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                instance.show();
            }
        }

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl(`settings/save_role_ajax.php?action=get_role&id=${id}&ajax=1`)
            : `settings/save_role_ajax.php?action=get_role&id=${id}&ajax=1`;

        fetch(ajaxUrl, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(r => r.text())
        .then(html => {
            const content = document.getElementById('roleEditContent');
            if (content) {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
                content.innerHTML = html;
                initPermissionJumpbar(content);
            }
        })
        .catch(err => {
            console.error('Get role error:', err);
            const content = document.getElementById('roleEditContent');
            if (content) {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
                content.innerHTML = '<div class="alert alert-danger">Failed to load permissions.</div>';
            }
        });
    }

    function syncPermissionScrollCues(shell) {
        if (!shell) return;
        const bar = shell.querySelector('.role-permission-jumpbar');
        const leftCue = shell.querySelector('.role-permission-scroll-cue.is-left');
        const rightCue = shell.querySelector('.role-permission-scroll-cue.is-right');
        if (!bar || !leftCue || !rightCue) return;

        const maxScrollLeft = Math.max(0, bar.scrollWidth - bar.clientWidth);
        leftCue.classList.toggle('is-visible', bar.scrollLeft > 4);
        rightCue.classList.toggle('is-visible', maxScrollLeft - bar.scrollLeft > 4);
    }

    function initPermissionJumpbar(container) {
        const scope = container || document;
        scope.querySelectorAll('.role-permission-jump-shell').forEach(shell => {
            const bar = shell.querySelector('.role-permission-jumpbar');
            if (!bar) return;
            if (bar.dataset.scrollCuesBound !== '1') {
                bar.dataset.scrollCuesBound = '1';
                bar.addEventListener('scroll', () => syncPermissionScrollCues(shell), { passive: true });
            }
            window.requestAnimationFrame(() => syncPermissionScrollCues(shell));
        });
    }

    function submitEditRole(e) {
        if (e) e.preventDefault();
        const form = e ? e.target : document.getElementById('editRoleForm');
        if (!form) return;

        const formData = new FormData(form);
        formData.append('action', 'update_permissions');
        formData.append('csrf_token', getCsrfToken());

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl('settings/save_role_ajax.php')
            : 'settings/save_role_ajax.php';

        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notify(data.message, 'success');

                if (window.jQuery && $('#editRoleModal').length) {
                    $('#editRoleModal').modal('hide');
                } else {
                    const modalEl = document.getElementById('editRoleModal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                        instance.hide();
                    }
                }

                if (typeof loadModule === 'function') {
                    loadModule('settings/role_management.php');
                } else {
                    window.location.reload();
                }
            } else {
                notify(data.message, 'danger');
            }
        })
        .catch(err => {
            console.error('Update permissions error:', err);
            notify('Failed to update permissions.', 'danger');
        });
    }

    function deleteRole(id, name) {
        id = Number(id) || 0;
        name = String(name || 'this role');
        const doDelete = function() {
            const formData = new FormData();
            formData.append('action', 'delete_role');
            formData.append('id', id);
            formData.append('csrf_token', getCsrfToken());

            const ajaxUrl = typeof getAjaxTargetUrl === 'function'
                ? getAjaxTargetUrl('settings/save_role_ajax.php')
                : 'settings/save_role_ajax.php';

            fetch(ajaxUrl, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    notify(data.message, 'success');

                    if (typeof loadModule === 'function') {
                        loadModule('settings/role_management.php');
                    } else {
                        window.location.reload();
                    }
                } else {
                    notify(data.message, 'danger');
                }
            })
            .catch(err => {
                console.error('Delete role error:', err);
                notify('Failed to delete role.', 'danger');
            });
        };

        const confirmMsg = `Delete the role "${name}"? If staff are assigned, the system will require you to transfer them first.`;
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Role', confirmMsg, doDelete);
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function submitAddDesignation(e) {
        if (e) e.preventDefault();
        const form = e ? e.target : document.getElementById('addDesignationForm');
        if (!form) return;

        const formData = new FormData(form);
        formData.append('action', 'add_designation');
        formData.append('csrf_token', getCsrfToken());

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl('settings/save_role_ajax.php')
            : 'settings/save_role_ajax.php';

        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notify(data.message, 'success');
                const modalEl = document.getElementById('addDesignationModal');
                if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                    const instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    instance.hide();
                } else if (window.jQuery) {
                    $('#addDesignationModal').modal('hide');
                }
                if (typeof loadModule === 'function') {
                    loadModule('settings/role_management.php');
                } else {
                    window.location.reload();
                }
            } else {
                notify(data.message, 'danger');
            }
        })
        .catch(err => {
            console.error('Add designation error:', err);
            notify('Failed to create designation.', 'danger');
        });
    }

    function openEditDesignation(id) {
        id = Number(id) || 0;
        if (!id) return;

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl(`settings/save_role_ajax.php?action=get_designation&id=${id}`)
            : `settings/save_role_ajax.php?action=get_designation&id=${id}`;

        fetch(ajaxUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(res => {
            if (res.success && res.data) {
                const d = res.data;
                const idEl = document.getElementById('edit_designation_id');
                const nameEl = document.getElementById('edit_designation_name');
                const roleEl = document.getElementById('edit_designation_recommended_role');
                const toggleEl = document.getElementById('edit_designation_is_active_toggle');
                const activeValEl = document.getElementById('edit_designation_is_active');
                const bannerEl = document.getElementById('edit_designation_usage_banner');
                const textEl = document.getElementById('edit_designation_usage_text');

                if (idEl) idEl.value = d.id;
                if (nameEl) nameEl.value = d.name;
                if (roleEl) roleEl.value = d.recommended_role || '';
                const isActive = Number(d.is_active) === 1;
                if (toggleEl) toggleEl.checked = isActive;
                if (activeValEl) activeValEl.value = isActive ? '1' : '0';

                const staffCount = Number(d.staff_count || 0);
                if (bannerEl && textEl) {
                    bannerEl.classList.remove('d-none');
                    bannerEl.classList.add('d-flex');
                    textEl.textContent = `Currently assigned to ${staffCount} staff member${staffCount === 1 ? '' : 's'}.`;
                }

                const modalEl = document.getElementById('editDesignationModal');
                if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                    const instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    instance.show();
                } else if (window.jQuery) {
                    $('#editDesignationModal').modal('show');
                }
            } else {
                notify(res.message || 'Failed to load designation.', 'danger');
            }
        })
        .catch(err => {
            console.error('Get designation error:', err);
            notify('Failed to load designation details.', 'danger');
        });
    }

    function submitEditDesignation(e) {
        if (e) e.preventDefault();
        const form = e ? e.target : document.getElementById('editDesignationForm');
        if (!form) return;

        const formData = new FormData(form);
        formData.append('action', 'update_designation');
        formData.append('csrf_token', getCsrfToken());

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl('settings/save_role_ajax.php')
            : 'settings/save_role_ajax.php';

        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notify(data.message, 'success');
                const modalEl = document.getElementById('editDesignationModal');
                if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                    const instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    instance.hide();
                } else if (window.jQuery) {
                    $('#editDesignationModal').modal('hide');
                }
                if (typeof loadModule === 'function') {
                    loadModule('settings/role_management.php');
                } else {
                    window.location.reload();
                }
            } else {
                notify(data.message, 'danger');
            }
        })
        .catch(err => {
            console.error('Update designation error:', err);
            notify('Failed to update designation.', 'danger');
        });
    }

    function toggleDesignationStatus(id, newStatus) {
        id = Number(id) || 0;
        const formData = new FormData();
        formData.append('action', 'toggle_designation_status');
        formData.append('id', id);
        formData.append('is_active', newStatus);
        formData.append('csrf_token', getCsrfToken());

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl('settings/save_role_ajax.php')
            : 'settings/save_role_ajax.php';

        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notify(data.message, 'success');
                if (typeof loadModule === 'function') {
                    loadModule('settings/role_management.php');
                } else {
                    window.location.reload();
                }
            } else {
                notify(data.message, 'danger');
            }
        })
        .catch(err => {
            console.error('Toggle status error:', err);
            notify('Failed to update designation status.', 'danger');
        });
    }

    function deleteDesignation(id, name, count) {
        id = Number(id) || 0;
        name = String(name || 'this designation');
        count = Number(count || 0);

        if (count > 0) {
            notify(`Cannot delete "${name}" because ${count} staff member(s) are currently assigned to it. Please deactivate it instead.`, 'warning');
            return;
        }

        const doDelete = function() {
            const formData = new FormData();
            formData.append('action', 'delete_designation');
            formData.append('id', id);
            formData.append('csrf_token', getCsrfToken());

            const ajaxUrl = typeof getAjaxTargetUrl === 'function'
                ? getAjaxTargetUrl('settings/save_role_ajax.php')
                : 'settings/save_role_ajax.php';

            fetch(ajaxUrl, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    notify(data.message, 'success');
                    if (typeof loadModule === 'function') {
                        loadModule('settings/role_management.php');
                    } else {
                        window.location.reload();
                    }
                } else {
                    notify(data.message, 'danger');
                }
            })
            .catch(err => {
                console.error('Delete designation error:', err);
                notify('Failed to delete designation.', 'danger');
            });
        };

        const confirmMsg = `Are you sure you want to permanently delete designation "${name}"? This action cannot be undone.`;
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Designation', confirmMsg, doDelete);
        } else {
            notify('Confirmation dialog unavailable.', 'danger');
        }
    }

    function filterDesignations() {
        const searchInput = document.getElementById('designationSearchInput');
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const activeFilterBtn = document.querySelector('.designation-filter-btn.active');
        const filterType = activeFilterBtn ? (activeFilterBtn.dataset.desigFilter || 'all') : 'all';
        const roleFilter = document.getElementById('designationRoleFilter');
        const selectedRole = roleFilter ? (roleFilter.value.toLowerCase().trim()) : 'all';

        const rows = document.querySelectorAll('.designation-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const isActive = row.dataset.desigActive === '1';
            const desigRole = (row.dataset.desigRole || '').toLowerCase();
            const searchPayload = (row.dataset.desigSearch || '').toLowerCase();

            let matchesFilter = true;
            if (filterType === 'active') matchesFilter = isActive;
            else if (filterType === 'inactive') matchesFilter = !isActive;

            let matchesRole = true;
            if (selectedRole !== 'all') {
                matchesRole = (desigRole === selectedRole);
            }

            const matchesQuery = (query === '' || searchPayload.includes(query));

            if (matchesFilter && matchesRole && matchesQuery) {
                row.classList.remove('d-none');
                visibleCount++;
            } else {
                row.classList.add('d-none');
            }
        });

        const emptyState = document.getElementById('designationEmptyFilterState');
        const tableWrap = document.getElementById('designationTableWrap');

        if (emptyState && tableWrap) {
            if (visibleCount === 0 && rows.length > 0) {
                emptyState.classList.remove('d-none');
                tableWrap.classList.add('d-none');
            } else {
                emptyState.classList.add('d-none');
                tableWrap.classList.remove('d-none');
            }
        }
    }

    window.syncSlug = syncSlug;
    window.submitAddRole = submitAddRole;
    window.editRole = editRole;
    window.submitEditRole = submitEditRole;
    window.deleteRole = deleteRole;
    window.submitAddDesignation = submitAddDesignation;
    window.openEditDesignation = openEditDesignation;
    window.submitEditDesignation = submitEditDesignation;
    window.toggleDesignationStatus = toggleDesignationStatus;
    window.deleteDesignation = deleteDesignation;
    window.filterDesignations = filterDesignations;

    // --------------------------------------------------------------------------
    // Staff Members by Designation Modal Logic
    // --------------------------------------------------------------------------
    let currentDesignationStaffCache = [];

    function escapeHtml(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getStaffInitials(name) {
        if (!name) return 'S';
        const cleaned = name.replace(/^(mr|mrs|ms|dr|prof|engr|hafiz|syed|sheikh|advocate)\.?\s+/i, '').trim();
        if (!cleaned) return name.substring(0, 2).toUpperCase();
        const parts = cleaned.split(/\s+/).filter(Boolean);
        if (parts.length >= 2) {
            return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
        }
        return cleaned.substring(0, Math.min(2, cleaned.length)).toUpperCase();
    }

    function setDesignationModalState(state) {
        const loading = document.getElementById('designationStaffModalLoading');
        const emptyState = document.getElementById('designationStaffModalEmpty');
        const tableWrap = document.getElementById('designationStaffModalTableWrap');

        if (loading) {
            if (state === 'loading') {
                loading.classList.remove('d-none');
                loading.style.removeProperty('display');
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.showAssignedStaffMembers(loading);
                else loading.setAttribute('aria-busy', 'true');
            } else {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(loading);
                loading.classList.add('d-none');
                loading.style.setProperty('display', 'none', 'important');
                loading.removeAttribute('aria-busy');
            }
        }

        if (emptyState) {
            if (state === 'empty') {
                emptyState.classList.remove('d-none');
                emptyState.style.removeProperty('display');
            } else {
                emptyState.classList.add('d-none');
                emptyState.style.setProperty('display', 'none', 'important');
            }
        }

        if (tableWrap) {
            if (state === 'table') {
                tableWrap.classList.remove('d-none');
                tableWrap.style.removeProperty('display');
            } else {
                tableWrap.classList.add('d-none');
                tableWrap.style.setProperty('display', 'none', 'important');
            }
        }
    }

    function renderDesignationStaffRows(staffList) {
        const tbody = document.getElementById('designationStaffModalTbody');
        const emptyState = document.getElementById('designationStaffModalEmpty');
        const tableWrap = document.getElementById('designationStaffModalTableWrap');
        const countTextEl = document.getElementById('designationStaffModalCountText');
        const headerBadge = document.getElementById('designationStaffModalHeaderBadge');

        if (!tbody || !emptyState || !tableWrap) return;

        const countStr = `${staffList.length} ${staffList.length === 1 ? 'member' : 'members'}`;
        if (countTextEl) countTextEl.textContent = countStr;
        if (headerBadge) headerBadge.textContent = countStr;

        if (staffList.length === 0) {
            setDesignationModalState('empty');
            const emptyTitle = document.getElementById('designationStaffModalEmptyTitle');
            const emptyDesc = document.getElementById('designationStaffModalEmptyDesc');
            const emptyIcon = document.getElementById('designationStaffModalEmptyIcon');
            const resetBtn = document.getElementById('designationStaffModalResetSearchBtn');
            const searchInput = document.getElementById('designationStaffModalSearch');
            const hasQuery = searchInput && searchInput.value.trim() !== '';

            if (hasQuery) {
                if (emptyTitle) emptyTitle.textContent = 'No Matching Staff Found';
                if (emptyDesc) emptyDesc.textContent = 'No assigned staff members match the filter query in this designation.';
                if (emptyIcon) emptyIcon.innerHTML = '<i class="fas fa-search fs-4"></i>';
                if (resetBtn) resetBtn.classList.remove('d-none');
            } else {
                if (emptyTitle) emptyTitle.textContent = 'No Staff Assigned';
                if (emptyDesc) emptyDesc.textContent = 'There are currently no staff members actively assigned to this designation.';
                if (emptyIcon) emptyIcon.innerHTML = '<i class="fas fa-user-slash fs-4"></i>';
                if (resetBtn) resetBtn.classList.add('d-none');
            }
            tbody.innerHTML = '';
            return;
        }

        setDesignationModalState('table');

        const roleClassMap = {
            'admin': 'desig-role-admin',
            'principal': 'desig-role-principal',
            'teacher': 'desig-role-teacher',
            'hod': 'desig-role-hod',
            'coordinator': 'desig-role-coordinator',
            'accountant': 'desig-role-accountant',
            'operator': 'desig-role-operator',
            'staff': 'desig-role-staff'
        };

        tbody.innerHTML = staffList.map(member => {
            const initials = getStaffInitials(member.name);
            const phoneHtml = member.phone
                ? `<div class="desig-staff-phone">${escapeHtml(member.phone)}</div>`
                : '';

            let contactHtml = '';
            if (member.email) {
                contactHtml += `<div class="desig-staff-email text-truncate" style="max-width: 220px;" title="${escapeHtml(member.email)}"><span class="text-truncate">${escapeHtml(member.email)}</span></div>`;
            }
            if (member.username) {
                contactHtml += `<div class="desig-staff-username" title="Username / Employee ID">${escapeHtml(member.username)}</div>`;
            }
            if (!contactHtml) {
                contactHtml = `<span class="text-muted fs-xs">No email set</span>`;
            }

            const roleRaw = (member.role || 'staff').toLowerCase().trim();
            const roleClass = roleClassMap[roleRaw] || 'desig-role-default';
            const roleLabel = roleRaw.charAt(0).toUpperCase() + roleRaw.slice(1).replace(/_/g, ' ');
            const roleBadge = `<span class="desig-role-badge ${roleClass}">${escapeHtml(roleLabel)}</span>`;

            let deptHtml = '';
            if (member.department_name) {
                deptHtml += `<div class="desig-dept-badge">${escapeHtml(member.department_name)}</div>`;
            }
            if (member.technology_names) {
                const techArray = member.technology_names.split(',').map(t => t.trim()).filter(Boolean);
                deptHtml += `<div class="d-flex flex-wrap gap-1 mt-1">` +
                    techArray.map(t => `<span class="desig-tech-chip">${escapeHtml(t)}</span>`).join('') +
                    `</div>`;
            }
            if (!deptHtml) {
                deptHtml = '<span class="text-muted fs-xs">—</span>';
            }

            const status = (member.staff_status || 'active').toLowerCase().trim();
            let statusHtml = '';
            if (status === 'inactive') {
                statusHtml += '<span class="desig-status-pill desig-status-inactive">Inactive</span>';
            } else if (status === 'left') {
                statusHtml += '<span class="desig-status-pill desig-status-left">Left</span>';
            } else {
                statusHtml += '<span class="desig-status-pill desig-status-active">Active</span>';
            }

            if (Number(member.blocked) === 1) {
                statusHtml += '<span class="desig-status-pill desig-status-blocked ms-1.5">Blocked</span>';
            }

            return `
                <tr>
                    <td class="ps-3 ps-sm-4 py-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="desig-staff-avatar">
                                ${escapeHtml(initials)}
                            </div>
                            <div>
                                <div class="desig-staff-name">${escapeHtml(member.name || 'Unnamed')}</div>
                                ${phoneHtml}
                            </div>
                        </div>
                    </td>
                    <td class="py-3">
                        ${contactHtml}
                    </td>
                    <td class="py-3">
                        ${roleBadge}
                    </td>
                    <td class="py-3">
                        ${deptHtml}
                    </td>
                    <td class="text-center pe-3 pe-sm-4 py-3">
                        <div class="d-inline-flex align-items-center justify-content-center flex-wrap gap-1">
                            ${statusHtml}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function filterDesignationStaffModalList() {
        const searchInput = document.getElementById('designationStaffModalSearch');
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';

        if (!query) {
            renderDesignationStaffRows(currentDesignationStaffCache);
            return;
        }

        const filtered = currentDesignationStaffCache.filter(m => {
            const name = (m.name || '').toLowerCase();
            const email = (m.email || '').toLowerCase();
            const username = (m.username || '').toLowerCase();
            const role = (m.role || '').toLowerCase();
            const phone = (m.phone || '').toLowerCase();
            const dept = (m.department_name || '').toLowerCase();
            const tech = (m.technology_names || '').toLowerCase();
            const status = (m.staff_status || '').toLowerCase();

            return name.includes(query) ||
                email.includes(query) ||
                username.includes(query) ||
                role.includes(query) ||
                phone.includes(query) ||
                dept.includes(query) ||
                tech.includes(query) ||
                status.includes(query);
        });

        renderDesignationStaffRows(filtered);
    }

    function openDesignationStaffModal(id, designationName) {
        if (!id || id <= 0) return;

        const modalEl = document.getElementById('designationStaffModal');
        if (!modalEl) return;

        // Reset state & set designation title safely
        const titleSpan = document.getElementById('designationStaffModalDesignationName');
        const subtitle = document.getElementById('designationStaffModalSubtitle');
        const toolbar = document.getElementById('designationStaffModalToolbar');
        const searchInput = document.getElementById('designationStaffModalSearch');
        const countTextEl = document.getElementById('designationStaffModalCountText');
        const headerBadge = document.getElementById('designationStaffModalHeaderBadge');

        if (modalEl.dataset.assignedStaffLoaderCleanupBound !== '1') {
            modalEl.dataset.assignedStaffLoaderCleanupBound = '1';
            modalEl.addEventListener('hidden.bs.modal', function () {
                const loading = document.getElementById('designationStaffModalLoading');
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(loading);
                else if (loading) loading.removeAttribute('aria-busy');
            });
        }

        if (titleSpan) titleSpan.textContent = designationName || 'Designation';
        if (subtitle) subtitle.textContent = 'Assigned personnel for this official job title';
        setDesignationModalState('loading');
        if (toolbar) {
            toolbar.classList.add('d-none');
            toolbar.style.setProperty('display', 'none', 'important');
        }
        if (searchInput) searchInput.value = '';
        if (countTextEl) countTextEl.textContent = '...';
        if (headerBadge) headerBadge.textContent = '...';
        currentDesignationStaffCache = [];

        // Show modal via Bootstrap
        if (window.bootstrap && window.bootstrap.Modal) {
            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();
        } else if (window.jQuery && $('#designationStaffModal').length) {
            $('#designationStaffModal').modal('show');
        }

        const ajaxUrl = typeof getAjaxTargetUrl === 'function'
            ? getAjaxTargetUrl(`settings/save_role_ajax.php?action=get_designation_staff_members&designation_id=${encodeURIComponent(id)}`)
            : `settings/save_role_ajax.php?action=get_designation_staff_members&designation_id=${encodeURIComponent(id)}`;

        fetch(ajaxUrl, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(r => r.json())
        .then(res => {
            if (!res || !res.success) {
                setDesignationModalState('empty');
                const emptyTitle = document.getElementById('designationStaffModalEmptyTitle');
                const emptyDesc = document.getElementById('designationStaffModalEmptyDesc');
                const emptyIcon = document.getElementById('designationStaffModalEmptyIcon');
                const resetBtn = document.getElementById('designationStaffModalResetSearchBtn');
                if (emptyTitle) emptyTitle.textContent = 'Unable to Load Staff';
                if (emptyDesc) emptyDesc.textContent = res.message || 'Failed to retrieve assigned staff members.';
                if (emptyIcon) emptyIcon.innerHTML = '<i class="fas fa-exclamation-triangle fs-4 text-warning"></i>';
                if (resetBtn) resetBtn.classList.add('d-none');
                return;
            }

            const staffList = Array.isArray(res.data) ? res.data : [];
            currentDesignationStaffCache = staffList;

            if (toolbar) {
                toolbar.classList.remove('d-none');
                toolbar.style.removeProperty('display');
            }

            if (staffList.length === 0) {
                setDesignationModalState('empty');
                const emptyTitle = document.getElementById('designationStaffModalEmptyTitle');
                const emptyDesc = document.getElementById('designationStaffModalEmptyDesc');
                const emptyIcon = document.getElementById('designationStaffModalEmptyIcon');
                const resetBtn = document.getElementById('designationStaffModalResetSearchBtn');
                if (emptyTitle) emptyTitle.textContent = 'No Staff Assigned';
                if (emptyDesc) emptyDesc.textContent = 'There are currently no staff members actively assigned to this designation.';
                if (emptyIcon) emptyIcon.innerHTML = '<i class="fas fa-user-slash fs-4"></i>';
                if (resetBtn) resetBtn.classList.add('d-none');
                if (countTextEl) countTextEl.textContent = '0 members';
                if (headerBadge) headerBadge.textContent = '0 members';
            } else {
                renderDesignationStaffRows(staffList);
            }
        })
        .catch(err => {
            console.error('Error fetching designation staff members:', err);
            setDesignationModalState('empty');
            const emptyTitle = document.getElementById('designationStaffModalEmptyTitle');
            const emptyDesc = document.getElementById('designationStaffModalEmptyDesc');
            const emptyIcon = document.getElementById('designationStaffModalEmptyIcon');
            const resetBtn = document.getElementById('designationStaffModalResetSearchBtn');
            if (emptyTitle) emptyTitle.textContent = 'Connection Error';
            if (emptyDesc) emptyDesc.textContent = 'Unable to connect to server. Please try again.';
            if (emptyIcon) emptyIcon.innerHTML = '<i class="fas fa-wifi fs-4 text-danger"></i>';
            if (resetBtn) resetBtn.classList.add('d-none');
        });
    }

    window.openDesignationStaffModal = openDesignationStaffModal;

    function filterRoleCards() {
        const searchInput = document.getElementById('roleSearchInput');
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const staffFilter = document.getElementById('roleStaffFilter')?.value || 'all';
        const accessFilter = document.getElementById('roleAccessFilter')?.value || 'all';
        const designationFilter = document.getElementById('roleDesignationFilter')?.value || 'all';
        const hasActiveFilters = staffFilter !== 'all' || accessFilter !== 'all' || designationFilter !== 'all';

        const cards = document.querySelectorAll('.role-card-col');
        let visibleCount = 0;

        cards.forEach(card => {
            const searchPayload = card.dataset.roleSearch || '';
            const matchesStaff = staffFilter === 'all' || card.dataset.staffState === staffFilter;
            const matchesAccess = accessFilter === 'all' || card.dataset.accessScope === accessFilter;
            const matchesDesignation = designationFilter === 'all' || card.dataset.designationState === designationFilter;
            const matchesQuery = (query === '' || searchPayload.includes(query));

            if (matchesStaff && matchesAccess && matchesDesignation && matchesQuery) {
                card.classList.remove('d-none');
                visibleCount++;
            } else {
                card.classList.add('d-none');
            }
        });

        const emptyState = document.getElementById('roleEmptyFilterState');
        const emptyIconWrap = document.getElementById('roleEmptyIconWrap');
        const emptyIcon = document.getElementById('roleEmptyIcon');
        const emptyTitle = document.getElementById('roleEmptyTitle');
        const emptyText = document.getElementById('roleEmptyText');
        const emptyCreateBtn = document.getElementById('roleEmptyCreateBtn');

        if (emptyState) {
            if (visibleCount === 0) {
                emptyState.classList.remove('d-none');

                if (query !== '' || hasActiveFilters) {
                    if (emptyIconWrap) {
                        emptyIconWrap.style.background = '#f1f5f9';
                        emptyIconWrap.style.color = '#64748b';
                    }
                    if (emptyIcon) emptyIcon.className = 'ti ti-search';
                    if (emptyTitle) emptyTitle.textContent = 'No Matching Roles Found';
                    if (emptyText) emptyText.textContent = query !== ''
                        ? `No roles or designations matched "${query}". Try another term or adjust the filters.`
                        : 'No roles match the selected staffing, permission, and designation filters.';
                    if (emptyCreateBtn) emptyCreateBtn.classList.add('d-none');
                } else {
                    if (emptyIconWrap) {
                        emptyIconWrap.style.background = 'rgba(79, 70, 229, 0.08)';
                        emptyIconWrap.style.color = '#4f46e5';
                    }
                    if (emptyIcon) emptyIcon.className = 'ti ti-shield';
                    if (emptyTitle) emptyTitle.textContent = 'No Roles Available';
                    if (emptyText) emptyText.textContent = 'There are no roles available under the current filter selection.';
                    if (emptyCreateBtn) emptyCreateBtn.classList.remove('d-none');
                }
            } else {
                emptyState.classList.add('d-none');
            }
        }
    }

    // --------------------------------------------------------------------------
    // Tab Persistence & History Synchronization (Authority Roles vs Designation Master)
    // --------------------------------------------------------------------------
    const ROLE_MGMT_TAB_STORAGE_KEY = 'scholaraims.roleManagement.activeTab';
    const ROLE_MGMT_ALLOWED_TABS = ['roles', 'designations'];
    let isProgrammaticRoleTabSwitch = false;

    function getResolvedRoleTab() {
        try {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('tab')) {
                const urlTab = urlParams.get('tab');
                return ROLE_MGMT_ALLOWED_TABS.includes(urlTab) ? urlTab : 'roles';
            }
        } catch (e) {}

        try {
            const savedTab = localStorage.getItem(ROLE_MGMT_TAB_STORAGE_KEY);
            if (savedTab && ROLE_MGMT_ALLOWED_TABS.includes(savedTab)) {
                return savedTab;
            }
        } catch (e) {}

        return 'roles';
    }

    function isRoleManagementUrl(urlObj) {
        if (!urlObj) return false;
        const pathname = urlObj.pathname || '';
        const search = urlObj.searchParams;
        if (pathname.endsWith('/role-management') || pathname.includes('/role-management/')) return true;
        if (pathname.endsWith('/role_management.php')) return true;
        if (search && (search.get('module') === 'settings/role_management.php' || search.get('module') === 'settings/role_management')) return true;
        return false;
    }

    function updateRoleTabUrl(tabKey, pushToHistory = false) {
        if (!window.history) return;
        try {
            const url = new URL(window.location.href);
            const currentTab = url.searchParams.get('tab');
            if (currentTab === tabKey) return;

            // If pushing to history and current URL lacks tab param, anchor existing history entry first
            if (pushToHistory && !url.searchParams.has('tab') && window.history.replaceState) {
                const initialTab = (tabKey === 'designations') ? 'roles' : 'designations';
                url.searchParams.set('tab', initialTab);
                const initialModule = 'settings/role_management.php?tab=' + encodeURIComponent(initialTab);
                window.history.replaceState(Object.assign({}, window.history.state || {}, {
                    module: initialModule,
                    roleTab: initialTab
                }), '', url.toString());
            }

            url.searchParams.set('tab', tabKey);
            const cleanUrl = url.toString();
            const currentModule = 'settings/role_management.php?tab=' + encodeURIComponent(tabKey);
            const stateObj = Object.assign({}, window.history.state || {}, {
                module: currentModule,
                roleTab: tabKey
            });

            if (pushToHistory && window.history.pushState) {
                window.history.pushState(stateObj, '', cleanUrl);
            } else if (window.history.replaceState) {
                window.history.replaceState(stateObj, '', cleanUrl);
            }
        } catch (e) {}
    }

    function manualActivateRoleTab(tabKey) {
        const rolesBtn = document.getElementById('tab-roles-btn');
        const desigBtn = document.getElementById('tab-designations-btn');
        const rolesPane = document.getElementById('tab-roles-pane');
        const desigPane = document.getElementById('tab-designations-pane');

        if (tabKey === 'designations') {
            if (rolesBtn) { rolesBtn.classList.remove('active'); rolesBtn.setAttribute('aria-selected', 'false'); }
            if (desigBtn) { desigBtn.classList.add('active'); desigBtn.setAttribute('aria-selected', 'true'); }
            if (rolesPane) { rolesPane.classList.remove('show', 'active'); }
            if (desigPane) { desigPane.classList.add('show', 'active'); }
        } else {
            if (desigBtn) { desigBtn.classList.remove('active'); desigBtn.setAttribute('aria-selected', 'false'); }
            if (rolesBtn) { rolesBtn.classList.add('active'); rolesBtn.setAttribute('aria-selected', 'true'); }
            if (desigPane) { desigPane.classList.remove('show', 'active'); }
            if (rolesPane) { rolesPane.classList.add('show', 'active'); }
        }
    }

    function syncRoleHeaderAction(tabKey) {
        document.querySelectorAll('[data-role-create-action]').forEach(action => {
            action.classList.toggle('d-none', action.dataset.roleCreateAction !== tabKey);
        });
    }

    function switchRoleTab(tabKey, updateUrl = false, pushToHistory = false) {
        if (!ROLE_MGMT_ALLOWED_TABS.includes(tabKey)) {
            tabKey = 'roles';
        }

        const btnId = tabKey === 'designations' ? 'tab-designations-btn' : 'tab-roles-btn';
        const targetBtn = document.getElementById(btnId);
        if (!targetBtn) return;

        syncRoleHeaderAction(tabKey);

        const isAlreadyActive = targetBtn.classList.contains('active');

        if (!isAlreadyActive) {
            isProgrammaticRoleTabSwitch = true;
            try {
                if (window.bootstrap && window.bootstrap.Tab) {
                    const tabInstance = bootstrap.Tab.getOrCreateInstance(targetBtn);
                    tabInstance.show();
                } else {
                    targetBtn.click();
                }
            } catch (err) {
                manualActivateRoleTab(tabKey);
            } finally {
                isProgrammaticRoleTabSwitch = false;
            }
        }

        try {
            localStorage.setItem(ROLE_MGMT_TAB_STORAGE_KEY, tabKey);
        } catch (e) {}

        if (updateUrl) {
            updateRoleTabUrl(tabKey, pushToHistory);
        }
    }

    function onRoleTabSelectedByUser(tabKey) {
        if (isProgrammaticRoleTabSwitch) return;
        if (!ROLE_MGMT_ALLOWED_TABS.includes(tabKey)) return;

        syncRoleHeaderAction(tabKey);

        try {
            localStorage.setItem(ROLE_MGMT_TAB_STORAGE_KEY, tabKey);
        } catch (e) {}

        updateRoleTabUrl(tabKey, true);
    }

    function handleRoleTabPopState(e) {
        const tabsContainer = document.getElementById('roleMgmtTabs');
        if (!tabsContainer) return;

        try {
            const currentUrl = new URL(window.location.href);
            if (isRoleManagementUrl(currentUrl)) {
                const targetTab = getResolvedRoleTab();
                switchRoleTab(targetTab, false, false);
                if (e && typeof e.stopImmediatePropagation === 'function') {
                    e.stopImmediatePropagation();
                }
            }
        } catch (err) {
            const targetTab = getResolvedRoleTab();
            switchRoleTab(targetTab, false, false);
        }
    }

    function initRoleManagementTabs() {
        const tabsContainer = document.getElementById('roleMgmtTabs');
        if (!tabsContainer) return;

        // Remove fields leaked by legacy/global GET form interception.
        const currentUrl = new URL(window.location.href);
        let cleanedLegacyFormParams = false;
        ['role_name', 'role_slug', 'default_designation'].forEach(key => {
            if (currentUrl.searchParams.has(key)) {
                currentUrl.searchParams.delete(key);
                cleanedLegacyFormParams = true;
            }
        });
        if (cleanedLegacyFormParams) {
            window.history.replaceState(window.history.state, '', currentUrl.pathname + currentUrl.search + currentUrl.hash);
        }

        const resolvedTab = getResolvedRoleTab();
        const urlParams = new URLSearchParams(window.location.search);
        const hasUrlTab = urlParams.has('tab');

        if (resolvedTab === 'designations') {
            switchRoleTab('designations', !hasUrlTab, false);
        } else {
            if (hasUrlTab && !ROLE_MGMT_ALLOWED_TABS.includes(urlParams.get('tab'))) {
                updateRoleTabUrl('roles', false);
            }
            switchRoleTab('roles', false, false);
        }
    }

    function openDesignationMasterForNewTitle() {
        const openDesignationForm = function() {
            switchRoleTab('designations', true, true);
            const addModalEl = document.getElementById('addDesignationModal');
            if (addModalEl && window.bootstrap && window.bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(addModalEl).show();
            } else if (window.jQuery && $('#addDesignationModal').length) {
                $('#addDesignationModal').modal('show');
            }
        };

        const roleModalEl = document.getElementById('editRoleModal');
        if (roleModalEl && window.bootstrap && window.bootstrap.Modal) {
            roleModalEl.addEventListener('hidden.bs.modal', openDesignationForm, { once: true });
            bootstrap.Modal.getOrCreateInstance(roleModalEl).hide();
        } else if (window.jQuery && $('#editRoleModal').length) {
            $('#editRoleModal').one('hidden.bs.modal', openDesignationForm).modal('hide');
        } else {
            openDesignationForm();
        }
    }

    if (!window.roleManagementDelegatedEventsBound) {
        window.roleManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const roleTabBtn = e.target.closest('#roleMgmtTabs .role-mgmt-tab-btn');
            if (roleTabBtn) {
                const tabKey = roleTabBtn.id === 'tab-designations-btn' ? 'designations' : 'roles';
                onRoleTabSelectedByUser(tabKey);
                return;
            }

            if (e.target && e.target.id === 'toggleAllRolePerms') {
                e.preventDefault();
                const container = document.getElementById('roleEditContent');
                if (!container) return;
                const checkboxes = container.querySelectorAll('.role-perm-cb:not(:disabled)');
                const allChecked = Array.from(checkboxes).length > 0 && Array.from(checkboxes).every(cb => cb.checked);
                checkboxes.forEach(cb => cb.checked = !allChecked);
                e.target.textContent = allChecked ? 'Select All' : 'Deselect All';
                return;
            }

            const permissionJump = e.target.closest('[data-role-permission-target]');
            if (permissionJump) {
                e.preventDefault();
                const target = document.getElementById(permissionJump.dataset.rolePermissionTarget || '');
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }

            const permissionScrollCue = e.target.closest('[data-role-permission-scroll]');
            if (permissionScrollCue) {
                e.preventDefault();
                const shell = permissionScrollCue.closest('.role-permission-jump-shell');
                const bar = shell ? shell.querySelector('.role-permission-jumpbar') : null;
                if (!bar) return;
                const direction = permissionScrollCue.dataset.rolePermissionScroll === 'left' ? -1 : 1;
                bar.scrollBy({ left: direction * Math.max(180, bar.clientWidth * 0.65), behavior: 'smooth' });
                return;
            }

            const roleFilterReset = e.target.closest('[data-role-filter-reset]');
            if (roleFilterReset) {
                e.preventDefault();
                const searchInput = document.getElementById('roleSearchInput');
                if (searchInput) searchInput.value = '';
                ['roleStaffFilter', 'roleAccessFilter', 'roleDesignationFilter'].forEach(id => {
                    const filter = document.getElementById(id);
                    if (filter) filter.value = 'all';
                });
                filterRoleCards();
                return;
            }

            const el = e.target.closest('[data-role-action]');
            if (el) {
                e.preventDefault();
                if (el.dataset.roleAction === 'edit-role') {
                    window.editRole(Number(el.dataset.id || 0));
                } else if (el.dataset.roleAction === 'delete-role') {
                    window.deleteRole(Number(el.dataset.id || 0), el.dataset.name || '');
                }
                return;
            }

            const desigFilterBtn = e.target.closest('[data-desig-filter]');
            if (desigFilterBtn) {
                e.preventDefault();
                document.querySelectorAll('.designation-filter-btn').forEach(btn => btn.classList.remove('active'));
                desigFilterBtn.classList.add('active');
                filterDesignations();
                return;
            }

            if (e.target && e.target.id === 'designationResetFilterBtn') {
                e.preventDefault();
                const searchInput = document.getElementById('designationSearchInput');
                if (searchInput) searchInput.value = '';
                document.querySelectorAll('.designation-filter-btn').forEach(btn => btn.classList.remove('active'));
                const allBtn = document.querySelector('.designation-filter-btn[data-desig-filter="all"]');
                if (allBtn) allBtn.classList.add('active');
                const roleFilter = document.getElementById('designationRoleFilter');
                if (roleFilter) roleFilter.value = 'all';
                filterDesignations();
                return;
            }

            const desigEl = e.target.closest('[data-desig-action]');
            if (desigEl) {
                e.preventDefault();
                const action = desigEl.dataset.desigAction;
                const id = Number(desigEl.dataset.designationId || desigEl.dataset.id || 0);
                if (action === 'edit') {
                    openEditDesignation(id);
                } else if (action === 'toggle-status') {
                    toggleDesignationStatus(id, desigEl.dataset.active || '1');
                } else if (action === 'delete') {
                    deleteDesignation(id, desigEl.dataset.name || '', Number(desigEl.dataset.count || 0));
                } else if (action === 'view-staff') {
                    openDesignationStaffModal(id, desigEl.dataset.designationName || '');
                }
                return;
            }

            if (e.target && e.target.id === 'designationStaffModalResetSearchBtn') {
                e.preventDefault();
                const searchInput = document.getElementById('designationStaffModalSearch');
                if (searchInput) {
                    searchInput.value = '';
                    filterDesignationStaffModalList();
                }
                return;
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-role-submit]');
            if (form) {
                if (form.dataset.roleSubmit === 'add-role') window.submitAddRole(e);
                else if (form.dataset.roleSubmit === 'edit-role') window.submitEditRole(e);
                return;
            }

            const desigForm = e.target.closest('[data-designation-submit]');
            if (desigForm) {
                if (desigForm.dataset.designationSubmit === 'add-designation') submitAddDesignation(e);
                else if (desigForm.dataset.designationSubmit === 'edit-designation') submitEditDesignation(e);
                return;
            }
        });

        document.addEventListener('input', function(e) {
            const el = e.target.closest('[data-role-input="sync-slug"]');
            if (el) window.syncSlug(el);

            if (e.target && e.target.id === 'roleSearchInput') {
                filterRoleCards();
            }

            if (e.target && e.target.id === 'designationSearchInput') {
                filterDesignations();
            }

            if (e.target && e.target.id === 'designationStaffModalSearch') {
                filterDesignationStaffModalList();
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target && e.target.id === 'edit_role_default_desig' && e.target.value === '__add_new_designation__') {
                e.target.value = '';
                openDesignationMasterForNewTitle();
                return;
            }
            if (e.target && e.target.id === 'designationRoleFilter') {
                filterDesignations();
            }
            if (e.target && ['roleStaffFilter', 'roleAccessFilter', 'roleDesignationFilter'].includes(e.target.id)) {
                filterRoleCards();
            }
            if (e.target && e.target.id === 'edit_designation_is_active_toggle') {
                const activeVal = document.getElementById('edit_designation_is_active');
                if (activeVal) activeVal.value = e.target.checked ? '1' : '0';
            }
        });

        document.addEventListener('shown.bs.tab', function(e) {
            if (e.target && e.target.closest('#roleMgmtTabs')) {
                const tabKey = e.target.id === 'tab-designations-btn' ? 'designations' : 'roles';
                onRoleTabSelectedByUser(tabKey);
            }
        });

        document.addEventListener('hidden.bs.modal', function(e) {
            if (!e.target || e.target.id !== 'editRoleModal') return;
            const content = document.getElementById('roleEditContent');
            if (content && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(content);
        });

        window.addEventListener('popstate', handleRoleTabPopState, true);
    }

    window.initRoleManagementTabs = initRoleManagementTabs;
    window.switchRoleTab = switchRoleTab;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRoleManagementTabs, { once: true });
    } else {
        initRoleManagementTabs();
    }
})();
