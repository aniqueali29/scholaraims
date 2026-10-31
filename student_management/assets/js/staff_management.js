/**
 * ScholarAIMS - Staff Management Client Script
 * Handles table search/filters, sorting, phone validation (intlTelInput),
 * avatar previews, async CRUD submissions, and modal transitions.
 */
(() => {
    'use strict';

    window.currentCsrfToken = window.currentCsrfToken || '';
    window.getCsrf = window.getCsrf || ((form) => form ? (form.querySelector('input[name=csrf_token]')?.value || window.currentCsrfToken) : (window.currentCsrfToken || ''));
    var _modAdd, _modEdit;

    const syncRenderedStaffStatusFilter = () => {
        const el = document.getElementById('staffStatusFilter');
        if (el && el.dataset.currentStatus) el.value = el.dataset.currentStatus;
    };
    syncRenderedStaffStatusFilter();

    const triggerStaffSearch = () => {
        if ($('.modal.show').length > 0) return;
        loadStaffList(1);
    };

    if (!window.staffManagementFilterEventsBound) {
        window.staffManagementFilterEventsBound = true;

        $(document).on('keydown.staffManagementFilters', '#staffSearchInput', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                triggerStaffSearch();
            }
        });

        $(document).on('change.staffManagementFilters', '#roleFilter, #staffDepartmentFilter, #deptFilter, #designationFilter, #staffStatusFilter, #staffLimitFilter', function() {
            if ($('.modal.show').length > 0) return;
            loadStaffList(1);
        });

        $(document).on('click.staffManagementFilters', '[data-staff-action="reset-filters"]', function() {
            resetFilters();
        });
    }

    function cleanupModalEffects() {
        document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
        document.documentElement.style.removeProperty('overflow');
    }

    function refreshStaffModule(url = 'settings/staff_management.php') {
        cleanupModalEffects();
        if (typeof loadModule === 'function') {
            loadModule(url, document.querySelector('.sidebar-link[data-module="settings/staff_management.php"]'));
        } else {
            location.href = 'index.php?module=' + encodeURIComponent(url);
        }
    }

    function loadStaffList(p = 1, r = '', d = '', st = '', s = undefined, sort = '', order = '', desig = '') {
        if ($('.modal.show').length > 0) return;

        var role = (r !== '' && r !== undefined) ? r : ($('#roleFilter').val() || '');
        var dept = (d !== '' && d !== undefined) ? d : ($('#deptFilter').val() || '');
        var staffDepartment = $('#staffDepartmentFilter').val() || '';
        var designation = (desig !== '' && desig !== undefined) ? desig : ($('#designationFilter').val() || '');
        var status = (st !== '' && st !== undefined) ? st : ($('#staffStatusFilter').val() || 'active');
        var search = (s !== undefined) ? s : ($('#staffSearchInput').val() || '');
        var limit = $('#staffLimitFilter').val() || '24';
        var curSort = sort || (window.currentStaffSort || 'u.created_at');
        var curOrder = order || (window.currentStaffOrder || 'DESC');
        
        var url = 'settings/staff_management.php?page='+p+'&limit='+encodeURIComponent(limit)+'&role='+encodeURIComponent(role)+'&staff_department='+encodeURIComponent(staffDepartment)+'&dept='+encodeURIComponent(dept)+'&designation='+encodeURIComponent(designation)+'&status='+encodeURIComponent(status)+'&search='+encodeURIComponent(search)+'&sort='+encodeURIComponent(curSort)+'&order='+encodeURIComponent(curOrder);
        
        refreshStaffModule(url);
    }
    window.loadStaffList = loadStaffList;

    function resetFilters() {
        $('#roleFilter').val('');
        $('#staffDepartmentFilter').val('');
        $('#deptFilter').val('');
        $('#designationFilter').val('');
        $('#staffStatusFilter').val('active');
        $('#staffSearchInput').val('');
        loadStaffList(1, '', '', 'active', '', 'u.created_at', 'DESC');
    }

    function previewAvatar(input, previewId) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) {
                const preview = document.getElementById(previewId);
                if (!preview) return;
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'staff-photo-preview-img';
                preview.innerHTML = '';
                preview.appendChild(img);
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function openAddStaffModal() {
        var firstTab = document.querySelector('[data-bs-target="#add-details-tab"]');
        if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
        var preview = document.getElementById('add_staff_photo_preview');
        if (preview) preview.innerHTML = `<i class="ti ti-camera fs-5 text-muted"></i>`;
        var form = document.getElementById('addStaffForm');
        if (form) form.reset();
        var roleEl = document.getElementById('add_role');
        if (roleEl) roleEl.dataset.userModified = 'false';
        var usernameEl = document.getElementById('add_username');
        if (usernameEl) usernameEl.dataset.userModified = 'false';
        var hintEl = document.getElementById('add_role_rec_hint');
        if (hintEl) hintEl.classList.add('d-none');
        _modAdd = bootstrap.Modal.getOrCreateInstance(document.getElementById('addStaffModal'));
        _modAdd.show();
    }

    function submitAddStaff(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'create_staff');
        formData.append('csrf_token', getCsrf(form));

        var btn = form.querySelector('[type=submit]');
        var orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
        }

        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('addStaffModal'))?.hide();
                if (typeof showToast === 'function') showToast("Staff member added successfully!", "success");
                
                const email = formData.get('email') || 'staff email';
                const username = data.username || formData.get('username') || '';
                var titleEl = document.getElementById('pwdModalTitle');
                var descEl = document.getElementById('pwdModalDesc');
                if (titleEl) titleEl.innerText = 'Account Created';
                if (descEl) {
                    descEl.innerText = data.email_sent
                        ? 'Username: ' + username + '. A secure password setup link has been sent to ' + email
                        : 'Account created with username ' + username + ', but the setup email was not delivered. Check Email Center logs and SMTP settings.';
                }
                var pwdModal = new bootstrap.Modal(document.getElementById('passwordDisplayModal'));
                var closeBtn = document.getElementById('pwdModalCloseBtn');
                if (closeBtn) {
                    closeBtn.onclick = () => {
                        refreshStaffModule();
                    };
                }
                pwdModal.show();
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error adding staff member.", "danger");
                if (data.message && data.message.toLowerCase().includes('required fields')) {
                     var firstTab = document.querySelector('[data-bs-target="#add-details-tab"]');
                     if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
                }
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function openEditStaff(id) {
        var firstTab = document.querySelector('[data-bs-target="#edit-details-tab"]');
        if(firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
        const editModalEl = document.getElementById('editStaffModal');
        const editModalBody = editModalEl?.querySelector('.modal-body');
        _modEdit = editModalEl ? bootstrap.Modal.getOrCreateInstance(editModalEl) : null;
        if (_modEdit) _modEdit.show();
        if (editModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showStaffProfile(editModalBody);
        var formData = new FormData();
        formData.append('action', 'get_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (editModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(editModalBody);
            if (data.success) {
                var staff = data.data;
                const setVal = (id, val) => { const el = document.getElementById(id); if(el) el.value = val || ''; };
                setVal('edit_staff_id', staff.id);
                setVal('edit_name', staff.name);
                setVal('edit_email', staff.email);
                setVal('edit_username', staff.username);
                if (typeof setEditStaffPhone === 'function') setEditStaffPhone(staff.phone || '');
                const editRoleEl = document.getElementById('edit_role');
                if (editRoleEl) {
                    editRoleEl.querySelectorAll('option[data-elevated-current="1"]').forEach(option => option.remove());
                    const elevatedRole = ['admin', 'super_admin', 'owner'].includes(String(staff.role || '').toLowerCase());
                    if (elevatedRole && !Array.from(editRoleEl.options).some(option => option.value === staff.role)) {
                        const option = document.createElement('option');
                        option.value = staff.role;
                        option.textContent = String(staff.role).replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase());
                        option.dataset.elevatedCurrent = '1';
                        editRoleEl.appendChild(option);
                    }
                    editRoleEl.value = staff.role || '';
                    editRoleEl.disabled = elevatedRole;
                    editRoleEl.required = !elevatedRole;
                    editRoleEl.dataset.userModified = 'true';
                }
                const editHintEl = document.getElementById('edit_role_rec_hint');
                if (editHintEl) editHintEl.classList.add('d-none');
                const editDesigEl = document.getElementById('edit_designation');
                if (editDesigEl && staff.designation) {
                    let exists = Array.from(editDesigEl.options).some(opt => opt.value === staff.designation);
                    if (!exists) {
                        const opt = document.createElement('option');
                        opt.value = staff.designation;
                        opt.textContent = staff.designation;
                        editDesigEl.appendChild(opt);
                    }
                    editDesigEl.value = staff.designation;
                } else if (editDesigEl) {
                    editDesigEl.value = staff.designation || '';
                }

                const rawEmp = (staff.employment_type || 'full_time').toLowerCase().replace(/[-\s]/g, '_');
                const empEl = document.getElementById('edit_employment_type');
                if (empEl) {
                    empEl.value = rawEmp;
                    if (!empEl.value) {
                        Array.from(empEl.options).forEach(opt => {
                            if (opt.value.toLowerCase().replace(/[-\s]/g, '_') === rawEmp) {
                                empEl.value = opt.value;
                            }
                        });
                    }
                }

                setVal('edit_staff_status', staff.staff_status || 'active');
                setVal('edit_base_salary', staff.base_salary);
                setVal('edit_joining_date', staff.joining_date);
                setVal('edit_cnic', staff.cnic);
                setVal('edit_dob', staff.dob);
                setVal('edit_gender', String(staff.gender || '').trim().toLowerCase());
                setVal('edit_bank_account', staff.bank_account);
                setVal('edit_emergency_contact', staff.emergency_contact);
                setVal('edit_address', staff.address);
                setVal('edit_qualifications', staff.qualifications);
                setVal('edit_subjects', staff.subjects);

                const deptEl = document.getElementById('edit_department_tech');
                if (deptEl) {
                    deptEl.value = staff.department_id ? (staff.department_id + '|0') : '';
                }
                setVal('edit_staff_department_id', staff.staff_department_id || '');

                filterTechOptions(deptEl, 'edit_tech_select');

                const techIds = Array.isArray(staff.technology_ids) ? staff.technology_ids.map(String) : [];
                const $techSelect = $('#edit_tech_select');
                if (typeof $.fn.select2 === 'function' && !$techSelect.hasClass('select2-hidden-accessible')) {
                    $techSelect.select2({ placeholder: 'Select Programs', allowClear: true, width: '100%', dropdownParent: $('#editStaffModal') });
                }
                $techSelect.val(techIds).trigger('change').trigger('change.select2');
                
                var preview = document.getElementById('edit_staff_photo_preview');
                if (preview) {
                    preview.innerHTML = '';
                    if (staff.profile_photo) {
                        const appBase = window.SA_BASE_URL || (window.location.pathname.includes('/scholaraims/') ? '/scholaraims/' : '/');
                        const img = document.createElement('img');
                        img.src = `${appBase}api/view_avatar.php?user_id=${encodeURIComponent(staff.id)}&v=${Date.now()}`;
                        img.className = 'staff-photo-preview-img';
                        img.onerror = function() {
                            preview.innerHTML = '<i class="ti ti-camera fs-5 text-muted"></i>';
                        };
                        preview.appendChild(img);
                    } else {
                        const icon = document.createElement('i');
                        icon.className = 'ti ti-camera fs-5 text-muted';
                        preview.appendChild(icon);
                    }
                }
                
                setTimeout(() => {
                    if (typeof window.initEditStaffPhone === 'function') window.initEditStaffPhone();
                }, 250);
            } else {
                if (_modEdit) _modEdit.hide();
                if (typeof showToast === 'function') showToast(data.message, "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (editModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(editModalBody);
            if (_modEdit) _modEdit.hide();
            if (typeof showToast === 'function') showToast("Network error. Please try again.", "danger");
        });
    }

    function openManageAccess(id) {
        const accessModalEl = document.getElementById('manageAccessModal');
        const accessModalBody = accessModalEl?.querySelector('.modal-body');
        const accessModal = accessModalEl ? bootstrap.Modal.getOrCreateInstance(accessModalEl) : null;
        if (accessModal) accessModal.show();
        if (accessModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showStaffAccessControls(accessModalBody);
        else if (accessModalBody && window.SASkeleton) window.SASkeleton.show(accessModalBody, 'form', 'Loading staff access controls');
        var formData = new FormData();
        formData.append('action', 'get_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (accessModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(accessModalBody);
            else if (accessModalBody && window.SASkeleton) window.SASkeleton.hide(accessModalBody);
            if (data.success) {
                var staff = data.data;
                var staffIdEl = document.getElementById('access_staff_id');
                if (staffIdEl) staffIdEl.value = staff.id;
                document.querySelectorAll('.access-perm').forEach(cb => cb.checked = false);
                if(staff.permissions) {
                    staff.permissions.forEach(p => {
                        var el = document.getElementById('acc_p_' + p);
                        if(el) el.checked = true;
                    });
                }
                var accessRule = document.getElementById('staffAccessRule');
                if (accessRule) {
                    accessRule.innerHTML = staff.permissions_inherited
                        ? '<strong>Inherited access:</strong> Checked boxes are the current <span class="fw-bold">role defaults</span>. Change them and save to create a custom authorization.'
                        : '<strong>Custom access:</strong> Checked boxes are assigned directly to this account. Saving with every box unchecked gives <span class="fw-bold">no module access</span>.';
                }
            } else {
                if (accessModal) accessModal.hide();
                if (typeof showToast === 'function') showToast(data.message || "Error fetching access details.", "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (accessModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(accessModalBody);
            else if (accessModalBody && window.SASkeleton) window.SASkeleton.hide(accessModalBody);
            if (accessModal) accessModal.hide();
            if (typeof showToast === 'function') showToast("Network error. Could not load access controls.", "danger");
        });
    }

    function submitManageAccess(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'update_permissions');
        formData.append('csrf_token', getCsrf(form));
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const mEl = document.getElementById('manageAccessModal');
                if (mEl) {
                    const mInst = bootstrap.Modal.getInstance(mEl);
                    if (mInst) mInst.hide();
                    else $(mEl).modal('hide');
                }
                cleanupModalEffects();
                if (typeof showToast === 'function') showToast("Access updated!", "success");
                setTimeout(() => {
                    refreshStaffModule();
                }, 250);
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error updating access.", "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Failed to save permissions. Check connection.", "danger");
        });
    }

    function submitEditStaff(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'update_staff');
        formData.append('csrf_token', getCsrf(form));
        var btn = form.querySelector('[type=submit]');
        var orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
        }
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const modalEl = document.getElementById('editStaffModal');
                if (modalEl) {
                    const modalInst = bootstrap.Modal.getInstance(modalEl);
                    if (modalInst) modalInst.hide();
                    else $(modalEl).modal('hide');
                }
                cleanupModalEffects();
                
                if (typeof showToast === 'function') showToast("Staff details updated!", "success");
                if (data.profile_photo_url) {
                    document.querySelectorAll('.sa-profile-photo, .profile-avatar-wrap img').forEach(img => {
                        img.src = data.profile_photo_url;
                    });
                }
                setTimeout(() => {
                    loadStaffList(1);
                }, 250);
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error updating staff.", "danger");
                if (data.message && data.message.toLowerCase().includes('required fields')) {
                     var firstTab = document.querySelector('[data-bs-target="#edit-details-tab"]');
                     if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
                }
            }
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Connection error. Please try again.", "danger");
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function changeStaffStatus(id, name, targetStatus, currentStatus) {
        if (!id || !targetStatus) return;
        if (targetStatus === currentStatus) return;

        if (typeof smartConfirm !== 'function') {
            if (typeof showToast === 'function') {
                showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
            }
            return;
        }

        if (targetStatus === 'inactive') {
            smartConfirm(
                'Mark Staff Inactive?',
                'Are you sure you want to mark ' + name + ' as Inactive? Their login access will be disabled, but their profile and historical records will be retained.',
                () => executeChangeStaffStatus(id, 'inactive')
            );
        } else if (targetStatus === 'left') {
            smartConfirm(
                'Mark Staff as Left?',
                'Are you sure you want to mark ' + name + ' as Left (Departed)? Their login access will be disabled and they will be excluded from future payroll runs.',
                () => executeChangeStaffStatus(id, 'left')
            );
        } else if (targetStatus === 'active') {
            if (currentStatus === 'left') {
                smartConfirm(
                    'Reactivate Staff Member?',
                    'Are you sure you want to reactivate ' + name + '? Their login access will be restored and they will become eligible for operational workflows and payroll.',
                    () => executeChangeStaffStatus(id, 'active')
                );
            } else {
                smartConfirm(
                    'Activate Staff Member?',
                    'Are you sure you want to activate ' + name + '? Their login access will be restored.',
                    () => executeChangeStaffStatus(id, 'active')
                );
            }
        }
    }

    function executeChangeStaffStatus(id, targetStatus) {
        var formData = new FormData();
        formData.append('action', 'change_status');
        formData.append('id', id);
        formData.append('status', targetStatus);
        formData.append('csrf_token', getCsrf());

        fetch('settings/save_staff.php', {
            method: 'POST',
            body: formData,
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (typeof showToast === 'function') {
                    showToast(data.message || 'Staff status updated successfully.', 'success');
                }
                setTimeout(() => {
                    loadStaffList();
                }, 300);
            } else {
                if (typeof showToast === 'function') {
                    showToast(data.message || 'Failed to update staff status.', 'danger');
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') {
                showToast('Network error while updating status.', 'danger');
            }
        });
    }

    function deleteStaff(id, name) {
        if (typeof smartConfirm === 'function') {
            smartConfirm('Delete Staff Member?', 'Are you sure you want to permanently delete ' + name + '? This will permanently remove their profile. (If they should only lose login access, set their status to Inactive or Left in Edit Profile).', () => {
                executeDeleteStaff(id);
            });
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function executeDeleteStaff(id) {
        var formData = new FormData();
        formData.append('action', 'delete_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (typeof showToast === 'function') showToast("Staff member deleted successfully.", "success");
                setTimeout(() => {
                    refreshStaffModule();
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(data.message, "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Network error. Deletion aborted.", "danger");
        });
    }

    function resetStaffPassword(id) {
        var staffIdEl = document.getElementById('reset_staff_id');
        if (staffIdEl) staffIdEl.value = id;
        syncResetPasswordMode('link');
        var modalEl = document.getElementById('resetPasswordModal');
        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function syncResetPasswordMode(mode) {
        var direct = mode === 'direct';
        var linkRadio = document.getElementById('reset_mode_link');
        var directRadio = document.getElementById('reset_mode_direct');
        var fields = document.getElementById('directPasswordFields');
        var help = document.getElementById('resetPasswordHelp');
        var submit = document.getElementById('resetPasswordSubmit');
        var inputs = fields ? fields.querySelectorAll('input[type="password"]') : [];
        if (linkRadio) linkRadio.checked = !direct;
        if (directRadio) directRadio.checked = direct;
        if (fields) fields.classList.toggle('d-none', !direct);
        inputs.forEach(input => {
            input.required = direct;
            if (!direct) input.value = '';
        });
        if (help) {
            help.textContent = direct
                ? 'Set a new password immediately for this staff account.'
                : 'This will disable the current password and email a secure one-time link to the staff member.';
        }
        if (submit) submit.textContent = direct ? 'Set New Password' : 'Send Reset Link';
    }

    function submitResetPassword(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'reset_password');
        formData.append('csrf_token', getCsrf(form));
        var resetMode = formData.get('reset_mode') || 'link';
        
        var btn = form.querySelector('[type=submit]');
        var orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Resetting…';
        }

        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('resetPasswordModal'))?.hide();
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
                form.reset();
                if (typeof showToast === 'function') showToast("Password reset successfully.", "success");
                var titleEl = document.getElementById('pwdModalTitle');
                var descEl = document.getElementById('pwdModalDesc');
                if (resetMode === 'direct') {
                    if (titleEl) titleEl.innerText = 'Password Updated';
                    if (descEl) descEl.innerText = 'The new password is active and older reset links are no longer valid.';
                } else {
                    if (titleEl) titleEl.innerText = data.email_sent ? 'Reset Link Sent' : 'Password Disabled';
                    if (descEl) {
                        descEl.innerText = data.email_sent
                            ? 'The old password has been disabled and a secure reset link was emailed to the staff member.'
                            : 'The old password was disabled, but the reset email was not delivered. Check Email Center logs and SMTP settings.';
                    }
                }
                new bootstrap.Modal(document.getElementById('passwordDisplayModal')).show();
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error resetting password.", "danger");
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function openProfileLock(id, name, currentLevel) {
        const form = document.querySelector('#staffProfileLockModal [data-staff-submit="profile-lock"]');
        if (!form) return;
        form.reset();
        const idEl = document.getElementById('profile_lock_staff_id');
        const nameEl = document.getElementById('profile_lock_staff_name');
        const levelEl = document.getElementById('profile_lock_level');
        if (idEl) idEl.value = id;
        if (nameEl) nameEl.textContent = name || '';
        if (levelEl) levelEl.value = currentLevel || 'none';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('staffProfileLockModal')).show();
    }

    function submitProfileLock(e) {
        e.preventDefault();
        e.stopPropagation();
        const form = e.target;
        const formData = new FormData(form);
        formData.append('action', 'set_profile_lock');
        formData.append('csrf_token', getCsrf(form));
        const button = form.querySelector('[type="submit"]');
        if (button) button.disabled = true;

        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Unable to update profile protection.');
            bootstrap.Modal.getInstance(document.getElementById('staffProfileLockModal'))?.hide();
            if (typeof showToast === 'function') showToast(data.message, 'success');
            setTimeout(() => loadStaffList(), 250);
        })
        .catch(error => {
            if (typeof showToast === 'function') showToast(error.message || 'Unable to update profile protection.', 'danger');
        })
        .finally(() => { if (button) button.disabled = false; });
    }

    function initStaffManagement() {
        _modAdd = null;
        _modEdit = null;
        syncRenderedStaffStatusFilter();

        var phoneConfig = {
            separateDialCode: true,
            initialCountry: "pk",
            preferredCountries: ["pk", "us", "ae", "gb"],
            utilsScript: "assets/vendors/intl-tel-input/js/utils.js",
        };

        if (typeof $.fn.select2 === 'function') {
            $('.tech-select2').each(function() {
                const $el = $(this);
                if ($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
                const modalId = $el.closest('.modal').attr('id');
                const config = { placeholder: 'Select Programs', allowClear: true, width: '100%' };
                if (modalId) config.dropdownParent = $('#' + modalId);
                $el.select2(config);
            });
        }

        window.initPhone = function(id, retryCount) {
            retryCount = retryCount || 0;
            var el = document.getElementById(id);
            if (!el) return null;

            if (typeof window.intlTelInput !== 'function') {
                if (retryCount < 30) {
                    setTimeout(() => window.initPhone(id, retryCount + 1), 100);
                }
                return null;
            }

            var existing = window.intlTelInputGlobals?.getInstance(el);
            if (existing) existing.destroy();

            var iti = window.intlTelInput(el, phoneConfig);
            el.classList.add('iti-input-active');
            if (id === 'edit_staff_phone' && window._pendingEditPhone !== undefined) {
                iti.setNumber(window._pendingEditPhone || '');
            }

            var validate = () => {
                var val = el.value.trim();
                if (val.length > 0) {
                    if (iti.isValidNumber()) { el.classList.add('is-valid'); el.classList.remove('is-invalid'); }
                    else { el.classList.add('is-invalid'); el.classList.remove('is-valid'); }
                } else { el.classList.remove('is-valid', 'is-invalid'); }
            };
            el.addEventListener('keyup', validate);
            el.addEventListener('change', validate);
            el.addEventListener('countrychange', validate);
            el.addEventListener('blur', () => { if (iti.isValidNumber()) el.value = iti.getNumber(); });
            return iti;
        };

        var addPhoneIti = null;

        $('#addStaffModal').off('shown.bs.modal.staff').on('shown.bs.modal.staff', function () {
            if (!addPhoneIti || !window.intlTelInputGlobals?.getInstance(document.getElementById('add_staff_phone'))) {
                addPhoneIti = window.initPhone('add_staff_phone');
            }
        });

        window.initEditStaffPhone = function() {
            window.editPhoneIti = window.initPhone('edit_staff_phone');
            if (window._pendingEditPhone !== undefined) {
                if (window.editPhoneIti) window.editPhoneIti.setNumber(window._pendingEditPhone);
                window._pendingEditPhone = undefined;
            }
        };

        $('#editStaffModal').off('shown.bs.modal.staff').on('shown.bs.modal.staff', function () {
            window.initEditStaffPhone();
        });

        var addForm = document.getElementById('addStaffForm');
        if (addForm) {
            addForm.addEventListener('submit', function(e) {
                if (addPhoneIti && document.getElementById('add_staff_phone')?.value.trim() !== "" && !addPhoneIti.isValidNumber()) {
                    if (typeof showToast === 'function') showToast("Please enter a valid phone number.", "danger");
                    e.preventDefault(); e.stopPropagation();
                }
            }, true);
        }

        window.setEditStaffPhone = (num) => {
            window._pendingEditPhone = num;
            const el = document.getElementById('edit_staff_phone');
            if (el) el.value = num || '';
            if (window.editPhoneIti) {
                window.editPhoneIti.setNumber(num);
                window._pendingEditPhone = undefined;
            }
        };

        function syncRolePermissions(roleSlug, containerSelector) {
            if (!roleSlug) return;
            var formData = new FormData();
            formData.append('action', 'get_role_permissions');
            formData.append('role_slug', roleSlug);
            formData.append('csrf_token', getCsrf());

            fetch('settings/save_staff.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.permissions) {
                    var container = document.querySelector(containerSelector);
                    if (!container) return;
                    container.querySelectorAll('input.access-perm').forEach(cb => {
                        cb.checked = data.permissions.includes(cb.value);
                    });
                }
            });
        }
        window.syncRolePermissions = syncRolePermissions;

        function getRoleDefaultTitle(roleSlug) {
            if (!roleSlug) return '';
            const map = window.roleDefaultDesignations || {};
            const slug = String(roleSlug).toLowerCase();
            if (map[slug]) return map[slug];
            return slug.split('_').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
        }

        function handleRoleChange(roleId, desigId) {
            const roleEl = document.getElementById(roleId);
            const desigEl = document.getElementById(desigId);
            if (!roleEl || !desigEl) return;

            // Only auto-fill if the designation dropdown has nothing selected yet
            if (!desigEl.value || desigEl.value.trim() === '') {
                const roleSlug = (roleEl.value || '').trim();
                const targetDesig = getRoleDefaultTitle(roleSlug);
                if (targetDesig) {
                    let exists = Array.from(desigEl.options).some(opt => opt.value === targetDesig);
                    if (!exists) {
                        const opt = document.createElement('option');
                        opt.value = targetDesig;
                        opt.textContent = targetDesig;
                        desigEl.appendChild(opt);
                    }
                    desigEl.value = targetDesig;
                }
            }
        }

        const addRoleEl = document.getElementById('add_role');
        if (addRoleEl) {
            addRoleEl.addEventListener('change', function() {
                syncRolePermissions(this.value, '#addStaffForm');
                handleRoleChange('add_role', 'add_designation');
            });
        }

        const editRoleEl = document.getElementById('edit_role');
        if (editRoleEl) {
            editRoleEl.addEventListener('change', function() {
                syncRolePermissions(this.value, '#manageAccessModal');
            });
        }

        $('#addStaffModal').on('show.bs.modal', function () {
            const desigEl = document.getElementById('add_designation');
            const roleEl = document.getElementById('add_role');
            if (desigEl && roleEl && !desigEl.value) {
                const targetDesig = getRoleDefaultTitle(roleEl.value);
                if (targetDesig) {
                    let exists = Array.from(desigEl.options).some(opt => opt.value === targetDesig);
                    if (!exists) {
                        const opt = document.createElement('option');
                        opt.value = targetDesig;
                        opt.textContent = targetDesig;
                        desigEl.appendChild(opt);
                    }
                    desigEl.value = targetDesig;
                }
            }
        });

        if (typeof bootstrap !== 'undefined') {
            document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(el => {
                const isStaffAction = el.classList.contains('action-btn');
                bootstrap.Dropdown.getOrCreateInstance(el, isStaffAction ? {
                    boundary: 'viewport',
                    popperConfig(defaultConfig) {
                        return { ...defaultConfig, strategy: 'fixed' };
                    }
                } : undefined);

                // The responsive table must retain horizontal scrolling, so action menus
                // are temporarily portalled outside its clipping container while open.
                if (isStaffAction && el.dataset.staffDropdownPortal !== '1') {
                    el.dataset.staffDropdownPortal = '1';
                    const menu = el.nextElementSibling;
                    const originalParent = menu?.parentElement;
                    if (menu && originalParent) {
                        menu.staffActionToggle = el;
                        el.addEventListener('show.bs.dropdown', () => document.body.appendChild(menu));
                        el.addEventListener('hidden.bs.dropdown', () => originalParent.appendChild(menu));
                    }
                }
            });
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => bootstrap.Tooltip.getOrCreateInstance(el));
        }

        $('#editStaffModal').off('hidden.bs.modal.staff').on('hidden.bs.modal.staff', function () {
            const modalBody = this.querySelector('.modal-body');
            if (modalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
            const form = document.getElementById('editStaffForm');
            if (form) {
                form.reset();
                $('#edit_tech_select').val([]).trigger('change');
                const btn = form.querySelector('[type=submit]');
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="ti ti-check me-1"></i>Update'; }
            }
            window.editPhoneIti = null;
        });

        $('#addStaffModal').off('hidden.bs.modal.staff').on('hidden.bs.modal.staff', function () {
            const form = document.getElementById('addStaffForm');
            if (form) {
                form.reset();
                $('#add_tech_select').val([]).trigger('change');
                const btn = form.querySelector('[type=submit]');
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="ti ti-check me-1"></i>Create'; }
            }
            addPhoneIti = null;
        });
    }

    function filterTechOptions(deptSelect, techSelectId) {
        if (!deptSelect) return;
        const val = deptSelect.value;
        if (!val) return;
        const deptId = val.split('|')[0];
        const $techSelect = $('#' + techSelectId);
        
        $techSelect.find('optgroup').each(function() {
            if ($(this).data('dept-id') == deptId) {
                $(this).prop('disabled', false);
            } else {
                $(this).prop('disabled', true);
            }
        });
        $techSelect.trigger('change.select2');
    }

    function syncStaffPermissionScrollCues(shell) {
        const bar = shell?.querySelector('.staff-permission-jumpbar');
        const leftCue = shell?.querySelector('.staff-permission-scroll-cue.is-left');
        const rightCue = shell?.querySelector('.staff-permission-scroll-cue.is-right');
        if (!bar || !leftCue || !rightCue) return;

        const maxScrollLeft = Math.max(0, bar.scrollWidth - bar.clientWidth);
        leftCue.classList.toggle('is-visible', bar.scrollLeft > 4);
        rightCue.classList.toggle('is-visible', maxScrollLeft - bar.scrollLeft > 4);
    }

    function initStaffPermissionJumpbars(container) {
        (container || document).querySelectorAll('.staff-permission-jump-shell').forEach(shell => {
            const bar = shell.querySelector('.staff-permission-jumpbar');
            if (!bar) return;
            if (bar.dataset.scrollCuesBound !== '1') {
                bar.dataset.scrollCuesBound = '1';
                bar.addEventListener('scroll', () => syncStaffPermissionScrollCues(shell), { passive: true });
            }
            window.requestAnimationFrame(() => syncStaffPermissionScrollCues(shell));
        });
    }

    window.openAddStaffModal = openAddStaffModal;
    window.openEditStaff = openEditStaff;
    window.openManageAccess = openManageAccess;
    window.resetStaffPassword = resetStaffPassword;
    window.changeStaffStatus = changeStaffStatus;
    window.deleteStaff = deleteStaff;
    window.loadStaffList = loadStaffList;
    window.resetFilters = resetFilters;
    window.submitAddStaff = submitAddStaff;
    window.submitEditStaff = submitEditStaff;
    window.submitManageAccess = submitManageAccess;
    window.submitResetPassword = submitResetPassword;
    window.submitProfileLock = submitProfileLock;
    window.filterTechOptions = filterTechOptions;
    window.previewStaffAvatar = previewAvatar;

    if (!window.staffManagementDelegatedEventsBound) {
        window.staffManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const roleSuggestion = e.target.closest('#add_role_rec_apply, #edit_role_rec_apply');
            if (roleSuggestion) {
                e.preventDefault();
                e.stopPropagation();

                const isAdd = roleSuggestion.id === 'add_role_rec_apply';
                const roleEl = document.getElementById(isAdd ? 'add_role' : 'edit_role');
                if (roleEl && roleSuggestion.dataset.role) {
                    roleEl.value = roleSuggestion.dataset.role;
                    roleEl.dataset.userModified = 'true';
                    roleEl.dispatchEvent(new Event('change', { bubbles: true }));
                }

                const hint = document.getElementById(isAdd ? 'add_role_rec_hint' : 'edit_role_rec_hint');
                if (hint) hint.classList.add('d-none');
                return;
            }

            const el = e.target.closest('[data-staff-action]');
            if (!el) return;

            const action = el.dataset.staffAction;
            e.preventDefault();

            const hideParentDropdown = () => {
                const parentDropdown = el.closest('.dropdown');
                const portalledMenu = el.closest('.staff-dropdown');
                if (typeof bootstrap === 'undefined' || !bootstrap.Dropdown) return;
                const toggleBtn = parentDropdown?.querySelector('[data-bs-toggle="dropdown"]') || portalledMenu?.staffActionToggle;
                const bsDropdown = toggleBtn ? bootstrap.Dropdown.getInstance(toggleBtn) : null;
                if (bsDropdown) bsDropdown.hide();
            };

            if (action === 'sort') {
                const curStatus = el.dataset.status || $('#staffStatusFilter').val() || 'active';
                window.loadStaffList(
                    Number(el.dataset.page || 1),
                    el.dataset.role || '',
                    el.dataset.dept || '',
                    curStatus,
                    el.dataset.search || '',
                    el.dataset.sort || '',
                    el.dataset.order || '',
                    el.dataset.designation || ''
                );
            } else if (action === 'impersonate') {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = typeof window.getAjaxTargetUrl === 'function'
                    ? window.getAjaxTargetUrl('impersonation.php')
                    : 'impersonation.php';
                form.innerHTML = '<input type="hidden" name="action" value="start">'
                    + '<input type="hidden" name="user_id">'
                    + '<input type="hidden" name="csrf_token">';
                form.elements.user_id.value = el.dataset.id || '';
                form.elements.csrf_token.value = document.querySelector('meta[name="csrf-token"]')?.content || '';
                document.body.appendChild(form);
                form.submit();
            } else if (action === 'load-profile') {
                if (typeof loadModule === 'function') {
                    loadModule('settings/staff_profile.php?id=' + encodeURIComponent(el.dataset.id || '') + '&profile_token=' + encodeURIComponent(el.dataset.profileToken || ''), null);
                }
                hideParentDropdown();
            } else if (action === 'open-add') {
                window.openAddStaffModal();
            } else if (action === 'edit-staff') {
                window.openEditStaff(Number(el.dataset.id || 0));
                hideParentDropdown();
            } else if (action === 'manage-access') {
                window.openManageAccess(Number(el.dataset.id || 0));
                hideParentDropdown();
            } else if (action === 'reset-password') {
                hideParentDropdown();
                window.resetStaffPassword(Number(el.dataset.id || 0));
            } else if (action === 'profile-lock') {
                openProfileLock(Number(el.dataset.id || 0), el.dataset.name || '', el.dataset.lockLevel || 'none');
                hideParentDropdown();
            } else if (action === 'toggle-status-submenu') {
                e.preventDefault();
                e.stopPropagation();
                const submenu = el.closest('.dropdown-submenu');
                if (submenu) {
                    const wasOpen = submenu.classList.contains('is-open');
                    submenu.closest('.dropdown-menu')?.querySelectorAll('.dropdown-submenu.is-open').forEach(sm => {
                        sm.classList.remove('is-open');
                        sm.querySelector('.staff-submenu-toggle')?.setAttribute('aria-expanded', 'false');
                    });
                    if (!wasOpen) {
                        submenu.classList.add('is-open');
                        el.setAttribute('aria-expanded', 'true');
                        const menu = submenu.querySelector('.dropdown-submenu-menu');
                        if (menu) {
                            menu.style.left = '';
                            menu.style.right = '';
                        }
                    } else {
                        el.setAttribute('aria-expanded', 'false');
                    }
                }
            } else if (action === 'change-status') {
                const parentDropdown = el.closest('.dropdown');
                const portalledMenu = el.closest('.staff-dropdown');
                if (parentDropdown || portalledMenu) {
                    const toggleBtn = parentDropdown?.querySelector('[data-bs-toggle="dropdown"]') || portalledMenu?.staffActionToggle;
                    if (toggleBtn && typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                        const bsDropdown = bootstrap.Dropdown.getInstance(toggleBtn);
                        if (bsDropdown) bsDropdown.hide();
                    }
                    (parentDropdown || portalledMenu).querySelectorAll('.dropdown-submenu.is-open').forEach(sm => {
                        sm.classList.remove('is-open');
                        sm.querySelector('.staff-submenu-toggle')?.setAttribute('aria-expanded', 'false');
                    });
                }
                window.changeStaffStatus(
                    Number(el.dataset.id || 0),
                    el.dataset.name || 'this staff member',
                    el.dataset.status || '',
                    el.dataset.currentStatus || ''
                );
            } else if (action === 'delete-staff') {
                window.deleteStaff(Number(el.dataset.id || 0), el.dataset.name || '');
            } else if (action === 'load-page') {
                window.loadStaffList(Number(el.dataset.page || 1));
            } else if (action === 'trigger-file') {
                document.getElementById(el.dataset.target || '')?.click();
            } else if (action === 'set-access') {
                document.querySelectorAll('.access-perm').forEach(cb => {
                    cb.checked = el.dataset.checked === '1';
                });
            } else if (action === 'jump-permission-category') {
                document.getElementById(el.dataset.target || '')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else if (action === 'scroll-permission-categories') {
                const shell = el.closest('.staff-permission-jump-shell');
                const bar = shell?.querySelector('.staff-permission-jumpbar');
                if (bar) {
                    const direction = el.dataset.direction === 'left' ? -1 : 1;
                    bar.scrollBy({ left: direction * Math.max(180, bar.clientWidth * 0.65), behavior: 'smooth' });
                }
            }

        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-staff-submit]');
            if (!form) return;

            // Staff forms own their AJAX lifecycle. Capture the submit before the
            // global SPA form router can issue a second request/navigation.
            e.preventDefault();
            e.stopImmediatePropagation();

            const action = form.dataset.staffSubmit;
            if (action === 'add-staff') window.submitAddStaff(e);
            else if (action === 'edit-staff') window.submitEditStaff(e);
            else if (action === 'manage-access') window.submitManageAccess(e);
            else if (action === 'reset-password') window.submitResetPassword(e);
            else if (action === 'profile-lock') window.submitProfileLock(e);
        }, true);

        document.addEventListener('shown.bs.modal', function(e) {
            initStaffPermissionJumpbars(e.target);
        });

        document.addEventListener('shown.bs.tab', function(e) {
            const pane = e.target?.getAttribute('data-bs-target');
            if (pane) initStaffPermissionJumpbars(document.querySelector(pane));
        });

        document.addEventListener('input', function(e) {
            if (e.target && e.target.id === 'add_username') {
                e.target.dataset.userModified = 'true';
            }
            if (e.target && e.target.id === 'add_email') {
                var usernameEl = document.getElementById('add_username');
                if (usernameEl && usernameEl.dataset.userModified !== 'true') {
                    usernameEl.value = (e.target.value.split('@')[0] || '')
                        .toLowerCase()
                        .replace(/[^a-z0-9._-]+/g, '.')
                        .replace(/^[._-]+|[._-]+$/g, '')
                        .slice(0, 50);
                }
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target && e.target.name === 'reset_mode') {
                syncResetPasswordMode(e.target.value);
            }
            if (e.target && e.target.id === 'add_role') {
                e.target.dataset.userModified = 'true';
                var hint = document.getElementById('add_role_rec_hint');
                if (hint) hint.classList.add('d-none');
            }
            if (e.target && e.target.id === 'add_designation') {
                var selOpt = e.target.options[e.target.selectedIndex];
                var recRole = selOpt ? (selOpt.dataset.recommendedRole || '') : '';
                var rEl = document.getElementById('add_role');
                var hint = document.getElementById('add_role_rec_hint');
                var hintLink = document.getElementById('add_role_rec_apply');

                if (recRole && rEl) {
                    if (rEl.dataset.userModified !== 'true') {
                        rEl.value = recRole;
                        window.syncRolePermissions?.(recRole, '#addStaffForm');
                        if (hint) hint.classList.add('d-none');
                    } else if (rEl.value !== recRole) {
                        if (hint && hintLink) {
                            hintLink.textContent = recRole;
                            hintLink.dataset.role = recRole;
                            hint.classList.remove('d-none');
                        }
                    } else {
                        if (hint) hint.classList.add('d-none');
                    }
                } else {
                    if (hint) hint.classList.add('d-none');
                }
            }
            if (e.target && e.target.id === 'edit_role') {
                e.target.dataset.userModified = 'true';
                var hint = document.getElementById('edit_role_rec_hint');
                if (hint) hint.classList.add('d-none');
            }
            if (e.target && e.target.id === 'edit_designation') {
                var selOpt = e.target.options[e.target.selectedIndex];
                var recRole = selOpt ? (selOpt.dataset.recommendedRole || '') : '';
                var rEl = document.getElementById('edit_role');
                var hint = document.getElementById('edit_role_rec_hint');
                var hintLink = document.getElementById('edit_role_rec_apply');

                if (recRole && rEl && rEl.value !== recRole) {
                    if (hint && hintLink) {
                        hintLink.textContent = recRole;
                        hintLink.dataset.role = recRole;
                        hint.classList.remove('d-none');
                    }
                } else {
                    if (hint) hint.classList.add('d-none');
                }
            }

            const el = e.target.closest('[data-staff-change]');
            if (!el) return;

            if (el.dataset.staffChange === 'preview-avatar') {
                window.previewStaffAvatar(el, el.dataset.preview || '');
            } else if (el.dataset.staffChange === 'filter-tech') {
                window.filterTechOptions(el, el.dataset.target || '');
            }
        });

        document.addEventListener('hide.bs.dropdown', function(e) {
            if (e.target && e.target.querySelectorAll) {
                e.target.querySelectorAll('.dropdown-submenu.is-open').forEach(sm => {
                    sm.classList.remove('is-open');
                    sm.querySelector('.staff-submenu-toggle')?.setAttribute('aria-expanded', 'false');
                });
            }
        });

        document.addEventListener('mouseover', function(e) {
            const item = e.target.closest('.staff-dropdown > li > .dropdown-item');
            if (item && !item.closest('.dropdown-submenu')) {
                const parentMenu = item.closest('.staff-dropdown');
                if (parentMenu) {
                    parentMenu.querySelectorAll('.dropdown-submenu.is-open').forEach(sm => {
                        sm.classList.remove('is-open');
                        sm.querySelector('.staff-submenu-toggle')?.setAttribute('aria-expanded', 'false');
                    });
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStaffManagement);
    } else {
        initStaffManagement();
    }
    
    window.initStaffManagement = initStaffManagement;
})();
