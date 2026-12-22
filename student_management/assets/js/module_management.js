/**
 * ScholarAIMS - Module Management Client Controller
 * Handles module toggle interactions, sub-module cascades, dependency rules,
 * AJAX persistence, addon uploads, and uninstallation.
 */

(function () {
    // Teardown previous listeners for Module Management
    $(document).off('.moduleManagement');
    $(window).off('.moduleManagement');

    // Visual feedback & dependency logic
    $(document).on('change.moduleManagement', '.module-toggle', function () {
        const isChecked = $(this).is(':checked');
        const subs = $(this).data('subs');

        // If parent is unchecked, ensure sub-modules are visually unchecked
        if (!isChecked && subs) {
            String(subs).split(',').forEach(sub => {
                const subToggle = $(`#mod_${sub.trim()}, #addon_${sub.trim()}`);
                if (subToggle.length) {
                    subToggle.prop('checked', false);
                }
            });
        }
        const row = this.closest('.module-config-row, .module-card');
        row?.classList.toggle('is-active', isChecked);
        row?.classList.toggle('is-inactive', !isChecked);
        row?.querySelector('.status-dot')?.classList.toggle('status-dot-active', isChecked);
        row?.querySelector('.status-dot')?.classList.toggle('status-dot-inactive', !isChecked);
        const status = row?.querySelector('.status-text');
        if (status) status.textContent = isChecked ? 'Active' : 'Disabled';
        updateDependencyUI();
    });

    $(document).on('change.moduleManagement', '.module-toggle, .portal-module-toggle', function () {
        const directory = this.closest('.module-directory');
        if (!directory) return;
        const inputs = directory.querySelectorAll('.module-toggle, .portal-module-toggle');
        const count = Array.from(inputs).filter(input => input.checked !== input.defaultChecked).length;
        directory.querySelector('.module-pending').textContent =
            count ? count + (count === 1 ? ' unsaved change' : ' unsaved changes') : '';
    });

    function saveAllSettings(event) {
        const enabled = [];
        $('.module-toggle:checked').each(function () {
            enabled.push($(this).data('module'));
            const subs = $(this).data('subs');
            if (subs) {
                String(subs).split(',').forEach(s => enabled.push(s.trim()));
            }
        });
        const portalEnabled = [];
        $('.portal-module-toggle:checked').each(function () {
            portalEnabled.push($(this).data('portal-module'));
        });

        const csrfEl = document.getElementById('csrf_token_val');
        const csrfToken = csrfEl ? csrfEl.value : '';

        const formData = new FormData();
        formData.append('action', 'update_all_modules');
        formData.append('institution_modules', enabled.join(','));
        formData.append('student_portal_modules', portalEnabled.join(','));
        formData.append('csrf_token', csrfToken);

        let btn = null;
        let orig = 'Save Module Configuration';
        if (event && event.target) {
            btn = event.target.closest('button');
            if (btn) {
                orig = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Saving...';
            }
        }

        fetch('settings/save_modules.php', {
            method: 'POST',
            body: formData
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    try { localStorage.removeItem('sa_active_module'); } catch (e) { }
                    setTimeout(() => {
                        window.location.href = (typeof getCleanDisplayUrl === 'function')
                            ? getCleanDisplayUrl('settings/module_management.php')
                            : '../module-management';
                    }, 600);
                } else {
                    if (typeof showToast === 'function') showToast(data.message, 'danger');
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
                if (typeof showToast === 'function') showToast('Server Error: ' + err.message, 'danger');
            });
    }

    function handlePluginUpload(input) {
        if (!input.files || !input.files[0]) return;

        const file = input.files[0];
        if (!file.name.endsWith('.zip')) {
            if (typeof showToast === 'function') showToast('Please upload a valid .zip addon file', 'danger');
            return;
        }

        const csrfEl = document.getElementById('csrf_token_val');
        const csrfToken = csrfEl ? csrfEl.value : '';

        const formData = new FormData();
        formData.append('addon_zip', file);
        formData.append('csrf_token', csrfToken);

        if (typeof showToast === 'function') showToast('Installing addon...', 'info');

        fetch('settings/install_addon.php', {
            method: 'POST',
            body: formData
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    setTimeout(() => {
                        if (typeof loadModule === 'function') {
                            loadModule('settings/module_management.php');
                        } else {
                            window.location.reload();
                        }
                    }, 600);
                } else {
                    if (typeof showToast === 'function') showToast(data.message, 'danger');
                }
            })
            .catch(err => {
                if (typeof showToast === 'function') showToast('Upload failed: ' + err.message, 'danger');
            });
    }

    function activateSmsAddon(button) {
        const keyInput = document.getElementById('smsAddonLicenseKey');
        const tokenInput = document.getElementById('smsAddonActivationToken');
        const csrfInput = document.getElementById('csrf_token_val');
        const licenseKey = keyInput ? keyInput.value.trim() : '';
        const activationToken = tokenInput ? tokenInput.value.trim() : '';
        if (!licenseKey || !activationToken) {
            if (typeof showToast === 'function') showToast('Enter the Pro SMS license key and activation secret.', 'danger');
            return;
        }

        button.disabled = true;
        const original = button.innerHTML;
        button.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        const formData = new FormData();
        formData.append('license_key', licenseKey);
        formData.append('activation_token', activationToken);
        formData.append('csrf_token', csrfInput ? csrfInput.value : '');

        fetch('settings/activate_addon.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Activation failed.');
                if (typeof showToast === 'function') showToast(data.message, 'success');
                setTimeout(() => typeof loadModule === 'function' ? loadModule('settings/module_management.php') : window.location.reload(), 600);
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message, 'danger');
                button.disabled = false;
                button.innerHTML = original;
            });
    }

    function updateDependencyUI() {
        document.querySelectorAll('.portal-module-row[data-parent-module]').forEach(row => {
            const toggle = document.getElementById('mod_' + row.dataset.parentModule);
            const badge = row.querySelector('.portal-availability');
            if (!toggle || !badge) return;
            const enabled = toggle.checked;
            badge.classList.toggle('is-available', enabled);
            badge.classList.toggle('is-unavailable', !enabled);
            badge.title = enabled ? '' : 'Enable the related institution module first';
            const icon = document.createElement('i');
            icon.className = enabled ? 'ti ti-check' : 'ti ti-alert-circle';
            badge.replaceChildren(icon, enabled ? 'Available' : 'Main module disabled');
        });
    }

    function removeAddon(addon, btn) {
        if (typeof smartConfirm !== 'function') {
            if (typeof showToast === 'function') showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
            return;
        }

        smartConfirm('Uninstall Addon', 'Are you sure you want to completely remove this addon and its files? Warning: This action cannot be undone and will physically delete the plugin files from your server.', function () {
            const orig = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
            btn.disabled = true;

            const csrfEl = document.getElementById('csrf_token_val');
            const csrfToken = csrfEl ? csrfEl.value : '';

            const formData = new FormData();
            formData.append('addon', addon);
            formData.append('csrf_token', csrfToken);

            fetch('settings/remove_addon.php', {
                method: 'POST',
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (typeof showToast === 'function') showToast(data.message, 'success');
                        setTimeout(() => {
                            if (typeof loadModule === 'function') {
                                loadModule('settings/module_management.php');
                            } else {
                                window.location.reload();
                            }
                        }, 600);
                    } else {
                        if (typeof showToast === 'function') showToast(data.message, 'danger');
                        btn.innerHTML = orig;
                        btn.disabled = false;
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast('Removal failed: ' + err.message, 'danger');
                    btn.innerHTML = orig;
                    btn.disabled = false;
                });
        });
    }

    // Initial dependency check and observer
    setTimeout(() => {
        updateDependencyUI();
    }, 100);


    // Action button clicks
    $(document).on('click.moduleManagement', '[data-module-action]', function (e) {
        const action = $(this).data('module-action');
        if (action === 'save-all-settings') {
            e.preventDefault();
            saveAllSettings(e);
        } else if (action === 'remove-addon') {
            e.preventDefault();
            removeAddon($(this).data('addon') || '', this);
        } else if (action === 'activate-sms-addon') {
            e.preventDefault();
            activateSmsAddon(this);
        } else if (action === 'trigger-addon-upload') {
            e.preventDefault();
            document.getElementById('addonZip')?.click();
        }
    });

    // Card click toggle (when not clicking directly on input, button, or link)
    $(document).on('click.moduleManagement', '.module-card, .module-config-row', function (e) {
        if (!$(e.target).closest('input, button, a, [data-module-action]').length) {
            const toggle = this.querySelector('.module-toggle');
            if (toggle && !toggle.disabled) {
                toggle.checked = !toggle.checked;
                $(toggle).trigger('change');
            }
        }
    });

    $(document).on('change.moduleManagement', '.portal-module-toggle', function () {
        const card = this.closest('.portal-module-row');
        if (!card) return;
        card.classList.toggle('is-active', this.checked);
        card.classList.toggle('is-inactive', !this.checked);
        const dot = card.querySelector('.status-dot');
        dot?.classList.toggle('status-dot-active', this.checked);
        dot?.classList.toggle('status-dot-inactive', !this.checked);
        const status = card.querySelector('.status-text');
        if (status) status.textContent = this.checked ? 'Enabled' : 'Disabled';
    });

    $(document).on('click.moduleManagement', '.portal-module-row', function (e) {
        if ($(e.target).closest('input, button, a').length) return;
        const toggle = this.querySelector('.portal-module-toggle');
        if (toggle) {
            toggle.checked = !toggle.checked;
            $(toggle).trigger('change');
        }
    });

    $(document).on('change.moduleManagement', '[data-module-change="addon-upload"]', function (e) {
        handlePluginUpload(this);
    });

    $(document).on('click.moduleManagement', '[data-module-details]', function () {
        const title = document.getElementById('moduleDetailsTitle');
        const description = document.getElementById('moduleDetailsDescription');
        const list = document.getElementById('moduleDetailsItems');
        if (!title || !description || !list) return;

        title.textContent = this.dataset.moduleName || 'Module';
        description.textContent = this.dataset.moduleDescription || '';
        let items = [];
        try { items = JSON.parse(this.dataset.moduleItems || '[]'); } catch (error) { items = []; }
        list.replaceChildren(...items.map(item => {
            const row = document.createElement('li');
            row.textContent = String(item);
            return row;
        }));
    });
})();
