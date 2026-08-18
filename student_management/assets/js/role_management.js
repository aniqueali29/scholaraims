/**
 * ScholarAIMS - Role & Permission Manager Client Controller
 * Handles dynamic custom role creation, slug generation, permission modal rendering,
 * and AJAX deletions with single-binding delegated event listeners.
 */

(function() {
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
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                if (typeof showToast === 'function') showToast(data.message, 'success');
                else alert(data.message);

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
                    location.reload();
                }
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'danger');
                else alert(data.message);
            }
        })
        .catch(err => {
            console.error('Add role error:', err);
            if (typeof showToast === 'function') showToast('Failed to create role.', 'danger');
        });
    }

    function editRole(id, isSystem) {
        const idInput = document.getElementById('edit_role_id_val');
        if (idInput) idInput.value = id;

        // UI Guard for System Roles
        const modalTitle = document.querySelector('#editRoleModal h5');
        const saveBtn = document.querySelector('#editRoleForm button[type="submit"]');

        if (isSystem) {
            if (modalTitle) modalTitle.innerHTML = '<i class="fas fa-lock me-2 text-muted"></i>System Role Permissions <span class="badge bg-light text-muted fw-normal ms-2">Read-Only</span>';
            if (saveBtn) saveBtn.classList.add('d-none');
        } else {
            if (modalTitle) modalTitle.innerText = 'Configure Role Permissions';
            if (saveBtn) saveBtn.classList.remove('d-none');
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
            ? getAjaxTargetUrl(`settings/save_role_ajax.php?action=get_role&id=${id}`)
            : `settings/save_role_ajax.php?action=get_role&id=${id}`;

        fetch(ajaxUrl)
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
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                if (typeof showToast === 'function') showToast(data.message, 'success');
                else alert(data.message);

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
                    location.reload();
                }
            } else {
                if (typeof showToast === 'function') showToast(data.message, 'danger');
                else alert(data.message);
            }
        })
        .catch(err => {
            console.error('Update permissions error:', err);
            if (typeof showToast === 'function') showToast('Failed to update permissions.', 'danger');
        });
    }

    function deleteRole(id, name) {
        const confirmMsg = `Are you sure you want to delete the custom role "${name}"? Users assigned to this role will need to be re-assigned.`;
        if (confirm(confirmMsg)) {
            const formData = new FormData();
            formData.append('action', 'delete_role');
            formData.append('id', id);
            formData.append('csrf_token', getCsrfToken());

            const ajaxUrl = typeof getAjaxTargetUrl === 'function'
                ? getAjaxTargetUrl('settings/save_role_ajax.php')
                : 'settings/save_role_ajax.php';

            fetch(ajaxUrl, {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    else alert(data.message);

                    if (typeof loadModule === 'function') {
                        loadModule('settings/role_management.php');
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof showToast === 'function') showToast(data.message, 'danger');
                    else alert(data.message);
                }
            })
            .catch(err => {
                console.error('Delete role error:', err);
                if (typeof showToast === 'function') showToast('Failed to delete role.', 'danger');
            });
        }
    }

    window.syncSlug = syncSlug;
    window.submitAddRole = submitAddRole;
    window.editRole = editRole;
    window.submitEditRole = submitEditRole;
    window.deleteRole = deleteRole;

    if (!window.roleManagementDelegatedEventsBound) {
        window.roleManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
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
        });
    }
})();
