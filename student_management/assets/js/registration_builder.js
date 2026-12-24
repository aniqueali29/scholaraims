/**
 * ScholarAIMS - Registration Form Builder Engine
 * Client-side script handling AJAX operations, drag-and-drop sortable lists,
 * conditional logic rules, session toggles, and modal states.
 */

(function() {
    function getCsrfToken() {
        const container = document.querySelector('.builder-container, [data-csrf-token]');
        const meta = document.querySelector('meta[name="csrf-token"]');
        return container ? (container.dataset.csrfToken || '') : (window.currentCsrfToken || window.registrationBuilderCsrfToken || (meta ? meta.content : ''));
    }

    function attachRegistrationBuilderCsrf(formData) {
        formData.set('csrf_token', getCsrfToken());
        return formData;
    }

    function getOpenStepIds() {
        try {
            const stored = sessionStorage.getItem('reg_builder_open_steps');
            if (stored) {
                const parsed = JSON.parse(stored);
                if (Array.isArray(parsed) && parsed.length > 0) return parsed.map(String);
            }
        } catch(e) {}
        const first = document.querySelector('.step-item');
        return first ? [String(first.dataset.id)] : [];
    }

    function saveOpenStepIds(ids) {
        try {
            sessionStorage.setItem('reg_builder_open_steps', JSON.stringify(ids));
        } catch(e) {}
    }

    function ensureStepOpen(stepId) {
        if (!stepId) return;
        const ids = getOpenStepIds();
        if (!ids.includes(String(stepId))) {
            ids.push(String(stepId));
            saveOpenStepIds(ids);
        }
    }

    function restoreOpenSteps() {
        const openIds = getOpenStepIds();
        openIds.forEach(id => {
            const el = document.getElementById(`step-fields-${id}`);
            if (el) {
                el.classList.add('active');
                const stepItem = el.closest('.step-item');
                if (stepItem) {
                    stepItem.classList.add('is-expanded');
                    const chevron = stepItem.querySelector('.step-chevron');
                    if (chevron) {
                        chevron.classList.remove('fa-chevron-down');
                        chevron.classList.add('fa-chevron-up');
                    }
                }
            }
        });
    }

    window.updateStepFieldBadge = function(stepId) {
        const tbody = document.querySelector(`.sortable-fields[data-step-id="${stepId}"]`);
        const badge = document.querySelector(`.step-field-badge[data-step-id="${stepId}"]`);
        if (tbody && badge) {
            const count = tbody.querySelectorAll('tr[data-id]').length;
            badge.innerHTML = `<i class="fas fa-layer-group text-primary me-1"></i><span class="count-num">${count}</span> ${count === 1 ? 'field' : 'fields'}`;
        }
    };

    window.toggleBuilderStep = function(id) {
        const el = document.getElementById(`step-fields-${id}`);
        if (!el) return;
        const isOpening = !el.classList.contains('active');
        el.classList.toggle('active');
        
        const stepItem = el.closest('.step-item');
        if (stepItem) {
            stepItem.classList.toggle('is-expanded', isOpening);
            const chevron = stepItem.querySelector('.step-chevron');
            if (chevron) {
                chevron.classList.toggle('fa-chevron-down', !isOpening);
                chevron.classList.toggle('fa-chevron-up', isOpening);
            }
        }

        let openIds = getOpenStepIds();
        if (isOpening) {
            if (!openIds.includes(String(id))) openIds.push(String(id));
        } else {
            openIds = openIds.filter(x => String(x) !== String(id));
        }
        saveOpenStepIds(openIds);
    };

    window.toggleBuilderOptions = function(select) {
        const container = select.closest('form').querySelector('.options-container') || document.getElementById('edit_options_container');
        if (container) {
            container.hidden = select.value !== 'dropdown';
        }
    };

    window.showAddStepModal = function() { 
        const modal = document.getElementById('addStepModal');
        if (modal) modal.classList.add('is-open');
    };
    
    window.hideAddStepModal = function() { 
        const modal = document.getElementById('addStepModal');
        if (modal) modal.classList.remove('is-open');
    };

    window.saveBuilderStep = async function(e) {
        if (e && e.preventDefault) e.preventDefault();
        if (e && e.stopPropagation) e.stopPropagation();

        const form = e.target.closest ? e.target.closest('form') : e.target;
        if (!form || form.dataset.submitting === 'true') return;
        form.dataset.submitting = 'true';

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Creating...';
        }

        try {
            const formData = new FormData(form);
            formData.append('action', 'add_step');
            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                if (typeof showToast === 'function') showToast('New step added successfully', 'success');
                hideAddStepModal();
                refreshBuilder();
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Failed to add step', 'error');
            }
        } catch (err) {
            if (typeof showToast === 'function') showToast('An unexpected network error occurred.', 'error');
        } finally {
            form.dataset.submitting = 'false';
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }
    };

    window.addBuilderField = async function(e, stepId) {
        if (e && e.preventDefault) e.preventDefault();
        if (e && e.stopPropagation) e.stopPropagation();

        const form = e.target.closest ? e.target.closest('form') : e.target;
        if (!form || form.dataset.submitting === 'true') return;
        form.dataset.submitting = 'true';

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Adding...';
        }

        try {
            ensureStepOpen(stepId);
            const formData = new FormData(form);
            formData.append('action', 'add_field');
            formData.append('step_id', stepId);
            formData.append('required', form.required.checked ? 1 : 0);
            formData.append('is_conditional', form.is_conditional.checked ? 1 : 0);

            if (form.is_conditional.checked) {
                const logic = {
                    field: form.logic_field ? form.logic_field.value : '',
                    value: form.logic_value ? form.logic_value.value : ''
                };
                formData.append('logic_rules', JSON.stringify(logic));
            }

            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                if (typeof showToast === 'function') showToast('Field added successfully', 'success');
                refreshBuilder();
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Failed to add field', 'error');
            }
        } catch (err) {
            if (typeof showToast === 'function') showToast('An unexpected network error occurred.', 'error');
        } finally {
            form.dataset.submitting = 'false';
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }
    };

    window.editBuilderField = function(field) {
        document.getElementById('edit_field_id').value = field.id;
        document.getElementById('edit_field_step_id').value = field.step_id || '';
        document.getElementById('edit_field_label').value = field.field_label;
        document.getElementById('edit_field_name').value = field.field_name;
        document.getElementById('edit_field_type').value = field.field_type;
        document.getElementById('edit_field_placeholder').value = field.placeholder || '';
        document.getElementById('edit_field_required').checked = parseInt(field.is_required) === 1;
        document.getElementById('edit_field_options').value = field.field_options || '';
        
        if (field.step_id) ensureStepOpen(field.step_id);

        // Conditional Logic population
        const isCond = parseInt(field.is_conditional) === 1;
        document.getElementById('edit_field_conditional').checked = isCond;
        const logicContainer = document.getElementById('edit_logic_container');
        if (logicContainer) logicContainer.hidden = !isCond;
        
        if (field.logic_rules) {
            try {
                const rules = typeof field.logic_rules === 'string' ? JSON.parse(field.logic_rules) : field.logic_rules;
                document.getElementById('edit_logic_field').value = rules.field || '';
                document.getElementById('edit_logic_value').value = rules.value || '';
            } catch(e) {
                document.getElementById('edit_logic_field').value = '';
                document.getElementById('edit_logic_value').value = '';
            }
        } else {
            document.getElementById('edit_logic_field').value = '';
            document.getElementById('edit_logic_value').value = '';
        }

        const optionsContainer = document.getElementById('edit_options_container');
        if (optionsContainer) {
            optionsContainer.hidden = field.field_type !== 'dropdown';
        }
        
        document.getElementById('editFieldModal').classList.add('is-open');
    };

    window.toggleBuilderLogic = function(checkbox) {
        const container = document.getElementById('edit_logic_container');
        if (container) container.hidden = !checkbox.checked;
    };

    window.hideEditFieldModal = function() {
        const modal = document.getElementById('editFieldModal');
        if (modal) modal.classList.remove('is-open');
    };

    window.updateBuilderField = async function(e) {
        if (e && e.preventDefault) e.preventDefault();
        if (e && e.stopPropagation) e.stopPropagation();

        const form = document.getElementById('editFieldForm');
        if (!form || form.dataset.submitting === 'true') return;
        form.dataset.submitting = 'true';

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';
        }

        try {
            const stepId = document.getElementById('edit_field_step_id').value;
            if (stepId) ensureStepOpen(stepId);

            const formData = new FormData(form);
            formData.append('action', 'update_field');
            formData.append('required', form.required.checked ? 1 : 0);
            formData.append('is_conditional', form.is_conditional.checked ? 1 : 0);

            if (form.is_conditional.checked) {
                const logic = {
                    field: document.getElementById('edit_logic_field').value,
                    value: document.getElementById('edit_logic_value').value
                };
                formData.append('logic_rules', JSON.stringify(logic));
            }

            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                if (typeof showToast === 'function') showToast('Field updated successfully', 'success');
                hideEditFieldModal();
                refreshBuilder();
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Failed to update field', 'error');
            }
        } catch (err) {
            if (typeof showToast === 'function') showToast('An unexpected network error occurred.', 'error');
        } finally {
            form.dataset.submitting = 'false';
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }
    };

    window.deleteBuilderField = async function(id) {
        const tr = document.querySelector(`tr[data-id="${id}"]`);
        const stepTbody = tr ? tr.closest('.sortable-fields') : null;
        const stepId = stepTbody ? stepTbody.dataset.stepId : null;
        if (stepId) ensureStepOpen(stepId);

        const onConfirm = async () => {
            const formData = new FormData();
            formData.append('action', 'delete_field');
            formData.append('id', id);
            attachRegistrationBuilderCsrf(formData);
            await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            if (typeof showToast === 'function') showToast('Field deleted', 'info');
            refreshBuilder();
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Delete Field', 'Are you sure you want to delete this field?', onConfirm);
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'warning');
        }
    };

    window.deleteBuilderStep = async function(id) {
        const onConfirm = async () => {
            const formData = new FormData();
            formData.append('action', 'delete_step');
            formData.append('id', id);
            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                if (typeof showToast === 'function') showToast('Step and all its fields deleted', 'info');
                refreshBuilder();
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Failed to delete step', 'error');
            }
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Delete Step', 'WARNING: Deleting this step will also remove ALL fields within it. Continue?', onConfirm);
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'warning');
        }
    };

    window.renameBuilderStep = async function(id, currentTitle) {
        const onPrompt = async (newTitle) => {
            if (!newTitle || newTitle.trim() === '' || newTitle === currentTitle) return;
            ensureStepOpen(id);
            
            const formData = new FormData();
            formData.append('action', 'rename_step');
            formData.append('id', id);
            formData.append('title', newTitle.trim());
            attachRegistrationBuilderCsrf(formData);
            
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                if (typeof showToast === 'function') showToast('Step renamed successfully', 'success');
                refreshBuilder();
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Failed to rename step', 'error');
            }
        };

        if (typeof smartPrompt === 'function') {
            smartPrompt('Rename Step', 'Enter new title for this step:', currentTitle, onPrompt);
        } else if (typeof showToast === 'function') {
            showToast('Input dialog is unavailable. Please refresh and try again.', 'warning');
        }
    };

    const builder = document.querySelector('.admission-builder');
    if (builder) {
        const tabs = builder.querySelectorAll('[data-builder-tab]');
        tabs.forEach(tab => tab.addEventListener('click', () => {
            tabs.forEach(item => {
                item.setAttribute('aria-pressed', String(item === tab));
                builder.querySelector('#' + item.getAttribute('aria-controls')).hidden = item !== tab;
            });
        }));

        const search = builder.querySelector('[type="search"]');
        search.addEventListener('input', () => {
            const term = search.value.trim().toLowerCase();
            let matches = 0;
            builder.querySelectorAll('[data-session-name]').forEach(row => {
                row.hidden = !row.dataset.sessionName.toLowerCase().includes(term);
                if (!row.hidden) matches++;
            });
            builder.querySelector('[data-empty-sessions]').hidden = matches > 0;
        });

        builder.querySelectorAll('[data-portal-section]').forEach(form => {
            form.addEventListener('submit', savePortalSection);
        });

        const share = builder.querySelector('#builder-share');
        share.addEventListener('click', async event => {
            const button = event.target.closest('[data-share]');
            if (!button) return;
            const message = share.querySelector('[role="status"]');
            const url = share.querySelector('#admission-url');
            if (button.dataset.share === 'copy') {
                try {
                    await navigator.clipboard.writeText(url.value);
                    message.textContent = 'Application link copied.';
                } catch {
                    url.select();
                    message.textContent = 'Copy the selected application link.';
                }
            } else if (button.dataset.share === 'print') {
                const poster = share.querySelector('.share-poster').cloneNode(true);
                poster.classList.add('admission-print-poster');
                document.body.append(poster);
                window.addEventListener('afterprint', () => poster.remove(), {once: true});
                window.print();
            } else {
                try {
                    const image = share.querySelector('img');
                    await image.decode();
                    const canvas = document.createElement('canvas');
                    canvas.width = canvas.height = image.naturalWidth * 3;
                    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
                    const link = document.createElement('a');
                    link.href = canvas.toDataURL('image/png');
                    link.download = 'admissions.png';
                    link.click();
                    window.reportStaffTransfer?.('qr_portal');
                } catch {
                    message.textContent = 'Could not create the PNG. Try the SVG download.';
                }
            }
        });
    }

    async function postSetting(data) {
        attachRegistrationBuilderCsrf(data);
        const response = await fetch('registration_builder.php?ajax=1', {method: 'POST', body: data});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Could not save changes.');
    }

    async function savePortalSection(event) {
        event.preventDefault();
        event.stopPropagation();
        const form = event.currentTarget;
        const button = form.querySelector('[type="submit"]');
        if (button.disabled) return;
        const section = form.dataset.portalSection;
        const data = new FormData(form);
        const inputs = form.querySelectorAll('input,textarea,button');
        inputs.forEach(input => input.disabled = true);
        button.textContent = 'Saving…';
        try {
            if (section === 'sessions') {
                for (const input of form.querySelectorAll('[data-session-id]')) {
                    if (input.checked === input.defaultChecked) continue;
                    const change = new FormData();
                    change.set('action', 'toggle_session');
                    change.set('session_id', input.dataset.sessionId);
                    change.set('status', input.checked ? '1' : '0');
                    await postSetting(change);
                    input.defaultChecked = input.checked;
                }
            } else {
                if (section === 'access') {
                    data.set('action', 'toggle_global_registration');
                    data.set('status', form.elements.status.checked ? '1' : '0');
                } else {
                    data.set('action', 'save_payment_settings');
                    data.set('section', section);
                }
                await postSetting(data);
            }
            window.showToast?.('Changes saved', 'success');
        } catch (error) {
            const message = section === 'sessions' ? 'Some sessions could not be saved. Save again to retry remaining changes.' :
                (error instanceof SyntaxError ? 'Could not save changes. Refresh and try again.' : error.message);
            window.showToast?.(message, 'error');
        } finally {
            inputs.forEach(input => input.disabled = false);
            button.textContent = 'Save';
        }
    }

    function refreshBuilder() {
        if (typeof loadModule === 'function') {
            loadModule('registration_builder.php', null, false);
        } else {
            window.location.href = 'registration_builder.php';
        }
    }

    window.resetBuilderToDefault = function() {
        const onConfirm = async () => {
            const formData = new FormData();
            formData.append('action', 'reset_to_default');
            attachRegistrationBuilderCsrf(formData);
            const res = await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                if (typeof showToast === 'function') showToast('Form restored to default successfully', 'success');
                refreshBuilder();
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Reset failed', 'error');
            }
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm(
                'Reset to Default',
                'This will DELETE all current steps and fields and restore the default form structure. This action cannot be undone. Are you sure?',
                onConfirm
            );
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'warning');
        }
    };

    // Attach event listeners once globally
    if (!window.__regBuilderListenersAttached) {
        window.__regBuilderListenersAttached = true;

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-builder-action]');
            if (!el) return;

            const action = el.dataset.builderAction;
            if (action === 'reset-default') window.resetBuilderToDefault();
            if (action === 'show-add-step') window.showAddStepModal();
            if (action === 'hide-add-step') window.hideAddStepModal();
            if (action === 'hide-edit-field') window.hideEditFieldModal();
            if (action === 'toggle-step') {
                if (e.target.closest('.step-drag-handle') || e.target.closest('.builder-btn')) return;
                window.toggleBuilderStep(el.dataset.id);
            }
            if (action === 'rename-step') window.renameBuilderStep(el.dataset.id, el.dataset.title || '');
            if (action === 'delete-step') window.deleteBuilderStep(el.dataset.id);
            if (action === 'delete-field') window.deleteBuilderField(el.dataset.id);
            if (action === 'edit-field') {
                try {
                    window.editBuilderField(JSON.parse(el.dataset.field || '{}'));
                } catch (err) {
                    if (typeof showToast === 'function') showToast('Unable to load field details.', 'error');
                }
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-builder-submit]');
            if (!form) return;
            e.preventDefault();
            e.stopPropagation();

            const action = form.dataset.builderSubmit;
            if (action === 'add-field') window.addBuilderField(e, form.dataset.stepId);
            if (action === 'save-step') window.saveBuilderStep(e);
            if (action === 'update-field') window.updateBuilderField(e);
        });

        document.addEventListener('change', function(e) {
            const el = e.target.closest('[data-builder-change]');
            if (!el) return;

            const action = el.dataset.builderChange;
            if (action === 'toggle-options') window.toggleBuilderOptions(el);
            if (action === 'toggle-edit-logic') window.toggleBuilderLogic(el);
            if (action === 'toggle-inline-logic') {
                const logic = el.closest('label')?.nextElementSibling;
                if (logic) logic.hidden = !el.checked;
            }
        });
    }

    function initNativeSortable(container, itemSelector, handleSelector, onEnd) {
        if (!container || container.dataset.nativeSortable === 'true') return;
        container.dataset.nativeSortable = 'true';
        let dragged = null;

        container.addEventListener('mousedown', function(e) {
            const handle = e.target.closest(handleSelector);
            const item = handle ? handle.closest(itemSelector) : null;
            if (item) item.draggable = true;
        });

        container.addEventListener('dragstart', function(e) {
            dragged = e.target.closest(itemSelector);
            if (!dragged) return;
            dragged.classList.add('sortable-ghost');
            if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
        });

        container.addEventListener('dragover', function(e) {
            if (!dragged) return;
            const over = e.target.closest(itemSelector);
            if (!over || over === dragged || over.parentNode !== container) return;
            e.preventDefault();
            const rect = over.getBoundingClientRect();
            const after = e.clientY > rect.top + rect.height / 2;
            container.insertBefore(dragged, after ? over.nextSibling : over);
        });

        container.addEventListener('dragend', function() {
            if (!dragged) return;
            dragged.classList.remove('sortable-ghost');
            dragged.draggable = false;
            dragged = null;
            onEnd();
        });
    }

    window.initBuilderSortable = function() {
        document.querySelectorAll('.sortable-fields').forEach(el => {
            initNativeSortable(el, 'tr[data-id]', '.drag-handle', async function() {
                const order = Array.from(el.querySelectorAll('tr[data-id]')).map(tr => tr.dataset.id);
                const formData = new FormData();
                formData.append('action', 'reorder_fields');
                order.forEach(id => formData.append('order[]', id));
                attachRegistrationBuilderCsrf(formData);
                await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            });
        });

        const stepsEl = document.querySelector('.sortable-steps');
        initNativeSortable(stepsEl, '.step-item', '.step-drag-handle', async function() {
            const order = Array.from(stepsEl.querySelectorAll('.step-item')).map(div => div.dataset.id);
            const formData = new FormData();
            formData.append('action', 'reorder_steps');
            order.forEach(id => formData.append('order[]', id));
            attachRegistrationBuilderCsrf(formData);
            await fetch('registration_builder.php?ajax=1', { method: 'POST', body: formData });
            refreshBuilder();
        });
    };

    // Start initialization & restore open steps
    window.initBuilderSortable();
    restoreOpenSteps();
})();
