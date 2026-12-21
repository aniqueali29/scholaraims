/**
 * ScholarAIMS - Roll Number & Shift & Dynamic Pattern Builder JavaScript
 * Handles token insertion, live dynamic preview, preset switching, and AJAX saving.
 * Modern UI feedback: 0 native alert/confirm dialogs (uses showToast / smartConfirm).
 */

(function () {
    function initRollNumberSettings() {
        const rollSettingsRoot = document.querySelector('.rn-page-wrap');
        if (!rollSettingsRoot || rollSettingsRoot.dataset.rollNumberSettingsInit === '1') {
            return;
        }
        rollSettingsRoot.dataset.rollNumberSettingsInit = '1';
        const templateInput = document.getElementById('formatTemplate');
    const previewDisplay = document.getElementById('previewRollDisplay');
    const previewLegacy = document.getElementById('previewLegacyDisplay');
    const csrfToken = document.getElementById('csrfToken') ? document.getElementById('csrfToken').value : '';

    // Inputs for live testing
    const testSession = document.getElementById('testSession');
    const testTech = document.getElementById('testTech');
    const testShift = document.getElementById('testShift');
    const testType = document.getElementById('testType');
    const testSection = document.getElementById('testSection');
    const testSeq = document.getElementById('testSeq');
    const seqPadding = document.getElementById('seqPadding');
    const defaultProgramCode = document.getElementById('defaultProgramCode');
    const shiftTemplateMapInput = document.getElementById('shiftTemplateMap');
    const shiftCodeMap = document.getElementById('shiftCodeMap');
    const admissionTypeCodeMap = document.getElementById('admissionTypeCodeMap');
    const classCodeMap = document.getElementById('classCodeMap');
    const oldRollTemplate = document.getElementById('oldRollTemplate');
    const oldRollTemplateDirect = document.getElementById('oldRollTemplateDirect');

    /**
     * Fallback toast notification
     */
    function notify(type, message) {
        if (typeof showToast === 'function') {
            showToast(message, type);
        } else if (typeof toastr !== 'undefined') {
            toastr[type === 'success' ? 'success' : 'error'](message);
        } else {
            console.log(`[${type.toUpperCase()}]: ${message}`);
        }
    }

    let activeShiftTemplate = testShift.value.toLowerCase();

    function getShiftTemplateMap() {
        try {
            const map = JSON.parse(shiftTemplateMapInput?.value || '{}');
            return map && typeof map === 'object' ? map : {};
        } catch (err) {
            return {};
        }
    }

    function syncActiveShiftTemplate() {
        if (!templateInput || !shiftTemplateMapInput) return;
        const map = getShiftTemplateMap();
        map[activeShiftTemplate] = templateInput.value;
        shiftTemplateMapInput.value = JSON.stringify(map);
    }

    function setActiveShiftTemplate(shift) {
        if (!templateInput || !shiftTemplateMapInput) return;
        syncActiveShiftTemplate();
        activeShiftTemplate = shift;
        testShift.value = Array.from(testShift.options).find(o => o.value.toLowerCase() === shift).value;
        const map = getShiftTemplateMap();
        templateInput.value = map[activeShiftTemplate] || map.morning || templateInput.value;
        document.querySelectorAll('.rn-shift-template-tab').forEach(btn => {
            const isActive = btn.dataset.shiftTemplate === activeShiftTemplate;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        refreshPreview();
    }

    function formatAdmissionTypeLabel(key) {
        if (key === 'direct_2nd_year') {
            return 'Lateral Entry';
        }
        return key
            .replace(/[_-]+/g, ' ')
            .replace(/\b\w/g, char => char.toUpperCase());
    }

    function getAdmissionTypeMap() {
        const map = {};
        document.querySelectorAll('.rn-admission-type-row').forEach(row => {
            const keyInput = row.querySelector('.rn-admission-type-key');
            const codeInput = row.querySelector('.rn-admission-type-code');
            const key = keyInput ? keyInput.value.trim().toLowerCase() : '';
            const code = codeInput ? codeInput.value.trim().toUpperCase() : '';
            if (key && code) {
                map[key] = code;
            }
        });
        return map;
    }

    function syncAdmissionTypeMap() {
        if (!document.querySelector('.rn-admission-type-row')) {
            if (testType && testType.tagName !== 'SELECT') {
                testType.value = testType.value || 'regular';
            }
            return;
        }

        const map = getAdmissionTypeMap();
        if (!Object.keys(map).length) {
            map.regular = 'R';
        }

        if (admissionTypeCodeMap) {
            admissionTypeCodeMap.value = JSON.stringify(map);
        }

        [testType, document.getElementById('lateralTestType')].forEach(typeSelect => {
            if (!typeSelect) {
                return;
            }
            if (typeSelect.tagName !== 'SELECT') {
                typeSelect.value = typeSelect.value || 'regular';
                return;
            }
            const selected = typeSelect.value;
            typeSelect.innerHTML = '';
            Object.entries(map).forEach(([key, code]) => {
                const option = document.createElement('option');
                option.value = key;
                option.textContent = `${formatAdmissionTypeLabel(key)} (${code})`;
                typeSelect.appendChild(option);
            });
            if (map[selected]) {
                typeSelect.value = selected;
            }
        });
        refreshPreview();
    }

    /**
     * Fetch real-time preview from server
     */
    let previewDebounce = null;
    let previewVersion = 0;
    function refreshPreview() {
        const version = ++previewVersion;
        clearTimeout(previewDebounce);
        previewDebounce = setTimeout(() => {
            syncActiveShiftTemplate();
            const template = templateInput ? templateInput.value : '';
            const padding = seqPadding ? seqPadding.value : 1;
            const previewSeq = testSeq ? testSeq.value : 1;

            const selectedTechOption = testTech ? testTech.options[testTech.selectedIndex] : null;
            const techCode = selectedTechOption ? (selectedTechOption.getAttribute('data-code') || 'GEN') : 'GEN';

            const payload = new URLSearchParams();
            payload.append('action', 'preview');
            payload.append('template', template);
            payload.append('padding', padding);
            payload.append('preview_seq', previewSeq);
            payload.append('technology_id', testTech ? testTech.value : '0');
            payload.append('tech_code', techCode);
            payload.append('default_program_code', defaultProgramCode ? defaultProgramCode.value : 'GEN');
            payload.append('shift_template_map', shiftTemplateMapInput ? shiftTemplateMapInput.value : '');
            payload.append('shift_code_map', shiftCodeMap ? shiftCodeMap.value : '');
            payload.append('admission_type_code_map', admissionTypeCodeMap ? admissionTypeCodeMap.value : '');
            payload.append('class_code_map', classCodeMap ? classCodeMap.value : '');
            payload.append('old_roll_template', oldRollTemplate ? oldRollTemplate.value : '');
            payload.append('old_roll_template_direct', oldRollTemplateDirect ? oldRollTemplateDirect.value : '');
            payload.append('shift', testShift ? testShift.value : 'Morning');
            payload.append('admission_type', testType ? testType.value : 'regular');
            payload.append('class_name', document.getElementById('testClass').value);
            payload.append('section', testSection ? testSection.value : 'A');
            payload.append('session_id', testSession ? testSession.value : '0');

            fetch('roll_number_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: payload.toString()
            })
            .then(res => res.json())
            .then(data => {
                if (version !== previewVersion) return;
                if (!data.success && previewDisplay) previewDisplay.textContent = data.message;
                if (data.success && previewDisplay) {
                    previewDisplay.textContent = data.preview;

                    if (previewLegacy) {
                        previewLegacy.textContent = data.old_preview || '';
                    }
                }
            })
            .catch(err => {
                console.error('Preview error:', err);
            });
        }, 150);
    }

    const classInputs = rollSettingsRoot.querySelectorAll('[data-roll-class]');
    function syncClassCodes() {
        const codes = JSON.parse(classCodeMap.value || '{}') || {};
        const normalized = Object.fromEntries(Object.entries(codes).map(([key, val]) => [key.toLowerCase(), val]));
        classInputs.forEach(input => normalized[input.dataset.rollClass] = input.value.trim().toUpperCase());
        classCodeMap.value = JSON.stringify(normalized);
    }
    syncClassCodes();
    classInputs.forEach(input => input.addEventListener('input', () => {
        syncClassCodes();
        refreshPreview();
    }));

    // Bind preview listeners
    if (templateInput) {
        templateInput.addEventListener('input', function () {
            syncActiveShiftTemplate();
            refreshPreview();
        });
    }
    if (seqPadding) seqPadding.addEventListener('input', refreshPreview);
    if (testSeq) testSeq.addEventListener('input', refreshPreview);
    if (testSession) testSession.addEventListener('change', refreshPreview);
    if (testTech) testTech.addEventListener('change', refreshPreview);
    testShift.addEventListener('change', () => setActiveShiftTemplate(testShift.value.toLowerCase()));
    document.getElementById('testClass').addEventListener('input', refreshPreview);
    document.getElementById('startingSeq').addEventListener('input', event => {
        testSeq.value = event.target.value;
        refreshPreview();
    });
    document.getElementById('copyShiftPattern').addEventListener('click', () => {
        const map = getShiftTemplateMap();
        for (const option of testShift.options) map[option.value.toLowerCase()] = templateInput.value;
        shiftTemplateMapInput.value = JSON.stringify(map);
        notify('info', 'Pattern copied to active shifts. Save to apply.');
    });
    if (testType) testType.addEventListener('change', refreshPreview);
    if (testSection) testSection.addEventListener('input', refreshPreview);
    if (defaultProgramCode) defaultProgramCode.addEventListener('input', refreshPreview);
    if (shiftCodeMap) shiftCodeMap.addEventListener('input', refreshPreview);
    if (admissionTypeCodeMap) admissionTypeCodeMap.addEventListener('input', refreshPreview);
    if (classCodeMap) classCodeMap.addEventListener('input', refreshPreview);
    if (oldRollTemplate) oldRollTemplate.addEventListener('input', refreshPreview);
    if (oldRollTemplateDirect) oldRollTemplateDirect.addEventListener('input', refreshPreview);

    const btnTestRoll = document.getElementById('btnTestRoll');
    if (btnTestRoll) {
        btnTestRoll.addEventListener('click', refreshPreview);
    }

    const scope = document.getElementById('resetScope');
    const updateScope = () => document.getElementById('sharedCounterOption').classList.toggle('d-none', scope.value === 'tech_shift_session');
    scope.addEventListener('change', updateScope);
    updateScope();

    const shiftForm = document.getElementById('academicShifts');
    const editor = document.getElementById('shiftEditor');
    if (shiftForm && editor) {
        const rows = shiftForm.querySelector('#shiftRows');
        const prototype = rows.firstElementChild.cloneNode(true);
        const add = shiftForm.querySelector('#addShift');
        const form = editor.querySelector('form');
        const name = editor.querySelector('#shiftName');
        const code = editor.querySelector('#shiftCode');
        const active = editor.querySelector('#shiftActive');
        const error = editor.querySelector('[role=alert]');
        let catalog = Array.from(rows.children, row => ({
            name: row.querySelector('th').textContent,
            code: row.querySelector('.badge').textContent,
            active: row.querySelector('input').checked
        }));
        let editing = -1;
        let busy = false;

        function openEditor(index) {
            editing = index;
            const item = catalog[index];
            editor.querySelector('h2').textContent = item ? 'Edit shift' : 'Add shift';
            name.value = item?.name ?? '';
            code.value = item?.code ?? '';
            active.checked = item?.active ?? true;
            error.textContent = '';
            [name, code].forEach(input => input.classList.remove('is-invalid'));
            bootstrap.Modal.getOrCreateInstance(editor).show();
        }
        editor.addEventListener('shown.bs.modal', () => name.focus());
        add.addEventListener('click', () => openEditor(-1));

        function render(shifts, studentCounts) {
            catalog = Object.entries(shifts).map(([name, value]) => ({ name, ...value }));
            rows.replaceChildren(...catalog.map(item => {
                const row = prototype.cloneNode(true);
                row.querySelector('th').textContent = item.name;
                row.querySelector('.badge').textContent = item.code;
                row.querySelector('[data-students]').textContent = studentCounts[item.name.toLowerCase()] ?? 0;
                const toggle = row.querySelector('input');
                toggle.checked = item.active;
                toggle.setAttribute('aria-label', 'Active shift ' + item.name);
                row.querySelector('label span').textContent = item.active ? 'Active' : 'Inactive';
                return row;
            }));
            document.getElementById('shiftCount').textContent = catalog.filter(item => item.active).length + ' active';
            syncActiveShiftTemplate();
            const templates = getShiftTemplateMap();
            const codes = {};
            const tabs = rollSettingsRoot.querySelector('.rn-shift-template-tabs');
            const tab = tabs.firstElementChild.cloneNode(false);
            const fallback = templates[testShift.options[0].value.toLowerCase()];
            tabs.replaceChildren();
            testShift.replaceChildren();
            for (const [name, shift] of Object.entries(shifts)) {
                const key = name.toLowerCase();
                codes[key] = shift.code;
                if (!shift.active) continue;
                templates[key] ??= fallback;
                const button = tab.cloneNode(false);
                button.textContent = name;
                button.dataset.shiftTemplate = key;
                tabs.append(button);
                testShift.add(new Option(name + ' · ' + shift.code, name));
            }
            shiftCodeMap.value = JSON.stringify(codes);
            shiftTemplateMapInput.value = JSON.stringify(templates);
            document.getElementById('copyShiftPattern').hidden = testShift.length < 2;
            const nextShift = Array.from(testShift.options).find(o => o.value.toLowerCase() === activeShiftTemplate);
            setActiveShiftTemplate((nextShift || testShift.options[0]).value.toLowerCase());
            const retained = getShiftTemplateMap();
            for (const key of Object.keys(retained)) {
                if (!Object.hasOwn(codes, key)) delete retained[key];
            }
            shiftTemplateMapInput.value = JSON.stringify(retained);
        }

        async function save(next, removed = '', fromEditor = false) {
            if (busy || !shiftForm.isConnected) return;
            busy = true;
            const controls = [...shiftForm.querySelectorAll('button, input'), ...form.querySelectorAll('button, input')];
            controls.forEach(control => control.disabled = true);
            try {
                const response = await fetch('roll_number_settings.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams({
                        action: 'save_academic_shifts', csrf_token: csrfToken,
                        revision: shiftForm.dataset.revision, catalog: JSON.stringify(next), removed
                    })
                });
                const result = await response.json();
                if (!shiftForm.isConnected) return;
                if (result.status !== 'success') {
                    if (fromEditor) error.textContent = result.message;
                    notify('danger', result.message);
                    return;
                }
                if (fromEditor) bootstrap.Modal.getInstance(editor)?.hide();
                shiftForm.dataset.revision = result.revision;
                render(result.shifts, result.studentCounts);
                notify('success', result.message);
            } catch {
                notify('danger', 'Unable to confirm the change. Reload and try again.');
            } finally {
                controls.forEach(control => control.disabled = false);
                busy = false;
            }
        }

        form.addEventListener('submit', event => {
            event.preventDefault();
            const item = { name: name.value.trim(), code: code.value.trim().toUpperCase(), active: active.checked };
            const others = catalog.filter((_, index) => index !== editing);
            const badName = !/^[a-z][a-z0-9 _-]{0,19}$/i.test(item.name)
                || /^(all|constructor|prototype)$/i.test(item.name)
                || others.some(row => row.name.toLowerCase() === item.name.toLowerCase());
            const badCode = !/^[A-Z0-9_-]{1,20}$/.test(item.code) || others.some(row => row.code.toUpperCase() === item.code);
            name.classList.toggle('is-invalid', badName);
            code.classList.toggle('is-invalid', badCode);
            if (badName || badCode) {
                error.textContent = badName ? 'Enter a unique shift name starting with a letter.' : 'Enter a unique code using letters, numbers, hyphens or underscores.';
                (badName ? name : code).focus();
                notify('danger', error.textContent);
                return;
            }
            const next = catalog.slice();
            const original = catalog[editing]?.name;
            next[editing < 0 ? next.length : editing] = item;
            save(next, original && original !== item.name ? original : '', true);
        });

        rows.addEventListener('change', event => {
            const index = event.target.closest('tr').sectionRowIndex;
            const next = catalog.slice();
            next[index] = { ...catalog[index], active: event.target.checked };
            event.target.checked = catalog[index].active;
            save(next);
        });
        rows.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button || busy) return;
            const index = button.closest('tr').sectionRowIndex;
            if (button.matches('[data-edit]')) return openEditor(index);
            const item = catalog[index];
            const next = catalog.filter(row => row !== item);
            smartConfirm('Delete shift', 'Delete ' + item.name + '? This also removes its default roll number settings. This cannot be undone.', () => {
                if (catalog[index] === item) save(next, item.name);
            }, { confirmLabel: 'Delete' });
        });
    }

    rollSettingsRoot.querySelector('.rn-shift-template-tabs').addEventListener('click', event => {
        const tab = event.target.closest('[data-shift-template]');
        if (tab) setActiveShiftTemplate(tab.dataset.shiftTemplate);
    });

    // Token Chips Insertion at Cursor
    document.querySelectorAll('.token-chip').forEach(chip => {
        chip.addEventListener('click', function () {
            const token = this.getAttribute('data-token');
            if (!templateInput) return;

            const startPos = templateInput.selectionStart;
            const endPos = templateInput.selectionEnd;
            const currentVal = templateInput.value;

            templateInput.value = currentVal.substring(0, startPos) + token + currentVal.substring(endPos);
            templateInput.focus();
            templateInput.selectionStart = templateInput.selectionEnd = startPos + token.length;

            refreshPreview();
        });
    });

    // Preset Selection
    rollSettingsRoot.addEventListener('click', function (event) {
        const btn = event.target.closest('.preset-btn');
        if (!btn) {
            return;
        }

        event.preventDefault();
        rollSettingsRoot.querySelectorAll('.preset-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        const setValue = (element, value) => {
            if (!element || value === null || value === undefined) {
                return;
            }
            element.value = value;
            element.dispatchEvent(new Event('input', { bubbles: true }));
            element.dispatchEvent(new Event('change', { bubbles: true }));
        };

        setValue(document.getElementById('configName'), btn.dataset.name);
        setValue(templateInput, btn.dataset.template);
        setValue(seqPadding, btn.dataset.padding);
        setValue(defaultProgramCode, btn.dataset.program);
        setValue(shiftCodeMap, btn.dataset.shiftMap);
        setValue(admissionTypeCodeMap, btn.dataset.typeMap);
        setValue(classCodeMap, btn.dataset.classMap);
        setValue(oldRollTemplate, btn.dataset.oldTemplate);
        setValue(oldRollTemplateDirect, btn.dataset.oldTemplateDirect);
        setValue(document.getElementById('resetScope'), btn.dataset.scope);

        notify('info', 'Preset applied. Review it, then save.');
        refreshPreview();
    });

    // Configuration Form Save via AJAX
    function executeSaveConfig() {
        syncAdmissionTypeMap();
        syncActiveShiftTemplate();
        const btnSave = document.getElementById('btnSaveConfig');
        const btnSaveAdmissionTypes = document.getElementById('btnSaveAdmissionTypes');
        if (btnSave) {
            btnSave.disabled = true;
            btnSave.innerHTML = '<i class="ti ti-loader-2 me-1"></i> Saving...';
        }
        if (btnSaveAdmissionTypes) {
            btnSaveAdmissionTypes.disabled = true;
            btnSaveAdmissionTypes.innerHTML = '<i class="ti ti-loader-2 me-1"></i> Saving...';
        }

        const formData = new FormData(configForm);
        formData.set('format_template', getShiftTemplateMap()[testShift.options[0].value.toLowerCase()]);
        formData.append('action', 'save_config');
        formData.append('csrf_token', csrfToken);

        fetch('roll_number_settings.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams(formData).toString()
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                notify('success', data.message || 'Roll number pattern saved successfully.');
                if (data.id) {
                    const idInput = document.getElementById('configId');
                    if (idInput) idInput.value = data.id;
                }
                // Clean browser URL if query string was appended
                if (window.location.search) {
                    window.history.replaceState({}, document.title, window.location.pathname);
                }
            } else {
                notify('danger', data.message || 'Failed to save configuration.');
            }
        })
        .catch(err => {
            notify('danger', 'Network error occurred while saving.');
            console.error(err);
        })
        .finally(() => {
            if (btnSave) {
                btnSave.disabled = false;
                btnSave.innerHTML = '<i class="ti ti-device-floppy me-1"></i> Save Configuration';
            }
            if (btnSaveAdmissionTypes) {
                btnSaveAdmissionTypes.disabled = false;
                btnSaveAdmissionTypes.innerHTML = '<i class="ti ti-device-floppy"></i><span>Save Types</span>';
            }
        });
    }

    const configForm = document.getElementById('configForm');
    if (configForm) {
        configForm.addEventListener('submit', function (e) {
            e.preventDefault();
            executeSaveConfig();
        });
    }

    const btnSave = document.getElementById('btnSaveConfig');
    if (btnSave) {
        btnSave.addEventListener('click', function (e) {
            e.preventDefault();
            executeSaveConfig();
        });
    }

    const btnSaveAdmissionTypes = document.getElementById('btnSaveAdmissionTypes');
    if (btnSaveAdmissionTypes) {
        btnSaveAdmissionTypes.addEventListener('click', function (e) {
            e.preventDefault();
            executeSaveConfig();
        });
    }

    document.querySelectorAll('.rn-tech-code-input').forEach(input => {
        input.addEventListener('input', function () {
            this.value = this.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '').slice(0, 20);
        });
    });

    function bindAdmissionTypeRow(row) {
        const keyInput = row.querySelector('.rn-admission-type-key');
        const codeInput = row.querySelector('.rn-admission-type-code');
        const removeBtn = row.querySelector('.rn-remove-admission-type');

        if (keyInput) {
            keyInput.addEventListener('input', function () {
                this.value = this.value.toLowerCase().replace(/[^a-z0-9_-]/g, '').slice(0, 50);
                syncAdmissionTypeMap();
            });
        }
        if (codeInput) {
            codeInput.addEventListener('input', function () {
                this.value = this.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '').slice(0, 20);
                syncAdmissionTypeMap();
            });
        }
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                row.remove();
                syncAdmissionTypeMap();
            });
        }
    }

    document.querySelectorAll('.rn-admission-type-row').forEach(bindAdmissionTypeRow);
    const btnAddAdmissionType = document.getElementById('btnAddAdmissionType');
    if (btnAddAdmissionType) {
        btnAddAdmissionType.addEventListener('click', function () {
            const rows = document.getElementById('admissionTypeRows');
            if (!rows) return;

            const row = document.createElement('div');
            row.className = 'rn-admission-type-row';
            row.innerHTML = `
                <input type="text" class="rn-input-control rn-admission-type-key" maxlength="50" placeholder="type_key">
                <input type="text" class="rn-input-control rn-admission-type-code" maxlength="20" placeholder="R">
                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill rn-remove-admission-type" title="Remove admission type">
                    <i class="ti ti-trash"></i>
                </button>
            `;
            rows.appendChild(row);
            bindAdmissionTypeRow(row);
            const keyInput = row.querySelector('.rn-admission-type-key');
            if (keyInput) keyInput.focus();
        });
    }
    syncAdmissionTypeMap();

    const btnSaveTechnologyCodes = document.getElementById('btnSaveTechnologyCodes');
    if (btnSaveTechnologyCodes) {
        btnSaveTechnologyCodes.addEventListener('click', function () {
            const inputs = document.querySelectorAll('.rn-tech-code-input');
            const payload = new URLSearchParams();
            payload.append('action', 'save_technology_codes');
            payload.append('csrf_token', csrfToken);

            inputs.forEach(input => {
                payload.append(`technology_codes[${input.dataset.techId}]`, input.value.trim().toUpperCase());
            });

            btnSaveTechnologyCodes.disabled = true;
            btnSaveTechnologyCodes.innerHTML = '<i class="ti ti-loader-2 me-1"></i> Saving...';

            fetch('roll_number_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: payload.toString()
            })
            .then(res => res.json())
            .then(data => {
                if (!data.success) {
                    notify('danger', data.message || 'Failed to save program codes.');
                    return;
                }

                inputs.forEach(input => {
                    const code = input.value.trim().toUpperCase() || 'GEN';
                    document.querySelectorAll(`#testTech option[value="${CSS.escape(input.dataset.techId)}"], #lateralTestTech option[value="${CSS.escape(input.dataset.techId)}"]`).forEach(option => {
                        option.setAttribute('data-code', code);
                        if (option.parentElement && option.parentElement.id === 'testTech') {
                            option.textContent = option.textContent.replace(/\s*\([^)]*\)\s*$/, '') + ` (${code})`;
                        }
                    });
                });

                notify('success', data.message || 'Program short codes saved successfully.');
                refreshPreview();
            })
            .catch(err => {
                notify('danger', 'Network error occurred while saving program codes.');
                console.error(err);
            })
            .finally(() => {
                btnSaveTechnologyCodes.disabled = false;
                btnSaveTechnologyCodes.innerHTML = '<i class="ti ti-device-floppy me-1"></i><span>Save Codes</span>';
            });
        });
    }

    // Lateral entry simulation
    const btnSimulateLateral = document.getElementById('btnSimulateLateral');
    if (btnSimulateLateral) {
        btnSimulateLateral.addEventListener('click', function () {
            const lateralTech = document.getElementById('lateralTestTech');
            const lateralShift = document.getElementById('lateralTestShift');
            const lateralType = document.getElementById('lateralTestType');
            const lateralOpt = lateralTech ? lateralTech.options[lateralTech.selectedIndex] : null;
            const techCode = lateralOpt ? (lateralOpt.getAttribute('data-code') || 'GEN') : 'GEN';

            const payload = new URLSearchParams();
            payload.append('action', 'test_generate');
            payload.append('technology_id', lateralTech ? lateralTech.value : '0');
            payload.append('tech_code', techCode);
            payload.append('shift', lateralShift ? lateralShift.value : 'Morning');
            payload.append('admission_type', lateralType ? lateralType.value : 'regular');
            payload.append('class_name', document.getElementById('testClass').value);
            payload.append('section', 'A');

            fetch('roll_number_settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: payload.toString()
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const simBox = document.getElementById('lateralSimResult');
                    const rollDisplay = document.getElementById('lateralSimRollNo');
                    const oldRollDisplay = document.getElementById('lateralSimOldRoll');

                    if (simBox) {
                        simBox.classList.remove('is-hidden');
                        simBox.style.display = 'block';
                    }
                    if (rollDisplay) rollDisplay.textContent = data.roll_no;
                    if (oldRollDisplay) oldRollDisplay.textContent = data.old_roll_no;
                    notify('success', 'Admission type simulation generated.');
                } else {
                    notify('danger', data.message || 'Simulation failed.');
                }
            })
            .catch(err => {
                notify('danger', 'Simulation network error.');
                console.error(err);
            });
        });
    }

    // Reset Specific Scope Counter
    document.querySelectorAll('.btn-reset-scope').forEach(btn => {
        btn.addEventListener('click', function () {
            const configId = this.getAttribute('data-config-id');
            const scopeKey = this.getAttribute('data-scope-key');

            const doReset = () => {
                const payload = new URLSearchParams();
                payload.append('action', 'reset_sequence');
                payload.append('config_id', configId);
                payload.append('scope_key', scopeKey);
                payload.append('csrf_token', csrfToken);

                fetch('roll_number_settings.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: payload.toString()
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        notify('success', data.message || 'Counter reset successfully.');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        notify('danger', data.message || 'Failed to reset counter.');
                    }
                })
                .catch(err => {
                    notify('danger', 'Error occurred during reset.');
                    console.error(err);
                });
            };

            if (typeof smartConfirm === 'function') {
                smartConfirm(`Are you sure you want to reset sequence counter for scope "${scopeKey}"? Next admission will restart at sequence 1.`, doReset);
            } else {
                doReset();
            }
        });
    });

    // Reset All Sequence Counters
    const btnResetAll = document.getElementById('btnResetAllSequences');
    if (btnResetAll) {
        btnResetAll.addEventListener('click', function () {
            const configId = document.getElementById('configId') ? document.getElementById('configId').value : 0;

            const doResetAll = () => {
                const payload = new URLSearchParams();
                payload.append('action', 'reset_sequence');
                payload.append('config_id', configId);
                payload.append('scope_key', '');
                payload.append('csrf_token', csrfToken);

                fetch('roll_number_settings.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: payload.toString()
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        notify('success', 'All sequence counters reset.');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        notify('danger', data.message || 'Failed to reset counters.');
                    }
                })
                .catch(err => {
                    notify('danger', 'Reset all error.');
                    console.error(err);
                });
            };

            if (typeof smartConfirm === 'function') {
                smartConfirm('Are you sure you want to reset ALL sequence counters across all scopes? All categories will restart numbering at sequence 1.', doResetAll);
            } else {
                doResetAll();
            }
        });
    }

    // Initial preview load
    refreshPreview();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRollNumberSettings);
    } else {
        initRollNumberSettings();
    }
})();
