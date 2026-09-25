/**
 * ScholarAIMS - Students Management Client JavaScript
 * Handles filters, student cards, modals, bulk actions, and phone mask formatters.
 */

(function() {
    const supportsCheckedCardSelector = typeof CSS !== 'undefined'
        && CSS.supports
        && CSS.supports('selector(.student-card:has(.student-checkbox:checked))');

    // Utility: HTML Escaping
    window.escapeHTML = (str) => {
        if (!str) return "";
        return String(str).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    };

    window.setStudentLayout = function(layout, remember = true) {
        const selectedLayout = layout === 'list' ? 'list' : 'card';
        const grid = document.getElementById('studentsGrid');
        const wrap = document.getElementById('studentResultsWrap');
        if (grid) {
            grid.dataset.layout = selectedLayout;
            grid.classList.toggle('student-list-view', selectedLayout === 'list');
        }
        if (wrap) wrap.classList.toggle('is-list-view', selectedLayout === 'list');
        document.querySelectorAll('.js-student-layout-toggle').forEach(function(button) {
            const active = button.dataset.layout === selectedLayout;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        const header = document.getElementById('studentsListHeader');
        if (header) header.setAttribute('aria-hidden', selectedLayout === 'list' ? 'false' : 'true');
        if (remember) {
            try { localStorage.setItem('scholaraims.students.layout', selectedLayout); } catch (e) { }
        }
    };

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
                    studentLocationData = data.locations;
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
                                <div class="text-muted small">Step 1: Province / State, Step 2: District / City, Step 3: Area / Town.</div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="location-picker-current mb-3" id="studentLocationCurrent"></div>
                            <div class="row g-3">
                                <div class="col-12 col-lg-4">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">Province / State</div>
                                        <div id="studentLocationProvinces" class="location-picker-options"></div>
                                    </div>
                                </div>
                                <div class="col-12 col-lg-4">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">District / City</div>
                                        <div id="studentLocationDistricts" class="location-picker-options"></div>
                                    </div>
                                </div>
                                <div class="col-12 col-lg-4">
                                    <div class="location-picker-panel">
                                        <div class="location-picker-panel-title">Area / Town</div>
                                        <div id="studentLocationAreas" class="location-picker-options"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="location-picker-manual mt-3">
                                <div class="location-picker-panel-title border-0 bg-transparent px-0 pt-0">Manual entry if missing from list</div>
                                <div class="row g-2">
                                    <div class="col-12 col-md-4">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualProvince" placeholder="Province / State">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualDistrict" placeholder="District / City">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <input type="text" class="form-control rounded-pill" id="studentLocationManualArea" placeholder="Area / Town">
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
    let selectedLocation = { province: '', district: '', area: '' };

    function getLocationInputs(group) {
        const grp = group || 'domicile';
        const maps = {
            domicile: { province: 'domicile_province', district: 'domicile_district', area: 'domicile_town' },
            residential: { province: 'residential_province', district: 'residential_city', area: 'residential_area' }
        };
        const map = maps[grp] || {
            province: `${grp}_province`,
            district: `${grp}_district`,
            area: `${grp}_town`
        };
        return {
            province: document.querySelector(`[name="${map.province}"]`),
            district: document.querySelector(`[name="${map.district}"]`),
            area: document.querySelector(`[name="${map.area}"]`),
            display: document.querySelector(`.js-location-picker[data-location-group="${grp}"]`)
        };
    }

    function formatStudentLocation(location) {
        return [location.province, location.district, location.area].filter(Boolean).join(' / ');
    }

    function updateLocationDisplay(group) {
        const inputs = getLocationInputs(group);
        if (!inputs.display) return;
        const val = formatStudentLocation({
            province: inputs.province?.value || '',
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
            district: inputs.district?.value || '',
            area: inputs.area?.value || ''
        };
        renderStudentLocationPicker();
        syncStudentLocationManualInputs();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('studentLocationPickerModal')).show();
        loadStudentLocationData().then(renderStudentLocationPicker);
    }

    function optionButton(label, type, active) {
        return `<button type="button" class="location-picker-option${active ? ' active' : ''}" data-location-type="${type}" data-location-value="${window.escapeHTML(label)}">${window.escapeHTML(label)}</button>`;
    }

    function renderStudentLocationPicker() {
        const provincesEl = document.getElementById('studentLocationProvinces');
        const districtsEl = document.getElementById('studentLocationDistricts');
        const areasEl = document.getElementById('studentLocationAreas');
        const currentEl = document.getElementById('studentLocationCurrent');
        if (!provincesEl || !districtsEl || !areasEl || !currentEl) return;

        const provinceNames = Object.keys(studentLocationData);
        const districtNames = selectedLocation.province ? Object.keys(studentLocationData[selectedLocation.province] || {}) : [];
        const areaNames = selectedLocation.province && selectedLocation.district
            ? (studentLocationData[selectedLocation.province]?.[selectedLocation.district] || [])
            : [];

        provincesEl.innerHTML = provinceNames.map(name => optionButton(name, 'province', name === selectedLocation.province)).join('');
        districtsEl.innerHTML = districtNames.length
            ? districtNames.map(name => optionButton(name, 'district', name === selectedLocation.district)).join('')
            : '<div class="location-picker-empty">Select province first.</div>';
        areasEl.innerHTML = areaNames.length
            ? areaNames.map(name => optionButton(name, 'area', name === selectedLocation.area)).join('')
            : '<div class="location-picker-empty">Select district / city first.</div>';

        currentEl.innerHTML = `
            <span>${activeLocationGroup === 'residential' ? 'Residential' : 'Domicile'}</span>
            <strong>${window.escapeHTML([selectedLocation.province, selectedLocation.district, selectedLocation.area].filter(Boolean).join(' / ') || 'Nothing selected')}</strong>
        `;
        syncStudentLocationManualInputs(false);
    }

    function syncStudentLocationManualInputs(overwriteFocused = true) {
        const fields = {
            province: document.getElementById('studentLocationManualProvince'),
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
            district: (document.getElementById('studentLocationManualDistrict')?.value || '').trim(),
            area: (document.getElementById('studentLocationManualArea')?.value || '').trim()
        };
    }

    document.addEventListener('click', function(event) {
        const option = event.target.closest('.location-picker-option');
        if (option) {
            const type = option.dataset.locationType;
            const value = option.dataset.locationValue || '';
            if (type === 'province') {
                selectedLocation = { province: value, district: '', area: '' };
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
            selectedLocation = { province: '', district: '', area: '' };
            renderStudentLocationPicker();
            syncStudentLocationManualInputs();
        }
    });

    initStudentLocationPicker();
    document.addEventListener('DOMContentLoaded', function () {
        initStudentLocationPicker();
        loadStudentLocationData();
    });

    // Edit Modal Logic
    window.editStudent = function(btn) {
        const data = btn.dataset;
        document.getElementById('edit_student_id').value = data.id;
        document.getElementById('edit_roll_no').value = data.roll;
        document.getElementById('edit_name').value = data.name;
        document.getElementById('edit_father_name').value = data.father;
        document.getElementById('edit_father_cnic').value = data.father_cnic || '';
        document.getElementById('edit_father_profession').value = data.father_profession || '';
        document.getElementById('edit_email').value = data.email;
        document.getElementById('edit_phone').value = data.phone;
        document.getElementById('edit_parent_phone').value = data.parent_phone;
        document.getElementById('edit_gender').value = data.gender;
        document.getElementById('edit_dob').value = data.dob;
        document.getElementById('edit_address').value = data.address;
        if (document.getElementById('edit_nationality')) document.getElementById('edit_nationality').value = data.nationality || '';
        if (document.getElementById('edit_place_of_birth')) document.getElementById('edit_place_of_birth').value = data.place_of_birth || '';
        if (document.getElementById('edit_permanent_address')) document.getElementById('edit_permanent_address').value = data.permanent_address || '';
        if (document.getElementById('edit_domicile_province')) document.getElementById('edit_domicile_province').value = data.domicile_province || '';
        if (document.getElementById('edit_domicile_district')) document.getElementById('edit_domicile_district').value = data.domicile_district || '';
        if (document.getElementById('edit_domicile_town')) document.getElementById('edit_domicile_town').value = data.domicile_town || '';
        updateLocationDisplay('domicile');
        document.getElementById('edit_cnic').value = data.cnic;
        document.getElementById('edit_religion').value = data.religion || '';
        document.getElementById('edit_admission_form_no').value = data.admission_form_no || '';
        document.getElementById('edit_class_name').value = data.class;
        document.getElementById('edit_section').value = data.section;
        if (document.getElementById('edit_shift')) document.getElementById('edit_shift').value = data.shift || 'Morning';
        document.getElementById('edit_department_id').value = data.department;
        window.filterTechByDept(data.department, 'editStudentForm');
        document.getElementById('edit_technology_id').value = data.technology;
        document.getElementById('edit_fee_plan_id').value = data.plan;
        if (document.getElementById('edit_concession_type')) document.getElementById('edit_concession_type').value = data.concession || 'None';
        document.getElementById('edit_created_at').value = data.created_at || '';
        document.getElementById('edit_updated_at').value = data.updated_at || '';

        // Sync hidden inputs for restricted roles
        const hiddenDept = document.getElementById('edit_department_id_hidden');
        const hiddenTech = document.getElementById('edit_technology_id_hidden');
        if (hiddenDept) hiddenDept.value = data.department;
        if (hiddenTech) hiddenTech.value = data.technology;
        
        // Set Image Preview
        const editPreview = document.getElementById('edit_img_preview');
        const studentImg = btn.dataset.image;
        if (studentImg && studentImg !== 'placeholder.png') {
            editPreview.src = '../api/view_attachment.php?file=' + encodeURIComponent(studentImg);
        } else {
            editPreview.src = 'assets/img/user-placeholder.png';
        }

        const modalEl = document.getElementById('editStudentModal');
        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        
        // Initialize/Update intl-tel-input flags and values
        if (typeof window.setEditPhone === 'function') {
            window.setEditPhone(data.phone, data.parent_phone);
        }

        // Live FoxPro Concession Preview
        if (typeof window.updateEditConcessionPreview === 'function') {
            window.updateEditConcessionPreview();
        }

        // Multiple Fee Plans for Edit Modal
        if (typeof window.loadEditFeePlans === 'function') {
            window.loadEditFeePlans(data.id, data.plan);
        }
    };

    // Multiple Fee Plans for Edit Modal
    window.loadEditFeePlans = function(studentId, defaultPlanId) {
        const container = document.getElementById('editFeePlansRowsContainer');
        const emptyNotice = document.getElementById('editFeePlansEmptyNotice');
        const hiddenPrimary = document.getElementById('edit_fee_plan_id');
        const payableSummary = document.getElementById('editFeePlansPayableSummary');
        const grossAmountEl = document.getElementById('editFeePlansGrossAmount');
        const concessionAmountEl = document.getElementById('editFeePlansConcessionAmount');
        const totalAmountEl = document.getElementById('editFeePlansTotalAmount');
        const firstInvoiceAmountEl = document.getElementById('editFeePlansFirstInvoiceAmount');
        const installmentSummaryEl = document.getElementById('editFeePlansInstallmentSummary');
        const concessionSelect = document.getElementById('edit_concession_type');
        const currencySymbol = window.INST_CURRENCY_SYMBOL || 'Rs.';
        if (!container) return;

        container.innerHTML = '';
        if (emptyNotice) emptyNotice.style.display = 'none';

        function formatMoney(amount) {
            return currencySymbol + ' ' + Number(amount || 0).toLocaleString(undefined, {
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            });
        }

        function updateEmptyState() {
            const rows = container.querySelectorAll('.edit-fee-plan-row');
            if (emptyNotice) emptyNotice.style.display = rows.length === 0 ? 'block' : 'none';
        }

        function updatePayableSummary() {
            if (!payableSummary) return;
            const rows = container.querySelectorAll('.edit-fee-plan-row');
            const concessionRate = getConcessionRate(concessionSelect?.value);
            const selectedPlans = [];
            let grossPayable = 0;
            let concessionTotal = 0;
            let netPayable = 0;
            let firstInvoiceTotal = 0;
            let installmentMonthlyTotal = 0;
            let maxInstallments = 0;

            rows.forEach(row => {
                const planSelect = row.querySelector('.fee-plan-select');
                const mode = row.querySelector('.billing-mode-select')?.value || 'annual';
                const selectedOpt = planSelect?.selectedOptions?.[0];
                const amount = selectedOpt?.value ? Number(selectedOpt.dataset.amount || 0) : 0;
                if (!amount) return;

                const planType = (selectedOpt?.dataset?.type || '').toLowerCase();
                const planText = (selectedOpt?.text || '').toLowerCase();
                selectedPlans.push({ amount, mode, planType, planText });
                const isAdmission = planType.includes('admission') || planText.includes('admission');
                const discountable = !isAdmission && (mode !== 'one_time' || planType.includes('tuition') || planText.includes('tuition'));
                const concessionAmount = discountable ? amount * concessionRate : 0;
                const netAmount = Math.max(0, amount - concessionAmount);

                grossPayable += amount;
                concessionTotal += concessionAmount;
                netPayable += netAmount;
                if (mode === 'installments') {
                    const countInput = row.querySelector('.installment-count-input');
                    const count = Math.min(14, Math.max(2, Number(countInput?.value || 8)));
                    maxInstallments = Math.max(maxInstallments, count);
                    installmentMonthlyTotal += netAmount / count;
                    firstInvoiceTotal += netAmount / count;
                } else {
                    firstInvoiceTotal += netAmount;
                }
            });

            const legacyTarget = getLegacyConcessionTarget(selectedPlans, concessionSelect?.value);
            if (legacyTarget) {
                grossPayable = legacyTarget.gross;
                concessionTotal = legacyTarget.concession;
                netPayable = legacyTarget.net;
                if (installmentMonthlyTotal <= 0) {
                    firstInvoiceTotal = legacyTarget.net;
                }
            }

            const hasAmount = grossPayable > 0;
            payableSummary.classList.toggle('d-none', !hasAmount);
            if (grossAmountEl) grossAmountEl.textContent = formatMoney(grossPayable);
            if (concessionAmountEl) concessionAmountEl.textContent = concessionTotal > 0 ? '-' + formatMoney(concessionTotal) : formatMoney(0);
            if (totalAmountEl) totalAmountEl.textContent = formatMoney(netPayable);
            if (firstInvoiceAmountEl) firstInvoiceAmountEl.textContent = formatMoney(firstInvoiceTotal);
            if (installmentSummaryEl) {
                installmentSummaryEl.textContent = installmentMonthlyTotal > 0
                    ? formatMoney(installmentMonthlyTotal) + ' x ' + maxInstallments
                    : 'None';
            }
        }

        function getConcessionRate(type) {
            if (type === 'Half') return 0.5;
            if (type === 'Quarter') return 0.25;
            if (type === 'Full') return 1;
            return 0;
        }

        function getLegacyConcessionTarget(plans, type) {
            const hasAdmission = plans.some(plan => plan.planType.includes('admission') || plan.planText.includes('admission'));
            const hasTuition = plans.some(plan => plan.planType.includes('tuition') || plan.planText.includes('tuition'));
            const rawGross = plans.reduce((sum, plan) => sum + plan.amount, 0);
            if (!hasAdmission || !hasTuition || rawGross < 59000 || rawGross > 61000) return null;

            const targets = { Quarter: 50000, Half: 40000, Full: 30000 };
            const gross = 60000;
            const net = targets[type] || gross;
            return {
                gross,
                net,
                concession: Math.max(0, gross - net)
            };
        }

        if (concessionSelect) {
            concessionSelect.onchange = updatePayableSummary;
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
                const inpDate = row.querySelector('.first-due-input');
                if (selPlan) selPlan.name = `fee_plan_assignments[${idx}][fee_plan_id]`;
                if (selMode) selMode.name = `fee_plan_assignments[${idx}][billing_mode]`;
                if (inpCount) inpCount.name = `fee_plan_assignments[${idx}][installment_count]`;
                if (inpDate) inpDate.name = `fee_plan_assignments[${idx}][first_due_date]`;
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
            const installmentCount = planData?.installment_count || 8;
            const firstDueDate = planData?.first_due_date || planData?.start_date || new Date().toISOString().split('T')[0];

            let optionsHtml = '<option value="">-- Select Package --</option>';
            const plans = window.allFeePlansData || [];
            plans.forEach(plan => {
                const isSel = (planId && Number(planId) === Number(plan.id)) ? ' selected' : '';
                const label = plan.formatted_label || (plan.name + ' (' + (plan.plan_type || '') + ')');
                const safeId = escapeHtml(String(plan.id ?? ''));
                const safeType = escapeHtml(String(plan.plan_type ?? ''));
                const safeAmount = Number(plan.total_amount) || 0;
                const safeShortCode = escapeHtml(String(plan.short_code ?? ''));
                const safeLabel = escapeHtml(String(label ?? ''));
                optionsHtml += `<option value="${safeId}" data-type="${safeType}" data-amount="${safeAmount}" data-short-code="${safeShortCode}"${isSel}>${safeLabel}</option>`;
            });

            const row = document.createElement('div');
            row.className = 'edit-fee-plan-row fee-plan-row';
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
                    </div>
                    <div class="fee-plan-col-mode">
                        <div class="fee-plan-label">
                            <span>Billing Mode</span>
                        </div>
                        <select name="fee_plan_assignments[${index}][billing_mode]" class="form-select fee-plan-control billing-mode-select">
                            <option value="one_time"${billingMode === 'one_time' ? ' selected' : ''}>One-time</option>
                            <option value="annual"${billingMode === 'annual' ? ' selected' : ''}>Annual</option>
                            <option value="installments"${billingMode === 'installments' ? ' selected' : ''}>Installments</option>
                        </select>
                    </div>
                    <div class="fee-plan-col-installments installment-count-wrapper" style="display: ${billingMode === 'installments' ? 'block' : 'none'};">
                        <div class="fee-plan-label">
                            <span>Installments</span>
                        </div>
                        <input type="number" name="fee_plan_assignments[${index}][installment_count]" class="form-control fee-plan-control text-center installment-count-input" value="${installmentCount}" min="2" max="14">
                    </div>
                    <div class="fee-plan-col-due first-due-wrapper">
                        <div class="fee-plan-label">
                            <span>First Due Date</span>
                        </div>
                        <input type="date" name="fee_plan_assignments[${index}][first_due_date]" class="form-control fee-plan-control first-due-input" value="${firstDueDate}">
                    </div>
                    <div class="fee-plan-col-action">
                        <button type="button" class="btn fee-plan-btn-remove btn-remove-plan" title="Remove package">
                            <i class="fas fa-trash-alt fa-xs"></i>
                            <span>Remove</span>
                        </button>
                    </div>
                </div>
            `;

            const planSelect = row.querySelector('.fee-plan-select');
            const modeSelect = row.querySelector('.billing-mode-select');
            const countWrapper = row.querySelector('.installment-count-wrapper');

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

            modeSelect.addEventListener('change', function() {
                countWrapper.style.display = this.value === 'installments' ? 'block' : 'none';
                syncPrimary();
                updatePayableSummary();
            });

            planSelect.addEventListener('change', function() {
                const selectedOpt = this.options[this.selectedIndex];
                const pType = (selectedOpt?.dataset?.type || '').toLowerCase();
                const pText = (selectedOpt?.text || '').toLowerCase();
                if (pType.includes('admission') || pText.includes('admission')) {
                    modeSelect.value = 'one_time';
                    countWrapper.style.display = 'none';
                } else if (pText.includes('tuition') || pText.includes('scholarship') || pType.includes('regular') || pType.includes('scholarship')) {
                    modeSelect.value = 'installments';
                    countWrapper.style.display = 'block';
                }
                updateRowMeta();
                syncPrimary();
                updatePayableSummary();
            });

            const countInput = row.querySelector('.installment-count-input');
            countInput.addEventListener('input', updatePayableSummary);
            countInput.addEventListener('change', updatePayableSummary);

            const dueInput = row.querySelector('.first-due-input');
            dueInput.addEventListener('change', updatePayableSummary);

            row.querySelector('.btn-remove-plan').addEventListener('click', function() {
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

        fetch('students.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(assignments => {
            container.innerHTML = '';
            if (Array.isArray(assignments) && assignments.length > 0) {
                assignments.forEach(a => window.addEditFeePlanRow(a));
            } else if (defaultPlanId) {
                window.addEditFeePlanRow({ fee_plan_id: defaultPlanId });
            } else {
                updateEmptyState();
                updatePayableSummary();
            }
        })
        .catch(() => {
            if (defaultPlanId) {
                window.addEditFeePlanRow({ fee_plan_id: defaultPlanId });
            } else {
                updateEmptyState();
                updatePayableSummary();
            }
        });
    };

    // Bind Edit Modal Add Package button and form validation
    document.addEventListener('DOMContentLoaded', function() {
        const btnEditAdd = document.getElementById('btnEditAddFeePlanRow');
        if (btnEditAdd) {
            btnEditAdd.addEventListener('click', function() {
                if (typeof window.addEditFeePlanRow === 'function') {
                    window.addEditFeePlanRow();
                }
            });
        }

        const editForm = document.getElementById('editStudentForm');
        if (editForm) {
            editForm.addEventListener('submit', function(e) {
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
                    e.preventDefault();
                    if (duplicateSelect) duplicateSelect.classList.add('is-invalid');
                    if (typeof showToast === 'function') {
                        showToast(`Duplicate package: "${duplicateFeePlanName}" can only be assigned once.`, 'error');
                    }
                }

                if (academicPackageConflict) {
                    e.preventDefault();
                    academicPackageConflict.classList.add('is-invalid');
                    if (academicPackageSelect) academicPackageSelect.classList.add('is-invalid');
                    if (typeof showToast === 'function') {
                        showToast('Select only one tuition package. Use the concession field for scholarships.', 'error');
                    }
                }
            });
        }
    });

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
        const studentCheckboxes = document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)');
        const checkedCount = Number.isInteger(knownCheckedCount)
            ? knownCheckedCount
            : Array.from(studentCheckboxes).filter(cb => cb.checked).length;
        
        const toolbar = document.getElementById('bulkFloatingToolbar');
        
        if (toolbar) {
            if (checkedCount > 0) {
                toolbar.classList.add('active');
                const dText = document.getElementById('floatDeleteText');
                if (dText) dText.innerText = `Delete (${checkedCount})`;

                const pText = document.getElementById('floatPromoteText');
                if (pText) {
                    const status = document.getElementById('statusFilter')?.value;
                    if (status === 'graduated') {
                        pText.innerText = `Re-Enroll (${checkedCount})`;
                    } else {
                        pText.innerText = `Promote (${checkedCount})`;
                    }
                }

                const perfText = document.getElementById('floatPerfText');
                if (perfText) perfText.innerText = `Marks Entry (${checkedCount})`;
            } else {
                toolbar.classList.remove('active');
            }
        }
        
        // Sync Select All Checkboxes state
        const allCount = Number.isInteger(knownTotalCount) ? knownTotalCount : studentCheckboxes.length;
        const isAll = allCount > 0 && checkedCount === allCount;
        const isIndeterminate = checkedCount > 0 && checkedCount < allCount;
        
        [document.getElementById('selectAll'), document.getElementById('selectAllMobile')].forEach(el => {
            if (el) {
                el.checked = isAll;
                el.indeterminate = isIndeterminate;
            }
        });
    };

    function toggleAll(checked) {
        const checkboxes = document.querySelectorAll('.student-checkbox:not(#selectAll):not(#selectAllMobile)');
        checkboxes.forEach(cb => {
            cb.checked = checked;
            if (!supportsCheckedCardSelector) {
                const item = cb.closest('.student-item');
                if (item) window.updateCardSelectionState(item);
            }
        });
        window.updateBulkBtn(checked ? checkboxes.length : 0, checkboxes.length);
    }

    // Export to PDF/CSV
    window.exportStudentsDirectory = function(format) {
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
        addInput('csrf_token', document.querySelector('input[name="csrf_token"]')?.value || '');
        addInput('class', params.get('class') || document.getElementById('filterClass')?.value || '');
        addInput('section', params.get('section') || document.getElementById('filterSection')?.value || '');
        addInput('status', params.get('status') || document.getElementById('filterStatus')?.value || 'active');
        addInput('session', params.get('session') || document.getElementById('sessionFilter')?.value || '');
        addInput('technology', params.get('technology') || document.getElementById('filterTech')?.value || '');
        addInput('concession', params.get('concession') || document.getElementById('concessionFilter')?.value || 'all');
        addInput('search_roll', params.get('search_roll') || document.getElementById('searchRoll')?.value || '');
        addInput('limit', 'all');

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

    window.downloadCSV = function(csv, filename) {
        const csvFile = new Blob([csv], {type: "text/csv"});
        const downloadLink = document.createElement("a");
        downloadLink.download = filename;
        downloadLink.href = window.URL.createObjectURL(csvFile);
        downloadLink.classList.add('is-hidden');
        document.body.appendChild(downloadLink);
        downloadLink.click();
        document.body.removeChild(downloadLink);
    };

    window.filterStudents = function(page = 1) {
        if (window.studentsPageRequestLocked) return;
        window.studentsPageRequestLocked = true;
        setTimeout(() => { window.studentsPageRequestLocked = false; }, 900);

        const classVal = document.getElementById('classFilter')?.value || '';
        const sectionVal = document.getElementById('sectionFilter')?.value || '';
        const statusVal = document.getElementById('statusFilter')?.value || 'active';
        const sessionVal = document.getElementById('sessionFilter')?.value || '';
        const concessionVal = document.getElementById('concessionFilter')?.value || 'all';
        const techFilterEl = document.getElementById('techFilter');
        const techVal = techFilterEl ? techFilterEl.value : (window.USER_TECH_ID || '');
        const searchVal = document.getElementById('liveSearch')?.value.trim() || '';
        const limitVal = document.getElementById('studentLimitFilter')?.value || '24';
        let url = 'students.php?';
        
        const params = new URLSearchParams();
        if (classVal) params.append('class', classVal);
        if (sectionVal) params.append('section', sectionVal);
        if (statusVal) params.append('status', statusVal);
        if (sessionVal) params.append('session', sessionVal);
        if (techVal) params.append('technology', techVal);
        if (concessionVal && concessionVal !== 'all') params.append('concession', concessionVal);
        if (searchVal) params.append('search_roll', searchVal);
        if (limitVal) params.append('limit', limitVal);
        if (page > 1 && limitVal !== 'all') params.append('page', page);
        
        url += params.toString();
        
        if (typeof loadModule === 'function') {
            loadModule(url, null, true);
        } else {
            window.location.href = url;
        }
    };

    window.viewStudentDetails = function(studentToken) {
        const token = encodeURIComponent(studentToken);
        if (typeof loadModule === 'function') {
            loadModule('student_performance_view.php?student_token=' + token + '&from=students.php');
        } else {
            window.location.href = 'index.php?module=student_performance_view.php&student_token=' + token + '&from=students.php';
        }
    };

    // Bulk Promote Logic
    window.showPromoteModal = function() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked:not(#selectAll):not(#selectAllMobile)');
        if (checkboxes.length === 0) {
            if (typeof showToast === 'function') showToast("Please select at least one student first.", 'warning');
            return;
        }
        const container = document.getElementById('promoteIdsContainer');
        if (container) {
            container.innerHTML = '';
            checkboxes.forEach(cb => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'selected_students[]';
                input.value = cb.value;
                container.appendChild(input);
            });
        }
        
        document.getElementById('promoteForm')?.reset();
        
        const status = document.getElementById('statusFilter')?.value;
        const typePromote = document.getElementById('typePromote');
        const typeGraduate = document.getElementById('typeGraduate');
        const typeReadmit = document.getElementById('typeReadmit');
        
        const lblPromote = document.querySelector('label[for="typePromote"]');
        const lblGraduate = document.querySelector('label[for="typeGraduate"]');
        const lblReadmit = document.querySelector('label[for="typeReadmit"]');
        const actionContainer = document.getElementById('actionTypeContainer');

        if (status === 'graduated') {
            if (typePromote) { typePromote.classList.add('is-hidden'); typePromote.checked = false; }
            if (lblPromote) lblPromote.classList.add('is-hidden');
            if (typeGraduate) { typeGraduate.classList.add('is-hidden'); typeGraduate.checked = false; }
            if (lblGraduate) lblGraduate.classList.add('is-hidden');
            if (typeReadmit) { typeReadmit.classList.remove('is-hidden'); typeReadmit.checked = true; }
            if (lblReadmit) { lblReadmit.classList.remove('is-hidden'); lblReadmit.classList.remove('flex-fill'); lblReadmit.classList.add('w-100'); }
            if (actionContainer) actionContainer.classList.add('justify-content-center');
        } else if (status === 'suspended' || status === 'all') {
            if (typePromote) { typePromote.classList.remove('is-hidden'); typePromote.checked = true; }
            if (lblPromote) { lblPromote.classList.remove('is-hidden'); lblPromote.classList.add('flex-fill'); lblPromote.classList.remove('w-100'); }
            if (typeGraduate) typeGraduate.classList.remove('is-hidden');
            if (lblGraduate) lblGraduate.classList.remove('is-hidden');
            if (typeReadmit) typeReadmit.classList.remove('is-hidden');
            if (lblReadmit) { lblReadmit.classList.remove('is-hidden'); lblReadmit.classList.add('flex-fill'); lblReadmit.classList.remove('w-100'); }
            if (actionContainer) actionContainer.classList.remove('justify-content-center');
        } else {
            if (typePromote) { typePromote.classList.remove('is-hidden'); typePromote.checked = true; }
            if (lblPromote) { lblPromote.classList.remove('is-hidden'); lblPromote.classList.add('flex-fill'); lblPromote.classList.remove('w-100'); }
            if (typeGraduate) typeGraduate.classList.remove('is-hidden');
            if (lblGraduate) lblGraduate.classList.remove('is-hidden');
            if (typeReadmit) typeReadmit.classList.add('is-hidden');
            if (lblReadmit) lblReadmit.classList.add('is-hidden');
            if (actionContainer) actionContainer.classList.remove('justify-content-center'); 
        }
        
        window.togglePromoteFields();
        const pModalEl = document.getElementById('promoteModal');
        if (pModalEl) bootstrap.Modal.getOrCreateInstance(pModalEl).show();
    };
     
    window.togglePromoteFields = function() {
        const isPromote = document.getElementById('typePromote')?.checked;
        const isReadmit = document.getElementById('typeReadmit') ? document.getElementById('typeReadmit').checked : false;
        const fields = document.getElementById('promoteFields');
        const alertMsg = document.getElementById('graduateAlert');
        const classInput = document.getElementById('promoteClassInput');
        
        if (isPromote || isReadmit) {
            if (fields) fields.classList.remove('is-hidden');
            if (alertMsg) alertMsg.classList.add('d-none');
            if (classInput) classInput.setAttribute('required', 'required');
        } else {
            if (fields) fields.classList.add('is-hidden');
            if (alertMsg) alertMsg.classList.remove('d-none');
            if (classInput) classInput.removeAttribute('required');
        }
    };

    // Bulk Performance Logic
    window.loadStudentsForPerf = function() {
        const className = document.getElementById('perfClass')?.value;
        if (!className) return;
        
        const container = document.getElementById('perfStudentsContainer');
        if (!container) return;
        container.innerHTML = '<div class="text-center py-3"><div class="spinner-border text-primary spinner-border-sm"></div> Loading...</div>';
        
        const token = window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value;
        const formData = new FormData();
        formData.append('csrf_token', token);
        formData.append('action_fetch', 'students_by_class');
        formData.append('class', className);

        fetch('students.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!data || data.length === 0) {
                container.innerHTML = '<p class="text-muted text-center">No students found.</p>';
                return;
            }
            let html = '<table class="table table-sm table-borderless align-middle mb-0">';
            html += '<thead class="text-secondary small fw-bold border-bottom"><tr><th>Roll</th><th>Name</th><th class="score-col">Score (%)</th></tr></thead><tbody>';
            
            data.forEach(s => {
                const id = Number(s.id) || 0;
                html += `<tr>
                    <td class="small fw-bold">${window.escapeHTML(s.roll_no)}</td>
                    <td class="small">${window.escapeHTML(s.name)}</td>
                    <td>
                        <input type="number" name="scores[${id}]" class="form-control form-control-sm border text-center" min="0" max="100" placeholder="-">
                    </td>
                </tr>`;
            });
            html += '</tbody></table>';
            container.innerHTML = html;
        })
        .catch(e => {
            console.error(e);
            container.innerHTML = '<p class="text-danger text-center">Error loading students.</p>';
        });
    };

    window.prepareBulkPerformance = function() {
        const modalEl = document.getElementById('bulkPerformanceModal');
        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        
        // Reset modal state
        document.getElementById('perfAssessmentEvent').value = '';
        document.getElementById('eventMetadataCard').classList.add('d-none');
        document.getElementById('perfSearchRow').classList.add('d-none');
        document.getElementById('perfProgressRow').classList.add('d-none');
        document.getElementById('perfStudentSearch').value = '';
        
        const container = document.getElementById('perfStudentsContainer');
        if (container) {
            container.innerHTML = '<p class="text-muted text-center small mt-4" id="perfEmptyState">Please select an Assessment Event to load the student roster.</p>';
        }
        
        // Fetch active events for the modal
        fetchActiveAssessmentEvents();
    };
    
    window.fetchActiveAssessmentEvents = function() {
        const sel = document.getElementById('perfAssessmentEvent');
        if(!sel) return;
        
        const fd = new FormData();
        fd.append('action', 'get_active_events');
        fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
        
        fetch('performance_ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.status === 'success') {
                let html = '<option value="">Select Assessment Event...</option>';
                res.data.forEach(e => {
                    const subj = window.escapeHTML(e.subject_name || '');
                    const cls = window.escapeHTML(e.class_name || '');
                    const sec = window.escapeHTML(e.section || '');
                    html += `<option value="${e.id}" data-max="${e.max_marks}" data-cat="${window.escapeHTML(e.category_name)}" data-scheme="${window.escapeHTML(e.scheme_name)}" data-subj="${subj}" data-cls="${cls}" data-sec="${sec}" data-weight="${e.category_weight}">${window.escapeHTML(e.title)}</option>`;
                });
                sel.innerHTML = html;
                
                sel.onchange = function() {
                    const opt = this.options[this.selectedIndex];
                    const eventId = this.value;
                    
                    if (!eventId) {
                        document.getElementById('eventMetadataCard').classList.add('d-none');
                        document.getElementById('perfSearchRow').classList.add('d-none');
                        document.getElementById('perfProgressRow').classList.add('d-none');
                        const container = document.getElementById('perfStudentsContainer');
                        if (container) container.innerHTML = '<p class="text-muted text-center small mt-4" id="perfEmptyState">Please select an Assessment Event to load the student roster.</p>';
                        return;
                    }
                    
                    const max = opt.getAttribute('data-max');
                    document.getElementById('hiddenEventMaxMarks').value = max || '';
                    document.getElementById('hiddenAssessmentEventId').value = eventId;
                    
                    document.getElementById('metaSubject').innerText = opt.getAttribute('data-subj') || 'Unknown Subject';
                    const cls = opt.getAttribute('data-cls') || '';
                    const sec = opt.getAttribute('data-sec') || '';
                    document.getElementById('metaClassSection').innerText = cls + (sec ? ' (' + sec + ')' : '');
                    document.getElementById('metaCategory').innerText = opt.getAttribute('data-cat') || '';
                    document.getElementById('metaWeight').innerText = opt.getAttribute('data-weight') || '';
                    document.getElementById('metaScheme').innerText = opt.getAttribute('data-scheme') || '';
                    document.getElementById('metaMaxMarks').innerText = max || '';
                    
                    document.getElementById('eventMetadataCard').classList.remove('d-none');
                    fetchAssessmentEventRoster(eventId);
                };
            }
        }).catch(e => console.error(e));
    };

    window.fetchAssessmentEventRoster = function(eventId) {
        const container = document.getElementById('perfStudentsContainer');
        container.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><p class="small mt-2 text-muted">Loading roster...</p></div>';
        
        const fd = new FormData();
        fd.append('action', 'get_event_roster');
        fd.append('assessment_event_id', eventId);
        fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
        
        fetch('performance_ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.status === 'success') {
                const students = res.data;
                if (students.length === 0) {
                    container.innerHTML = '<p class="text-muted text-center small mt-4">No eligible students found for this event scope.</p>';
                    document.getElementById('perfSearchRow').classList.add('d-none');
                    document.getElementById('perfProgressRow').classList.add('d-none');
                    return;
                }
                
                let html = '<div class="d-flex align-items-center mb-2 justify-content-end bg-light p-2 rounded-3 border">';
                html += '<span class="small fw-bold me-2 text-muted">Quick Fill All:</span>';
                html += '<input type="number" id="globalScore" class="form-control form-control-sm me-2 border-0 shadow-sm global-score-input" placeholder="Marks">';
                html += '<button type="button" class="btn btn-sm btn-primary rounded-pill px-3" id="btnApplyGlobalScore">Apply</button>';
                html += '</div>';

                html += '<table class="table table-sm table-borderless align-middle mb-0" id="perfRosterTable">';
                html += '<thead class="text-secondary small fw-bold border-bottom"><tr><th>Roll</th><th>Name</th><th class="score-col">Obtained Marks</th></tr></thead><tbody>';
                
                let enteredCount = 0;
                students.forEach(s => {
                    const id = Number(s.id);
                    const prettyName = window.escapeHTML(s.student_name);
                    const prettyRoll = window.escapeHTML(s.roll_no || '-');
                    const mark = s.existing_marks !== null ? s.existing_marks : '';
                    if (mark !== '') enteredCount++;
                    const bgClass = mark !== '' ? 'bg-light border-primary border-opacity-50' : '';

                    html += `<tr class="roster-row">
                        <td class="small fw-bold">${prettyRoll}</td>
                        <td class="small student-search-name">${prettyName}</td>
                        <td>
                            <input type="number" name="scores[${id}]" class="form-control form-control-sm border text-center score-input ${bgClass}" step="0.01" min="0" max="100" placeholder="-" value="${mark}">
                        </td>
                    </tr>`;
                });
                
                html += '</tbody></table>';
                container.innerHTML = html;
                
                document.getElementById('perfSearchRow').classList.remove('d-none');
                document.getElementById('perfProgressRow').classList.remove('d-none');
                document.getElementById('perfTotalCount').innerText = students.length;
                document.getElementById('perfEnteredCount').innerText = enteredCount;
                
                // Attach event listener to inputs for progress counter and background
                document.querySelectorAll('#perfRosterTable .score-input').forEach(inp => {
                    inp.addEventListener('input', function() {
                        if (this.value !== '') {
                            this.classList.add('bg-light', 'border-primary', 'border-opacity-50');
                        } else {
                            this.classList.remove('bg-light', 'border-primary', 'border-opacity-50');
                        }
                        updateEnteredCount();
                    });
                });
                
                // Add search listener
                const searchInput = document.getElementById('perfStudentSearch');
                if (searchInput) {
                    searchInput.addEventListener('keydown', function(e) {
                        if (e.key !== 'Enter') return;
                        e.preventDefault();
                        const term = this.value.toLowerCase();
                        document.querySelectorAll('.roster-row').forEach(row => {
                            const txt = row.innerText.toLowerCase();
                            row.style.display = txt.includes(term) ? '' : 'none';
                        });
                    });
                }
                
                // Re-bind apply button
                const btnApply = document.getElementById('btnApplyGlobalScore');
                if (btnApply) {
                    btnApply.addEventListener('click', applyGlobalScore);
                }
            } else {
                container.innerHTML = `<p class="text-danger text-center small mt-4">${window.escapeHTML(res.message || 'Failed to fetch roster')}</p>`;
            }
        }).catch(e => {
            console.error(e);
            container.innerHTML = '<p class="text-danger text-center small mt-4">Network error.</p>';
        });
    };

    function updateEnteredCount() {
        let count = 0;
        document.querySelectorAll('#perfRosterTable .score-input').forEach(inp => {
            if (inp.value !== '') count++;
        });
        const countEl = document.getElementById('perfEnteredCount');
        if (countEl) countEl.innerText = count;
    }
    
    window.applyGlobalScore = function() {
        const val = document.getElementById('globalScore')?.value;
        if (val === '') return;
        document.querySelectorAll('.score-input').forEach(inp => inp.value = val);
    };

    window.submitBulkPerf = function() {
        try {
            const evt = document.getElementById('perfAssessmentEvent')?.value;
            if (!evt) {
                if (typeof showToast === 'function') showToast("Please select an Assessment Event.", 'warning');
                return;
            }
            
            const max = parseFloat(document.getElementById('hiddenEventMaxMarks')?.value || '100');
            
            // Client-side validation for max marks
            let invalid = false;
            document.querySelectorAll('.score-input').forEach(inp => {
                if (inp.value !== '') {
                    const val = parseFloat(inp.value);
                    if (val < 0 || val > max) {
                        invalid = true;
                        inp.classList.add('is-invalid');
                    } else {
                        inp.classList.remove('is-invalid');
                    }
                }
            });
            
            if (invalid) {
                if (typeof showToast === 'function') showToast(`Scores cannot exceed Maximum Marks (${max}) or be negative.`, 'error');
                return;
            }
            
            document.getElementById('hiddenAssessmentEventId').value = evt;
            
            const form = document.getElementById('bulkPerfForm');
            if (form) form.submit();
        } catch(e) {
            if (typeof showToast === 'function') showToast("JS Error: " + e.message, 'warning');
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
        document.body.removeChild(link);
        if (typeof showToast === 'function') showToast("Template downloaded successfully.", 'success');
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
                <i class="fas fa-exclamation-triangle me-2"></i> This action CANNOT be undone. All student records, user accounts, and history will be lost.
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
                    
                    checkboxes.forEach(function(cb) {
                        const card = cb.closest('.student-item');
                        if (card) {
                            const statusBadge = card.querySelector('.badge-pro-green, .badge-pro-red, .badge-pro-gold');
                            if (statusBadge) {
                                if (statusVal === 'suspended') {
                                    statusBadge.className = 'badge-pro badge-pro-red';
                                    statusBadge.innerHTML = 'SUSPENDED';
                                } else if (statusVal === 'active') {
                                    statusBadge.className = 'badge-pro badge-pro-green';
                                    statusBadge.innerHTML = 'ACTIVE';
                                }
                            }
                            cb.checked = false;
                            if (typeof window.updateCardSelectionState === 'function') {
                                window.updateCardSelectionState(card);
                            }
                        }
                    });
                    
                    if (selectAll) selectAll.checked = false;
                    if (selectAllMobile) selectAllMobile.checked = false;
                    if (typeof window.updateBulkBtn === 'function') window.updateBulkBtn();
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

    window.showPromotionHistory = function() {
        const promModalEl = document.getElementById('promoteModal');
        if (promModalEl) {
            const promModal = bootstrap.Modal.getInstance(promModalEl);
            if (promModal) promModal.hide();
        }
        
        const histModalEl = document.getElementById('promotionHistoryModal');
        if (histModalEl) bootstrap.Modal.getOrCreateInstance(histModalEl).show();
        
        const container = document.getElementById('promHistoryContent');
        if (!container) return;
        container.innerHTML = '<div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Loading...</p>';
        
        const token = window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value;
        const formData = new FormData();
        formData.append('csrf_token', token);
        formData.append('action_fetch', 'promotion_history');

        fetch('students.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.error) {
                container.innerHTML = '<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle me-2"></i>Error: ' + window.escapeHTML(data.error) + '</div>';
                return;
            }

            if (!data || data.length === 0) {
                container.innerHTML = '<div class="p-4 text-muted"><i class="fas fa-info-circle fa-2x mb-3"></i><p>No promotion history found.</p></div>';
                return;
            }
            
            let html = '<div class="table-responsive"><table class="table table-sm table-hover text-start small mb-0">';
            html += '<thead class="bg-light text-secondary"><tr><th>Date</th><th>Student</th><th>Action</th><th>Detail</th></tr></thead><tbody>';
            
            data.forEach(log => {
                const date = window.escapeHTML(log.promotion_date || log.created_at || 'N/A');
                const name = window.escapeHTML(log.student_name || 'Unknown');
                const roll = window.escapeHTML(log.roll_no || '-');
                const from_class = window.escapeHTML(log.from_class || '-');
                const from_section = window.escapeHTML(log.from_section || '-');
                const to_class = window.escapeHTML(log.to_class || '-');
                const to_section = window.escapeHTML(log.to_section || '-');

                const type = log.action_type === 'graduate' ? '<span class="badge bg-secondary">Graduated</span>' : '<span class="badge bg-success">Promoted</span>';
                const detail = log.action_type === 'graduate' 
                               ? `${from_class} ${from_section} <i class="fas fa-arrow-right mx-1 text-muted"></i> Alumni` 
                               : `${from_class} ${from_section} <i class="fas fa-arrow-right mx-1 text-muted"></i> ${to_class} ${to_section}`;
                
                html += `<tr>
                    <td class="text-nowrap text-muted">${date}</td>
                    <td><span class="fw-bold">${name}</span> <span class="text-muted">(${roll})</span></td>
                    <td>${type}</td>
                    <td>${detail}</td>
                </tr>`;
            });
            html += '</tbody></table></div>';
            container.innerHTML = html;
        })
        .catch(e => {
            console.error(e);
            container.innerHTML = '<p class="text-danger">Error loading history.</p>';
        });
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

    // Global event delegation is bound once because this file can be re-executed by SPA navigation.
    if (!window.studentsGlobalHandlersBound) {
        window.studentsGlobalHandlersBound = true;

        document.addEventListener('keydown', function(e) {
            if (e.target && e.target.id === 'liveSearch' && e.key === 'Enter') {
                e.preventDefault();
                window.filterStudents(1);
            }
        });

        document.addEventListener('click', function(e) {
        const layoutBtn = e.target.closest('.js-student-layout-toggle');
        if (layoutBtn) {
            window.setStudentLayout(layoutBtn.dataset.layout);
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

        if (e.target && e.target.id === 'btnApplyGlobalScore') {
            window.applyGlobalScore();
        }

        const exportBtn = e.target.closest('[data-students-action="export"]');
        if (exportBtn) {
            window.exportStudentsDirectory(exportBtn.dataset.format || 'csv');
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
        if (e.target && e.target.id === 'btnPromotionHistory') {
            window.showPromotionHistory();
        }
        if (e.target && e.target.id === 'btnSubmitBulkPerf') {
            window.submitBulkPerf();
        }
        if (e.target && e.target.id === 'clearSearchIcon') {
            window.clearStudentSearch();
        }
        if (e.target.closest('#floatBtnStatus')) {
            window.openBulkStatusModal();
        }
        if (e.target.closest('#floatBtnResetExport')) {
            window.confirmBulkResetExport();
        }
        if (e.target.closest('#floatBtnPerf')) {
            window.openBulkPerformanceToolkit();
        }
        if (e.target.closest('#floatBtnReenroll, #floatBtnPromote')) {
            window.showPromoteModal();
        }
        if (e.target.closest('#floatBtnDelete')) {
            window.confirmBulkDelete();
        }
    });

        document.addEventListener('change', function(e) {
            if (e.target && (e.target.id === 'selectAll' || e.target.id === 'selectAllMobile')) {
                toggleAll(e.target.checked);
                return;
            }

            if (e.target && e.target.classList && e.target.classList.contains('student-checkbox')) {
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
        if (e.target && ['classFilter', 'sectionFilter', 'statusFilter', 'sessionFilter', 'techFilter', 'concessionFilter', 'studentLimitFilter'].includes(e.target.id)) {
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
        if (e.target && e.target.name === 'promote_type') {
            window.togglePromoteFields();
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

    let initialStudentLayout = 'card';
    try { initialStudentLayout = localStorage.getItem('scholaraims.students.layout') || 'card'; } catch (e) { }
    window.setStudentLayout(initialStudentLayout, false);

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

