/**
 * ScholarAIMS - Role & Permission Manager Client Controller
 * Handles dynamic custom role creation, slug generation, permission modal rendering,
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

    function editRole(id, isSystem) {
        const idInput = document.getElementById('edit_role_id_val');
        if (idInput) idInput.value = id;

        // UI Configuration for Roles & Designations
        const modalTitle = document.querySelector('#editRoleModal h5');
        const saveBtn = document.querySelector('#editRoleForm button[type="submit"]');

        if (modalTitle) {
            modalTitle.innerHTML = isSystem
                ? '<i class="ti ti-shield-lock me-2 text-primary"></i>Configure Role & Designation <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-normal ms-2 small">System Role</span>'
                : '<i class="ti ti-sparkles me-2 text-success"></i>Configure Role & Designation <span class="badge bg-success-subtle text-success border border-success-subtle fw-normal ms-2 small">Custom Role</span>';
        }
        if (saveBtn) {
            saveBtn.classList.remove('d-none');
            saveBtn.innerText = 'Save Role & Designation';
        }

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
                content.innerHTML = html;
                if (isSystem) {
                    content.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.disabled = true);
                }
            }
        })
        .catch(err => {
            console.error('Get role error:', err);
            const content = document.getElementById('roleEditContent');
            if (content) content.innerHTML = '<div class="alert alert-danger">Failed to load permissions.</div>';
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

        const confirmMsg = `Are you sure you want to delete the custom role "${name}"? Users assigned to this role will need to be re-assigned.`;
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Role', confirmMsg, doDelete);
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    window.syncSlug = syncSlug;
    window.submitAddRole = submitAddRole;
    window.editRole = editRole;
    window.submitEditRole = submitEditRole;
    window.deleteRole = deleteRole;

    function filterRoleCards() {
        const searchInput = document.getElementById('roleSearchInput');
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const activeFilterBtn = document.querySelector('.role-filter-btn.active');
        const filterType = activeFilterBtn ? (activeFilterBtn.dataset.roleFilter || 'all') : 'all';

        const cards = document.querySelectorAll('.role-card-col');
        let visibleCount = 0;

        cards.forEach(card => {
            const cardType = card.dataset.roleType || 'all';
            const searchPayload = card.dataset.roleSearch || '';
            const matchesType = (filterType === 'all' || cardType === filterType);
            const matchesQuery = (query === '' || searchPayload.includes(query));

            if (matchesType && matchesQuery) {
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

                if (filterType === 'custom' && query === '') {
                    if (emptyIconWrap) {
                        emptyIconWrap.style.background = 'rgba(124, 58, 237, 0.08)';
                        emptyIconWrap.style.color = '#7c3aed';
                    }
                    if (emptyIcon) emptyIcon.className = 'ti ti-sparkles';
                    if (emptyTitle) emptyTitle.textContent = 'No Custom Roles Created Yet';
                    if (emptyText) emptyText.textContent = 'Create custom administrative authority roles with bespoke module permissions and official designation titles for specialized institution personnel.';
                    if (emptyCreateBtn) emptyCreateBtn.classList.remove('d-none');
                } else if (query !== '') {
                    if (emptyIconWrap) {
                        emptyIconWrap.style.background = '#f1f5f9';
                        emptyIconWrap.style.color = '#64748b';
                    }
                    if (emptyIcon) emptyIcon.className = 'ti ti-search';
                    if (emptyTitle) emptyTitle.textContent = 'No Matching Roles Found';
                    if (emptyText) emptyText.textContent = `No roles or designations matched "${query}". Try checking your spelling or searching for another term.`;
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

    if (!window.roleManagementDelegatedEventsBound) {
        window.roleManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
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

            const filterBtn = e.target.closest('[data-role-filter]');
            if (filterBtn) {
                e.preventDefault();
                document.querySelectorAll('.role-filter-btn').forEach(btn => btn.classList.remove('active'));
                filterBtn.classList.add('active');
                filterRoleCards();
                return;
            }

            if (e.target && e.target.id === 'roleResetFilterBtn') {
                e.preventDefault();
                const searchInput = document.getElementById('roleSearchInput');
                if (searchInput) searchInput.value = '';
                document.querySelectorAll('.role-filter-btn').forEach(btn => btn.classList.remove('active'));
                const allBtn = document.querySelector('.role-filter-btn[data-role-filter="all"]');
                if (allBtn) allBtn.classList.add('active');
                filterRoleCards();
                return;
            }

            const el = e.target.closest('[data-role-action]');
            if (!el) return;

            e.preventDefault();
            if (el.dataset.roleAction === 'edit-role') {
                window.editRole(Number(el.dataset.id || 0), el.dataset.system === '1');
            } else if (el.dataset.roleAction === 'delete-role') {
                window.deleteRole(Number(el.dataset.id || 0), el.dataset.name || '');
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-role-submit]');
            if (!form) return;

            if (form.dataset.roleSubmit === 'add-role') window.submitAddRole(e);
            else if (form.dataset.roleSubmit === 'edit-role') window.submitEditRole(e);
        });

        document.addEventListener('input', function(e) {
            const el = e.target.closest('[data-role-input="sync-slug"]');
            if (el) window.syncSlug(el);

            if (e.target && e.target.id === 'roleSearchInput') {
                filterRoleCards();
            }
        });
    }
})();
