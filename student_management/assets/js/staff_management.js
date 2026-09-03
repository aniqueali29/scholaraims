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

    const triggerStaffSearch = () => {
        if ($('.modal.show').length > 0) return;
        loadStaffList(1);
    };

    $(document).on('keydown', '#staffSearchInput', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            triggerStaffSearch();
        }
    });

    $(document).on('change', '#roleFilter, #deptFilter', function() {
        if ($('.modal.show').length > 0) return;
        loadStaffList(1);
    });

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

    function loadStaffList(p = 1, r = '', d = '', s = undefined, sort = '', order = '') {
        if ($('.modal.show').length > 0) return;

        var role = (r !== '' && r !== undefined) ? r : ($('#roleFilter').val() || '');
        var dept = (d !== '' && d !== undefined) ? d : ($('#deptFilter').val() || '');
        var search = (s !== undefined) ? s : ($('#staffSearchInput').val() || '');
        var curSort = sort || (window.currentStaffSort || 'u.created_at');
        var curOrder = order || (window.currentStaffOrder || 'DESC');
        
        var url = 'settings/staff_management.php?page='+p+'&role='+encodeURIComponent(role)+'&dept='+encodeURIComponent(dept)+'&search='+encodeURIComponent(search)+'&sort='+encodeURIComponent(curSort)+'&order='+encodeURIComponent(curOrder);
        
        refreshStaffModule(url);
    }
    window.loadStaffList = loadStaffList;

    function resetFilters() {
        $('#roleFilter').val('');
        $('#deptFilter').val('');
        $('#staffSearchInput').val('');
        loadStaffList(1, '', '', '', 'u.created_at', 'DESC');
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
                var titleEl = document.getElementById('pwdModalTitle');
                var descEl = document.getElementById('pwdModalDesc');
                if (titleEl) titleEl.innerText = 'Account Created';
                if (descEl) {
                    descEl.innerText = data.email_sent
                        ? 'A secure password setup link has been sent to ' + email
                        : 'Account created, but the setup email was not delivered. Check Email Center logs and SMTP settings.';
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

    function getRoleDefaultTitle(roleSlug) {
        if (!roleSlug) return '';
        const map = window.roleDefaultDesignations || {};
        const slug = String(roleSlug).toLowerCase();
        if (map[slug]) return map[slug];
        return slug.split('_').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
    }

    function checkRoleDesignationMismatch(roleSelectId, desigInputId, containerId) {
        const roleEl = document.getElementById(roleSelectId);
        const desigEl = document.getElementById(desigInputId);
        const noteEl = document.getElementById(containerId);
        if (!roleEl || !desigEl || !noteEl) return;

        const roleVal = (roleEl.value || '').trim();
        const desigVal = (desigEl.value || '').trim();
        if (!roleVal || !desigVal) {
            noteEl.classList.add('d-none');
            return;
        }

        const defaultTitle = getRoleDefaultTitle(roleVal).toLowerCase();
        const enteredTitle = desigVal.toLowerCase();

        if (enteredTitle !== defaultTitle) {
            noteEl.classList.remove('d-none');
        } else {
            noteEl.classList.add('d-none');
        }
    }

    function handleRoleChange(roleSelectId, desigInputId, containerId) {
        const roleEl = document.getElementById(roleSelectId);
        const desigEl = document.getElementById(desigInputId);
        if (!roleEl || !desigEl) return;

        const roleSlug = (roleEl.value || '').trim();
        const defaultTitle = getRoleDefaultTitle(roleSlug);
        const userEdited = desigEl.dataset.userEdited === 'true';

        // 1. If Designation is empty, auto-fill it with the role's default_designation.
        // 2. If Designation was previously auto-filled, update it when the role changes.
        // 3. If the user manually edited Designation, do not overwrite it.
        if (!userEdited || desigEl.value.trim() === '') {
            desigEl.value = defaultTitle;
            desigEl.dataset.userEdited = 'false';
        }

        checkRoleDesignationMismatch(roleSelectId, desigInputId, containerId);
    }

    function openEditStaff(id) {
        var firstTab = document.querySelector('[data-bs-target="#edit-details-tab"]');
        if(firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
        var formData = new FormData();
        formData.append('action', 'get_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                var staff = data.data;
                const setVal = (id, val) => { const el = document.getElementById(id); if(el) el.value = val || ''; };
                setVal('edit_staff_id', staff.id);
                setVal('edit_name', staff.name);
                setVal('edit_email', staff.email);
                if (typeof setEditStaffPhone === 'function') setEditStaffPhone(staff.phone || '');
                setVal('edit_role', staff.role);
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
                checkRoleDesignationMismatch('edit_role', 'edit_designation', 'edit_role_mismatch_container');

                setVal('edit_employment_type', staff.employment_type);
                setVal('edit_base_salary', staff.base_salary);
                setVal('edit_joining_date', staff.joining_date);
                setVal('edit_cnic', staff.cnic);
                setVal('edit_dob', staff.dob);
                setVal('edit_gender', staff.gender);
                setVal('edit_bank_account', staff.bank_account);
                setVal('edit_emergency_contact', staff.emergency_contact);
                setVal('edit_address', staff.address);
                setVal('edit_qualifications', staff.qualifications);
                setVal('edit_subjects', staff.subjects);

                const deptEl = document.getElementById('edit_department_tech');
                if (deptEl) {
                    deptEl.value = staff.department_id ? (staff.department_id + '|0') : '';
                }

                filterTechOptions(deptEl, 'edit_tech_select');

                const techIds = Array.isArray(staff.technology_ids) ? staff.technology_ids.map(String) : [];
                $('#edit_tech_select').val(techIds).trigger('change');
                
                var preview = document.getElementById('edit_staff_photo_preview');
                if (preview) {
                    preview.innerHTML = '';
                    if (staff.profile_photo) {
                        const img = document.createElement('img');
                        img.src = `../api/view_attachment.php?file=${encodeURIComponent(staff.profile_photo)}`;
                        img.className = 'staff-photo-preview-img';
                        preview.appendChild(img);
                    } else {
                        const icon = document.createElement('i');
                        icon.className = 'ti ti-camera fs-5 text-muted';
                        preview.appendChild(icon);
                    }
                }
                
                _modEdit = bootstrap.Modal.getOrCreateInstance(document.getElementById('editStaffModal'));
                _modEdit.show();
                setTimeout(() => {
                    if (typeof window.initEditStaffPhone === 'function') window.initEditStaffPhone();
                }, 250);
            } else {
                if (typeof showToast === 'function') showToast(data.message, "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Network error. Please try again.", "danger");
        });
    }

    function openManageAccess(id) {
        var formData = new FormData();
        formData.append('action', 'get_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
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
                new bootstrap.Modal(document.getElementById('manageAccessModal')).show();
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error fetching access details.", "danger");
            }
        })
        .catch(err => {
            console.error(err);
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
                    refreshStaffModule();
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

    function deleteStaff(id, name) {
        if (typeof smartConfirm === 'function') {
            smartConfirm('Remove Personnel?', 'Are you sure you want to remove ' + name + '? They will no longer be able to login.', () => {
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
                if (typeof showToast === 'function') showToast("Staff access removed.", "success");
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
        new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
    }

    function submitResetPassword(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'reset_password');
        formData.append('csrf_token', getCsrf(form));
        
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
                if (titleEl) titleEl.innerText = 'Password Reset';
                if (descEl) {
                    descEl.innerText = data.email_sent
                        ? 'The old password has been disabled and a secure reset link was emailed to the staff member.'
                        : 'The old password was disabled, but the reset email was not delivered. Check Email Center logs and SMTP settings.';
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

    function initStaffManagement() {
        _modAdd = null;
        _modEdit = null;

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
                const config = { placeholder: 'Select Technologies', allowClear: true, width: '100%' };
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
                    container.querySelectorAll('.form-check-input').forEach(cb => {
                        cb.checked = data.permissions.includes(cb.value);
                    });
                }
            });
        }

        function getRoleDefaultTitle(roleSlug) {
            if (!roleSlug) return '';
            const map = window.roleDefaultDesignations || window.roleDesignationMap || {};
            if (map[roleSlug]) return map[roleSlug];
            const defaults = {
                'admin': 'Administrator',
                'principal': 'Principal',
                'teacher': 'Teacher / Lecturer',
                'staff': 'Office Staff',
                'hod': 'Head of Department',
                'coordinator': 'Program Coordinator',
                'accountant': 'Accountant',
                'operator': 'Data Entry Operator'
            };
            return defaults[roleSlug] || '';
        }

        function checkRoleDesignationMismatch(roleId, desigId, mismatchContainerId) {
            const roleEl = document.getElementById(roleId);
            const desigEl = document.getElementById(desigId);
            const container = document.getElementById(mismatchContainerId);
            if (!roleEl || !desigEl || !container) return;

            const roleVal = (roleEl.value || '').trim();
            const desigVal = (desigEl.value || '').trim();
            if (!roleVal || !desigVal) {
                container.classList.add('d-none');
                return;
            }

            const expectedTitle = getRoleDefaultTitle(roleVal);
            if (expectedTitle && desigVal !== expectedTitle) {
                container.classList.remove('d-none');
            } else {
                container.classList.add('d-none');
            }
        }

        function handleRoleChange(roleId, desigId, mismatchContainerId) {
            const roleEl = document.getElementById(roleId);
            const desigEl = document.getElementById(desigId);
            if (!roleEl || !desigEl) return;

            const roleSlug = roleEl.value;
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
            checkRoleDesignationMismatch(roleId, desigId, mismatchContainerId);
        }

        const addRoleEl = document.getElementById('add_role');
        if (addRoleEl) {
            addRoleEl.addEventListener('change', function() {
                applyRolePermissions(this.value, 'addStaffForm');
                handleRoleChange('add_role', 'add_designation', 'add_role_mismatch_container');
            });
        }

        const editRoleEl = document.getElementById('edit_role');
        if (editRoleEl) {
            editRoleEl.addEventListener('change', function() {
                syncRolePermissions(this.value, '#manageAccessModal');
                handleRoleChange('edit_role', 'edit_designation', 'edit_role_mismatch_container');
            });
        }

        const addDesigEl = document.getElementById('add_designation');
        if (addDesigEl) {
            addDesigEl.addEventListener('change', function() {
                checkRoleDesignationMismatch('add_role', 'add_designation', 'add_role_mismatch_container');
            });
        }

        const editDesigEl = document.getElementById('edit_designation');
        if (editDesigEl) {
            editDesigEl.addEventListener('change', function() {
                checkRoleDesignationMismatch('edit_role', 'edit_designation', 'edit_role_mismatch_container');
            });
        }

        $('#addStaffModal').on('show.bs.modal', function () {
            const desigEl = document.getElementById('add_designation');
            const roleEl = document.getElementById('add_role');
            if (desigEl && roleEl && !desigEl.value) {
                const targetDesig = getRoleDefaultTitle(roleEl.value);
                if (targetDesig) desigEl.value = targetDesig;
            }
            checkRoleDesignationMismatch('add_role', 'add_designation', 'add_role_mismatch_container');
        });

        if (typeof bootstrap !== 'undefined') {
            document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(el => bootstrap.Dropdown.getOrCreateInstance(el));
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => bootstrap.Tooltip.getOrCreateInstance(el));
        }

        $('#editStaffModal').off('hidden.bs.modal.staff').on('hidden.bs.modal.staff', function () {
            const form = document.getElementById('editStaffForm');
            if (form) {
                form.reset();
                $('#edit_tech_select').val([]).trigger('change');
                const btn = form.querySelector('[type=submit]');
                if (btn) { btn.disabled = false; btn.innerHTML = 'Update Profile Details'; }
            }
            const editDesig = document.getElementById('edit_designation');
            if (editDesig) editDesig.dataset.userEdited = 'false';
            const editNote = document.getElementById('edit_role_mismatch_container');
            if (editNote) editNote.classList.add('d-none');
            window.editPhoneIti = null;
        });

        $('#addStaffModal').off('hidden.bs.modal.staff').on('hidden.bs.modal.staff', function () {
            const form = document.getElementById('addStaffForm');
            if (form) {
                form.reset();
                $('#add_tech_select').val([]).trigger('change');
                const btn = form.querySelector('[type=submit]');
                if (btn) { btn.disabled = false; btn.innerHTML = 'Create Personnel Account'; }
            }
            const addDesig = document.getElementById('add_designation');
            if (addDesig) addDesig.dataset.userEdited = 'false';
            const addNote = document.getElementById('add_role_mismatch_container');
            if (addNote) addNote.classList.add('d-none');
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

    window.openAddStaffModal = openAddStaffModal;
    window.openEditStaff = openEditStaff;
    window.openManageAccess = openManageAccess;
    window.resetStaffPassword = resetStaffPassword;
    window.deleteStaff = deleteStaff;
    window.loadStaffList = loadStaffList;
    window.resetFilters = resetFilters;
    window.submitAddStaff = submitAddStaff;
    window.submitEditStaff = submitEditStaff;
    window.submitManageAccess = submitManageAccess;
    window.submitResetPassword = submitResetPassword;
    window.filterTechOptions = filterTechOptions;
    window.previewStaffAvatar = previewAvatar;

    const roleDefaultPermissions = {
        'teacher': ['students', 'attendance', 'performance', 'homework', 'online_classes', 'quizzes', 'subjects', 'timetable'],
        'accountant': ['finance', 'fee_invoices'],
        'staff': ['students', 'attendance', 'registration_records', 'id_card_builder'],
        'hod': ['students', 'attendance', 'performance', 'homework', 'quizzes', 'registration_records', 'departments', 'manage_classes', 'subjects', 'timetable', 'announcements'],
        'coordinator': ['students', 'attendance', 'performance', 'homework', 'quizzes', 'registration_records', 'manage_classes', 'subjects', 'timetable', 'announcements'],
        'operator': ['registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 'announcements'],
        'admin': ['students', 'attendance', 'performance', 'homework', 'online_classes', 'quizzes', 'registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 'finance', 'fee_invoices', 'departments', 'manage_classes', 'subjects', 'timetable', 'announcements', 'staff_management']
    };

    function applyRolePermissions(role, containerId) {
        if (!role || !roleDefaultPermissions[role]) return;
        
        const perms = roleDefaultPermissions[role];
        const container = document.getElementById(containerId);
        if (!container) return;

        container.querySelectorAll('input.access-perm').forEach(cb => cb.checked = false);
        
        perms.forEach(p => {
            const cb = container.querySelector(`input.access-perm[value="${p}"]`);
            if (cb) cb.checked = true;
        });
    }

    if (!window.staffManagementDelegatedEventsBound) {
        window.staffManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-staff-action]');
            if (!el) return;

            const action = el.dataset.staffAction;
            e.preventDefault();

            if (action === 'sort') {
                window.loadStaffList(
                    Number(el.dataset.page || 1),
                    el.dataset.role || '',
                    el.dataset.dept || '',
                    el.dataset.search || '',
                    el.dataset.sort || '',
                    el.dataset.order || ''
                );
            } else if (action === 'load-profile') {
                if (typeof loadModule === 'function') {
                    loadModule('settings/staff_profile.php?id=' + encodeURIComponent(el.dataset.id || ''), null);
                }
            } else if (action === 'open-add') {
                window.openAddStaffModal();
            } else if (action === 'edit-staff') {
                window.openEditStaff(Number(el.dataset.id || 0));
            } else if (action === 'manage-access') {
                window.openManageAccess(Number(el.dataset.id || 0));
            } else if (action === 'reset-password') {
                window.resetStaffPassword(Number(el.dataset.id || 0));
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
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-staff-submit]');
            if (!form) return;

            const action = form.dataset.staffSubmit;
            if (action === 'add-staff') window.submitAddStaff(e);
            else if (action === 'edit-staff') window.submitEditStaff(e);
            else if (action === 'manage-access') window.submitManageAccess(e);
            else if (action === 'reset-password') window.submitResetPassword(e);
        });

        document.addEventListener('change', function(e) {
            const el = e.target.closest('[data-staff-change]');
            if (!el) return;

            if (el.dataset.staffChange === 'preview-avatar') {
                window.previewStaffAvatar(el, el.dataset.preview || '');
            } else if (el.dataset.staffChange === 'filter-tech') {
                window.filterTechOptions(el, el.dataset.target || '');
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
