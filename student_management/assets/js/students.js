/**
 * ScholarAIMS - Students Management Client JavaScript
 * Handles filters, student cards, modals, bulk actions, and phone mask formatters.
 */

(function() {
    const supportsCheckedCardSelector = false;
    let bulkSelectionFrame = 0;
    const bulkSelectionChunkSize = 180;
    let editEmailCheckTimer = 0;
    let editEmailCheckController = null;
    let studentsResultsController = null;
    const mobileStudentLayout = window.matchMedia('(max-width: 767px)');
    const editStudentDraftPrefix = 'scholaraims:admission-details-draft:v1:';
    let editStudentDraftTimer = 0;
    let editStudentDraftDirty = false;

    function editStudentDraftKey(form) {
        const studentId = form?.elements.student_id?.value || '';
        const admissionId = form?.elements.admission_id?.value || '';
        return studentId && admissionId ? `${editStudentDraftPrefix}${studentId}:${admissionId}` : '';
    }

    function isAdmissionDraftControl(control) {
        return control?.name
            && !['action', 'csrf_token', 'student_id', 'admission_id'].includes(control.name)
            && control.type !== 'file'
            && !control.closest('.fee-plans-builder-card');
    }

    function saveEditStudentDraft(form) {
        clearTimeout(editStudentDraftTimer);
        if (!form || form.dataset.provisional !== '1' || form.dataset.draftReady !== '1' || !editStudentDraftDirty) return;
        const key = editStudentDraftKey(form);
        if (!key) return;

        const fields = {};
        form.querySelectorAll('[name]').forEach(control => {
            if (!isAdmissionDraftControl(control)) return;
            if (control.type === 'radio') {
                if (control.checked) fields[control.name] = control.value;
            } else if (control.type === 'checkbox') {
                fields[control.name] = control.checked;
            } else {
                fields[control.name] = control.value;
            }
        });

        try {
            sessionStorage.setItem(key, JSON.stringify({
                updatedAt: form.dataset.recordUpdatedAt || '',
                fields
            }));
        } catch (_) {}
    }

    function scheduleEditStudentDraft(form) {
        if (!form || form.dataset.provisional !== '1' || form.dataset.draftReady !== '1') return;
        editStudentDraftDirty = true;
        clearTimeout(editStudentDraftTimer);
        editStudentDraftTimer = window.setTimeout(() => saveEditStudentDraft(form), 250);
    }

    function clearEditStudentDraft(form) {
        clearTimeout(editStudentDraftTimer);
        const key = editStudentDraftKey(form);
        try {
            if (key) sessionStorage.removeItem(key);
        } catch (_) {}
        editStudentDraftDirty = false;
        if (form) form.dataset.draftReady = '0';
    }

    function restoreEditStudentDraft(form) {
        const key = editStudentDraftKey(form);
        if (!key) return false;

        let draft;
        try {
            draft = JSON.parse(sessionStorage.getItem(key) || 'null');
        } catch (_) {
            return false;
        }
        if (!draft?.fields) return false;
        if (draft.updatedAt && form.dataset.recordUpdatedAt && draft.updatedAt !== form.dataset.recordUpdatedAt) {
            try { sessionStorage.removeItem(key); } catch (_) {}
            return false;
        }

        const fields = draft.fields;
        const setField = (name, value) => {
            Array.from(form.elements).filter(control => control.name === name).forEach(control => {
                if (!isAdmissionDraftControl(control)) return;
                if (control.type === 'checkbox' || control.type === 'radio') {
                    control.checked = control.type === 'checkbox' ? value === true : control.value === value;
                } else {
                    control.value = value ?? '';
                }
            });
        };

        setField('department_id', fields.department_id);
        if (typeof window.filterTechByDept === 'function') window.filterTechByDept(fields.department_id || '', 'editStudentForm');
        setField('class_name', fields.class_name);
        populateEditSectionOptions(fields.class_name || '', fields.section || '');
        Object.entries(fields).forEach(([name, value]) => setField(name, value));

        syncEditSscExamPassedControl(fields.ssc_exam_passed || '');
        syncEditAcademicRecordState(fields.skip_previous_academic === true);
        updateLocationDisplay('domicile');
        if (typeof window.setEditPhone === 'function') {
            window.setEditPhone(fields.phone || '', fields.parent_phone || '');
        }
        checkEditStudentEmailAvailability();
        scheduleEditRollPreview();
        editStudentDraftDirty = true;
        if (typeof showToast === 'function') showToast('Unsaved admission details draft restored.', 'info');
        return true;
    }

    function setEditEmailAvailability(state, message) {
        const input = document.getElementById('edit_email');
        const status = document.getElementById('edit_email_availability');
        if (!input || !status) return;

        input.dataset.availability = state;
        input.classList.toggle('is-valid', state === 'available' && input.value.trim() !== '');
        input.classList.toggle('is-invalid', state === 'unavailable');
        status.className = 'form-text small ' + (
            state === 'available' ? 'text-success' :
            state === 'unavailable' ? 'text-danger' :
            state === 'checking' ? 'text-primary' : 'text-muted'
        );
        const icon = state === 'available' ? 'fa-check-circle'
            : state === 'unavailable' ? 'fa-times-circle'
            : state === 'checking' ? 'fa-spinner fa-spin'
            : 'fa-circle-info';
        status.innerHTML = `<i class="fas ${icon} me-1" aria-hidden="true"></i>${window.escapeHTML(message || '')}`;
    }

    function checkEditStudentEmailAvailability() {
        const input = document.getElementById('edit_email');
        const studentId = document.getElementById('edit_student_id')?.value || '';
        if (!input) return;

        const email = input.value.trim();
        if (editEmailCheckController) {
            editEmailCheckController.abort();
            editEmailCheckController = null;
        }
        if (email === '') {
            setEditEmailAvailability('unknown', 'Email is optional. No account setup email will be sent.');
            return;
        }
        if (!input.validity.valid) {
            setEditEmailAvailability('unavailable', 'Enter a valid email address.');
            return;
        }
        editEmailCheckController = new AbortController();
        setEditEmailAvailability('checking', 'Checking email availability...');

        const body = new FormData();
        body.append('action_fetch', 'student_email_availability');
        body.append('student_id', studentId);
        body.append('email', email);
        body.append('csrf_token', window.currentCsrfToken || '');
        const context = document.getElementById('studentsContext')?.value === 'admission' ? '?context=admission' : '';

        fetch('students.php' + context, {
            method: 'POST',
            body,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: editEmailCheckController.signal
        })
        .then(response => response.json())
        .then(data => {
            setEditEmailAvailability(data.available ? 'available' : 'unavailable', data.message || (data.available ? 'Email is available.' : 'Email is already in use.'));
        })
        .catch(error => {
            if (error.name !== 'AbortError') {
                setEditEmailAvailability('unknown', 'Could not check now. Saving will verify it again.');
            }
        });
    }

    // Utility: HTML Escaping
    window.escapeHTML = (str) => {
        if (!str) return "";
        return String(str).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    };

    window.setStudentLayout = function() {
        const selectedLayout = mobileStudentLayout.matches ? 'card' : 'list';
        const grid = document.getElementById('studentsGrid');
        const wrap = document.getElementById('studentResultsWrap');
        const pageWrap = document.querySelector('.students-page-wrap');
        if (grid) {
            grid.dataset.layout = selectedLayout;
            grid.classList.toggle('student-list-view', selectedLayout === 'list');
        }
        if (wrap) wrap.classList.toggle('is-list-view', selectedLayout === 'list');
        if (pageWrap) pageWrap.classList.toggle('students-list-active', selectedLayout === 'list');
        const header = document.getElementById('studentsListHeader');
        if (header) header.setAttribute('aria-hidden', selectedLayout === 'list' ? 'false' : 'true');
    };

    function bindPercentageAutoCalc(obtainedId, totalId, targetId) {
        const obtained = document.getElementById(obtainedId);
        const total = document.getElementById(totalId);
        const target = document.getElementById(targetId);
        if (!obtained || !total || !target || target.dataset.percentCalcBound === '1') return;
        target.dataset.percentCalcBound = '1';

        const update = function() {
            const obtainedValue = Number(obtained.value);
            const totalValue = Number(total.value);
            if (!Number.isFinite(obtainedValue) || !Number.isFinite(totalValue) || totalValue <= 0) return;
            target.value = ((obtainedValue / totalValue) * 100).toFixed(2).replace(/\.?0+$/, '');
        };

        obtained.addEventListener('input', update);
        total.addEventListener('input', update);
        update();
    }

    bindPercentageAutoCalc('edit_ssc_marks_obtained', 'edit_ssc_total_marks', 'edit_ssc_grade');

    function syncEditSscExamPassedControl(value) {
        const allowedValues = ['SSC/KHI', 'TSC', 'Ziauddin Board', 'Federal Board', 'O Level', 'Aga Khan Board'];
        const target = document.getElementById('edit_ssc_exam_passed');
        const choice = document.getElementById('edit_ssc_exam_passed_choice');
        const other = document.getElementById('edit_ssc_exam_passed_other');
        if (!target || !choice) return;
        if (value !== undefined) target.value = value || '';
        const currentValue = (target.value || '').trim();
        const useOther = currentValue !== '' && !allowedValues.includes(currentValue);
        choice.value = useOther ? 'Other' : currentValue;
        if (other) {
            other.value = useOther ? currentValue : '';
            other.classList.toggle('d-none', choice.value !== 'Other');
            other.disabled = choice.disabled || choice.value !== 'Other';
        }
        target.value = choice.value === 'Other' ? (other?.value || '').trim() : choice.value;
    }

    document.getElementById('edit_ssc_exam_passed_choice')?.addEventListener('change', function() {
        const other = document.getElementById('edit_ssc_exam_passed_other');
        const target = document.getElementById('edit_ssc_exam_passed');
        const useOther = this.value === 'Other';
        if (other) {
            other.value = useOther ? other.value : '';
            other.classList.toggle('d-none', !useOther);
            other.disabled = !useOther;
            if (useOther) other.focus();
        }
        if (target) target.value = useOther ? (other?.value || '').trim() : this.value;
    });
    document.getElementById('edit_ssc_exam_passed_other')?.addEventListener('input', function() {
        const target = document.getElementById('edit_ssc_exam_passed');
        if (target) target.value = this.value.trim();
    });

    let studentLocationData = {
        "Sindh": {
            "Karachi Central": ["Liaquatabad", "North Nazimabad", "Nazimabad", "Gulberg", "New Karachi"],
            "Karachi East": ["Gulshan-e-Iqbal", "Gulzar-e-Hijri", "Ferozabad", "Jamshed Quarters"],
            "Karachi South": ["Saddar", "Aram Bagh", "Civil Lines", "Lyari", "Garden"],
            "Karachi West": ["Manghopir", "Orangi Town", "Mominabad"],
            "Korangi": ["Korangi", "Landhi", "Model Colony", "Shah Faisal Town"],
            "Malir": ["Airport", "Bin Qasim", "Ibrahim Hyderi", "Murad Memon", "Gadap", "Shah Mureed"],
            "Keamari": ["Baldia", "Harbour", "Mauripur"],
            "Hyderabad": ["Hyderabad City", "Hyderabad Latifabad", "Hyderabad Qasimabad", "Hyderabad Rural"],
            "Dadu": ["Dadu", "Johi", "Khairpur Nathan Shah", "Mehar"],
            "Sukkur": ["Sukkur City", "New Sukkur", "Rohri", "Pano Aqil", "Salehpat"],
            "Larkana": ["Larkana", "Ratodero", "Dokri", "Bakrani"]
        },
        "Punjab": {
            "Lahore": ["Lahore City", "Shalimar", "Model Town", "Raiwind", "Cantonment"],
            "Faisalabad": ["Faisalabad City", "Faisalabad Sadar", "Chak Jhumra", "Jaranwala", "Sammundri", "Tandlianwala"],
            "Rawalpindi": ["Rawalpindi", "Gujar Khan", "Kahuta", "Kotli Sattian", "Taxila", "Kallar Syedan"]
        },
        "Balochistan": {
            "Quetta": ["Cantt", "Satellite Town", "Sariab Road", "Hazara Town"],
            "Gwadar": ["Gwadar City", "Pasni", "Ormara"],
            "Khuzdar": ["Khuzdar City", "Wadh", "Zehri"]
        },
        "Khyber Pakhtunkhwa": {
            "Peshawar": ["University Town", "Hayatabad", "Cantt", "Saddar"],
            "Mardan": ["Mardan City", "Takht-i-Bahi"],
            "Abbottabad": ["Abbottabad City", "Havelian"],
            "Swat": ["Mingora", "Kabal", "Matta"]
        },
        "Islamabad Capital Territory": {
            "Islamabad": ["G-6", "G-7", "G-8", "G-9", "G-10", "F-6", "F-7", "F-8", "F-10", "I-8", "I-9", "I-10"]
        },
        "Gilgit-Baltistan": {
            "Gilgit": ["Gilgit City", "Danyore"],
            "Skardu": ["Skardu City", "Shigar"],
            "Hunza": ["Aliabad", "Karimabad"]
        },
        "Azad Jammu and Kashmir": {
            "Muzaffarabad": ["Muzaffarabad City", "Patika"],
            "Mirpur": ["Mirpur City", "Dadyal"],
            "Kotli": ["Kotli City", "Sehnsa"]
        }
    };
    function normalizeStudentLocationTree(tree) {
        const normalized = {};
        const karachiDistricts = new Set(['Karachi Central', 'Karachi East', 'Karachi South', 'Karachi West', 'Keamari', 'Korangi', 'Malir']);
        Object.entries(tree || {}).forEach(([province, cities]) => {
            normalized[province] = normalized[province] || {};
            Object.entries(cities || {}).forEach(([cityOrDistrict, districtsOrAreas]) => {
                if (!Array.isArray(districtsOrAreas)) {
                    normalized[province][cityOrDistrict] = districtsOrAreas;
                } else if (province === 'Sindh' && karachiDistricts.has(cityOrDistrict)) {
                    normalized[province].Karachi = normalized[province].Karachi || {};
                    normalized[province].Karachi[cityOrDistrict] = districtsOrAreas;
                } else {
                    normalized[province][cityOrDistrict] = { '': districtsOrAreas };
                }
            });
        });
        return normalized;
    }
    studentLocationData = normalizeStudentLocationTree(studentLocationData);
    let studentLocationDataLoaded = false;

    function loadStudentLocationData() {
        if (studentLocationDataLoaded || !document.querySelector('.js-location-picker')) {
            return Promise.resolve(studentLocationData);
        }
        studentLocationDataLoaded = true;
        const dataUrl = typeof window.getAjaxTargetUrl === 'function'
            ? window.getAjaxTargetUrl('student_locations.php?action=data')
            : 'student_locations.php?action=data';
        return fetch(dataUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(res => res.ok ? res.json() : null)
            .then(data => {
                if (data && data.status === 'success' && data.locations && Object.keys(data.locations).length) {
                    studentLocationData = normalizeStudentLocationTree(data.locations);
                }
                return studentLocationData;
            })
            .catch(() => studentLocationData);
    }

    function clearStudentLocation(group) {
        const inputs = getLocationInputs(group);
        if (inputs.province) {
            inputs.province.value = '';
            inputs.province.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (inputs.city) {
            inputs.city.value = '';
            inputs.city.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (inputs.district) {
            inputs.district.value = '';
            inputs.district.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (inputs.area) {
            inputs.area.value = '';
            inputs.area.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (inputs.display) {
            inputs.display.value = '';
            inputs.display.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const clearBtn = inputs.display?.parentElement?.querySelector('.location-picker-clear-btn');
        if (clearBtn) {
            clearBtn.classList.add('d-none');
        }
    }

    function initStudentLocationPicker() {
        const fields = document.querySelectorAll('.js-location-picker:not([data-location-ready="1"])');
        if (!fields.length) return;
        ensureStudentLocationModal();
        fields.forEach(input => {
            input.dataset.locationReady = '1';
            input.addEventListener('click', () => openStudentLocationPicker(input.dataset.locationGroup || 'domicile'));
            const wrap = document.createElement('div');
            wrap.className = 'location-picker-wrap';
            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(input);

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'location-picker-clear-btn' + (input.value.trim() ? '' : ' d-none');
            clearBtn.innerHTML = '<i class="fas fa-times"></i>';
            clearBtn.title = 'Clear location';
            clearBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                clearStudentLocation(input.dataset.locationGroup || 'domicile');
            });
            wrap.appendChild(clearBtn);

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'location-picker-btn';
            btn.innerHTML = '<i class="fas fa-map-marker-alt"></i>';
            btn.title = 'Select location';
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                openStudentLocationPicker(input.dataset.locationGroup || 'domicile');
            });
            wrap.appendChild(btn);

            input.addEventListener('input', () => {
                clearBtn.classList.toggle('d-none', !input.value.trim());
            });
        });
    }

    function ensureStudentLocationModal() {
        if (document.getElementById('studentLocationPickerModal')) return;
        document.body.insertAdjacentHTML('beforeend', `
            <div class="modal fade" id="studentLocationPickerModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-xl">
                    <div class="modal-content location-picker-modal">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title mb-1">Select Student Location</h5>
                                <div class="text-muted small">Step 1: Province / State, Step 2: City, then optionally select District and Area / Town.</div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="location-picker-current mb-3" id="studentLocationCurrent"></div>
                            <div class="row g-3">
                                <div class="col-12 col-md-6 col-xl-3">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">Province / State</div>
                                        <div id="studentLocationProvinces" class="location-picker-options"></div>
                                    </div>
                                </div>
                                <div class="col-12 col-md-6 col-xl-3">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">City</div>
                                        <div id="studentLocationCities" class="location-picker-options"></div>
                                    </div>
                                </div>
                                <div class="col-12 col-md-6 col-xl-3">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">District</div>
                                        <div id="studentLocationDistricts" class="location-picker-options"></div>
                                    </div>
                                </div>
                                <div class="col-12 col-md-6 col-xl-3">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">Area / Town</div>
                                        <div id="studentLocationAreas" class="location-picker-options"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="location-picker-manual mt-3">
                                <div class="location-picker-panel-title border-0 bg-transparent px-0 pt-0">Manual entry if missing from list</div>
                                <div class="row g-2">
                                    <div class="col-12 col-md-6 col-xl-3">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualProvince" placeholder="Province / State">
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-3">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualCity" placeholder="City">
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-3">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualDistrict" placeholder="District (optional)">
                                    </div>
                                    <div class="col-12 col-md-6 col-xl-3">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualArea" placeholder="Area / Town (optional)">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer justify-content-between">
                            <button type="button" class="btn btn-outline-secondary rounded-pill" id="studentLocationClear">Clear</button>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary rounded-pill px-4" id="studentLocationApply">Apply Location</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `);
    }

    let activeLocationGroup = 'domicile';
    let selectedLocation = { province: '', city: '', district: '', area: '' };

    function getLocationInputs(group) {
        const grp = group || 'domicile';
        const maps = {
            domicile: { province: 'domicile_province', city: 'domicile_city', district: 'domicile_district', area: 'domicile_town' },
            residential: { province: 'residential_province', city: 'residential_city', district: null, area: 'residential_area' }
        };
        const map = maps[grp] || {
            province: `${grp}_province`,
            city: `${grp}_city`,
            district: `${grp}_district`,
            area: `${grp}_town`
        };
        return {
            province: document.querySelector(`[name="${map.province}"]`),
            city: map.city ? document.querySelector(`[name="${map.city}"]`) : null,
            district: map.district ? document.querySelector(`[name="${map.district}"]`) : null,
            area: document.querySelector(`[name="${map.area}"]`),
            display: document.querySelector(`.js-location-picker[data-location-group="${grp}"]`)
        };
    }

    function formatStudentLocation(location) {
        return [location.province, location.city, location.district, location.area].filter(Boolean).join(' / ');
    }

    function updateLocationDisplay(group) {
        const inputs = getLocationInputs(group);
        if (!inputs.display) return;
        const val = formatStudentLocation({
            province: inputs.province?.value || '',
            city: inputs.city?.value || '',
            district: inputs.district?.value || '',
            area: inputs.area?.value || ''
        });
        inputs.display.value = val;
        inputs.display.dispatchEvent(new Event('change', { bubbles: true }));
        const clearBtn = inputs.display.parentElement?.querySelector('.location-picker-clear-btn');
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', !val);
        }
    }

    function openStudentLocationPicker(group) {
        activeLocationGroup = group || 'domicile';
        const inputs = getLocationInputs(activeLocationGroup);
        selectedLocation = {
            province: inputs.province?.value || '',
            city: inputs.city?.value || '',
            district: inputs.district?.value || '',
            area: inputs.area?.value || ''
        };
        renderStudentLocationPicker();
        syncStudentLocationManualInputs();
        const modalEl = document.getElementById('studentLocationPickerModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        setTimeout(() => {
            const backdrops = document.querySelectorAll('.modal-backdrop');
            const topBackdrop = backdrops[backdrops.length - 1];
            if (topBackdrop) topBackdrop.classList.add('location-picker-backdrop');
        }, 0);
        loadStudentLocationData().then(renderStudentLocationPicker);
    }

    function optionButton(label, type, active) {
        return `<button type="button" class="location-picker-option${active ? ' active' : ''}" data-location-type="${type}" data-location-value="${window.escapeHTML(label)}">${window.escapeHTML(label)}</button>`;
    }

    function renderStudentLocationPicker() {
        const provincesEl = document.getElementById('studentLocationProvinces');
        const citiesEl = document.getElementById('studentLocationCities');
        const districtsEl = document.getElementById('studentLocationDistricts');
        const areasEl = document.getElementById('studentLocationAreas');
        const currentEl = document.getElementById('studentLocationCurrent');
        if (!provincesEl || !citiesEl || !districtsEl || !areasEl || !currentEl) return;

        const provinceNames = Object.keys(studentLocationData);
        const cityNames = selectedLocation.province ? Object.keys(studentLocationData[selectedLocation.province] || {}) : [];
        const districtMap = selectedLocation.province && selectedLocation.city
            ? (studentLocationData[selectedLocation.province]?.[selectedLocation.city] || {})
            : {};
        const districtNames = Object.keys(districtMap).filter(Boolean);
        const areaNames = selectedLocation.city
            ? (districtMap[selectedLocation.district || ''] || [])
            : [];

        provincesEl.innerHTML = provinceNames.map(name => optionButton(name, 'province', name === selectedLocation.province)).join('');
        citiesEl.innerHTML = cityNames.length
            ? cityNames.map(name => optionButton(name, 'city', name === selectedLocation.city)).join('')
            : '<div class="location-picker-empty">Select province first.</div>';
        districtsEl.innerHTML = districtNames.length
            ? districtNames.map(name => optionButton(name, 'district', name === selectedLocation.district)).join('')
            : `<div class="location-picker-empty">${selectedLocation.city ? 'No district required for this city.' : 'Select city first.'}</div>`;
        areasEl.innerHTML = areaNames.length
            ? areaNames.map(name => optionButton(name, 'area', name === selectedLocation.area)).join('')
            : `<div class="location-picker-empty">${districtNames.length && !selectedLocation.district ? 'Select district first.' : (selectedLocation.city ? 'Area / Town is optional.' : 'Select city first.')}</div>`;

        currentEl.innerHTML = `
            <span>${activeLocationGroup === 'residential' ? 'Residential' : 'Domicile'}</span>
            <strong>${window.escapeHTML(formatStudentLocation(selectedLocation) || 'Nothing selected')}</strong>
        `;
        syncStudentLocationManualInputs(false);
    }

    function syncStudentLocationManualInputs(overwriteFocused = true) {
        const fields = {
            province: document.getElementById('studentLocationManualProvince'),
            city: document.getElementById('studentLocationManualCity'),
            district: document.getElementById('studentLocationManualDistrict'),
            area: document.getElementById('studentLocationManualArea')
        };
        Object.keys(fields).forEach(key => {
            const field = fields[key];
            if (!field || (!overwriteFocused && document.activeElement === field)) return;
            field.value = selectedLocation[key] || '';
        });
    }

    function readStudentLocationManualInputs() {
        selectedLocation = {
            province: (document.getElementById('studentLocationManualProvince')?.value || '').trim(),
            city: (document.getElementById('studentLocationManualCity')?.value || '').trim(),
            district: (document.getElementById('studentLocationManualDistrict')?.value || '').trim(),
            area: (document.getElementById('studentLocationManualArea')?.value || '').trim()
        };
    }

    if (!window.studentsLocationHandlersBound) {
        window.studentsLocationHandlersBound = true;
        document.addEventListener('click', function(event) {
            const option = event.target.closest('.location-picker-option');
            if (option) {
                const type = option.dataset.locationType;
                const value = option.dataset.locationValue || '';
                if (type === 'province') {
                    selectedLocation = { province: value, city: '', district: '', area: '' };
                } else if (type === 'city') {
                    selectedLocation.city = value;
                    selectedLocation.district = '';
                    selectedLocation.area = '';
                } else if (type === 'district') {
                    selectedLocation.district = value;
                    selectedLocation.area = '';
                } else if (type === 'area') {
                    selectedLocation.area = value;
                }
                renderStudentLocationPicker();
                syncStudentLocationManualInputs();
                return;
            }

            if (event.target.closest('#studentLocationApply')) {
                readStudentLocationManualInputs();
                const inputs = getLocationInputs(activeLocationGroup);
                if (inputs.province) {
                    inputs.province.value = selectedLocation.province;
                    inputs.province.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (inputs.city) {
                    inputs.city.value = selectedLocation.city;
                    inputs.city.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (inputs.district) {
                    inputs.district.value = selectedLocation.district;
                    inputs.district.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (inputs.area) {
                    inputs.area.value = selectedLocation.area;
                    inputs.area.dispatchEvent(new Event('change', { bubbles: true }));
                }
                updateLocationDisplay(activeLocationGroup);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('studentLocationPickerModal')).hide();
                return;
            }

            if (event.target.closest('#studentLocationClear')) {
                selectedLocation = { province: '', city: '', district: '', area: '' };
                renderStudentLocationPicker();
                syncStudentLocationManualInputs();
            }
        });
    }

    initStudentLocationPicker();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initStudentLocationPicker();
            loadStudentLocationData();
        }, { once: true });
    } else {
        loadStudentLocationData();
    }

    function syncEditAcademicRecordState(isPending) {
        const statusInput = document.getElementById('edit_previous_academic_record_status');
        const note = document.getElementById('edit_academic_record_pending_note');
        const badge = document.getElementById('edit_academic_record_status_badge');
        const wrap = document.getElementById('edit_academic_record_fields_wrap');
        const overlay = document.getElementById('edit_academic_record_overlay');
        const fields = document.getElementById('edit_academic_record_fields')?.querySelectorAll('input, select');

        if (statusInput) statusInput.value = isPending ? 'pending' : 'complete';
        if (note) note.style.display = isPending ? '' : 'none';
        if (badge) badge.classList.toggle('d-none', !isPending);
        if (wrap) wrap.classList.toggle('is-skipped', isPending);
        if (overlay) overlay.classList.toggle('d-none', !isPending);
        if (fields) {
            fields.forEach(el => {
                el.disabled = isPending;
                if (isPending) el.classList.remove('is-invalid');
            });
        }
    }

    function getEditAcademicRecordSnapshot() {
        const values = {};
        [
            'ssc_exam_passed', 'ssc_board', 'ssc_roll_no', 'ssc_passing_year',
            'ssc_marks_obtained', 'ssc_total_marks', 'ssc_grade', 'ssc_letter_grade'
        ].forEach(function(field) {
            values[field] = (document.getElementById('edit_' + field)?.value || '').trim();
        });
        values.status = document.getElementById('edit_skip_previous_academic')?.checked ? 'pending' : 'complete';
        return JSON.stringify(values);
    }

    if (!window.studentsAcademicRecordHandlersBound) {
        window.studentsAcademicRecordHandlersBound = true;
        document.addEventListener('change', function(e) {
            if (e.target && e.target.id === 'edit_skip_previous_academic') {
                syncEditAcademicRecordState(e.target.checked);
            }
        });
        document.addEventListener('click', function(e) {
            if (e.target && e.target.closest('#edit_academic_record_overlay')) {
                document.getElementById('edit_skip_previous_academic')?.focus();
            }
        });
    }

    // Edit Modal Logic
    function populateEditSectionOptions(className, selectedSection = '') {
        const sectionSelect = document.getElementById('edit_section');
        if (!sectionSelect) return;

        const sections = window.scholarStudentClassSections?.[className] || [];
        sectionSelect.innerHTML = '<option value="">-- Select Section --</option>';
        sections.forEach(function(section) {
            const option = document.createElement('option');
            option.value = section;
            option.textContent = 'Section ' + section;
            sectionSelect.appendChild(option);
        });
        sectionSelect.value = sections.includes(selectedSection) ? selectedSection : '';
    }

    let editRollPreviewTimer = null;
    function setEditRollHint(message, isError = false) {
        const hint = document.getElementById('edit_roll_number_hint');
        if (!hint) return;
        hint.textContent = message;
        hint.classList.toggle('text-danger', isError);
        hint.classList.toggle('text-muted', !isError);
    }

    function previewEditRollNumber() {
        const form = document.getElementById('editStudentForm');
        const rollInput = document.getElementById('edit_roll_no');
        if (!form || !rollInput || form.dataset.provisional !== '1') return;

        const placement = {
            admission_form_no: document.getElementById('edit_admission_form_no')?.value.trim() || '',
            session_id: document.getElementById('edit_session_id')?.value || '',
            technology_id: document.getElementById('edit_technology_id')?.value || document.getElementById('edit_technology_id_hidden')?.value || '',
            class_name: document.getElementById('edit_class_name')?.value.trim() || '',
            section: document.getElementById('edit_section')?.value || '',
            shift: document.getElementById('edit_shift')?.value || '',
        };
        const original = JSON.parse(form.dataset.originalPlacement || '{}');
        const changed = Object.keys(placement).some(key => placement[key] !== (original[key] || ''));
        if (!changed) {
            rollInput.value = form.dataset.originalRoll || '';
            setEditRollHint('Current official roll number. Placement changes generate a new number; code-only corrections use Admission Lifecycle > Change Roll No.');
            return;
        }
        if (Object.values(placement).some(value => !value)) {
            rollInput.value = '';
            setEditRollHint('Complete Form No, Session, Program, Class, Section, and Shift to generate the roll number.');
            return;
        }

        const fd = new FormData();
        fd.append('action_fetch', 'preview_roll_number');
        fd.append('csrf_token', window.currentCsrfToken || '');
        Object.entries(placement).forEach(([key, value]) => fd.append(key, value));
        fd.append('admission_type', form.dataset.admissionType || 'regular');
        setEditRollHint('Generating roll number from the updated placement...');
        fetch('students.php?context=admission', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Unable to generate roll number.');
            rollInput.value = data.roll_no || '';
            setEditRollHint('Preview generated from Roll Number & Shift. The final number is reserved when you save.');
        })
        .catch(error => {
            rollInput.value = '';
            setEditRollHint(error.message || 'Unable to generate roll number.', true);
        });
    }

    function scheduleEditRollPreview() {
        clearTimeout(editRollPreviewTimer);
        editRollPreviewTimer = setTimeout(previewEditRollNumber, 200);
    }

    document.addEventListener('input', function(event) {
        if (event.target?.id === 'edit_class_name') {
            populateEditSectionOptions(event.target.value.trim());
            scheduleEditRollPreview();
        }
    });

    window.editStudent = async function(btn) {
        window.currentEditStudentButton = btn;
        const openingForm = document.getElementById('editStudentForm');
        if (openingForm) openingForm.dataset.draftReady = '0';
        clearTimeout(editStudentDraftTimer);
        editStudentDraftDirty = false;
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading...';
        const modalEl = document.getElementById('editStudentModal');
        const modalBody = modalEl?.querySelector('.modal-body');
        const editModal = modalEl ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
        if (editModal) editModal.show();
        if (modalEl && modalEl.dataset.profileLoaderCleanupBound !== '1') {
            modalEl.dataset.profileLoaderCleanupBound = '1';
            modalEl.addEventListener('hidden.bs.modal', function () {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
            });
        }
        if (modalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showStudentProfile(modalBody);
        else if (modalBody && window.SASkeleton) window.SASkeleton.show(modalBody, 'form', 'Loading student profile');
        let data;
        try {
            const formData = new FormData();
            formData.append('csrf_token', window.currentCsrfToken || '');
            formData.append('action_fetch', 'student_editor_data');
            formData.append('student_id', btn.dataset.id || '');
            formData.append('admission_id', btn.dataset.admissionId || '');
            const studentsContext = document.getElementById('studentsContext')?.value || 'academic';
            const context = studentsContext === 'academic' ? '' : `?context=${encodeURIComponent(studentsContext)}`;
            const response = await fetch('students.php' + context, { method: 'POST', body: formData, credentials: 'same-origin' });
            const payload = await response.json();
            if (!response.ok || payload.status !== 'success' || !payload.student) {
                throw new Error(payload.message || 'Unable to load the student record.');
            }
            const student = payload.student;
            data = Object.assign({}, student, {
                id: String(student.id || ''),
                admissionId: String(student.admission_id || ''),
                provisional: ['pending_payment', 'pending_confirmation'].includes(String(student.status || '')) ? '1' : '0',
                roll: student.roll_no || '',
                father: student.father_name || '',
                class: student.admission_class_name || student.class_name || '',
                section: student.admission_section || student.section || '',
                shift: student.admission_shift || student.shift || 'Morning',
                admissionType: student.admission_type_name || student.admission_type || 'regular',
                session_id: student.admission_session_id || student.session_id || '',
                technology: student.admission_technology_id || student.technology_id || '',
                department: student.department_id || '',
                image: student.student_image || 'placeholder.png',
                plan: student.fee_plan_id || '',
                concession: student.concession_type || 'None'
            });
        } catch (error) {
            if (modalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
            else if (modalBody && window.SASkeleton) window.SASkeleton.hide(modalBody);
            if (editModal) editModal.hide();
            if (typeof showToast === 'function') showToast(error.message || 'Unable to load the student record.', 'error');
            return;
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
        const isProvisional = data.provisional === '1';
        const editForm = document.getElementById('editStudentForm');
        if (editForm) {
            editForm.dataset.provisional = isProvisional ? '1' : '0';
            editForm.dataset.admissionType = data.admissionType || 'regular';
            editForm.dataset.originalRoll = data.roll || '';
            editForm.dataset.recordUpdatedAt = data.updated_at || '';
        }
        const modalTitle = document.getElementById('editStudentModalTitle');
        if (modalTitle) {
            modalTitle.innerHTML = window.studentProfileReadOnly
                ? '<i class="fas fa-eye me-2 text-primary"></i>Student Details'
                : isProvisional
                ? '<i class="fas fa-clipboard-check me-2 text-primary"></i>Complete Admission Details'
                : '<i class="fas fa-user-edit me-2 text-primary"></i>Edit Student';
        }
        const modalSubmit = document.getElementById('editStudentSubmitButton');
        if (modalSubmit) modalSubmit.textContent = isProvisional ? 'Save Admission Details' : 'Update Student';
        const feePlansSection = document.getElementById('editStudentFeePlansSection');
        if (feePlansSection) feePlansSection.classList.toggle('d-none', isProvisional);
        const rollInput = document.getElementById('edit_roll_no');
        if (rollInput) rollInput.readOnly = isProvisional || rollInput.dataset.baseReadonly === '1';
        document.getElementById('edit_student_id').value = data.id;
        document.getElementById('edit_admission_id').value = data.admissionId || '';
        document.getElementById('edit_roll_no').value = data.roll;
        document.getElementById('edit_name').value = data.name;
        document.getElementById('edit_father_name').value = data.father;
        document.getElementById('edit_father_cnic').value = data.father_cnic || '';
        document.getElementById('edit_father_profession').value = data.father_profession || '';
        document.getElementById('edit_email').value = data.email;
        if (!window.studentProfileReadOnly) checkEditStudentEmailAvailability();
        document.getElementById('edit_phone').value = data.phone;
        document.getElementById('edit_parent_phone').value = data.parent_phone;
        document.getElementById('edit_parent_email').value = data.parent_email || '';
        document.getElementById('edit_gender').value = data.gender;
        document.getElementById('edit_dob').value = data.dob;
        document.getElementById('edit_address').value = data.address;
        if (document.getElementById('edit_nationality')) document.getElementById('edit_nationality').value = data.nationality || '';
        if (document.getElementById('edit_place_of_birth')) document.getElementById('edit_place_of_birth').value = data.place_of_birth || '';
        if (document.getElementById('edit_permanent_address')) document.getElementById('edit_permanent_address').value = data.permanent_address || '';
        if (document.getElementById('edit_domicile_province')) document.getElementById('edit_domicile_province').value = data.domicile_province || '';
        if (document.getElementById('edit_domicile_city')) document.getElementById('edit_domicile_city').value = data.domicile_city || '';
        if (document.getElementById('edit_domicile_district')) document.getElementById('edit_domicile_district').value = data.domicile_district || '';
        if (document.getElementById('edit_domicile_town')) document.getElementById('edit_domicile_town').value = data.domicile_town || '';
        updateLocationDisplay('domicile');
        document.getElementById('edit_cnic').value = data.cnic;
        document.getElementById('edit_religion').value = data.religion || '';
        if (document.getElementById('edit_admission_form_no')) document.getElementById('edit_admission_form_no').value = data.admission_form_no || '';
        if (document.getElementById('edit_admission_remarks')) document.getElementById('edit_admission_remarks').value = data.admission_remarks || '';
        if (document.getElementById('edit_session_id')) document.getElementById('edit_session_id').value = data.session_id || '';
        document.getElementById('edit_class_name').value = data.class;
        populateEditSectionOptions(data.class || '', data.section || '');
        if (document.getElementById('edit_shift')) document.getElementById('edit_shift').value = data.shift || 'Morning';
        document.getElementById('edit_department_id').value = data.department;
        window.filterTechByDept(data.department, 'editStudentForm');
        document.getElementById('edit_technology_id').value = data.technology;
        if (editForm) {
            editForm.dataset.originalPlacement = JSON.stringify({
                admission_form_no: data.admission_form_no || '',
                session_id: data.session_id || '',
                technology_id: data.technology || '',
                class_name: data.class || '',
                section: data.section || '',
                shift: data.shift || 'Morning',
            });

            const placementLocked = !isProvisional && String(data.status || 'active').toLowerCase() === 'active';
            editForm.querySelectorAll('[data-placement-shadow="1"]').forEach(function (input) { input.remove(); });
            ['edit_session_id', 'edit_department_id', 'edit_technology_id', 'edit_class_name', 'edit_section', 'edit_shift'].forEach(function (id) {
                const control = document.getElementById(id);
                if (!control) return;
                if (control.dataset.baseDisabled === undefined) control.dataset.baseDisabled = control.disabled ? '1' : '0';
                if (control.dataset.baseReadonly === undefined) control.dataset.baseReadonly = control.readOnly ? '1' : '0';
                if (control.tagName === 'SELECT') {
                    control.disabled = placementLocked || control.dataset.baseDisabled === '1';
                    if (placementLocked && control.name && !editForm.querySelector('input[type="hidden"][name="' + control.name + '"]:not([data-placement-shadow])')) {
                        const shadow = document.createElement('input');
                        shadow.type = 'hidden';
                        shadow.name = control.name;
                        shadow.value = control.value;
                        shadow.dataset.placementShadow = '1';
                        editForm.appendChild(shadow);
                    }
                } else {
                    control.readOnly = placementLocked || control.dataset.baseReadonly === '1';
                }
            });
            const lifecycleNotice = document.getElementById('editPlacementLifecycleNotice');
            if (lifecycleNotice) lifecycleNotice.classList.toggle('d-none', !placementLocked);
        }
        setEditRollHint(isProvisional
            ? 'Current official roll number. Placement changes generate a new number; code-only corrections use Admission Lifecycle > Change Roll No.'
            : 'Roll number changes are managed by the admission lifecycle.');
        if (document.getElementById('edit_enrollment_date')) document.getElementById('edit_enrollment_date').value = data.enrollment_date || '';
        const feePlanInput = document.getElementById('edit_fee_plan_id');
        if (feePlanInput) feePlanInput.value = data.plan;
        if (document.getElementById('edit_concession_type_display')) document.getElementById('edit_concession_type_display').value = data.concession || 'None';
        [
            'ssc_exam_passed',
            'ssc_board',
            'ssc_roll_no',
            'ssc_passing_year',
            'ssc_marks_obtained',
            'ssc_total_marks',
            'ssc_grade',
            'ssc_letter_grade'
        ].forEach(function(field) {
            const input = document.getElementById('edit_' + field);
            if (input) input.value = data[field] || '';
        });
        syncEditSscExamPassedControl(data.ssc_exam_passed || '');
        [
            'docs_provisional_certificate',
            'docs_marks_sheet',
            'docs_photographs',
            'docs_cnic_bform',
            'docs_migration_certificate'
        ].forEach(function(field) {
            const input = document.getElementById('edit_' + field);
            if (input) input.checked = Number(data[field]) === 1;
        });

        const isAcadPending = (data.previous_academic_record_status === 'pending');
        const editSkipAcadCheck = document.getElementById('edit_skip_previous_academic');
        if (editSkipAcadCheck) {
            editSkipAcadCheck.checked = isAcadPending;
        }
        syncEditAcademicRecordState(isAcadPending);
        editForm.dataset.academicRecordInitial = getEditAcademicRecordSnapshot();

        document.getElementById('edit_created_at').value = data.created_at || '';
        document.getElementById('edit_updated_at').value = data.updated_at || '';

        // Sync hidden inputs for restricted roles
        const hiddenDept = document.getElementById('edit_department_id_hidden');
        const hiddenTech = document.getElementById('edit_technology_id_hidden');
        if (hiddenDept) hiddenDept.value = data.department;
        if (hiddenTech) hiddenTech.value = data.technology;
        
        // Set Image Preview
        const editPreview = document.getElementById('edit_img_preview');
        const editImageInput = document.getElementById('edit_image_input');
        if (editImageInput) editImageInput.value = '';
        const studentImg = data.image;
        if (studentImg && studentImg !== 'placeholder.png') {
            editPreview.src = '../api/view_attachment.php?file=' + encodeURIComponent(studentImg);
        } else {
            editPreview.src = 'assets/img/user-placeholder.png';
        }

        if (editForm && window.studentProfileReadOnly) {
            editForm.querySelectorAll('input, select, textarea, button').forEach(function(control) {
                if (control.id !== 'btnPreviewEditStudentPhoto') control.disabled = true;
            });
        }
        if (modalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
        else if (modalBody && window.SASkeleton) window.SASkeleton.hide(modalBody);
        
        // Initialize/Update intl-tel-input flags and values
        if (typeof window.setEditPhone === 'function') {
            window.setEditPhone(data.phone, data.parent_phone);
        }

        // Live FoxPro Concession Preview
        if (typeof window.updateEditConcessionPreview === 'function') {
            window.updateEditConcessionPreview();
        }

        if (editForm) {
            if (isProvisional && !window.studentProfileReadOnly) restoreEditStudentDraft(editForm);
            editForm.dataset.draftReady = '1';
        }

        // Multiple Fee Plans for Edit Modal
        if (!isProvisional && typeof window.loadEditFeePlans === 'function') {
            window.loadEditFeePlans(data.id, data.plan);
        }
    };

    // Multiple Fee Plans for Edit Modal
    window.loadEditFeePlans = function(studentId, defaultPlanId) {
        const container = document.getElementById('editFeePlansRowsContainer');
        const emptyNotice = document.getElementById('editFeePlansEmptyNotice');
        const hiddenPrimary = document.getElementById('edit_fee_plan_id');
        const payableSummary = document.getElementById('editFeePlansPayableSummary');
        const summaryRowsEl = document.getElementById('editFeePlansSummaryRows');
        const ledgerEl = document.getElementById('editStudentFeeLedger');
        const editForm = document.getElementById('editStudentForm');
        const submitButton = document.getElementById('editStudentSubmitButton');
        const addPackageButton = document.getElementById('btnEditAddFeePlanRow');
        const currencySymbol = window.INST_CURRENCY_SYMBOL || 'Rs.';
        if (!container) return;

        container.innerHTML = '';
        if (emptyNotice) emptyNotice.style.display = 'none';
        if (editForm) {
            editForm.dataset.feePlansStudentId = String(studentId);
            editForm.dataset.feePlansState = 'loading';
        }
        if (hiddenPrimary) hiddenPrimary.disabled = true;
        if (submitButton) submitButton.disabled = true;
        if (addPackageButton) addPackageButton.disabled = true;

        function setFeePlanLoadState(state, message = '') {
            if (!editForm || editForm.dataset.feePlansStudentId !== String(studentId)) return false;
            editForm.dataset.feePlansState = state;
            const editable = window.canEditStudentFinancialContract === true && state === 'loaded';
            if (hiddenPrimary) hiddenPrimary.disabled = !editable;
            if (addPackageButton) addPackageButton.disabled = !editable;
            if (submitButton) submitButton.disabled = state === 'loading';
            if (state === 'failed' && emptyNotice) {
                emptyNotice.innerHTML = `<i class="fas fa-triangle-exclamation fa-2x text-warning mb-2 d-block"></i>
                    <div class="fw-semibold text-dark mb-1">Financial contract could not be loaded</div>
                    <div class="small text-muted">${escapeHtml(message || 'You may save profile details, but fee-package fields will not be submitted or changed.')}</div>`;
                emptyNotice.style.display = 'block';
            }
            return true;
        }

        function formatMoney(amount) {
            return currencySymbol + ' ' + Number(amount || 0).toLocaleString(undefined, {
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            });
        }

        function formatSignedMoney(sign, amount) {
            return sign + ' ' + formatMoney(amount);
        }

        function renderRecordedLedger(data) {
            if (!ledgerEl || data?.status !== 'success') return;
            const summary = data.summary || {};
            const history = Array.isArray(data.history) ? data.history : [];
            const payments = Array.isArray(data.payments) ? data.payments : [];
            const billed = Number(summary.total_billed || 0);
            const paid = Number(summary.total_paid || 0);
            const balance = Number(summary.balance || 0);
            const sections = summary.ledger_sections || {};
            const status = balance <= 0 && billed > 0 ? 'Paid' : (paid > 0 ? 'Partial' : (billed > 0 ? 'Unpaid' : 'No invoices'));
            const statusClass = status === 'Paid' ? 'bg-success' : (status === 'Partial' ? 'bg-warning text-dark' : (status === 'Unpaid' ? 'bg-danger' : 'bg-light text-dark border'));

            document.getElementById('editFeeLedgerBilled').textContent = formatMoney(billed);
            document.getElementById('editFeeLedgerPaid').textContent = formatMoney(paid);
            document.getElementById('editFeeLedgerBalance').textContent = formatMoney(balance);
            document.getElementById('editFeeLedgerPackageBalance').textContent = formatMoney(sections.package?.balance || 0);
            document.getElementById('editFeeLedgerOtherBalance').textContent = formatMoney(sections.standalone?.balance || 0);
            const statusEl = document.getElementById('editFeeLedgerStatus');
            statusEl.textContent = status;
            statusEl.className = 'badge rounded-pill ' + statusClass;

            const invoiceRows = document.getElementById('editFeeLedgerInvoiceRows');
            invoiceRows.innerHTML = history.length ? history.map(invoice => {
                const invoiceStatus = String(invoice.status || 'unpaid').toLowerCase();
                const badgeClass = invoiceStatus === 'paid' ? 'bg-success' : (invoiceStatus === 'partial' ? 'bg-warning text-dark' : (invoiceStatus === 'exempted' ? 'bg-info text-dark' : 'bg-danger'));
                return `<tr>
                    <td><strong>${escapeHtml(invoice.title || ('Invoice #' + invoice.id))}</strong><div class="small text-muted">#${Number(invoice.id || 0)} · ${invoice.ledger_section === 'package' ? 'Fee Package' : 'Other Charge'}</div></td>
                    <td class="text-nowrap">${escapeHtml(invoice.due_date || '—')}</td>
                    <td class="text-end text-nowrap">${formatMoney(invoice.total_amount)}</td>
                    <td class="text-end text-nowrap text-success">${formatMoney(invoice.paid_amount)}</td>
                    <td class="text-end text-nowrap fw-semibold">${formatMoney(invoice.balance_amount)}</td>
                    <td><span class="badge ${badgeClass}">${escapeHtml(invoiceStatus.toUpperCase())}</span></td>
                </tr>`;
            }).join('') : '<tr><td colspan="6" class="text-center text-muted py-3">No recorded invoices.</td></tr>';

            const paymentDetails = document.getElementById('editFeeLedgerPayments');
            const paymentRows = document.getElementById('editFeeLedgerPaymentRows');
            document.getElementById('editFeeLedgerPaymentCount').textContent = String(payments.length);
            paymentDetails.classList.toggle('d-none', payments.length === 0);
            paymentRows.innerHTML = payments.map(payment => {
                const reference = payment.transaction_ref || payment.reference_no || 'No reference';
                return `<div class="d-flex flex-wrap justify-content-between gap-2 border-top py-2">
                    <span><strong>${escapeHtml(payment.invoice_title || 'Fee payment')}</strong><br><span class="text-muted">${escapeHtml(payment.payment_date || '')} · ${escapeHtml(reference)}</span></span>
                    <strong class="text-success">${formatMoney(payment.amount)}</strong>
                </div>`;
            }).join('');
            ledgerEl.classList.remove('d-none');
        }

        function updateEmptyState() {
            const rows = container.querySelectorAll('.edit-fee-plan-row');
            if (emptyNotice) emptyNotice.style.display = rows.length === 0 ? 'block' : 'none';
        }

        function updatePayableSummary() {
            if (!payableSummary) return;
            const rows = container.querySelectorAll('.edit-fee-plan-row');
            let grossPayable = 0;
            let concessionTotal = 0;
            let netPayable = 0;
            let firstInvoiceTotal = 0;
            let installmentMonthlyTotal = 0;
            let maxInstallments = 0;
            const summaryRows = [];

            rows.forEach(row => {
                const planSelect = row.querySelector('.fee-plan-select');
                const mode = row.querySelector('.billing-mode-select')?.value || 'annual';
                const selectedOpt = planSelect?.selectedOptions?.[0];
                const amount = selectedOpt?.value ? Number(selectedOpt.dataset.amount || 0) : 0;
                if (!amount) return;

                const policyType = (selectedOpt?.dataset?.discountType || '').toLowerCase();
                const policyValue = Number(selectedOpt?.dataset?.discountValue || 0);
                const usesStoredContract = row.dataset.originalPlanId === String(planSelect?.value || '')
                    && row.dataset.contractGross !== '';
                const concessionAmount = usesStoredContract
                    ? Number(row.dataset.contractDiscount || 0)
                    : (policyValue > 0
                        ? (policyType === 'percent' ? amount * Math.min(policyValue, 100) / 100 : Math.min(policyValue, amount))
                        : 0);
                const netAmount = usesStoredContract
                    ? Number(row.dataset.contractNet || Math.max(0, amount - concessionAmount))
                    : Math.max(0, amount - concessionAmount);
                const grossAmount = usesStoredContract ? Number(row.dataset.contractGross || amount) : amount;
                const planLabel = (selectedOpt?.text || 'Fee package').replace(/\s+/g, ' ').trim();
                let firstInvoiceAmount = netAmount;
                let installmentText = 'None';

                grossPayable += grossAmount;
                concessionTotal += concessionAmount;
                netPayable += netAmount;
                if (mode === 'installments') {
                    const countInput = row.querySelector('.installment-count-input');
                    const count = Math.min(14, Math.max(2, Number(countInput?.value || 8)));
                    const configuredFirst = Number(row.querySelector('.first-installment-amount-input')?.value || 0);
                    const configuredRecurring = Number(row.querySelector('.recurring-amount-input')?.value || 0);
                    maxInstallments = Math.max(maxInstallments, count);
                    const monthlyAmount = configuredRecurring > 0 ? configuredRecurring : (netAmount / count);
                    installmentMonthlyTotal += monthlyAmount;
                    firstInvoiceAmount = Math.min(netAmount, configuredFirst > 0 ? configuredFirst : monthlyAmount);
                    firstInvoiceTotal += firstInvoiceAmount;
                    installmentText = configuredRecurring > 0
                        ? formatSignedMoney('=', monthlyAmount) + ' recurring; final auto-adjusts'
                        : formatSignedMoney('=', monthlyAmount) + ' x ' + count;
                } else if (mode === 'deferred') {
                    const configuredFirst = Number(row.querySelector('.first-installment-amount-input')?.value || 0);
                    firstInvoiceAmount = Math.min(netAmount, Math.max(0, configuredFirst));
                    firstInvoiceTotal += firstInvoiceAmount;
                    installmentText = formatSignedMoney('=', Math.max(0, netAmount - firstInvoiceAmount)) + ' promised balance';
                } else {
                    firstInvoiceTotal += netAmount;
                }
                summaryRows.push({
                    label: planLabel,
                    gross: grossAmount,
                    concession: concessionAmount,
                    net: netAmount,
                    firstInvoice: firstInvoiceAmount,
                    installments: installmentText,
                    mode,
                    count: mode === 'installments' ? Math.min(14, Math.max(2, Number(row.querySelector('.installment-count-input')?.value || 8))) : null,
                    configuredFirst: Number(row.querySelector('.first-installment-amount-input')?.value || 0),
                    configuredRecurring: Number(row.querySelector('.recurring-amount-input')?.value || 0)
                });
            });

            const hasAmount = grossPayable > 0;
            payableSummary.classList.toggle('d-none', !hasAmount);
            if (summaryRowsEl) {
                const rowHtml = summaryRows.map(row => `
                    <div class="fee-plan-summary-row">
                        <span class="fee-plan-summary-package" title="${escapeHtml(row.label)}">${escapeHtml(row.label)}</span>
                        <strong>${formatSignedMoney('+', row.gross)}</strong>
                        <strong>${formatSignedMoney('-', row.concession)}</strong>
                        <strong>${formatSignedMoney('=', row.net)}</strong>
                        <strong>${formatSignedMoney('=', row.firstInvoice)}</strong>
                        <strong>${row.installments}</strong>
                    </div>
                `).join('');
                const arrangedRows = summaryRows.filter(row => row.installments !== 'None');
                const totalInstallments = arrangedRows.length === 0
                    ? 'None'
                    : (arrangedRows.length === 1 ? arrangedRows[0].installments : 'Mixed schedules');
                summaryRowsEl.innerHTML = rowHtml + `
                    <div class="fee-plan-summary-row fee-plan-summary-total">
                        <span>Total</span>
                        <strong>${formatSignedMoney('+', grossPayable)}</strong>
                        <strong>${formatSignedMoney('-', concessionTotal)}</strong>
                        <strong>${formatSignedMoney('=', netPayable)}</strong>
                        <strong>${formatSignedMoney('=', firstInvoiceTotal)}</strong>
                        <strong>${totalInstallments}</strong>
                    </div>
                `;
            }
        }

        function syncPrimary() {
            if (!hiddenPrimary) return;
            const rows = container.querySelectorAll('.edit-fee-plan-row');
            let primary = '';
            for (const r of rows) {
                const planId = r.querySelector('.fee-plan-select')?.value;
                const mode = r.querySelector('.billing-mode-select')?.value;
                const text = (r.querySelector('.fee-plan-select')?.selectedOptions[0]?.text || '').toLowerCase();
                if (planId && (mode === 'installments' || text.includes('tuition') || text.includes('scholarship'))) {
                    primary = planId;
                    break;
                }
            }
            if (!primary && rows.length > 0) {
                primary = rows[0].querySelector('.fee-plan-select')?.value || '';
            }
            hiddenPrimary.value = primary;
        }

        function reindexRows() {
            const rows = container.querySelectorAll('.edit-fee-plan-row');
            rows.forEach((row, idx) => {
                const selPlan = row.querySelector('.fee-plan-select');
                const selMode = row.querySelector('.billing-mode-select');
                const inpCount = row.querySelector('.installment-count-input');
                const inpInitialCount = row.querySelector('.initial-installment-count-input');
                const inpDate = row.querySelector('.schedule-due-input');
                const immutableFirstDue = row.querySelector('.immutable-first-due-input');
                const inpFirstAmount = row.querySelector('.first-installment-amount-input');
                const inpRecurring = row.querySelector('.recurring-amount-input');
                const inpSecond = row.querySelector('.second-installment-amount-input');
                const inpInterval = row.querySelector('.interval-months-input');
                const inpNotes = row.querySelector('.arrangement-notes-input');
                const inpPromiseDate = row.querySelector('.promise-due-input');
                const discountPolicyInput = row.querySelector('.discount-policy-input');
                if (selPlan) selPlan.name = `fee_plan_assignments[${idx}][fee_plan_id]`;
                if (selMode) selMode.name = `fee_plan_assignments[${idx}][billing_mode]`;
                if (inpCount) inpCount.name = `fee_plan_assignments[${idx}][installment_count]`;
                if (inpInitialCount) inpInitialCount.name = `fee_plan_assignments[${idx}][initial_installment_count]`;
                if (inpDate) inpDate.name = `fee_plan_assignments[${idx}][${inpDate.dataset.dueField || 'first_due_date'}]`;
                if (immutableFirstDue) immutableFirstDue.name = `fee_plan_assignments[${idx}][first_due_date]`;
                if (inpFirstAmount) inpFirstAmount.name = `fee_plan_assignments[${idx}][first_installment_amount]`;
                if (inpSecond) inpSecond.name = `fee_plan_assignments[${idx}][second_installment_amount]`;
                if (inpRecurring) inpRecurring.name = `fee_plan_assignments[${idx}][recurring_amount]`;
                if (inpInterval) inpInterval.name = `fee_plan_assignments[${idx}][interval_months]`;
                if (inpNotes) inpNotes.name = `fee_plan_assignments[${idx}][arrangement_notes]`;
                if (inpPromiseDate) inpPromiseDate.name = `fee_plan_assignments[${idx}][promise_due_date]`;
                if (discountPolicyInput) discountPolicyInput.name = `fee_plan_assignments[${idx}][discount_policy_id]`;
            });
        }

        function escapeHtml(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
        window.escapeHTML = window.escapeHTML || escapeHtml;

        window.addEditFeePlanRow = function(planData) {
            const index = container.querySelectorAll('.edit-fee-plan-row').length;
            const planId = planData?.fee_plan_id || '';
            const billingMode = planData?.billing_mode || 'annual';
            const installmentCount = planData?.installment_count ?? '';
            const initialInstallmentCount = planData?.initial_installment_count ?? 1;
            const firstInstallmentAmount = planData?.first_installment_amount || '';
            const secondInstallmentAmount = planData?.second_installment_amount || '';
            const recurringAmount = planData?.recurring_amount || '';
            const intervalMonths = planData?.interval_months || 1;
            const promiseDueDate = planData?.promise_due_date || '';
            const arrangementNotes = planData?.arrangement_notes || '';
            const firstDueDate = planData?.first_due_date || planData?.start_date || new Date().toISOString().split('T')[0];
            const hasIssuedSchedule = !!planData?.next_due_date;
            const scheduleDueDate = hasIssuedSchedule ? planData.next_due_date : firstDueDate;
            const scheduleDueField = hasIssuedSchedule ? 'next_due_date' : 'first_due_date';
            const scheduleDueLabel = hasIssuedSchedule ? 'Next Due Date' : 'First Due Date';
            const discountPolicyId = Number(planData?.discount_policy_id || 0);
            let discountPolicySnapshot = {};
            try {
                discountPolicySnapshot = typeof planData?.discount_policy_snapshot === 'string'
                    ? JSON.parse(planData.discount_policy_snapshot || '{}')
                    : (planData?.discount_policy_snapshot || {});
            } catch (_) {
                discountPolicySnapshot = {};
            }
            const discountPolicyLabel = discountPolicyId > 0
                ? (discountPolicySnapshot.name || `Policy #${discountPolicyId}`)
                : '';

            let optionsHtml = '<option value="">-- Select Package --</option>';
            const plans = window.editStudentEligibleFeePlans || [];
            plans.forEach(plan => {
                if (plan.current_only && Number(planId) !== Number(plan.id)) return;
                const isSel = (planId && Number(planId) === Number(plan.id)) ? ' selected' : '';
                const label = plan.formatted_label || (plan.name + ' (' + (plan.plan_type || '') + ')');
                const safeId = escapeHtml(String(plan.id ?? ''));
                const safeType = escapeHtml(String(plan.plan_type ?? ''));
                const safeAmount = Number(plan.total_amount) || 0;
                const safeShortCode = escapeHtml(String(plan.short_code ?? ''));
                const safeDiscountType = escapeHtml(String(plan.concession_discount_type ?? ''));
                const safeDiscountValue = Number(plan.concession_discount_value) || 0;
                const safeLabel = escapeHtml(String(label ?? ''));
                optionsHtml += `<option value="${safeId}" data-type="${safeType}" data-amount="${safeAmount}" data-short-code="${safeShortCode}" data-discount-type="${safeDiscountType}" data-discount-value="${safeDiscountValue}"${isSel}>${safeLabel}</option>`;
            });

            const row = document.createElement('div');
            row.className = 'edit-fee-plan-row fee-plan-row';
            row.dataset.originalPlanId = String(planId || '');
            row.dataset.contractGross = planData?.contract_gross_amount == null ? '' : String(planData.contract_gross_amount);
            row.dataset.contractDiscount = planData?.contract_discount_amount == null ? '' : String(planData.contract_discount_amount);
            row.dataset.contractNet = planData?.contract_net_amount == null ? '' : String(planData.contract_net_amount);
            row.innerHTML = `
                <div class="fee-plan-row-inner">
                    <div class="fee-plan-col-plan">
                        <div class="fee-plan-label">
                            <span>Package <span class="text-danger">*</span></span>
                            <span class="fee-plan-meta-badge plan-badge d-none"></span>
                        </div>
                        <select name="fee_plan_assignments[${index}][fee_plan_id]" class="form-select fee-plan-control fee-plan-select" required>
                            ${optionsHtml}
                        </select>
                        ${discountPolicyId > 0 ? `<input type="hidden" name="fee_plan_assignments[${index}][discount_policy_id]" class="fee-plan-control discount-policy-input" value="${discountPolicyId}">
                            <div class="small text-success mt-1"><i class="fas fa-percent me-1"></i>${escapeHtml(String(discountPolicyLabel))} (preserved)</div>` : ''}
                    </div>
                    <div class="fee-plan-col-mode">
                        <div class="fee-plan-label">
                            <span>Billing Mode</span>
                        </div>
                        <select name="fee_plan_assignments[${index}][billing_mode]" class="form-select fee-plan-control billing-mode-select">
                            <option value="one_time"${billingMode === 'one_time' ? ' selected' : ''}>One-time</option>
                            <option value="annual"${billingMode === 'annual' ? ' selected' : ''}>Annual</option>
                            <option value="installments"${billingMode === 'installments' ? ' selected' : ''}>Installments</option>
                            <option value="deferred"${billingMode === 'deferred' ? ' selected' : ''}>Promise / Deferred</option>
                        </select>
                    </div>
                    <div class="fee-plan-col-installments installment-count-wrapper" style="display: ${billingMode === 'installments' ? 'block' : 'none'};">
                        <div class="fee-plan-label">
                            <span>Installments</span>
                        </div>
                        <input type="number" name="fee_plan_assignments[${index}][installment_count]" class="form-control fee-plan-control text-center installment-count-input" value="${installmentCount}" min="2" max="14">
                    </div>
                    <div class="fee-plan-col-installments initial-installment-count-wrapper" style="display: ${billingMode === 'installments' && !hasIssuedSchedule ? 'block' : 'none'};">
                        <div class="fee-plan-label"><span title="Installments combined in the first invoice">Due Now</span></div>
                        <input type="number" name="fee_plan_assignments[${index}][initial_installment_count]" class="form-control fee-plan-control text-center initial-installment-count-input" value="${initialInstallmentCount}" min="1" max="13">
                    </div>
                    <div class="fee-plan-col-installments first-amount-wrapper" style="display: ${billingMode === 'installments' ? 'block' : 'none'};">
                        <div class="fee-plan-label"><span>First Amount</span></div>
                        <input type="number" min="0.01" step="0.01" name="fee_plan_assignments[${index}][first_installment_amount]" class="form-control fee-plan-control first-installment-amount-input" value="${escapeHtml(String(firstInstallmentAmount))}" placeholder="Auto">
                        <input type="hidden" name="fee_plan_assignments[${index}][second_installment_amount]" class="second-installment-amount-input" value="${escapeHtml(String(secondInstallmentAmount))}">
                    </div>
                    <div class="fee-plan-col-installments recurring-amount-wrapper" style="display: ${billingMode === 'installments' ? 'block' : 'none'};">
                        <div class="fee-plan-label"><span>Monthly Amount</span></div>
                        <input type="number" min="0.01" step="0.01" name="fee_plan_assignments[${index}][recurring_amount]" class="form-control fee-plan-control recurring-amount-input" value="${escapeHtml(String(recurringAmount))}" placeholder="Auto">
                    </div>
                    <div class="fee-plan-col-installments interval-wrapper" style="display: ${billingMode === 'installments' ? 'block' : 'none'};">
                        <div class="fee-plan-label"><span>Future Interval (Months)</span></div>
                        <input type="number" min="1" max="12" name="fee_plan_assignments[${index}][interval_months]" class="form-control fee-plan-control text-center interval-months-input" value="${intervalMonths}">
                    </div>
                    <div class="fee-plan-col-due first-due-wrapper">
                        <div class="fee-plan-label">
                            <span>${scheduleDueLabel}</span>
                        </div>
                        ${hasIssuedSchedule ? `<input type="hidden" name="fee_plan_assignments[${index}][first_due_date]" class="immutable-first-due-input" value="${escapeHtml(String(firstDueDate))}">` : ''}
                        <input type="date" name="fee_plan_assignments[${index}][${scheduleDueField}]" data-due-field="${scheduleDueField}" class="form-control fee-plan-control schedule-due-input" value="${escapeHtml(String(scheduleDueDate))}">
                    </div>
                    <div class="fee-plan-col-due promise-due-wrapper" style="display: ${billingMode === 'deferred' ? 'block' : 'none'};">
                        <div class="fee-plan-label"><span>Promise Due Date</span></div>
                        <input type="date" name="fee_plan_assignments[${index}][promise_due_date]" class="form-control fee-plan-control promise-due-input" value="${escapeHtml(String(promiseDueDate))}">
                    </div>
                    <div class="fee-plan-col-plan arrangement-notes-wrapper" style="display: ${['installments', 'deferred'].includes(billingMode) ? 'block' : 'none'};">
                        <div class="fee-plan-label"><span>Arrangement Notes</span></div>
                        <input type="text" maxlength="500" name="fee_plan_assignments[${index}][arrangement_notes]" class="form-control fee-plan-control arrangement-notes-input" value="${escapeHtml(String(arrangementNotes))}" placeholder="Optional approved terms">
                    </div>
                    <div class="fee-plan-col-action">
                        <button type="button" class="btn fee-plan-btn-remove btn-remove-plan" title="Remove package">
                            <i class="fas fa-trash-alt fa-xs"></i>
                            <span>Remove</span>
                        </button>
                    </div>
                </div>
            `;

            if (window.canEditStudentFinancialContract !== true) {
                row.querySelectorAll('.fee-plan-control').forEach(control => { control.disabled = true; });
                row.querySelector('.btn-remove-plan')?.remove();
            }

            const planSelect = row.querySelector('.fee-plan-select');
            const modeSelect = row.querySelector('.billing-mode-select');
            const countWrapper = row.querySelector('.installment-count-wrapper');
            const installmentOnlyWrappers = row.querySelectorAll('.installment-count-wrapper, .recurring-amount-wrapper, .interval-wrapper');
            const initialInstallmentWrapper = row.querySelector('.initial-installment-count-wrapper');
            const firstAmountWrapper = row.querySelector('.first-amount-wrapper');
            const promiseDueWrapper = row.querySelector('.promise-due-wrapper');
            const notesWrapper = row.querySelector('.arrangement-notes-wrapper');

            function updateArrangementVisibility() {
                const isInstallments = modeSelect.value === 'installments';
                installmentOnlyWrappers.forEach(wrapper => { wrapper.style.display = isInstallments ? 'block' : 'none'; });
                if (initialInstallmentWrapper) initialInstallmentWrapper.style.display = isInstallments && !hasIssuedSchedule ? 'block' : 'none';
                firstAmountWrapper.style.display = (isInstallments || modeSelect.value === 'deferred') ? 'block' : 'none';
                promiseDueWrapper.style.display = modeSelect.value === 'deferred' ? 'block' : 'none';
                notesWrapper.style.display = (isInstallments || modeSelect.value === 'deferred') ? 'block' : 'none';
            }

            function updateRowMeta() {
                const selectedOpt = planSelect.options[planSelect.selectedIndex];
                const badge = row.querySelector('.plan-badge');
                if (!badge) return;
                const amt = selectedOpt?.dataset?.amount ? Number(selectedOpt.dataset.amount) : 0;
                const pType = (selectedOpt?.dataset?.type || '').toUpperCase();
                if (selectedOpt && selectedOpt.value) {
                    if (amt > 0) {
                        badge.textContent = formatMoney(amt);
                        badge.classList.remove('d-none');
                    } else if (pType) {
                        badge.textContent = pType;
                        badge.classList.remove('d-none');
                    } else {
                        badge.classList.add('d-none');
                    }
                } else {
                    badge.classList.add('d-none');
                }
            }

            function syncNewInstallmentTerms() {
                if (planId || modeSelect.value !== 'installments') return;
                const selectedOpt = planSelect.options[planSelect.selectedIndex];
                const packageAmount = Number(selectedOpt?.dataset?.amount || 0);
                const countInput = row.querySelector('.installment-count-input');
                const dueNowInput = row.querySelector('.initial-installment-count-input');
                const count = Math.min(14, Math.max(2, Number(countInput?.value || 8)));
                const dueNow = Math.min(count - 1, Math.max(1, Number(dueNowInput?.value || 1)));
                if (countInput) countInput.value = String(count);
                if (dueNowInput) {
                    dueNowInput.max = String(count - 1);
                    dueNowInput.value = String(dueNow);
                }
                if (packageAmount <= 0) return;
                const installmentAmount = packageAmount / count;
                row.querySelector('.first-installment-amount-input').value = (installmentAmount * dueNow).toFixed(2);
                row.querySelector('.recurring-amount-input').value = installmentAmount.toFixed(2);
            }

            modeSelect.addEventListener('change', function() {
                updateArrangementVisibility();
                syncNewInstallmentTerms();
                syncPrimary();
                updatePayableSummary();
            });

            planSelect.addEventListener('change', function() {
                const selectedOpt = this.options[this.selectedIndex];
                const pType = (selectedOpt?.dataset?.type || '').toLowerCase();
                const pText = (selectedOpt?.text || '').toLowerCase();
                if (pType.includes('admission') || pText.includes('admission')) {
                    modeSelect.value = 'one_time';
                } else if (pText.includes('tuition') || pText.includes('scholarship') || pType.includes('regular') || pType.includes('scholarship')) {
                    modeSelect.value = 'installments';
                    if (!planId) {
                        const installmentCount = 8;
                        row.querySelector('.installment-count-input').value = String(installmentCount);
                        row.querySelector('.initial-installment-count-input').value = '1';
                        row.querySelector('.interval-months-input').value = '1';
                        syncNewInstallmentTerms();
                    }
                }
                updateArrangementVisibility();
                updateRowMeta();
                syncPrimary();
                updatePayableSummary();
            });

            const countInput = row.querySelector('.installment-count-input');
            const dueNowInput = row.querySelector('.initial-installment-count-input');
            [countInput, dueNowInput].forEach(input => {
                input?.addEventListener('input', function() {
                    syncNewInstallmentTerms();
                    updatePayableSummary();
                });
                input?.addEventListener('change', function() {
                    syncNewInstallmentTerms();
                    updatePayableSummary();
                });
            });

            const dueInput = row.querySelector('.schedule-due-input');
            dueInput.addEventListener('change', updatePayableSummary);
            row.querySelectorAll('.first-installment-amount-input, .recurring-amount-input, .interval-months-input').forEach(input => {
                input.addEventListener('input', updatePayableSummary);
                input.addEventListener('change', updatePayableSummary);
            });

            row.querySelector('.btn-remove-plan')?.addEventListener('click', function() {
                    row.remove();
                    reindexRows();
                    updateEmptyState();
                    syncPrimary();
                    updatePayableSummary();
                });

            container.appendChild(row);
            updateRowMeta();
            updateEmptyState();
            syncPrimary();
            updatePayableSummary();
        };

        // Fetch existing assignments from server
        const formData = new FormData();
        formData.append('action_fetch', 'student_fee_plans');
        formData.append('student_id', studentId);
        if (window.currentCsrfToken) {
            formData.append('csrf_token', window.currentCsrfToken);
        }

        fetch('students.php?context=admission', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => {
            if (!res.ok) throw new Error(`Unable to load the financial contract (HTTP ${res.status}).`);
            return res.json();
        })
        .then(payload => {
            if (!editForm || editForm.dataset.feePlansStudentId !== String(studentId)) return;
            if (!payload || payload.status !== 'success' || !Array.isArray(payload.assignments) || !Array.isArray(payload.plans)) {
                throw new Error(payload?.message || 'The financial contract response was invalid.');
            }
            const assignments = payload.assignments;
            window.editStudentEligibleFeePlans = payload.plans;
            container.innerHTML = '';
            if (assignments.length > 0) {
                assignments.forEach(a => window.addEditFeePlanRow(a));
            } else {
                updateEmptyState();
                updatePayableSummary();
            }
            setFeePlanLoadState('loaded');
        })
        .catch(error => {
            if (!editForm || editForm.dataset.feePlansStudentId !== String(studentId)) return;
            container.innerHTML = '';
            if (hiddenPrimary) hiddenPrimary.value = '';
            setFeePlanLoadState('failed', error?.message || 'You may save profile details, but fee-package fields will not be submitted or changed.');
        });

        if (ledgerEl) {
            ledgerEl.classList.add('d-none');
            const ledgerData = new FormData();
            ledgerData.append('action_fetch', 'student_fee_ledger');
            ledgerData.append('student_id', studentId);
            if (window.currentCsrfToken) ledgerData.append('csrf_token', window.currentCsrfToken);
            fetch('students.php?context=admission', {
                method: 'POST',
                body: ledgerData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(renderRecordedLedger)
            .catch(() => {});
        }
    };

    // Bind Edit Modal Add Package button and form validation
    function bindEditStudentControls() {
        const btnEditAdd = document.getElementById('btnEditAddFeePlanRow');
        if (btnEditAdd && !btnEditAdd.dataset.ajaxBound) {
            btnEditAdd.dataset.ajaxBound = '1';
            btnEditAdd.addEventListener('click', function() {
                if (typeof window.addEditFeePlanRow === 'function') {
                    window.addEditFeePlanRow();
                }
            });
        }

        const editForm = document.getElementById('editStudentForm');
        if (editForm && !editForm.dataset.ajaxBound) {
            editForm.dataset.ajaxBound = '1';
            const emailInput = document.getElementById('edit_email');
            emailInput?.addEventListener('input', function() {
                clearTimeout(editEmailCheckTimer);
                setEditEmailAvailability('unknown', this.value.trim() ? 'Waiting to check...' : 'Email is optional.');
                editEmailCheckTimer = window.setTimeout(checkEditStudentEmailAvailability, 450);
            });
            ['edit_admission_form_no', 'edit_session_id', 'edit_department_id', 'edit_technology_id', 'edit_section', 'edit_shift'].forEach(id => {
                document.getElementById(id)?.addEventListener('change', scheduleEditRollPreview);
            });
            editForm.addEventListener('input', event => {
                if (isAdmissionDraftControl(event.target)) scheduleEditStudentDraft(editForm);
            });
            editForm.addEventListener('change', event => {
                if (isAdmissionDraftControl(event.target)) scheduleEditStudentDraft(editForm);
            });
            const editModal = document.getElementById('editStudentModal');
            if (editModal && editModal.dataset.draftBound !== '1') {
                editModal.dataset.draftBound = '1';
                editModal.addEventListener('hidden.bs.modal', () => saveEditStudentDraft(editForm));
            }
            editForm.addEventListener('submit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                if (editForm.dataset.feePlansState === 'loading') {
                    if (typeof showToast === 'function') showToast('Wait for the financial contract to finish loading.', 'warning');
                    return;
                }
                let hasValidationError = false;
                if (emailInput && (emailInput.dataset.availability === 'unavailable' || !emailInput.validity.valid)) {
                    hasValidationError = true;
                    emailInput.classList.add('is-invalid');
                    if (typeof showToast === 'function') {
                        showToast('Enter an available student email before saving.', 'error');
                    }
                    emailInput.focus();
                }
                const feeSelects = editForm.querySelectorAll('.fee-plan-select');
                const seenFeePlans = new Set();
                let duplicateFeePlanName = null;
                let duplicateSelect = null;
                let academicPackageSelect = null;
                let academicPackageConflict = null;
                feeSelects.forEach(sel => {
                    sel.classList.remove('is-invalid');
                    const pVal = sel.value;
                    if (pVal && pVal !== '') {
                        if (seenFeePlans.has(pVal)) {
                            duplicateFeePlanName = sel.options[sel.selectedIndex]?.text || 'this plan';
                            duplicateSelect = sel;
                        }
                        seenFeePlans.add(pVal);

                        const opt = sel.options[sel.selectedIndex];
                        const row = sel.closest('.edit-fee-plan-row, .fee-plan-row');
                        const mode = row?.querySelector('.billing-mode-select')?.value || 'annual';
                        const type = (opt?.dataset?.type || '').toLowerCase();
                        const text = (opt?.text || '').toLowerCase();
                        const isAcademicPackage = mode !== 'one_time' && (
                            type.includes('tuition') ||
                            type.includes('regular') ||
                            type.includes('monthly') ||
                            type.includes('scholarship') ||
                            text.includes('tuition') ||
                            text.includes('scholarship')
                        );
                        if (isAcademicPackage) {
                            if (academicPackageSelect) {
                                academicPackageConflict = sel;
                            } else {
                                academicPackageSelect = sel;
                            }
                        }
                    }
                });

                if (duplicateFeePlanName) {
                    hasValidationError = true;
                    if (duplicateSelect) duplicateSelect.classList.add('is-invalid');
                    if (typeof showToast === 'function') {
                        showToast(`Duplicate package: "${duplicateFeePlanName}" can only be assigned once.`, 'error');
                    }
                }

                if (academicPackageConflict) {
                    hasValidationError = true;
                    academicPackageConflict.classList.add('is-invalid');
                    if (academicPackageSelect) academicPackageSelect.classList.add('is-invalid');
                    if (typeof showToast === 'function') {
                        showToast('Select only one tuition package. Use the concession field for scholarships.', 'error');
                    }
                }
                // Previous Academic Record validation in Edit modal
                const editSkipAcadCheck = document.getElementById('edit_skip_previous_academic');
                const isSkippedPending = !!(editSkipAcadCheck && editSkipAcadCheck.checked);
                const editExamPassed = (document.getElementById('edit_ssc_exam_passed')?.value || '').trim();
                const editExamBoard = (document.getElementById('edit_ssc_board')?.value || '').trim();
                const editExamRoll = (document.getElementById('edit_ssc_roll_no')?.value || '').trim();
                const editPassingYear = (document.getElementById('edit_ssc_passing_year')?.value || '').trim();
                const editMarksObt = (document.getElementById('edit_ssc_marks_obtained')?.value || '').trim();
                const editMarksTot = (document.getElementById('edit_ssc_total_marks')?.value || '').trim();
                const editPercentage = (document.getElementById('edit_ssc_grade')?.value || '').trim();
                const editGrade = (document.getElementById('edit_ssc_letter_grade')?.value || '').trim();
                const hasRequiredAcademicData = !!(
                    editExamPassed && editExamBoard && editExamRoll &&
                    editPassingYear && editMarksObt && editMarksTot &&
                    editPercentage && editGrade
                );

                const academicRecordChanged = getEditAcademicRecordSnapshot() !== editForm.dataset.academicRecordInitial;
                if (academicRecordChanged && !hasRequiredAcademicData && !isSkippedPending) {
                    hasValidationError = true;
                    if (typeof showToast === 'function') {
                        showToast('Fill required academic record fields or check "Mark Pending".', 'warning');
                    }
                    if (editSkipAcadCheck) editSkipAcadCheck.focus();
                }

                if (hasValidationError) {
                    return;
                }

                const submit = editForm.querySelector('[type="submit"]');
                const originalText = submit ? submit.innerHTML : '';
                if (submit) {
                    submit.disabled = true;
                    submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';
                }

                const studentsContext = document.getElementById('studentsContext')?.value || 'academic';
                const editContext = studentsContext === 'academic'
                    ? ''
                    : `?context=${encodeURIComponent(studentsContext)}`;
                fetch('students.php' + editContext, {
                    method: 'POST',
                    body: new FormData(editForm),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(res => res.json())
                .then(data => {
                    const ok = data && data.status === 'success';
                    if (typeof showToast === 'function') {
                        showToast((data && data.message) || (ok ? 'Student updated.' : 'Unable to update student.'), ok ? 'success' : 'error');
                    }
                    if (ok) {
                        clearEditStudentDraft(editForm);
                        const modalEl = document.getElementById('editStudentModal');
                        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                        if (typeof window.loadModule === 'function') {
                            window.loadModule(window.currentModule || 'students.php', null, false);
                        }
                    }
                })
                .catch(() => {
                    if (typeof showToast === 'function') showToast('Unable to update student. Please try again.', 'error');
                })
                .finally(() => {
                    if (submit) {
                        submit.disabled = false;
                        submit.innerHTML = originalText;
                    }
                });
            });
        }
    }
    bindEditStudentControls();

    if (!window.studentsEditDraftPagehideBound) {
        window.studentsEditDraftPagehideBound = true;
        window.addEventListener('pagehide', () => saveEditStudentDraft(document.getElementById('editStudentForm')));
    }

    window.previewImage = function(input, previewId) {
        const preview = document.getElementById(previewId);
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                if (preview) preview.src = e.target.result;
            };
            reader.readAsDataURL(input.files[0]);
        }
    };

    window.filterTechByDept = function(deptId, formId) {
        const form = document.getElementById(formId);
        const techSelect = (form && form.querySelector('select[name="technology_id"]')) || 
                           ((formId === 'addStudentForm') ? document.getElementById('add_technology_id') : document.getElementById('edit_technology_id'));
        
        if (!techSelect) return;

        const targetDeptId = (deptId || "").toString().trim();
        const optionsArr = Array.from(techSelect.options);
        let visibleCount = 0;
        
        optionsArr.forEach(opt => {
            const techDeptId = (opt.getAttribute('data-dept') || "").trim();
            const isPlaceholder = opt.value === "";
            
            if (isPlaceholder || !targetDeptId || techDeptId == targetDeptId) {
                opt.disabled = false;
                opt.hidden = false;
                if (!isPlaceholder) visibleCount++;
            } else {
                opt.disabled = true;
                opt.hidden = true;
            }
        });

        // Fallback: If NO technologies match, show ALL as safety
        if (visibleCount === 0 && targetDeptId !== "") {
            optionsArr.forEach(opt => {
                opt.disabled = false;
                opt.hidden = false;
            });
        }
        
        // If current selected option is hidden, reset
        if (techSelect.selectedIndex >= 0) {
            const currentOpt = techSelect.options[techSelect.selectedIndex];
            if (currentOpt && currentOpt.hidden) {
                techSelect.value = "";
            }
        }
    };

    window.clearStudentSearch = function() {
        const input = document.getElementById('liveSearch');
        if (input) {
            input.value = '';
            input.focus();
            window.filterStudents(1);
        }
    };

    // Bulk Selection Logic
    window.updateCardSelectionState = function(item) {
        if (supportsCheckedCardSelector) return;

        const card = item.querySelector('.student-card');
        const checkbox = item.querySelector('.student-checkbox');
        if (card && checkbox) {
            if (checkbox.checked) {
                card.classList.add('selected');
            } else {
                card.classList.remove('selected');
            }
        }
    };

    window.updateBulkBtn = function(knownCheckedCount, knownTotalCount) {
        const needsCheckboxScan = !Number.isInteger(knownCheckedCount) || !Number.isInteger(knownTotalCount);
        const studentCheckboxes = needsCheckboxScan
            ? document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)')
            : [];
        const checkedCount = Number.isInteger(knownCheckedCount)
            ? knownCheckedCount
            : Array.from(studentCheckboxes).filter(cb => cb.checked).length;
        
        const toolbar = document.getElementById('bulkFloatingToolbar');
        
        if (toolbar) {
            if (checkedCount > 0) {
                toolbar.classList.add('active');
                const dText = document.getElementById('floatDeleteText');
                if (dText) dText.innerText = `Delete (${checkedCount})`;

                const sbteText = document.getElementById('floatSbteText');
                if (sbteText) sbteText.innerText = `Send to SBTE (${checkedCount})`;
            } else {
                toolbar.classList.remove('active');
            }
        }
        
        // Sync Select All Checkboxes state
        const allCount = Number.isInteger(knownTotalCount) ? knownTotalCount : studentCheckboxes.length;
        const isAll = allCount > 0 && checkedCount === allCount;
        const isIndeterminate = checkedCount > 0 && checkedCount < allCount;
        
        [document.getElementById('selectAll'), document.getElementById('selectAllMobile'), document.getElementById('selectAllTable')].forEach(el => {
            if (el) {
                el.checked = isAll;
                el.indeterminate = isIndeterminate;
            }
        });
    };

    function stopPendingBulkSelection() {
        if (bulkSelectionFrame) {
            cancelAnimationFrame(bulkSelectionFrame);
            bulkSelectionFrame = 0;
        }
        document.getElementById('studentsGrid')?.classList.remove('students-bulk-selecting');
    }

    function toggleAll(checked) {
        stopPendingBulkSelection();
        const checkboxes = document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)');
        window.updateBulkBtn(checked ? checkboxes.length : 0, checkboxes.length);

        let index = 0;
        const grid = document.getElementById('studentsGrid');
        grid?.classList.add('students-bulk-selecting');

        const applyChunk = () => {
            const end = Math.min(index + bulkSelectionChunkSize, checkboxes.length);
            for (; index < end; index++) {
                const cb = checkboxes[index];
                if (cb.checked !== checked) cb.checked = checked;
                if (!supportsCheckedCardSelector) {
                    const card = cb.closest('.student-card');
                    if (card) card.classList.toggle('selected', checked);
                }
            }

            if (index < checkboxes.length) {
                bulkSelectionFrame = requestAnimationFrame(applyChunk);
                return;
            }

            bulkSelectionFrame = 0;
            grid?.classList.remove('students-bulk-selecting');
        };

        applyChunk();
    }

    function updateStudentExportCount() {
        const form = document.getElementById('studentExportForm');
        const count = form ? form.querySelectorAll('.student-export-column:checked').length : 0;
        const countEl = document.getElementById('studentExportSelectedCount');
        if (countEl) countEl.textContent = String(count);
    }

    window.openStudentExportModal = function() {
        const modalEl = document.getElementById('studentExportModal');
        if (!modalEl || typeof bootstrap === 'undefined') return;
        updateStudentExportCount();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    window.setStudentExportColumns = function(checked) {
        document.querySelectorAll('#studentExportForm .student-export-column').forEach(input => {
            input.checked = checked;
        });
        updateStudentExportCount();
    };

    // Export the current tenant-scoped, filtered student directory to preview.
    window.exportStudentsDirectory = function(format, selectedColumns = []) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_students_preview';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };

        const params = new URLSearchParams(window.location.search);

        addInput('source', 'students_directory');
        addInput('doc_type', format);
        addInput('csrf_token', window.currentCsrfToken
            || document.querySelector('meta[name="csrf-token"]')?.content
            || document.querySelector('input[name="csrf_token"]')?.value
            || '');
        addInput('class', params.get('class') || document.getElementById('classFilter')?.value || '');
        addInput('section', params.get('section') || document.getElementById('sectionFilter')?.value || '');
        addInput('shift', params.get('shift') || document.getElementById('shiftFilter')?.value || '');
        addInput('status', params.get('status') || document.getElementById('statusFilter')?.value || 'active');
        addInput('session', params.get('session') || document.getElementById('sessionFilter')?.value || '');
        addInput('technology', params.get('technology') || document.getElementById('techFilter')?.value || window.USER_TECH_ID || '');
        addInput('concession', params.get('concession') || document.getElementById('concessionFilter')?.value || 'all');
        addInput('academic_record', params.get('academic_record') || document.getElementById('academicRecordFilter')?.value || 'all');
        addInput('photo_status', params.get('photo_status') || document.getElementById('photoStatusFilter')?.value || 'all');
        addInput('sbte_status', params.get('sbte_status') || document.getElementById('sbteStatusFilter')?.value || 'all');
        addInput('context', params.get('context') || document.getElementById('studentsContext')?.value || 'academic');
        addInput('admission_queue', params.get('admission_queue') || document.getElementById('admissionQueueFilter')?.value || '');
        addInput('search_roll', params.get('search_roll') || document.getElementById('liveSearch')?.value || '');
        addInput('limit', 'all');
        selectedColumns.forEach(column => addInput('export_columns[]', column));

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        if (typeof showToast === 'function') {
            const msg = format === 'pdf'
                ? 'Opening PDF document preview in new tab...'
                : 'Opening CSV preview in new tab...';
            showToast(msg, 'success');
        }
    };

    window.submitStudentExport = function(event) {
        event.preventDefault();
        const form = event.target;
        const selectedColumns = Array.from(form.querySelectorAll('.student-export-column:checked'))
            .map(input => input.value);
        if (!selectedColumns.length) {
            if (typeof showToast === 'function') showToast('Select at least one column to export.', 'warning');
            return;
        }

        const format = form.querySelector('input[name="doc_type"]:checked')?.value === 'csv' ? 'csv' : 'pdf';
        window.exportStudentsDirectory(format, selectedColumns);
        bootstrap.Modal.getInstance(document.getElementById('studentExportModal'))?.hide();
    };

    window.downloadCSV = function(csv, filename) {
        const csvFile = new Blob([csv], {type: "text/csv"});
        const downloadLink = document.createElement("a");
        downloadLink.download = filename;
        downloadLink.href = window.URL.createObjectURL(csvFile);
        downloadLink.classList.add('is-hidden');
        document.body.appendChild(downloadLink);
        downloadLink.click();
        window.reportStaffTransfer?.('credentials');
        document.body.removeChild(downloadLink);
    };

    function buildStudentsListModuleUrl(page = null) {
        const classVal = document.getElementById('classFilter')?.value || '';
        const sectionVal = document.getElementById('sectionFilter')?.value || '';
        const shiftVal = document.getElementById('shiftFilter')?.value || '';
        const statusVal = document.getElementById('statusFilter')?.value || 'active';
        const sessionVal = document.getElementById('sessionFilter')?.value || '';
        const concessionVal = document.getElementById('concessionFilter')?.value || 'all';
        const academicRecordVal = document.getElementById('academicRecordFilter')?.value || 'all';
        const photoStatusVal = document.getElementById('photoStatusFilter')?.value || 'all';
        const sbteStatusVal = document.getElementById('sbteStatusFilter')?.value || 'all';
        const admissionQueueVal = document.getElementById('admissionQueueFilter')?.value || '';
        const techFilterEl = document.getElementById('techFilter');
        const techVal = techFilterEl ? techFilterEl.value : (window.USER_TECH_ID || '');
        const searchVal = document.getElementById('liveSearch')?.value.trim() || '';
        const limitVal = document.getElementById('studentLimitFilter')?.value || '24';
        const currentParams = new URLSearchParams(window.location.search || '');
        const contextVal = document.getElementById('studentsContext')?.value || currentParams.get('context') || 'academic';
        const targetPage = page === null ? (parseInt(currentParams.get('page') || '1', 10) || 1) : page;
        
        const params = new URLSearchParams();
        if (contextVal && contextVal !== 'academic') params.append('context', contextVal);
        if (classVal) params.append('class', classVal);
        if (sectionVal) params.append('section', sectionVal);
        if (shiftVal) params.append('shift', shiftVal);
        if (statusVal) params.append('status', statusVal);
        if (sessionVal) params.append('session', sessionVal);
        if (techVal) params.append('technology', techVal);
        if (concessionVal && concessionVal !== 'all') params.append('concession', concessionVal);
        if (academicRecordVal && academicRecordVal !== 'all') params.append('academic_record', academicRecordVal);
        if (photoStatusVal && photoStatusVal !== 'all') params.append('photo_status', photoStatusVal);
        if (sbteStatusVal && sbteStatusVal !== 'all') params.append('sbte_status', sbteStatusVal);
        if (admissionQueueVal) params.append('admission_queue', admissionQueueVal);
        if (searchVal) params.append('search_roll', searchVal);
        if (limitVal) params.append('limit', limitVal);
        if (targetPage > 1) params.append('page', targetPage);
        
        const query = params.toString();
        return query ? 'students.php?' + query : 'students.php';
    }

    window.filterStudents = async function(page = 1) {
        const currentRegion = document.getElementById('studentsResultsRegion');
        if (!currentRegion) return;
        const url = buildStudentsListModuleUrl(page);
        if (typeof window.fetch !== 'function') {
            window.location.href = url;
            return;
        }

        if (studentsResultsController) studentsResultsController.abort();
        const requestController = new AbortController();
        studentsResultsController = requestController;
        const fragmentUrl = url + (url.includes('?') ? '&' : '?') + 'results_only=1';

        currentRegion.setAttribute('aria-busy', 'true');
        document.getElementById('top-loader')?.classList.remove('finished');
        document.getElementById('top-loader')?.classList.add('loading');

        try {
            const response = await fetch(fragmentUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: requestController.signal,
                credentials: 'same-origin'
            });
            if (!response.ok) throw new Error(`Students request failed (${response.status})`);

            const template = document.createElement('template');
            template.innerHTML = await response.text();
            const nextRegion = template.content.querySelector('#studentsResultsRegion');
            if (!nextRegion) throw new Error('Students results were not returned.');
            if (!currentRegion.isConnected || requestController.signal.aborted) return;

            currentRegion.replaceWith(nextRegion);
            window.setStudentLayout?.();
            window.updateBulkBtn?.(0, document.querySelectorAll('.student-select').length);

            window.currentModule = url;
            const displayUrl = window.SAUrls?.cleanModuleUrl
                ? window.SAUrls.cleanModuleUrl(url, window.SAUrls.moduleShortNames || {})
                : url;
            window.history.pushState({ module: url }, '', displayUrl);
        } catch (error) {
            if (error.name === 'AbortError' || !currentRegion.isConnected || requestController.signal.aborted) return;
            if (typeof showToast === 'function') {
                showToast('Unable to refresh students. Reloading the page.', 'error');
            }
            if (typeof loadModule === 'function') loadModule(url, null, true);
            else window.location.href = url;
        } finally {
            if (studentsResultsController === requestController) {
                studentsResultsController = null;
                document.getElementById('studentsResultsRegion')?.removeAttribute('aria-busy');
                const topLoader = document.getElementById('top-loader');
                topLoader?.classList.remove('loading');
                topLoader?.classList.add('finished');
                window.setTimeout(() => topLoader?.classList.remove('finished'), 700);
            }
        }
    };

    window.loadInitialStudents = function() {
        const region = document.getElementById('studentsResultsRegion');
        if (!region?.classList.contains('students-loading-shell') || region.dataset.loading === '1') return;
        region.dataset.loading = '1';
        window.filterStudents(parseInt(new URLSearchParams(window.location.search).get('page') || '1', 10) || 1);
    };

    window.viewStudentDetails = function(studentToken) {
        const token = encodeURIComponent(studentToken);
        const returnModule = encodeURIComponent(buildStudentsListModuleUrl());
        const activeGroup = document.querySelector('#sidebarnav .sidebar-link[data-module^="students.php"].active')
            ?.closest('ul.collapse')
            ?.previousElementSibling
            ?.dataset
            ?.group || document.getElementById('studentsContext')?.value || 'academic';
        const moduleUrl = 'student_performance_view.php?student_token=' + token + '&from=students.php&group=' + encodeURIComponent(activeGroup) + '&return=' + returnModule;
        if (typeof loadModule === 'function') {
            loadModule(moduleUrl);
        } else {
            window.location.href = 'index.php?module=student_performance_view.php&student_token=' + token + '&from=students.php&group=' + encodeURIComponent(activeGroup) + '&return=' + returnModule;
        }
    };

    window.downloadTemplate = function() {
        const csvContent = "Roll No,Student Name,Father Name,Father CNIC,Father Profession,Religion,Admission/Form No,Phone,Class,Section\n" +
                         "101,John Doe,Richard Doe,42101-0000000-0,Engineer,Islam,FORM-101,+923001234567,10th,A\n" +
                         "102,Jane Smith,Robert Smith,42101-1111111-1,Teacher,Islam,FORM-102,+923219876543,10th,B";
        
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement("a");
        const url = URL.createObjectURL(blob);
        link.setAttribute("href", url);
        link.setAttribute("download", "student_import_template.csv");
        link.classList.add('is-invisible');
        document.body.appendChild(link);
        link.click();
        window.reportStaffTransfer?.('template');
        document.body.removeChild(link);
        if (typeof showToast === 'function') showToast("Template downloaded successfully.", 'success');
    };

    window.openStudentCredentialBatchReset = function() {
        const targetModule = 'student_credential_settings.php?tab=batch';
        if (typeof window.loadModule === 'function') {
            const sidebarLink = document.querySelector('[data-module="student_credential_settings.php"]');
            window.loadModule(targetModule, sidebarLink || null);
            return;
        }

        const targetUrl = window.SAUrls
            ? window.SAUrls.appPath('settings/student-credentials?tab=batch')
            : '/scholaraims/settings/student-credentials?tab=batch';
        window.location.href = targetUrl;
    };

    window.confirmBulkResetExport = function() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
        if (checkboxes.length === 0) {
            if (typeof showToast === 'function') showToast("Select students first.", 'warning');
            return;
        }
        
        const modalEl = document.getElementById('bulkConfirmModal');
        if (!modalEl) return;
        modalEl.classList.add('student-action-modal');
        document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-key"></i>Export Credentials';
        document.getElementById('bulkModalBody').innerHTML = `
            <p class="student-modal-summary">You are about to reset passwords for <span class="text-primary fw-bold">${checkboxes.length}</span> selected students.</p>
            <div class="student-modal-note mb-3">
                <div class="note-row"><i class="fas fa-check"></i><span>Old passwords will immediately stop working.</span></div>
                <div class="note-row"><i class="fas fa-check"></i><span>New random passwords will be generated unless a custom password is set.</span></div>
                <div class="note-row"><i class="fas fa-check"></i><span>A CSV file with the new credentials will download automatically.</span></div>
            </div>
            
            <div class="student-option-box">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="toggleCustomPass">
                    <label class="form-check-label fw-bold text-dark" for="toggleCustomPass">Set custom password for all?</label>
                </div>
                <div id="customPassWrap" class="d-none mt-3">
                     <input type="text" id="customPassInput" class="form-control rounded-pill border-primary" placeholder="Enter universal password...">
                     <div class="form-text text-muted">All selected students will get this same password.</div>
                </div>
            </div>
        `;
        
        const btn = document.getElementById('btnConfirmAction');
        btn.className = 'btn btn-primary btn-pill-strong px-4';
        btn.innerHTML = '<i class="fas fa-radiation me-2"></i>Yes, RESET & EXPORT';
        
        var cfmModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        cfmModal.show();
        
        btn.onclick = function() {
            const useCustom = document.getElementById('toggleCustomPass')?.checked;
            const customPass = document.getElementById('customPassInput')?.value.trim() || '';

            if (useCustom && customPass.length < 1) {
                if (typeof showToast === 'function') showToast("Please enter a custom password.", 'error');
                document.getElementById('customPassInput')?.focus();
                return;
            }
            
            cfmModal.hide();

            var form = document.createElement("form");
            form.method = "POST";
            form.action = "students.php";
            form.classList.add('is-hidden');
            document.body.appendChild(form);
            
            var hiddenAction = document.createElement("input");
            hiddenAction.type = "hidden";
            hiddenAction.name = "action";
            hiddenAction.value = "bulk_reset_export";
            form.appendChild(hiddenAction);
            
            if (useCustom) {
                var cpInput = document.createElement("input");
                cpInput.type = "hidden";
                cpInput.name = "custom_password";
                cpInput.value = customPass;
                form.appendChild(cpInput);
            }

            checkboxes.forEach(function(cb) {
                var input = document.createElement("input");
                input.type = "hidden";
                input.name = "selected_students[]";
                input.value = cb.value;
                form.appendChild(input);
            });
            
            var token = document.createElement("input");
            token.type = "hidden";
            token.name = "csrf_token";
            token.value = window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value;
            form.appendChild(token);

            form.submit();
            if (typeof showToast === 'function') showToast("Processing... Download will start shortly.", 'info');
        };
    };

    window.confirmBulkDelete = function() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
        if (checkboxes.length === 0) {
            if (typeof showToast === 'function') showToast("Select students first.", 'warning');
            return;
        }
        
        document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-trash-alt me-2 text-danger"></i>Bulk Deletion';
        document.getElementById('bulkModalBody').innerHTML = `
            <p class="mb-3 lead fw-bold text-dark">You are about to DELETE <span class="text-danger">${checkboxes.length}</span> students permanently.</p>
            <div class="alert alert-danger border-0 rounded-3 small">
                <i class="fas fa-exclamation-triangle me-2"></i> This only applies to records without admission lifecycle history. Lifecycle-backed students must be cancelled or archived instead.
            </div>
        `;
        
        const btn = document.getElementById('btnConfirmAction');
        btn.className = 'btn btn-danger rounded-pill px-4';
        btn.innerHTML = '<i class="fas fa-trash-alt me-2"></i>Yes, DELETE PERMANENTLY';
        
        var cfmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkConfirmModal'));
        cfmModal.show();
        
        btn.onclick = function() {
            const deleteBtn = document.getElementById('bulkDeleteBtn');
            if (deleteBtn) deleteBtn.click();
        };
    };

    const bulkForm = document.getElementById('bulkForm');
    if (bulkForm && !bulkForm.dataset.ajaxBound) {
        bulkForm.dataset.ajaxBound = '1';
        bulkForm.addEventListener('submit', function(e) {
            const action = bulkForm.querySelector('input[name="action"]')?.value || '';
            if (action !== 'bulk_delete') return;

            e.preventDefault();
            e.stopPropagation();
            const confirmBtn = document.getElementById('btnConfirmAction');
            const originalText = confirmBtn ? confirmBtn.innerHTML : '';
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Deleting...';
            }

            const formData = new FormData(bulkForm);
            formData.delete('selected_students[]');
            document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)').forEach(function(cb) {
                formData.append('selected_students[]', cb.value);
            });

            fetch(bulkForm.getAttribute('action') || 'students.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                const ok = data && data.status === 'success';
                if (typeof showToast === 'function') {
                    showToast((data && data.message) || (ok ? 'Students deleted.' : 'Unable to delete students.'), ok ? 'success' : 'error');
                }
                if (ok) {
                    const modalEl = document.getElementById('bulkConfirmModal');
                    if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    if (typeof window.loadModule === 'function') {
                        window.loadModule(window.currentModule || 'students.php', null, false);
                    }
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Unable to delete students. Please try again.', 'error');
            })
            .finally(() => {
                if (confirmBtn) {
                    confirmBtn.disabled = false;
                    confirmBtn.innerHTML = originalText;
                }
            });
        });
    }

    window.openBulkStatusModal = function() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
        if (checkboxes.length === 0) {
            if (typeof showToast === 'function') showToast("Select students first.", 'warning');
            return;
        }
        
        document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-user-shield me-2 text-warning"></i>Bulk Status Update';
        document.getElementById('bulkModalBody').innerHTML = `
            <p class="mb-3 lead fw-bold text-dark">Update status for <span class="text-warning">${checkboxes.length}</span> students.</p>
            
            <div class="mb-3 text-start">
                <label class="form-label-pro">Action</label>
                <select class="form-control-pro" id="bulkStatusSelect">
                    <option value="active">Activate Accounts</option>
                    <option value="pending_confirmation">Mark Pending Confirmation</option>
                    <option value="suspended">Suspend Accounts</option>
                </select>
            </div>

            <div class="mb-3 text-start is-hidden" id="bulkReasonDiv">
                <label class="form-label-pro">Reason for Suspension</label>
                <textarea class="form-control-pro" id="bulkReasonInput" rows="3" placeholder="e.g. Disciplinary action..."></textarea>
            </div>
        `;
        
        const btn = document.getElementById('btnConfirmAction');
        btn.className = 'btn btn-success rounded-pill px-4';
        btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Confirm Activation';
        
        window.toggleBulkStatusReason = function() {
            const type = document.getElementById('bulkStatusSelect')?.value;
            if (type === 'active') {
                document.getElementById('bulkReasonDiv')?.classList.add('is-hidden');
                btn.className = 'btn btn-success rounded-pill px-4';
                btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Confirm Activation';
            } else if (type === 'pending_confirmation') {
                document.getElementById('bulkReasonDiv')?.classList.add('is-hidden');
                btn.className = 'btn btn-warning rounded-pill px-4';
                btn.innerHTML = '<i class="fas fa-clock me-2"></i>Mark Pending Confirmation';
            } else {
                document.getElementById('bulkReasonDiv')?.classList.remove('is-hidden');
                btn.className = 'btn btn-danger rounded-pill px-4';
                btn.innerHTML = '<i class="fas fa-ban me-2"></i>Confirm Suspension';
            }
        };
        
        var cfmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkConfirmModal'));
        cfmModal.show();
        
        btn.onclick = function() {
            const statusVal = document.getElementById('bulkStatusSelect')?.value;
            const reasonVal = document.getElementById('bulkReasonInput')?.value || '';

            const originalBtnContent = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';

            const formData = new FormData();
            formData.append('action', 'bulk_status_update');
            formData.append('status_value', statusVal);
            if (statusVal === 'suspended') {
                formData.append('reason', reasonVal);
            }
            checkboxes.forEach(function(cb) {
                formData.append('selected_students[]', cb.value);
            });
            formData.append('csrf_token', window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value);

            fetch('students.php', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = originalBtnContent;
                cfmModal.hide();
                
                if (data.status === 'success') {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    if (typeof window.loadModule === 'function') {
                        window.loadModule(window.currentModule || 'students.php', null, false);
                    }
                } else {
                    if (typeof showToast === 'function') showToast(data.message || "An error occurred", 'error');
                }
            })
            .catch(err => {
                console.error(err);
                btn.disabled = false;
                btn.innerHTML = originalBtnContent;
                cfmModal.hide();
                if (typeof showToast === 'function') showToast("A network error occurred. Please refresh.", 'error');
            });
        };
    };

    // Advanced CSV Import Logic
    window.downloadStudentTemplate = function() {
        const header = "Roll No,Name,Father Name,Father CNIC,Father Profession,Religion,Admission/Form No,Gender,DOB,Address,CNIC,Phone,Parent Phone,Class,Section,Email,Technology,Program Group,Concession / Scholarship,Enrollment Date,Fee Package 1,Billing Mode 1,Installments 1,First Due Date 1,Fee Package 2,Billing Mode 2,Installments 2,First Due Date 2";
        const row1 = "101,John Doe,Mark Doe,42101-0000000-0,Engineer,Islam,FORM-101,Male,2005-01-01,\"Main St, City\",42101-2222222-2,+923001234567,+923009876543,10th,A,john@example.com,Software Engineering,CS Program Group,None,2024-03-15,ADM,one_time,,2024-03-15,REG,installments,8,2024-03-15";
        const row2 = "102,Jane Smith,David Smith,42101-1111111-1,Teacher,Islam,FORM-102,Female,2006-05-15,\"Park Ave, City\",42101-3333333-3,+923211234567,+923219876543,10th,B,,Electrical Engineering,EE Program Group,Half,2024-03-16,REG,annual,,2024-03-16,,,,";
        const csvContent = header + "\n" + row1 + "\n" + row2;

        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement("a");
        const url = URL.createObjectURL(blob);
        link.setAttribute("href", url);
        link.setAttribute("download", "student_import_template_v2.csv");
        document.body.appendChild(link);
        link.click();
        window.reportStaffTransfer?.('template');
        document.body.removeChild(link);
    };

    window.resetImport = function(e) {
        if (e) e.stopPropagation();
        const input = document.getElementById('csvFileInput');
        if (input) input.value = '';
        document.getElementById('dropZoneContent')?.classList.remove('d-none');
        document.getElementById('fileInfo')?.classList.add('d-none');
        document.getElementById('csvPreviewContainer')?.classList.add('d-none');
        const btn = document.getElementById('btnImport');
        if (btn) btn.disabled = true;
    };

    window.handleStudentCSV = function(input) {
        const file = input.files[0];
        if (!file) return;
        
        const thead = document.querySelector('#previewTable thead');
        const tbody = document.querySelector('#previewTable tbody');
        if (thead) thead.innerHTML = '';
        if (tbody) tbody.innerHTML = '';
        const pCount = document.getElementById('previewCount');
        if (pCount) pCount.innerText = '';
        
        const fName = document.getElementById('fileName');
        if (fName) fName.innerText = file.name;
        document.getElementById('dropZoneContent')?.classList.add('d-none');
        document.getElementById('fileInfo')?.classList.remove('d-none');
        const fStatus = document.getElementById('fileStatus');
        if (fStatus) fStatus.innerText = "Parsing...";
        
        const reader = new FileReader();
        reader.onload = function(e) {
            const text = e.target.result;
            const rows = parseStudentCSV(text);
            
            if (rows.length < 2) {
                renderValidationStatus(false, "File is empty or missing data.");
                return;
            }
            
            const headers = rows[0].map(h => h.trim().toLowerCase());
            const headerResult = validateStudentHeaders(headers);
            
            if (headerResult.valid) {
                const rowResult = validateRows(rows);
                if (rowResult.valid) {
                    if (fStatus) fStatus.innerText = "File parsed successfully!";
                    renderStudentPreview(rows);
                    renderValidationStatus(true, "Data matches expected format.");
                } else {
                    if (fStatus) fStatus.innerText = "Data Error";
                    renderStudentPreview(rows);
                    renderValidationStatus(false, rowResult.msg);
                }
            } else {
                if (fStatus) fStatus.innerText = "Format Error";
                renderStudentPreview(rows); 
                renderValidationStatus(false, headerResult.msg);
            }
        };
        reader.onerror = function() {
            renderValidationStatus(false, "Error reading file.");
        };
        reader.readAsText(file);
    };

    function parseStudentCSV(text) {
        const result = [];
        let row = [];
        let cell = "";
        let inQuotes = false;
        
        text = text.replace(/\r\n/g, "\n").replace(/\r/g, "\n");

        for (let i = 0; i < text.length; i++) {
            const char = text[i];
            
            if (inQuotes) {
                if (char === '"' && text[i+1] === '"') {
                    cell += '"'; i++;
                } else if (char === '"') {
                    inQuotes = false;
                } else {
                    cell += char;
                }
            } else {
                if (char === '"') {
                    inQuotes = true;
                } else if (char === ',') {
                    row.push(cell.trim()); cell = "";
                } else if (char === '\n') {
                    row.push(cell.trim());
                    if (row.length > 0 && (row.length > 1 || row[0] !== "")) result.push(row);
                    row = []; cell = "";
                } else {
                    cell += char;
                }
            }
        }
        if (cell || row.length > 0) { 
            row.push(cell.trim()); 
            if (row.length > 0 && (row.length > 1 || row[0] !== "")) result.push(row);
        }
        return result;
    }

    function validateStudentHeaders(headers) {
        if (headers.length < 5) return { valid: false, msg: "Missing columns (Required: at least 5)." };
        
        const h0 = headers[0] || '';
        const h1 = headers[1] || '';
        const valid0 = h0.includes('roll');
        const valid1 = h1.includes('name');
        
        if (!valid0) return { valid: false, msg: "First column must be Roll No." };
        if (!valid1) return { valid: false, msg: "Second column must be Student Name." };
        
        return { valid: true };
    }

    function validateRows(rows) {
        if (rows.length < 2) return { valid: false, msg: "No data rows found." };
        for (let i = 1; i < Math.min(rows.length, 10); i++) {
            const r = rows[i];
            if (!r[0]) return { valid: false, msg: `Row ${i}: Roll number is empty.` };
            if (!r[1]) return { valid: false, msg: `Row ${i}: Name is empty.` };
        }
        return { valid: true };
    }

    function renderValidationStatus(isValid, msg) {
        const statusDiv = document.getElementById('validationStatus');
        const btn = document.getElementById('btnImport');
        
        if (isValid) {
            if (statusDiv) statusDiv.innerHTML = `<span class="text-success small fw-bold"><i class="fas fa-check-circle me-1"></i> Valid Format</span>`;
            if (btn) btn.disabled = false;
        } else {
            if (statusDiv) statusDiv.innerHTML = `<span class="text-danger small fw-bold"><i class="fas fa-times-circle me-1"></i> ${msg}</span>`;
            if (btn) btn.disabled = true;
        }
        document.getElementById('csvPreviewContainer')?.classList.remove('d-none');
    }

    function renderStudentPreview(rows) {
        const tableHead = document.querySelector('#previewTable thead');
        const tableBody = document.querySelector('#previewTable tbody');
        
        if (!rows || rows.length === 0) return;

        const headers = rows[0];
        let headHtml = '<tr>';
        headers.forEach(h => headHtml += `<th>${window.escapeHTML(h)}</th>`);
        headHtml += '</tr>';
        if (tableHead) tableHead.innerHTML = headHtml;
        
        let bodyHtml = '';
        for (let i = 1; i < Math.min(rows.length, 6); i++) {
            bodyHtml += '<tr>';
            rows[i].forEach(c => bodyHtml += `<td>${window.escapeHTML(c)}</td>`);
            bodyHtml += '</tr>';
        }
        if (tableBody) tableBody.innerHTML = bodyHtml;
        const pCount = document.getElementById('previewCount');
        if (pCount) pCount.innerText = (rows.length - 1) + " rows";
    }

    window.openChangePasswordModal = function(id, name) {
        document.getElementById('cp_student_id').value = id;
        document.getElementById('cp_student_name').innerText = name;
        const modalEl = document.getElementById('changePasswordModal');
        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    const changePasswordForm = document.getElementById('changePasswordForm');
    if (changePasswordForm && !changePasswordForm.dataset.ajaxBound) {
        changePasswordForm.dataset.ajaxBound = '1';
        changePasswordForm.addEventListener('submit', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const submit = changePasswordForm.querySelector('[type="submit"]');
            const originalText = submit ? submit.innerHTML : '';
            if (submit) {
                submit.disabled = true;
                submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Updating...';
            }

            fetch(changePasswordForm.getAttribute('action') || 'students.php', {
                method: 'POST',
                body: new FormData(changePasswordForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                const ok = data && data.status === 'success';
                if (typeof showToast === 'function') {
                    showToast((data && data.message) || (ok ? 'Password updated.' : 'Unable to update password.'), ok ? 'success' : 'error');
                }
                if (ok) {
                    const modalEl = document.getElementById('changePasswordModal');
                    if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    changePasswordForm.reset();
                    if (typeof window.loadModule === 'function') {
                        window.loadModule(window.currentModule || 'students.php', null, false);
                    }
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Unable to update password. Please try again.', 'error');
            })
            .finally(() => {
                if (submit) {
                    submit.disabled = false;
                    submit.innerHTML = originalText;
                }
            });
        });
    }

    window.openSuspendModal = function(id, currentStatus, reason) {
        document.getElementById('sa_student_id').value = id;
        document.getElementById('sa_reason').value = reason || '';
        
        const typeSelect = document.getElementById('sa_type');
        const titleEl = document.getElementById('sa_title');
        const submitEl = document.getElementById('sa_submit');
        const reasonDiv = document.getElementById('sa_reason_div');

        if (currentStatus === 'suspended') {
            if (typeSelect) typeSelect.value = 'activate';
            if (titleEl) {
                titleEl.innerHTML = '<i class="fas fa-check-circle me-2 text-success"></i>Activate Account';
                titleEl.className = 'modal-title text-success';
            }
            if (submitEl) {
                submitEl.className = 'btn-modal-success';
                submitEl.innerText = 'Confirm Activation';
            }
            if (reasonDiv) reasonDiv.classList.add('is-hidden');
        } else {
            if (typeSelect) typeSelect.value = 'suspend';
            if (titleEl) {
                titleEl.innerHTML = '<i class="fas fa-ban me-2 text-danger"></i>Suspend Account';
                titleEl.className = 'modal-title text-danger';
            }
            if (submitEl) {
                submitEl.className = 'btn-modal-danger';
                submitEl.innerText = 'Confirm Suspension';
            }
            if (reasonDiv) reasonDiv.classList.remove('is-hidden');
        }
        const modalEl = document.getElementById('suspendAccountModal');
        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    window.toggleSuspendReason = function() {
        const type = document.getElementById('sa_type')?.value;
        const titleEl = document.getElementById('sa_title');
        const submitEl = document.getElementById('sa_submit');
        const reasonDiv = document.getElementById('sa_reason_div');

        if (type === 'activate') {
            if (reasonDiv) reasonDiv.classList.add('is-hidden');
            if (titleEl) {
                titleEl.className = 'modal-title text-success';
                titleEl.innerHTML = '<i class="fas fa-check-circle me-2 text-success"></i>Activate Account';
            }
            if (submitEl) {
                submitEl.className = 'btn-modal-success';
                submitEl.innerText = 'Confirm Activation';
            }
        } else {
            if (reasonDiv) reasonDiv.classList.remove('is-hidden');
            if (titleEl) {
                titleEl.className = 'modal-title text-danger';
                titleEl.innerHTML = '<i class="fas fa-ban me-2 text-danger"></i>Suspend Account';
            }
            if (submitEl) {
                submitEl.className = 'btn-modal-danger';
                submitEl.innerText = 'Confirm Suspension';
            }
        }
    };

    const suspendAccountForm = document.getElementById('suspendAccountForm');
    if (suspendAccountForm && !suspendAccountForm.dataset.ajaxBound) {
        suspendAccountForm.dataset.ajaxBound = '1';
        suspendAccountForm.addEventListener('submit', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const submit = document.getElementById('sa_submit');
            const originalText = submit ? submit.innerHTML : '';
            if (submit) {
                submit.disabled = true;
                submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';
            }

            fetch(suspendAccountForm.getAttribute('action') || 'students.php', {
                method: 'POST',
                body: new FormData(suspendAccountForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                const ok = data && data.status === 'success';
                if (typeof showToast === 'function') {
                    showToast((data && data.message) || (ok ? 'Student account updated.' : 'Unable to update account.'), ok ? 'success' : 'error');
                }
                if (ok) {
                    const modalEl = document.getElementById('suspendAccountModal');
                    if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    if (typeof window.loadModule === 'function') {
                        window.loadModule(window.currentModule || 'students.php', null, false);
                    }
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Unable to update account. Please try again.', 'error');
            })
            .finally(() => {
                if (submit) {
                    submit.disabled = false;
                    submit.innerHTML = originalText;
                }
            });
        });
    }

    // Phone Input Init
    const phoneConfig = {
        separateDialCode: true,
        initialCountry: "pk",
        preferredCountries: ["pk", "us", "ae", "gb"],
        utilsScript: "assets/vendors/intl-tel-input/js/utils.js",
    };

    function initPhoneField(id) {
        const el = document.getElementById(id);
        if (!el || typeof window.intlTelInput !== 'function') return null;
        
        try {
            if (window.intlTelInputGlobals) {
                const existing = window.intlTelInputGlobals.getInstance(el);
                if (existing) existing.destroy();
            }
            const iti = window.intlTelInput(el, phoneConfig);
            el.classList.add('iti-input-active');
            
            const validate = () => {
                const val = el.value.trim();
                if (val.length > 0) {
                    if (iti.isValidNumber()) {
                        el.classList.add('is-valid');
                        el.classList.remove('is-invalid');
                    } else {
                        el.classList.add('is-invalid');
                        el.classList.remove('is-valid');
                    }
                } else {
                    el.classList.remove('is-valid', 'is-invalid');
                }
            };

            el.addEventListener('keyup', validate);
            el.addEventListener('change', validate);
            el.addEventListener('countrychange', validate);
            el.addEventListener('blur', function() {
                if (iti.isValidNumber()) el.value = iti.getNumber();
            });
            return iti;
        } catch(e) {
            console.warn("IntlTelInput init failed:", e);
            return null;
        }
    }

    const addPhoneIti = initPhoneField('add_phone');
    const addParentPhoneIti = initPhoneField('add_parent_phone');
    const editPhoneIti = initPhoneField('edit_phone');
    const editParentPhoneIti = initPhoneField('edit_parent_phone');

    window.setEditPhone = function(studentPhone, parentPhone) {
        if (editPhoneIti) editPhoneIti.setNumber(studentPhone || "");
        if (editParentPhoneIti) editParentPhoneIti.setNumber(parentPhone || "");
    };

    window.confirmStudentAdmission = function(studentId, studentName) {
        if (!studentId) return;
        const message = `Confirm final admission for ${studentName || 'this student'}? Required payments and student details will be checked before activation.`;
        const runConfirm = function() {
            const formData = new FormData();
            formData.append('action', 'confirm_admission');
            formData.append('student_id', studentId);
            formData.append('csrf_token', window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '');

            const context = document.getElementById('studentsContext')?.value === 'admission'
                ? '?context=admission'
                : '';
            fetch('students.php' + context, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    const delivery = data.email_delivery?.status || 'skipped';
                    const messages = {
                        sent: 'Admission confirmed and account setup email sent.',
                        queued: 'Admission confirmed and account setup email queued.',
                        simulated: 'Admission confirmed; email simulation is enabled, so no message was delivered.',
                        skipped: 'Admission confirmed; email is disabled, so no message was delivered.',
                        failed: 'Admission confirmed, but the account setup email failed.',
                    };
                    const message = messages[delivery] || messages.failed;
                    if (typeof showToast === 'function') showToast(message, delivery === 'sent' || delivery === 'queued' ? 'success' : 'warning');
                    window.studentsPageRequestLocked = false;
                    if (typeof window.filterStudents === 'function') window.filterStudents();
                } else if (typeof showToast === 'function') {
                    showToast(data.message || 'Admission confirmation failed.', 'error');
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Admission confirmation failed. Please retry.', 'error');
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Confirm Admission', message, runConfirm);
            return;
        }
        if (typeof showToast === 'function') showToast('Confirmation dialog unavailable. Please reload the page.', 'error');
    };

    window.studentsPermanentDeleteState = window.studentsPermanentDeleteState || { studentId: 0, ready: false, otpSent: false };
    const permanentDeleteState = window.studentsPermanentDeleteState;

    function permanentDeleteRequest(action, values) {
        const body = new FormData();
        body.append('action_fetch', action);
        body.append('csrf_token', window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '');
        Object.entries(values || {}).forEach(([key, value]) => body.append(key, value == null ? '' : String(value)));
        const context = document.getElementById('studentsContext')?.value === 'admission' ? '?context=admission' : '';
        return fetch('students.php' + context, {
            method: 'POST',
            body,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(async response => {
            const data = await response.json().catch(() => ({ status: 'error', message: 'Invalid server response.' }));
            if (!response.ok && !data.message) data.message = 'Request failed.';
            return data;
        });
    }

    function renderPermanentDeletePreview(data) {
        const loading = document.getElementById('permanentDeleteLoading');
        const content = document.getElementById('permanentDeleteContent');
        const blocked = document.getElementById('permanentDeleteBlocked');
        const confirm = document.getElementById('permanentDeleteConfirm');
        if (loading) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(loading);
            else if (window.SASkeleton) window.SASkeleton.hide(loading);
            loading.classList.add('d-none');
        }
        if (content) content.classList.remove('d-none');
        if (!data || data.status !== 'success') {
            if (blocked) {
                blocked.textContent = data?.message || 'Unable to inspect this student.';
                blocked.classList.remove('d-none');
            }
            permanentDeleteState.ready = false;
            if (confirm) confirm.disabled = true;
            return;
        }

        const student = data.student || {};
        const target = document.getElementById('permanentDeleteTarget');
        if (target) target.textContent = `${student.name || 'Student'} (${student.roll_no || '-'})`;
        const hint = document.getElementById('permanentDeleteOtpHint');
        if (hint) hint.textContent = data.otp_email ? `Code will be sent to ${data.otp_email}.` : 'Registered license email is unavailable.';

        const counts = Object.entries(data.dependencies || {}).filter(([, count]) => Number(count) > 0);
        const summary = document.getElementById('permanentDeleteDependencySummary');
        if (summary) summary.textContent = counts.length
            ? 'Records that will be removed or anonymized: ' + counts.map(([table, count]) => `${table} (${count})`).join(', ')
            : 'No dependent records found.';

        permanentDeleteState.ready = Boolean(data.ready_to_delete);
        permanentDeleteState.otpSent = false;
        if (blocked) {
            blocked.textContent = data.blocked_reason || '';
            blocked.classList.toggle('d-none', permanentDeleteState.ready || !data.blocked_reason);
        }
        if (confirm) confirm.disabled = true;
    }

    function loadPermanentDeletePreview(studentId) {
        return permanentDeleteRequest('student_delete_preview', { student_id: studentId })
            .then(data => renderPermanentDeletePreview(data))
            .catch(() => renderPermanentDeletePreview({ status: 'error', message: 'Unable to inspect this student.' }));
    }

    window.openPermanentDeleteModal = function(button) {
        const modalElement = document.getElementById('permanentDeleteModal');
        if (!modalElement) return;
        Object.assign(permanentDeleteState, { studentId: Number.parseInt(button.dataset.studentId || '0', 10), ready: false, otpSent: false });
        document.getElementById('permanentDeleteStudentId').value = String(permanentDeleteState.studentId);
        ['permanentDeleteReason', 'permanentDeletePassword', 'permanentDeleteTypedRoll', 'permanentDeleteOtp'].forEach(id => {
            const field = document.getElementById(id);
            if (field) field.value = '';
        });
        const loading = document.getElementById('permanentDeleteLoading');
        const content = document.getElementById('permanentDeleteContent');
        const blocked = document.getElementById('permanentDeleteBlocked');
        if (modalElement.dataset.dependencyLoaderCleanupBound !== '1') {
            modalElement.dataset.dependencyLoaderCleanupBound = '1';
            modalElement.addEventListener('hidden.bs.modal', function () {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(loading);
                else if (window.SASkeleton) window.SASkeleton.hide(loading);
            });
        }
        if (loading) {
            loading.classList.remove('d-none');
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.showPermanentDeleteDependencies(loading);
            else if (window.SASkeleton) window.SASkeleton.replace(loading, 'details', 'Checking student dependencies');
            else loading.textContent = 'Checking student dependencies…';
        }
        if (content) content.classList.add('d-none');
        if (blocked) blocked.classList.add('d-none');
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
        loadPermanentDeletePreview(permanentDeleteState.studentId);
    };

    function sendPermanentDeleteOtp() {
        if (!permanentDeleteState.ready) {
            if (typeof showToast === 'function') showToast('This student is not ready for permanent removal.', 'warning');
            return;
        }
        const button = document.getElementById('permanentDeleteSendOtp');
        if (button) button.disabled = true;
        permanentDeleteRequest('student_delete_send_otp', {
            student_id: permanentDeleteState.studentId
        }).then(data => {
            if (typeof showToast === 'function') showToast(data.message || 'Request completed.', data.status === 'success' ? 'success' : 'error');
            permanentDeleteState.otpSent = data.status === 'success';
            const confirm = document.getElementById('permanentDeleteConfirm');
            if (confirm) confirm.disabled = !permanentDeleteState.otpSent;
        }).catch(() => {
            if (typeof showToast === 'function') showToast('Unable to send the verification code.', 'error');
        }).finally(() => {
            if (button) button.disabled = false;
        });
    }

    function executePermanentDelete() {
        const button = document.getElementById('permanentDeleteConfirm');
        if (!permanentDeleteState.ready || !permanentDeleteState.otpSent) return;
        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Removing…';
        }
        permanentDeleteRequest('student_delete_execute', {
            student_id: permanentDeleteState.studentId,
            password: document.getElementById('permanentDeletePassword')?.value || '',
            otp: document.getElementById('permanentDeleteOtp')?.value || '',
            typed_roll: document.getElementById('permanentDeleteTypedRoll')?.value || '',
            reason: document.getElementById('permanentDeleteReason')?.value || ''
        }).then(data => {
            if (typeof showToast === 'function') showToast(data.message || 'Request completed.', data.status === 'success' ? 'success' : 'error');
            if (data.status === 'success') {
                const modal = document.getElementById('permanentDeleteModal');
                if (modal) bootstrap.Modal.getInstance(modal)?.hide();
                window.filterStudents?.();
            } else if (button) {
                button.disabled = false;
            }
        }).catch(() => {
            if (typeof showToast === 'function') showToast('Unable to permanently remove this student.', 'error');
            if (button) button.disabled = false;
        }).finally(() => {
            if (button) button.innerHTML = '<i class="fas fa-trash-alt me-1"></i>Permanently Remove Student';
        });
    }

    // Global event delegation is bound once because this file can be re-executed by SPA navigation.
    const sbtePrerequisiteFields = ['registration_form_number', 'form_issue_date'];
    const sbtePrimaryPaymentFields = ['amount', 'bank_submission_date', 'challan_number'];

    function sbtePaymentField(index, name) {
        return document.getElementById(`sbte_payment_${index}_${name}`);
    }

    function resetSbtePaymentRows() {
        document.querySelectorAll('#sbtePaymentEntries .sbte-payment-entry').forEach((row, index) => {
            row.classList.toggle('d-none', index > 0);
            row.querySelectorAll('.sbte-payment-field').forEach((field) => { field.value = ''; });
        });
    }

    function localIsoDate() {
        const now = new Date();
        const offset = now.getTimezoneOffset() * 60000;
        return new Date(now.getTime() - offset).toISOString().slice(0, 10);
    }

    function syncSbteMilestones() {
        const returnedToggle = document.getElementById('sbteFormReturnedToggle');
        const returnedDate = document.getElementById('sbte_form_returned_date');
        const returnedWrap = document.getElementById('sbteFormReturnedDateWrap');
        const returnedHelp = document.getElementById('sbteFormReturnedHelp');
        const sentToggle = document.getElementById('sbteSentToggle');
        const sentDate = document.getElementById('sbte_sbte_forward_date');
        const sentWrap = document.getElementById('sbteSentDateWrap');
        const sentHelp = document.getElementById('sbteSentHelp');
        const status = document.getElementById('sbteLifecycleStatus');
        if (!returnedToggle || !returnedDate || !sentToggle || !sentDate) return;

        const canManage = window.canManageSbteRegistration === true;
        const prerequisitesComplete = sbtePrerequisiteFields.every((name) => String(document.getElementById(`sbte_${name}`)?.value || '').trim() !== '');
        document.querySelectorAll('#sbteRegistrationForm [data-sbte-requires-prerequisites="true"]').forEach((field) => {
            field.disabled = !canManage || !prerequisitesComplete || field.closest('.sbte-payment-entry')?.classList.contains('d-none');
        });
        const primaryPaymentComplete = sbtePrimaryPaymentFields.every((name) => String(sbtePaymentField(0, name)?.value || '').trim() !== '');
        const visiblePaymentRows = Array.from(document.querySelectorAll('#sbtePaymentEntries .sbte-payment-entry:not(.d-none)'));
        const allVisiblePaymentsComplete = visiblePaymentRows.every((row) =>
            sbtePrimaryPaymentFields.every((name) => String(sbtePaymentField(Number(row.dataset.paymentIndex), name)?.value || '').trim() !== '')
        );
        const addLateFee = document.getElementById('sbteAddLateFee');
        if (addLateFee) addLateFee.disabled = !canManage || !prerequisitesComplete || !allVisiblePaymentsComplete || visiblePaymentRows.length >= 4;
        const progressiveHelp = document.getElementById('sbteProgressiveHelp');
        if (progressiveHelp) progressiveHelp.textContent = prerequisitesComplete
            ? (allVisiblePaymentsComplete ? `${visiblePaymentRows.length} fee round${visiblePaymentRows.length === 1 ? '' : 's'} recorded; add a late fee when required.` : 'Complete the current fee amount, bank date, and challan number before adding another round.')
            : 'Complete steps 1 and 2 to unlock the registration fee.';
        returnedToggle.disabled = !canManage || (!primaryPaymentComplete && !returnedToggle.checked);
        returnedWrap?.classList.toggle('d-none', !returnedToggle.checked);
        returnedDate.required = returnedToggle.checked && canManage;
        if (returnedHelp) returnedHelp.textContent = primaryPaymentComplete
            ? 'Record the date the completed form was received from the student.'
            : 'Complete the first five fields to enable this status.';

        sentToggle.disabled = !canManage || !returnedToggle.checked || (!allVisiblePaymentsComplete && !sentToggle.checked);
        sentWrap?.classList.toggle('d-none', !sentToggle.checked);
        sentDate.required = sentToggle.checked && canManage;
        if (sentHelp) sentHelp.textContent = returnedToggle.checked
            ? (allVisiblePaymentsComplete ? 'Record the date the registration dossier was sent to SBTE.' : 'Complete every added fee round before sending it to SBTE.')
            : 'Mark the form as returned before sending it to SBTE.';

        if (status) {
            if (sentToggle.checked) status.textContent = 'Sent to SBTE';
            else if (returnedToggle.checked) status.textContent = 'REG Received';
            else if (document.getElementById('sbte_form_issue_date')?.value) status.textContent = 'Issued — Awaiting Return';
            else status.textContent = 'Not Issued';
        }
    }

    function updateSbteProgress() {
        const fields = [
            ...sbtePrerequisiteFields.map((name) => document.getElementById(`sbte_${name}`)),
            ...sbtePrimaryPaymentFields.map((name) => sbtePaymentField(0, name)),
            document.getElementById('sbte_form_returned_date'),
            document.getElementById('sbte_sbte_forward_date')
        ].filter(Boolean);
        const completed = fields.filter((field) => String(field.value || '').trim() !== '').length;
        const progress = document.getElementById('sbteProgress');
        if (progress) progress.textContent = `${completed} of 7 core fields`;
        syncSbteMilestones();
    }

    async function sbteRequest(action, values) {
        const body = new FormData();
        body.append('action_fetch', action);
        body.append('csrf_token', window.currentCsrfToken || '');
        Object.entries(values).forEach(([key, value]) => {
            if (Array.isArray(value)) value.forEach((item) => body.append(`${key}[]`, item));
            else body.append(key, value ?? '');
        });
        const response = await fetch('students.php?context=examination', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body
        });
        const payload = await response.json();
        if (!response.ok || payload.status !== 'success') throw new Error(payload.message || 'Unable to process the SBTE registration record.');
        return payload;
    }

    const queue = document.getElementById('sbteQueue');
    if (queue) {
        const rows = queue.querySelector('#sbteQueueRows');
        const status = queue.querySelector('#sbteQueueStatus');
        const more = queue.querySelector('#sbteMore');
        let generation = 0;
        let changed = false;
        function element(tag, style, text) {
            const node = document.createElement(tag);
            node.className = style;
            node.textContent = text;
            return node;
        }
        function fields(record) {
            const values = {
                'Form number': record.registration_form_number,
                'Issued': record.form_issue_date,
                'Returned': record.form_returned_date,
                'Dispatch': record.sbte_forward_date || 'Received · dispatch reversed'
            };
            record.payments.forEach((payment, i) => {
                const name = i ? 'Late fee ' + i : 'Registration fee';
                values[name] = payment.amount;
                values[name + ' bank date'] = payment.bank_submission_date;
                values[name + ' challan'] = payment.challan_number;
            });
            return values;
        }
        function renderCorrection(item) {
            const card = element('details', 'border rounded-3 p-3 mb-3 text-break', '');
            const title = '#' + item.id + ' · ' + item.name + ' · ' + item.roll_no + ' · ' + item.session_name;
            const summary = element('summary', 'fw-semibold', title);
            const tone = {pending:'warning', approved:'success', rejected:'danger', withdrawn:'secondary'}[item.state];
            summary.append(element('span', 'badge rounded-pill ms-2 text-capitalize bg-' + tone + '-subtle text-' + tone + '-emphasis', item.state));
            card.append(summary);
            card.append(element('p','mt-3 mb-1 small text-muted',(item.requester || 'Former staff') + ' · ' + item.requested_at));
            card.append(element('p','mb-2',item.reason));
            const before = fields(item.before_json);
            const after = fields(item.proposed_json);
            for (const [key, value] of Object.entries(after)) {
                if (before[key] === value) continue;
                const line = element('div','row g-2 border-top py-2 small','');
                line.append(element('strong','col-12 col-sm-4',key),
                    element('span','col-6 col-sm-4 text-muted','Original · ' + (before[key] ?? '—')),
                    element('span','col-6 col-sm-4 fw-semibold','Proposed · ' + value));
                card.append(line);
            }
            if (item.state !== 'pending') {
                card.append(element('p','small text-muted mt-3 mb-1',(item.reviewer || 'Former staff') + ' · ' + item.decided_at),
                    element('p','mb-0',item.decision_note));
                return card;
            }
            const note = element('textarea','form-control my-3','');
            note.placeholder = item.own ? 'Reason for withdrawal' : 'Reason for your decision';
            note.setAttribute('aria-label',note.placeholder);
            note.maxLength = 500;
            const buttons = element('div','d-flex flex-wrap gap-2','');
            note.addEventListener('input', () => {
                note.classList.remove('is-invalid');
                note.removeAttribute('aria-invalid');
            });
            card.append(note,buttons);
            const actions = item.own ? {withdrawn:'Withdraw request'} : {approved:'Approve changes',rejected:'Reject'};
            for (const [decision,label] of Object.entries(actions)) {
                const button = element('button','btn rounded-pill ' + (decision==='approved'?'btn-primary':'btn-outline-danger'),label);
                button.type = 'button';
                button.onclick = async () => {
                    if (!note.value.trim()) {
                        note.classList.add('is-invalid');
                        note.setAttribute('aria-invalid','true');
                        note.focus();
                        window.showToast?.(item.own ? 'Enter a reason for withdrawal.' : 'Enter a reason for your decision.', 'danger');
                        return;
                    }
                    buttons.inert = true;
                    try {
                        const result = await sbteRequest('sbte_correct',{correction_id:item.id,decision,note:note.value});
                        changed ||= decision === 'approved';
                        window.showToast?.(result.message,'success');
                        await loadQueue();
                    } catch (error) { window.showToast?.(error.message,'danger'); }
                    finally { buttons.inert = false; }
                };
                buttons.append(button);
            }
            return card;
        }
        async function loadQueue(before = 0) {
            const current = ++generation;
            if (!before) rows.textContent = 'Loading requests…';
            more.hidden = true;
            try {
                const data = await sbteRequest('sbte_queue',{history:status.value,before_id:before});
                if (generation !== current) return;
                if (!before) {
                    rows.replaceChildren();
                    if (!data.rows.length) {
                        const empty = queue.querySelector('#sbteQueueEmpty').content.cloneNode(true);
                        if (status.value === '1') {
                            empty.querySelector('h3').textContent = 'No decisions yet';
                            empty.querySelector('p').textContent = 'Approved, rejected and withdrawn requests will appear here.';
                        }
                        rows.append(empty);
                    }
                }
                data.rows.forEach(item => rows.append(renderCorrection(item)));
                more.hidden = !data.next;
                more.onclick = () => loadQueue(data.next);
            } catch (error) {
                if (current !== generation) return;
                if (!before) rows.replaceChildren();
                else more.hidden = false;
                window.showToast?.(error.message,'danger');
            }
        }
        document.getElementById('sbteQueueOpen').onclick = () => {
            bootstrap.Modal.getOrCreateInstance(queue).show();
            loadQueue();
        };
        status.onchange = () => loadQueue();
        queue.addEventListener('hidden.bs.modal', () => {
            ++generation;
            rows.replaceChildren();
            if (changed) window.location.reload();
        });
    }

    window.openBulkSbteForward = function() {
        const selected = Array.from(document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)'));
        if (!selected.length) {
            if (typeof window.showToast === 'function') window.showToast('Select students first.', 'warning');
            return;
        }
        const sessions = [...new Set(selected.map((box) => box.dataset.sessionId).filter(Boolean))];
        if (sessions.length !== 1) {
            if (typeof window.showToast === 'function') window.showToast('Select students from one academic session.', 'warning');
            return;
        }
        const modalElement = document.getElementById('bulkConfirmModal');
        const confirmButton = document.getElementById('btnConfirmAction');
        if (!modalElement || !confirmButton) return;
        document.getElementById('bulkModalTitle').innerHTML = '<i class="fas fa-paper-plane me-2 text-primary"></i>Send to SBTE';
        document.getElementById('bulkModalBody').innerHTML = `
            <p class="student-modal-summary mb-3">Send <strong class="text-primary">${selected.length}</strong> selected application(s) to SBTE.</p>
            <div class="mb-3 text-start"><label class="form-label-pro" for="bulkSbteForwardDate">Sent date</label><input type="date" class="form-control-pro" id="bulkSbteForwardDate" value="${localIsoDate()}" max="${localIsoDate()}"></div>
            <div class="alert alert-light border small mb-0"><i class="fas fa-circle-info text-primary me-2"></i>Only forms already marked <strong>REG Received</strong> will be sent. Others will be skipped.</div>`;
        confirmButton.className = 'btn btn-primary rounded-pill px-4';
        confirmButton.innerHTML = '<i class="fas fa-paper-plane me-2"></i>Send to SBTE';
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
        modal.show();
        confirmButton.onclick = async function() {
            const original = confirmButton.innerHTML;
            confirmButton.disabled = true;
            confirmButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending...';
            try {
                const payload = await sbteRequest('sbte_bulk_forward', {
                    student_ids: selected.map((box) => box.value),
                    session_id: sessions[0],
                    forward_date: document.getElementById('bulkSbteForwardDate')?.value || ''
                });
                modal.hide();
                if (typeof window.showToast === 'function') window.showToast(payload.message, 'success');
                window.filterStudents?.();
            } catch (error) {
                if (typeof window.showToast === 'function') window.showToast(error.message, 'error');
            } finally {
                confirmButton.disabled = false;
                confirmButton.innerHTML = original;
            }
        };
    };

    window.openSbteRegistration = async function(button) {
        const modalElement = document.getElementById('sbteRegistrationModal');
        const form = document.getElementById('sbteRegistrationForm');
        if (!modalElement || !form) return;
        form.reset();
        form.noValidate = true;
        form.querySelectorAll('[aria-invalid="true"]').forEach(clearSbteInvalid);
        delete form.dataset.revision;
        delete form.dataset.correcting;
        const details = form.querySelector('#sbteDetails');
        const locked = form.querySelector('#sbteLocked');
        const save = form.querySelector('#sbteRegistrationSave');
        const reason = form.querySelector('#sbteReason');
        details.disabled = true;
        locked.hidden = true;
        if (save) save.hidden = true;
        reason.required = false;
        form.querySelector('#sbteReasonBox').hidden = true;
        const propose = form.querySelector('#sbtePropose');
        if (propose) propose.onclick = () => {
            form.dataset.correcting = '1';
            details.disabled = false;
            locked.hidden = true;
            form.querySelector('#sbteReasonBox').hidden = false;
            reason.required = true;
            save.hidden = false;
            save.textContent = 'Submit for review';
            reason.focus();
        };
        resetSbtePaymentRows();
        document.getElementById('sbteFormReturnedToggle').checked = false;
        document.getElementById('sbteSentToggle').checked = false;
        document.getElementById('sbteStudentId').value = button.dataset.studentId || '';
        document.getElementById('sbteSessionId').value = button.dataset.sessionId || '';
        updateSbteProgress();
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
        modal.show();
        const modalBody = modalElement.querySelector('.modal-body');
        if (window.SAStudentModalLoaders) window.SAStudentModalLoaders.showSbte(modalBody);
        else if (window.SASkeleton) window.SASkeleton.show(modalBody, 'form', 'Loading SBTE registration');
        try {
            const payload = await sbteRequest('sbte_registration_data', {
                student_id: button.dataset.studentId,
                session_id: button.dataset.sessionId
            });
            if (document.getElementById('sbteStudentId').value !== button.dataset.studentId ||
                document.getElementById('sbteSessionId').value !== button.dataset.sessionId) return;
            const student = payload.student || {};
            const registration = payload.registration || {};
            form.dataset.revision = registration.revision || '';
            const sent = Boolean(registration.sbte_forward_date);
            details.disabled = sent || !window.canManageSbteRegistration;
            locked.hidden = !sent;
            if (save) {
                save.hidden = sent;
                save.textContent = 'Save Progress';
            }
            const setText = (id, value) => { const element = document.getElementById(id); if (element) element.textContent = value || '—'; };
            setText('sbteStudentName', student.name);
            setText('sbteStudentRoll', student.roll_no);
            setText('sbteStudentCnic', student.cnic);
            setText('sbteStudentFather', student.father_name);
            setText('sbteStudentClass', [student.class_name, student.section ? `Section ${student.section}` : ''].filter(Boolean).join(' / '));
            setText('sbteStudentSession', student.session_name);
            ['registration_form_number', 'form_issue_date', 'form_returned_date', 'sbte_forward_date'].forEach((name) => {
                const field = document.getElementById(`sbte_${name}`);
                if (field) field.value = registration[name] ?? '';
            });
            (registration.payments || []).slice(0, 4).forEach((payment, index) => {
                const row = document.querySelector(`#sbtePaymentEntries .sbte-payment-entry[data-payment-index="${index}"]`);
                if (row) row.classList.remove('d-none');
                sbtePrimaryPaymentFields.forEach((name) => {
                    const field = sbtePaymentField(index, name);
                    if (field) field.value = payment[name] ?? '';
                });
            });
            document.getElementById('sbteFormReturnedToggle').checked = Boolean(registration.form_returned_date);
            document.getElementById('sbteSentToggle').checked = Boolean(registration.sbte_forward_date);
            updateSbteProgress();
        } catch (error) {
            modal.hide();
            if (typeof window.showToast === 'function') window.showToast(error.message, 'error');
        } finally {
            if (window.SAStudentModalLoaders) window.SAStudentModalLoaders.hide(modalBody);
            else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
        }
    };

    if (!window.studentsGlobalHandlersBound) {
        window.studentsGlobalHandlersBound = true;

        document.addEventListener('keydown', function(e) {
            if (e.target && e.target.id === 'liveSearch' && e.key === 'Enter') {
                e.preventDefault();
                window.filterStudents(1);
            }
        });

        document.addEventListener('click', function(e) {
        const impersonateBtn = e.target.closest('.js-btn-impersonate-student');
        if (impersonateBtn) {
            e.preventDefault();
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = typeof window.getAjaxTargetUrl === 'function'
                ? window.getAjaxTargetUrl('impersonation.php')
                : 'impersonation.php';
            form.innerHTML = '<input type="hidden" name="action" value="start">'
                + '<input type="hidden" name="student_id">'
                + '<input type="hidden" name="csrf_token">';
            form.elements.student_id.value = impersonateBtn.dataset.studentId || '';
            form.elements.csrf_token.value = window.currentCsrfToken || '';
            document.body.appendChild(form);
            form.submit();
            return;
        }

        const lifecycleBtn = e.target.closest('.js-btn-lifecycle');
        if (lifecycleBtn) {
            if (typeof window.openLifecycleModal === 'function') {
                window.openLifecycleModal(lifecycleBtn.dataset.studentId, lifecycleBtn.dataset.studentName);
            } else if (typeof window.showToast === 'function') {
                window.showToast('Admission lifecycle is unavailable. Please reload the page.', 'error');
            }
            return;
        }

        const editBtn = e.target.closest('.js-btn-edit-student');
        if (editBtn) {
            window.editStudent(editBtn);
            return;
        }

        const sbteBtn = e.target.closest('.js-btn-sbte-registration');
        if (sbteBtn) {
            window.openSbteRegistration(sbteBtn);
            return;
        }

        const addSbtePayment = e.target.closest('#sbteAddLateFee');
        if (addSbtePayment) {
            const nextRow = document.querySelector('#sbtePaymentEntries .sbte-payment-entry.d-none');
            if (nextRow) nextRow.classList.remove('d-none');
            updateSbteProgress();
            return;
        }

        const removeSbtePayment = e.target.closest('.js-remove-sbte-payment');
        if (removeSbtePayment) {
            const visibleRows = Array.from(document.querySelectorAll('#sbtePaymentEntries .sbte-payment-entry:not(.d-none)'));
            const row = removeSbtePayment.closest('.sbte-payment-entry');
            if (row !== visibleRows[visibleRows.length - 1]) {
                if (typeof window.showToast === 'function') window.showToast('Remove the latest late-fee round first.', 'warning');
                return;
            }
            row.querySelectorAll('.sbte-payment-field').forEach((field) => { field.value = ''; });
            row.classList.add('d-none');
            updateSbteProgress();
            return;
        }

        const admissionQueueBtn = e.target.closest('.js-admission-queue-filter');
        if (admissionQueueBtn) {
            const selectedQueue = admissionQueueBtn.classList.contains('is-active')
                ? ''
                : (admissionQueueBtn.dataset.admissionQueue || '');
            document.querySelectorAll('.admission-queue-filters .js-admission-queue-filter[data-admission-queue]').forEach((button) => {
                const isActive = selectedQueue !== '' && button.dataset.admissionQueue === selectedQueue;
                button.classList.toggle('is-active', isActive);
                button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
            const queueInput = document.getElementById('admissionQueueFilter');
            if (queueInput) queueInput.value = selectedQueue;
            window.filterStudents(1);
            return;
        }

        const sbteStatusBtn = e.target.closest('.js-sbte-status-filter');
        if (sbteStatusBtn) {
            const filter = document.getElementById('sbteStatusFilter');
            const selectedStatus = sbteStatusBtn.classList.contains('is-active')
                ? 'all'
                : (sbteStatusBtn.dataset.sbteStatus || 'all');
            if (filter) filter.value = selectedStatus;
            window.filterStudents(1);
            return;
        }

        const missingDetailsBtn = e.target.closest('.js-btn-edit-missing-details');
        if (missingDetailsBtn) {
            const sourceEditBtn = document.getElementById(missingDetailsBtn.dataset.editTarget || '');
            if (missingDetailsBtn.dataset.missingMessage && typeof window.showToast === 'function') {
                window.showToast('Still required: ' + missingDetailsBtn.dataset.missingMessage, 'warning');
            }
            if (sourceEditBtn) window.editStudent(sourceEditBtn);
            return;
        }

        const pageBtn = e.target.closest('.js-student-page');
        if (pageBtn) {
            e.preventDefault();
            if (pageBtn.closest('.page-item')?.classList.contains('disabled')) return;
            window.filterStudents(parseInt(pageBtn.dataset.page || '1', 10));
            return;
        }

        const viewBtn = e.target.closest('.js-btn-view-details');
        if (viewBtn) {
            window.viewStudentDetails(viewBtn.dataset.username || viewBtn.dataset.studentToken);
            return;
        }

        const idCardBtn = e.target.closest('.js-btn-export-id-card');
        if (idCardBtn) {
            const studentId = Number.parseInt(idCardBtn.dataset.studentId || '0', 10);
            if (studentId < 1) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = window.SAUrls ? window.SAUrls.appPath('print-id-cards') : 'print-id-cards';
            form.target = '_blank';
            [['ids', String(studentId)], ['csrf_token', window.currentCsrfToken || '']].forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
            form.remove();
            return;
        }

        const passBtn = e.target.closest('.js-btn-change-pass');
        if (passBtn) {
            window.openChangePasswordModal(passBtn.dataset.studentId, passBtn.dataset.studentName);
            return;
        }

        const suspendBtn = e.target.closest('.js-btn-suspend');
        if (suspendBtn) {
            window.openSuspendModal(suspendBtn.dataset.studentId, suspendBtn.dataset.studentStatus, suspendBtn.dataset.reason);
            return;
        }

        const permanentDeleteBtn = e.target.closest('.js-btn-permanent-delete');
        if (permanentDeleteBtn) {
            window.openPermanentDeleteModal(permanentDeleteBtn);
            return;
        }

        if (e.target.closest('#permanentDeleteSendOtp')) {
            sendPermanentDeleteOtp();
            return;
        }

        if (e.target.closest('#permanentDeleteConfirm')) {
            executePermanentDelete();
            return;
        }

        const confirmAdmissionBtn = e.target.closest('.js-btn-confirm-admission');
        if (confirmAdmissionBtn) {
            window.confirmStudentAdmission(confirmAdmissionBtn.dataset.studentId, confirmAdmissionBtn.dataset.studentName);
            return;
        }

        const exportAction = e.target.closest('[data-students-action]');
        if (exportAction?.dataset.studentsAction === 'reset-filters') {
            const context = document.getElementById('studentsContext')?.value || 'academic';
            const resetUrl = context && context !== 'academic'
                ? 'students.php?context=' + encodeURIComponent(context)
                : 'students.php';
            if (typeof window.loadModule === 'function') window.loadModule(resetUrl);
            else window.location.href = resetUrl;
            return;
        }
        if (exportAction?.dataset.studentsAction === 'open-export-modal') {
            window.openStudentExportModal();
            return;
        }
        if (exportAction?.dataset.studentsAction === 'select-all-export-columns') {
            window.setStudentExportColumns(true);
            return;
        }
        if (exportAction?.dataset.studentsAction === 'clear-export-columns') {
            window.setStudentExportColumns(false);
            return;
        }
        if (exportAction?.dataset.studentsAction === 'export') {
            window.exportStudentsDirectory(exportAction.dataset.format || 'csv');
            return;
        }
        if (e.target && e.target.id === 'downloadTemplateBtn') {
            window.downloadStudentTemplate();
        }
        const dropZone = e.target.closest('#dropZone');
        if (dropZone && e.target.id !== 'resetImportBtn') {
            document.getElementById('csvFileInput')?.click();
        }
        if (e.target && e.target.id === 'resetImportBtn') {
            window.resetImport(e);
        }
        if (e.target && e.target.id === 'clearSearchIcon') {
            window.clearStudentSearch();
        }
        if (e.target.closest('#floatBtnStatus')) {
            window.openBulkStatusModal();
        }
        if (e.target.closest('#floatBtnSbte')) {
            window.openBulkSbteForward();
        }
        if (e.target.closest('#floatBtnDelete')) {
            window.confirmBulkDelete();
        }
    });

    function clearSbteInvalid(field) {
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
    }

    document.addEventListener('input', function(e) {
        if (e.target.form?.id === 'sbteRegistrationForm' && e.target.validity.valid) clearSbteInvalid(e.target);
    });

    document.addEventListener('submit', function(e) {
        if (e.target && e.target.id === 'sbteRegistrationForm') {
            e.preventDefault();
            if (!window.canManageSbteRegistration) return;
            const form = e.target;
            const invalid = form.querySelectorAll('input:invalid, select:invalid, textarea:invalid');
            if (invalid.length) {
                invalid.forEach(field => {
                    field.classList.add('is-invalid');
                    field.setAttribute('aria-invalid', 'true');
                });
                const first = invalid[0];
                first.focus();
                const label = first.labels?.[0]?.textContent.trim() || 'Registration';
                window.showToast(label + ' — ' + first.validationMessage, 'danger');
                return;
            }
            const button = document.getElementById('sbteRegistrationSave');
            const values = Object.fromEntries(new FormData(form).entries());
            if (button) button.disabled = true;
            values.revision = form.dataset.revision || '';
            if (form.dataset.correcting) {
                values.decision = 'request';
                if (!form.querySelector('#sbteSentToggle').checked) {
                    values.recall = '1';
                    values.sbte_forward_date = '';
                }
            }
            sbteRequest(form.dataset.correcting ? 'sbte_correct' : 'sbte_registration_save', values).then((payload) => {
                if (typeof window.showToast === 'function') window.showToast(payload.message || 'SBTE registration saved.', 'success');
                bootstrap.Modal.getInstance(document.getElementById('sbteRegistrationModal'))?.hide();
            }).catch((error) => {
                if (typeof window.showToast === 'function') window.showToast(error.message, 'error');
            }).finally(() => {
                if (button) button.disabled = false;
            });
            return;
        }
        if (e.target && e.target.id === 'studentExportForm') {
            window.submitStudentExport(e);
        }
    });

        document.addEventListener('change', function(e) {
            if (e.target?.id === 'sbteFormReturnedToggle') {
                const returnedDate = document.getElementById('sbte_form_returned_date');
                if (e.target.checked && returnedDate && !returnedDate.value) returnedDate.value = localIsoDate();
                if (!e.target.checked && returnedDate) {
                    returnedDate.value = '';
                    const sentToggle = document.getElementById('sbteSentToggle');
                    const sentDate = document.getElementById('sbte_sbte_forward_date');
                    if (sentToggle) sentToggle.checked = false;
                    if (sentDate) sentDate.value = '';
                }
                updateSbteProgress();
                return;
            }
            if (e.target?.id === 'sbteSentToggle') {
                const sentDate = document.getElementById('sbte_sbte_forward_date');
                if (e.target.checked && sentDate && !sentDate.value) sentDate.value = localIsoDate();
                if (!e.target.checked && sentDate) sentDate.value = '';
                updateSbteProgress();
                return;
            }
            if (e.target?.classList?.contains('sbte-progress-field')) {
                updateSbteProgress();
                return;
            }
            if (e.target?.classList?.contains('student-export-column')) {
                updateStudentExportCount();
                return;
            }
            if (e.target && (e.target.id === 'selectAll' || e.target.id === 'selectAllMobile' || e.target.id === 'selectAllTable')) {
                toggleAll(e.target.checked);
                return;
            }

            if (e.target && e.target.classList && e.target.classList.contains('student-checkbox')) {
                stopPendingBulkSelection();
                const item = e.target.closest('.student-item');
                if (item) window.updateCardSelectionState(item);
                window.updateBulkBtn();
                return;
            }

        if (e.target && e.target.id === 'toggleCustomPass') {
            const wrap = document.getElementById('customPassWrap');
            if (wrap) wrap.classList.toggle('d-none', !e.target.checked);
        }
        if (e.target && e.target.id === 'bulkStatusSelect') {
            if (typeof window.toggleBulkStatusReason === 'function') window.toggleBulkStatusReason();
        }
        if (e.target && e.target.id === 'add_department_id') {
            window.filterTechByDept(e.target.value, 'addStudentForm');
        }
        if (e.target && e.target.id === 'edit_department_id') {
            window.filterTechByDept(e.target.value, 'editStudentForm');
        }
        if (e.target && e.target.id === 'perfClass') {
            window.loadStudentsForPerf();
        }
        if (e.target && e.target.id === 'sa_type') {
            window.toggleSuspendReason();
        }
        // This listener survives SPA navigation. Other pages reuse these filter IDs.
        if (e.target?.closest('.students-page-wrap') && ['classFilter', 'sectionFilter', 'shiftFilter', 'statusFilter', 'sessionFilter', 'techFilter', 'concessionFilter', 'academicRecordFilter', 'photoStatusFilter', 'sbteStatusFilter', 'studentLimitFilter'].includes(e.target.id)) {
            if (e.target.id === 'statusFilter') {
                const queueInput = document.getElementById('admissionQueueFilter');
                if (queueInput) queueInput.value = '';
            }
            window.filterStudents(1);
        }
        if (e.target && e.target.id === 'add_image_input') {
            window.previewImage(e.target, 'add_img_preview');
        }
        if (e.target && e.target.id === 'edit_image_input') {
            window.previewImage(e.target, 'edit_img_preview');
        }
        if (e.target && e.target.id === 'csvFileInput') {
            window.handleStudentCSV(e.target);
        }
        });

        document.addEventListener('input', function(e) {
            if (e.target?.classList?.contains('sbte-progress-field')) {
                updateSbteProgress();
            }
        });

        document.addEventListener('dragover', function(e) {
            if (e.target.closest('#dropZone')) {
                e.preventDefault();
            }
        });

        document.addEventListener('drop', function(e) {
            const dropZone = e.target.closest('#dropZone');
            if (!dropZone) return;
            e.preventDefault();
            const input = document.getElementById('csvFileInput');
            if (!input || !e.dataTransfer?.files?.length) return;
            input.files = e.dataTransfer.files;
            window.handleStudentCSV(input);
        });
    }

    window.setStudentLayout();
    window.loadInitialStudents();
    mobileStudentLayout.addEventListener?.('change', () => window.setStudentLayout());

    // Initial Department Filter Sync
    const addDeptSelect = document.querySelector('#addStudentForm select[name="department_id"]');
    if (addDeptSelect && addDeptSelect.value !== "") {
        window.filterTechByDept(addDeptSelect.value, 'addStudentForm');
    }

    // Floating Add Button State Sync with New Registration Collapse
    const addStudentCollapseEl = document.getElementById('addStudentCollapse');
    const floatingAddBtn = document.querySelector('.floating-add-btn');
    if (addStudentCollapseEl && floatingAddBtn) {
        addStudentCollapseEl.addEventListener('show.bs.collapse', function() {
            floatingAddBtn.classList.add('is-open');
        });
        addStudentCollapseEl.addEventListener('shown.bs.collapse', function() {
            floatingAddBtn.classList.add('is-open');
        });
        addStudentCollapseEl.addEventListener('hide.bs.collapse', function() {
            floatingAddBtn.classList.remove('is-open');
        });
        addStudentCollapseEl.addEventListener('hidden.bs.collapse', function() {
            floatingAddBtn.classList.remove('is-open');
        });

        if (addStudentCollapseEl.classList.contains('show')) {
            floatingAddBtn.classList.add('is-open');
        }
    }

})();
