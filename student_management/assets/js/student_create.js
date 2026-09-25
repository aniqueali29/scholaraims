/**
 * ScholarAIMS - Add Student Dedicated Page JavaScript
 * Handles dynamic department/technology cascading, image preview, intl-tel-input, and AJAX submission.
 */

(function () {
    'use strict';

    const form = document.getElementById('createStudentForm');
    const submitBtn = document.getElementById('btnSubmitStudent');
    const feedbackBox = document.getElementById('studentCreateFeedback');
    const feedbackMsg = document.getElementById('studentCreateFeedbackMsg');
    const deptSelect = document.getElementById('create_department_id');
    const techSelect = document.getElementById('create_technology_id');
    const classSelect = document.getElementById('create_class_name');
    const sectionSelect = document.getElementById('create_section');
    const shiftSelect = document.getElementById('create_shift');
    const rollNoInput = document.getElementById('create_roll_no');
    const oldRollNoInput = document.getElementById('create_old_roll_no');
    const rollNumberHint = document.getElementById('rollNumberHint');
    const admissionFormNoInput = document.getElementById('create_admission_form_no');
    const sessionInput = document.getElementById('create_session_id');
    const admissionVoucherHint = document.getElementById('admissionVoucherHint');
    const imgInput = document.getElementById('create_image_input');
    const imgPreview = document.getElementById('create_img_preview');
    let rollPreviewTimer = null;
    let voucherCheckTimer = null;
    const capacityFeedback = document.getElementById('techCapacityFeedback');
    const overrideSection = document.getElementById('techCapacityOverrideSection');
    const overrideCheckbox = document.getElementById('create_override_quota');
    const overrideReasonGroup = document.getElementById('overrideReasonGroup');
    const overrideReasonInput = document.getElementById('create_override_reason');
    let capacityCheckTimer = null;
    let currentCapacityState = { isFull: false, canOverride: false, canRegister: true };

    function selectFirstRealOption(select) {
        if (!select || select.value) return;
        const first = Array.from(select.options).find(opt => opt.value && !opt.disabled && !opt.hidden);
        if (first) select.value = first.value;
    }

    function hideFeedback() {
        if (feedbackBox) {
            feedbackBox.classList.add('d-none');
            feedbackMsg.textContent = '';
        }
    }

    function showFeedback(msg, isError = true) {
        if (feedbackBox && feedbackMsg) {
            feedbackBox.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success') + ' rounded-4 shadow-sm mb-4';
            feedbackMsg.textContent = msg;
            feedbackBox.classList.remove('d-none');
            feedbackBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (typeof showToast === 'function') {
            showToast(msg, isError ? 'error' : 'success');
        }
    }

    // 1. Department to Technology Filtering
    function filterTechByDept(deptId) {
        if (!techSelect) return;
        const targetDeptId = (deptId || "").toString().trim();
        const optionsArr = Array.from(techSelect.options);
        let visibleCount = 0;
        let selectedStillValid = false;

        optionsArr.forEach(opt => {
            const techDeptId = (opt.getAttribute('data-dept') || "").trim();
            const isPlaceholder = opt.value === "";

            if (isPlaceholder || !targetDeptId || techDeptId === targetDeptId) {
                opt.disabled = false;
                opt.hidden = false;
                if (!isPlaceholder) visibleCount++;
                if (opt.selected && !isPlaceholder) selectedStillValid = true;
            } else {
                opt.disabled = true;
                opt.hidden = true;
            }
        });

        // If currently selected technology is hidden, reset to placeholder
        if (!selectedStillValid && techSelect.value !== "") {
            techSelect.value = "";
        }

        scheduleRollPreview();
    }

    if (deptSelect) {
        deptSelect.addEventListener('change', function () {
            filterTechByDept(this.value);
        });
        if (deptSelect.value) {
            filterTechByDept(deptSelect.value);
        }
    }

    if (deptSelect && deptSelect.value) {
        filterTechByDept(deptSelect.value);
    }

    function refreshSectionsForClass() {
        if (!classSelect || !sectionSelect) return;

        const classSections = window.scholarStudentCreateClassSections || {};
        const selectedClass = classSelect.value || '';
        const selectedSection = sectionSelect.dataset.selectedSection || sectionSelect.value || '';
        const sections = classSections[selectedClass] || [];

        sectionSelect.innerHTML = '';
        sectionSelect.add(new Option('-- Select Section --', ''));

        sections.forEach(section => {
            const label = section.toLowerCase().includes('section') ? section : 'Section ' + section;
            sectionSelect.add(new Option(label, section, false, section === selectedSection));
        });

        if (sections.includes(selectedSection)) {
            sectionSelect.value = selectedSection;
        } else {
            sectionSelect.value = '';
        }
        sectionSelect.dataset.selectedSection = '';
        scheduleRollPreview();
    }

    if (classSelect && sectionSelect) {
        classSelect.addEventListener('change', refreshSectionsForClass);
        sectionSelect.addEventListener('change', scheduleRollPreview);
        if (classSelect.value) {
            refreshSectionsForClass();
        }
    }

    if (techSelect) {
        techSelect.addEventListener('change', scheduleRollPreview);
    }
    if (shiftSelect) {
        shiftSelect.addEventListener('change', scheduleRollPreview);
    }

    function scheduleRollPreview() {
        if (!rollNoInput) return;
        clearTimeout(rollPreviewTimer);
        rollPreviewTimer = setTimeout(previewRollNumber, 200);
    }

    function setRollHint(message, isError) {
        if (!rollNumberHint) return;
        rollNumberHint.textContent = message;
        rollNumberHint.classList.toggle('text-danger', !!isError);
        rollNumberHint.classList.toggle('text-muted', !isError);
    }

    function previewRollNumber() {
        if (!rollNoInput) return;

        const className = classSelect ? classSelect.value.trim() : '';
        const section = sectionSelect ? sectionSelect.value.trim() : '';
        const technologyId = (techSelect && techSelect.value) ? techSelect.value.trim() : (window.USER_TECH_ID || '');
        const shift = shiftSelect ? shiftSelect.value.trim() : '';

        if (!className || !section || !technologyId || !shift) {
            rollNoInput.value = '';
            if (oldRollNoInput) oldRollNoInput.value = '';
            setRollHint('Select technology, class, section, and shift to generate the next roll number.', false);
            return;
        }

        const fd = new FormData();
        fd.append('action', 'preview_roll_number');
        fd.append('csrf_token', form?.querySelector('input[name="csrf_token"]')?.value || window.currentCsrfToken || '');
        fd.append('class_name', className);
        fd.append('section', section);
        fd.append('technology_id', technologyId);
        fd.append('session_id', sessionInput ? (sessionInput.value || '') : '');
        fd.append('shift', shift);
        fd.append('admission_type', 'regular');

        setRollHint('Generating next roll number...', false);

        const postUrl = form ? (form.getAttribute('action') || 'student_create.php') : 'student_create.php';

        fetch(postUrl, {
            method: 'POST',
            body: fd,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                rollNoInput.value = data.roll_no || '';
                if (oldRollNoInput) oldRollNoInput.value = data.old_roll_no || '';
                setRollHint('Auto generated from Roll Number Settings.', false);
            } else {
                rollNoInput.value = '';
                if (oldRollNoInput) oldRollNoInput.value = '';
                setRollHint(data.message || 'Unable to generate roll number.', true);
            }
        })
        .catch(() => {
            rollNoInput.value = '';
            if (oldRollNoInput) oldRollNoInput.value = '';
            setRollHint('Unable to generate roll number. Please try again.', true);
        });
    }

    function scheduleCapacityCheck() {
        clearTimeout(capacityCheckTimer);
        capacityCheckTimer = setTimeout(checkProgramCapacity, 150);
    }

    function checkProgramCapacity() {
        const technologyId = (techSelect && techSelect.value) ? techSelect.value.trim() : (window.USER_TECH_ID || '');
        const sessionId = sessionInput ? (sessionInput.value || '') : '';

        if (!capacityFeedback) return;

        if (!technologyId) {
            capacityFeedback.style.display = 'none';
            if (overrideSection) overrideSection.style.display = 'none';
            currentCapacityState = { isFull: false, canOverride: false, canRegister: true };
            updateSubmitButtonState();
            return;
        }

        const fd = new FormData();
        fd.append('action', 'check_program_capacity');
        fd.append('csrf_token', form?.querySelector('input[name="csrf_token"]')?.value || window.currentCsrfToken || '');
        fd.append('technology_id', technologyId);
        fd.append('session_id', sessionId);

        const postUrl = form ? (form.getAttribute('action') || 'student_create.php') : 'student_create.php';

        fetch(postUrl, {
            method: 'POST',
            body: fd,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success' && data.capacity) {
                const cap = data.capacity;
                const canOverride = !!data.can_override;
                currentCapacityState = {
                    isFull: !!cap.is_full,
                    canOverride: canOverride,
                    canRegister: !!cap.can_register
                };

                capacityFeedback.style.display = 'block';

                if (cap.is_unlimited) {
                    capacityFeedback.className = 'mt-2 small px-2.5 py-1.5 rounded-3 bg-light text-muted border';
                    capacityFeedback.innerHTML = `<i class="fas fa-infinity me-1 text-primary"></i> <strong class="text-dark">${cap.occupancy}</strong> active students · <span>Unlimited capacity</span>`;
                    if (overrideSection) overrideSection.style.display = 'none';
                } else if (cap.is_full) {
                    capacityFeedback.className = 'mt-2 small px-2.5 py-1.5 rounded-3 bg-danger bg-opacity-10 text-danger border border-danger-subtle';
                    capacityFeedback.innerHTML = `<i class="fas fa-ban me-1 text-danger"></i> <strong class="text-danger">Program is at Full Capacity (${cap.occupancy} / ${cap.seat_capacity} seats filled).</strong>${canOverride ? '<div class="mt-1 text-muted small">You may authorize admission using the Administrative Quota Override below.</div>' : '<div class="mt-1 text-muted small">Standard student registration is blocked.</div>'}`;
                    if (overrideSection) {
                        overrideSection.style.display = canOverride ? 'block' : 'none';
                    }
                } else {
                    if (overrideSection) overrideSection.style.display = 'none';
                    if (cap.is_near_full) {
                        capacityFeedback.className = 'mt-2 small px-2.5 py-1.5 rounded-3 bg-warning bg-opacity-10 text-warning-emphasis border border-warning-subtle';
                        capacityFeedback.innerHTML = `<i class="fas fa-exclamation-triangle me-1 text-warning"></i> <strong>${cap.occupancy} / ${cap.seat_capacity} seats filled</strong> · <span class="fw-bold">${cap.available_seats} remaining (Near Full)</span>`;
                    } else {
                        capacityFeedback.className = 'mt-2 small px-2.5 py-1.5 rounded-3 bg-success bg-opacity-10 text-success border border-success-subtle';
                        capacityFeedback.innerHTML = `<i class="fas fa-check-circle me-1 text-success"></i> <strong>${cap.occupancy} / ${cap.seat_capacity} seats filled</strong> · <span class="fw-bold">${cap.available_seats} available</span>`;
                    }
                }
                updateSubmitButtonState();
            } else {
                capacityFeedback.style.display = 'none';
                if (overrideSection) overrideSection.style.display = 'none';
                currentCapacityState = { isFull: false, canOverride: false, canRegister: true };
                updateSubmitButtonState();
            }
        })
        .catch(() => {
            capacityFeedback.style.display = 'none';
            if (overrideSection) overrideSection.style.display = 'none';
            currentCapacityState = { isFull: false, canOverride: false, canRegister: true };
            updateSubmitButtonState();
        });
    }

    function updateSubmitButtonState() {
        if (!submitBtn) return;
        if (currentCapacityState.isFull) {
            if (currentCapacityState.canOverride) {
                const isOverridden = overrideCheckbox && overrideCheckbox.checked;
                const reasonFilled = overrideReasonInput && overrideReasonInput.value.trim().length > 0;
                submitBtn.disabled = !(isOverridden && reasonFilled);
            } else {
                submitBtn.disabled = true;
            }
        } else {
            submitBtn.disabled = false;
        }
    }

    function setVoucherHint(message, state) {
        if (!admissionVoucherHint) return;
        admissionVoucherHint.textContent = message;
        admissionVoucherHint.classList.remove('text-muted', 'text-success', 'text-danger', 'text-warning');
        if (state === 'paid') {
            admissionVoucherHint.classList.add('text-success');
        } else if (state === 'unpaid' || state === 'used' || state === 'not_found' || state === 'cancelled' || state === 'error') {
            admissionVoucherHint.classList.add('text-danger');
        } else if (state === 'checking') {
            admissionVoucherHint.classList.add('text-warning');
        } else {
            admissionVoucherHint.classList.add('text-muted');
        }
    }

    function setVoucherField(selector, value) {
        const el = document.querySelector(selector);
        if (!el) return;
        el.value = (value !== null && value !== undefined) ? value : '';
        if (el.classList.contains('phone-input') && window.intlTelInputGlobals) {
            const iti = window.intlTelInputGlobals.getInstance(el);
            if (iti) {
                iti.setNumber(el.value || '');
            }
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function unlockVoucherField(selector) {
        const el = document.querySelector(selector);
        if (!el) return;
        el.classList.remove('bg-light');
        delete el.dataset.voucherLocked;
        if (el.tagName === 'SELECT') {
            if (!window.USER_TECH_ID) {
                el.disabled = false;
            }
            const mirror = form?.querySelector(`input[type="hidden"][data-voucher-lock-mirror="${el.name}"]`);
            if (mirror) mirror.remove();
        } else {
            el.readOnly = false;
        }
    }

    function clearVoucherState() {
        if (admissionFormNoInput) {
            admissionFormNoInput.value = '';
            admissionFormNoInput.classList.remove('is-valid', 'is-invalid');
        }
        unlockVoucherField('[name="admission_form_no"]');
        unlockVoucherField('[name="name"]');
        unlockVoucherField('[name="father_name"]');
        unlockVoucherField('[name="phone"]');

        setVoucherField('[name="name"]', '');
        setVoucherField('[name="father_name"]', '');
        setVoucherField('[name="phone"]', '');

        if (techSelect && !window.USER_TECH_ID) {
            techSelect.disabled = false;
        }

        const btnClear = document.getElementById('btnClearVoucher');
        if (btnClear) btnClear.classList.add('d-none');

        setVoucherHint('Enter paid form voucher no to fetch saved candidate details.', 'empty');
        if (admissionFormNoInput) {
            admissionFormNoInput.focus();
        }
    }

    function lockVoucherField(selector) {
        const el = document.querySelector(selector);
        if (!el) return;
        el.classList.add('bg-light');
        el.dataset.voucherLocked = '1';
        if (el.tagName === 'SELECT') {
            el.disabled = true;
            let mirror = form.querySelector(`input[type="hidden"][data-voucher-lock-mirror="${el.name}"]`);
            if (!mirror) {
                mirror = document.createElement('input');
                mirror.type = 'hidden';
                mirror.name = el.name;
                mirror.dataset.voucherLockMirror = el.name;
                form.appendChild(mirror);
            }
            mirror.value = el.value;
            return;
        }
        el.readOnly = true;
    }

    function applyAdmissionVoucherData(voucher) {
        if (!voucher) return;

        setVoucherField('[name="name"]', voucher.candidate_name || '');
        setVoucherField('[name="father_name"]', voucher.father_name || '');
        setVoucherField('[name="phone"]', voucher.phone || '');
        setVoucherField('[name="session_id"]', voucher.session_id || '');

        const voucherTechId = (voucher.technology_id || '').toString();
        if (voucherTechId && techSelect) {
            const techOption = Array.from(techSelect.options).find(opt => opt.value === voucherTechId);
            if (techOption) {
                const deptId = techOption.getAttribute('data-dept') || '';
                if (deptSelect && deptId) {
                    deptSelect.value = deptId;
                    filterTechByDept(deptId);
                }
                techSelect.value = voucherTechId;
                techSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        // Technology remains editable after voucher autofill (unless restricted role)
        if (techSelect && !window.USER_TECH_ID) {
            techSelect.disabled = false;
        }

        lockVoucherField('[name="admission_form_no"]');
        lockVoucherField('[name="name"]');
        lockVoucherField('[name="father_name"]');
        lockVoucherField('[name="phone"]');

        const btnClear = document.getElementById('btnClearVoucher');
        if (btnClear) btnClear.classList.remove('d-none');
    }

    function checkAdmissionVoucher() {
        if (!admissionFormNoInput || !form) return;
        const voucherNo = admissionFormNoInput.value.trim();
        admissionFormNoInput.classList.remove('is-valid', 'is-invalid');
        if (!voucherNo) {
            setVoucherHint('Use a paid Form Voucher number from Finance before registering the student.', 'empty');
            return;
        }

        const fd = new FormData();
        fd.append('action', 'check_admission_form_voucher');
        fd.append('csrf_token', form.querySelector('input[name="csrf_token"]')?.value || window.currentCsrfToken || '');
        fd.append('admission_form_no', voucherNo);

        setVoucherHint('Checking voucher...', 'checking');

        fetch(form.getAttribute('action') || 'student_create.php', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => {
            const state = data.status || 'error';
            setVoucherHint(data.message || 'Unable to check voucher.', state);
            admissionFormNoInput.classList.toggle('is-valid', state === 'paid');
            admissionFormNoInput.classList.toggle('is-invalid', ['unpaid', 'used', 'not_found', 'cancelled', 'error'].includes(state));
            if (state === 'paid') {
                applyAdmissionVoucherData(data.voucher || null);
            }
        })
        .catch(() => {
            setVoucherHint('Unable to check voucher. Please try again.', 'error');
            admissionFormNoInput.classList.add('is-invalid');
        });
    }

    if (admissionFormNoInput) {
        admissionFormNoInput.addEventListener('input', function () {
            clearTimeout(voucherCheckTimer);
            voucherCheckTimer = setTimeout(checkAdmissionVoucher, 350);
        });
        if (admissionFormNoInput.value.trim()) {
            setTimeout(checkAdmissionVoucher, 250);
        }
    }

    const btnClearVoucher = document.getElementById('btnClearVoucher');
    if (btnClearVoucher) {
        btnClearVoucher.addEventListener('click', function(e) {
            e.preventDefault();
            clearVoucherState();
        });
    }

    // 2. Profile Photo Live Preview + "Choose Image" button
    const btnChooseImage = document.getElementById('btnChooseImage');
    if (btnChooseImage && imgInput) {
        btnChooseImage.addEventListener('click', function () {
            imgInput.click();
        });
    }

    if (imgInput && imgPreview) {
        imgInput.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (file) {
                // Client-side file size check (max 2MB)
                if (file.size > 2 * 1024 * 1024) {
                    showFeedback('Photograph size exceeds 2MB limit.', true);
                    this.value = '';
                    return;
                }
                const reader = new FileReader();
                reader.onload = function (e) {
                    imgPreview.src = e.target.result;
                };
                reader.readAsDataURL(file);
                hideFeedback();
            }
        });
    }


    // 3. Initialize International Telephone Input
    if (typeof window.intlTelInput !== 'undefined') {
        const phoneInputs = document.querySelectorAll('.phone-input');
        phoneInputs.forEach(input => {
            try {
                window.intlTelInput(input, {
                    initialCountry: "pk",
                    preferredCountries: ["pk", "ae", "sa", "gb", "us"],
                    utilsScript: "assets/vendors/intl-tel-input/js/utils.js",
                    separateDialCode: true
                });
            } catch (e) {
                // Fallback gracefully if utilsScript or library encounters issue
            }
        });
    }

    // 4. Form Submission & Client-Side Validation
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            hideFeedback();

            const nameInput = document.getElementById('create_name');
            const emailInput = document.getElementById('create_email');
            const cnicInput = document.getElementById('create_cnic');
            const fatherCnicInput = document.getElementById('create_father_cnic');
            const dobInput = document.getElementById('create_dob');
            const passingYearInput = document.getElementById('create_ssc_passing_year');
            const marksObtainedInput = document.getElementById('create_ssc_marks_obtained');
            const totalMarksInput = document.getElementById('create_ssc_total_marks');

            let isValid = true;

            // Reset validation classes
            [
                rollNoInput, nameInput, emailInput, techSelect, classSelect, sectionSelect,
                shiftSelect, cnicInput, fatherCnicInput, dobInput, passingYearInput,
                marksObtainedInput, totalMarksInput
            ].forEach(el => {
                if (el) el.classList.remove('is-invalid');
            });

            // 1. Validate Admission Placement (Required)
            const techVal = (techSelect && techSelect.value) ? techSelect.value.trim() : (window.USER_TECH_ID || '');
            const classVal = classSelect ? classSelect.value.trim() : '';
            const sectionVal = sectionSelect ? sectionSelect.value.trim() : '';
            const shiftVal = shiftSelect ? shiftSelect.value.trim() : '';

            if (!techVal && techSelect && !techSelect.disabled) {
                techSelect.classList.add('is-invalid');
                isValid = false;
            }
            if (!classVal && classSelect) {
                classSelect.classList.add('is-invalid');
                isValid = false;
            }
            if (!sectionVal && sectionSelect) {
                sectionSelect.classList.add('is-invalid');
                isValid = false;
            }
            if (!shiftVal && shiftSelect) {
                shiftSelect.classList.add('is-invalid');
                isValid = false;
            }
            if (!techVal || !classVal || !sectionVal || !shiftVal) {
                showFeedback('Please select all required placement fields: Technology, Class, Section, and Shift.', true);
                if (typeof showToast === 'function') {
                    showToast('Please select all required placement fields.', 'error');
                }
                return;
            }

            // 2. Validate Roll Number (Frontend / Backend aligned max 20 chars)
            const rollVal = rollNoInput ? rollNoInput.value.trim() : '';
            if (!rollVal) {
                if (rollNoInput) rollNoInput.classList.add('is-invalid');
                showFeedback('Roll Number is required. Complete placement fields to generate it.', true);
                isValid = false;
            } else if (!/^[a-zA-Z0-9\s\-]+$/.test(rollVal) || rollVal.length > 20) {
                if (rollNoInput) rollNoInput.classList.add('is-invalid');
                showFeedback('Roll Number must be alphanumeric and cannot exceed 20 characters.', true);
                isValid = false;
            }

            // 3. Validate Student Full Name
            const nameVal = nameInput ? nameInput.value.trim() : '';
            if (!nameVal || !/^[a-zA-Z\s\.\'\-]+$/.test(nameVal) || nameVal.length > 100) {
                if (nameInput) nameInput.classList.add('is-invalid');
                isValid = false;
            }

            // 4. Validate Email (if provided)
            const emailVal = emailInput ? emailInput.value.trim() : '';
            if (emailVal && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
                if (emailInput) emailInput.classList.add('is-invalid');
                isValid = false;
            }

            // 5. Validate Pakistani CNIC / B-Form (if provided)
            const cnicRegex = /^\d{5}-?\d{7}-?\d{1}$/;
            const cnicVal = cnicInput ? cnicInput.value.trim() : '';
            if (cnicVal && !cnicRegex.test(cnicVal)) {
                if (cnicInput) cnicInput.classList.add('is-invalid');
                showFeedback('Student CNIC / B-Form must be in format 00000-0000000-0 (13 digits).', true);
                isValid = false;
            }

            const fatherCnicVal = fatherCnicInput ? fatherCnicInput.value.trim() : '';
            if (fatherCnicVal && !cnicRegex.test(fatherCnicVal)) {
                if (fatherCnicInput) fatherCnicInput.classList.add('is-invalid');
                showFeedback('Father CNIC must be in format 00000-0000000-0 (13 digits).', true);
                isValid = false;
            }

            // 6. Validate Date of Birth (realistic date, not in future)
            const dobVal = dobInput ? dobInput.value.trim() : '';
            if (dobVal) {
                const dobDate = new Date(dobVal);
                const today = new Date();
                const dobYear = dobDate.getFullYear();
                if (isNaN(dobDate.getTime()) || dobDate > today || dobYear < 1920 || dobYear > (today.getFullYear() - 2)) {
                    if (dobInput) dobInput.classList.add('is-invalid');
                    showFeedback('Please provide a valid, realistic Date of Birth.', true);
                    isValid = false;
                }
            }

            // 7. Validate Passing Year (4-digit reasonable year)
            const passingYearVal = passingYearInput ? passingYearInput.value.trim() : '';
            if (passingYearVal) {
                const currentYear = new Date().getFullYear();
                const pYear = Number(passingYearVal);
                if (!/^\d{4}$/.test(passingYearVal) || pYear < 1950 || pYear > currentYear + 1) {
                    if (passingYearInput) passingYearInput.classList.add('is-invalid');
                    showFeedback('Passing year must be a 4-digit valid year (e.g. 2024).', true);
                    isValid = false;
                }
            }

            // 8. Validate Marks (numeric, obtained <= total)
            const obtVal = marksObtainedInput ? marksObtainedInput.value.trim() : '';
            const totVal = totalMarksInput ? totalMarksInput.value.trim() : '';
            let obtNum = null;
            let totNum = null;
            if (obtVal) {
                obtNum = Number(obtVal);
                if (isNaN(obtNum) || obtNum < 0) {
                    if (marksObtainedInput) marksObtainedInput.classList.add('is-invalid');
                    showFeedback('Marks obtained must be a positive number.', true);
                    isValid = false;
                }
            }
            if (totVal) {
                totNum = Number(totVal);
                if (isNaN(totNum) || totNum <= 0) {
                    if (totalMarksInput) totalMarksInput.classList.add('is-invalid');
                    showFeedback('Total marks must be a positive number.', true);
                    isValid = false;
                }
            }
            if (obtNum !== null && totNum !== null && !isNaN(obtNum) && !isNaN(totNum)) {
                if (obtNum > totNum) {
                    if (marksObtainedInput) marksObtainedInput.classList.add('is-invalid');
                    showFeedback('Marks obtained cannot exceed total marks.', true);
                    isValid = false;
                }
            }

            // Check for duplicate fee plans in assignments
            const feeSelects = form.querySelectorAll('.fee-plan-select');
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
                    const row = sel.closest('.fee-plan-row');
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
                if (duplicateSelect) duplicateSelect.classList.add('is-invalid');
                showFeedback(`Duplicate package: "${duplicateFeePlanName}" is selected more than once. Each package can only be assigned once.`, true);
                if (typeof showToast === 'function') {
                    showToast(`Duplicate package selected. Each package can only be assigned once.`, 'error');
                }
                return;
            }

            if (academicPackageConflict) {
                academicPackageConflict.classList.add('is-invalid');
                if (academicPackageSelect) academicPackageSelect.classList.add('is-invalid');
                showFeedback('Select only one tuition package. Use the concession field for scholarships.', true);
                if (typeof showToast === 'function') {
                    showToast('Select only one tuition package.', 'error');
                }
                return;
            }

            // Fee package guard: Ensure required packages are configured
            const availablePlans = window.allFeePlansData || [];
            if (availablePlans.length > 0) {
                const assignedPlans = [];
                feeSelects.forEach(sel => {
                    if (sel.value) {
                        const opt = sel.options[sel.selectedIndex];
                        assignedPlans.push({
                            id: sel.value,
                            type: (opt?.dataset?.type || '').toLowerCase(),
                            text: (opt?.text || '').toLowerCase()
                        });
                    }
                });

                if (assignedPlans.length === 0) {
                    showFeedback('Fee package assignment is required. Please assign at least one fee package.', true);
                    if (typeof showToast === 'function') {
                        showToast('Fee package assignment is required.', 'error');
                    }
                    return;
                }

                const instHasAdmission = availablePlans.some(p => (p.plan_type || '').toLowerCase() === 'admission' || (p.name || '').toLowerCase().includes('admission'));
                const instHasTuition = availablePlans.some(p => {
                    const t = (p.plan_type || '').toLowerCase();
                    const n = (p.name || '').toLowerCase();
                    return t === 'tuition' || t === 'regular' || t === 'monthly' || n.includes('tuition');
                });

                if (instHasAdmission && instHasTuition) {
                    const hasAdm = assignedPlans.some(p => p.type === 'admission' || p.text.includes('admission'));
                    const hasTui = assignedPlans.some(p => p.type === 'tuition' || p.type === 'regular' || p.type === 'monthly' || p.text.includes('tuition'));

                    if (!hasAdm && !hasTui) {
                        showFeedback('Admission requires at least one admission fee package and one tuition fee package.', true);
                        if (typeof showToast === 'function') {
                            showToast('Admission and tuition packages are required.', 'error');
                        }
                        return;
                    }
                    if (!hasAdm) {
                        showFeedback('Admission package is required. Please assign an admission fee package.', true);
                        if (typeof showToast === 'function') {
                            showToast('Admission package is required.', 'error');
                        }
                        return;
                    }
                    if (!hasTui) {
                        showFeedback('Tuition package is required. Please assign a tuition fee package.', true);
                        if (typeof showToast === 'function') {
                            showToast('Tuition package is required.', 'error');
                        }
                        return;
                    }
                }
            }

            if (!isValid) {
                showFeedback('Please correct the highlighted fields before saving.', true);
                return;
            }

            // Loading state
            const originalBtnHtml = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Registering...';

            const formData = new FormData(form);

            // Phone normalization: Send full international E.164 number (e.g. +923001234567)
            const phoneInputs = form.querySelectorAll('.phone-input');
            phoneInputs.forEach(input => {
                if (window.intlTelInputGlobals) {
                    const iti = window.intlTelInputGlobals.getInstance(input);
                    if (iti) {
                        const fullNum = iti.getNumber();
                        if (fullNum && fullNum.trim()) {
                            formData.set(input.name, fullNum.trim());
                        }
                    }
                }
            });

            if (!formData.has('csrf_token') && window.currentCsrfToken) {
                formData.append('csrf_token', window.currentCsrfToken);
            }
            formData.append('ajax', '1');

            const postUrl = form.getAttribute('action') || 'student_create.php';

            fetch(postUrl, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(res => {
                if (!res.ok && res.status !== 400 && res.status !== 403) {
                    throw new Error('Network error (' + res.status + ')');
                }
                return res.json();
            })
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') {
                        showToast(data.message, 'success');
                    }
                    // Redirect to students list
                    if (typeof window.loadModule === 'function') {
                        window.loadModule('students.php');
                    } else {
                        window.location.href = 'students';
                    }
                } else {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnHtml;
                    showFeedback(data.message || 'An error occurred while creating the student.', true);
                }
            })
            .catch(err => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
                showFeedback('Failed to register student: ' + err.message, true);
            });
        });
    }

    // 5. Multiple Fee Plan Assignment Manager
    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    const feePlansContainer = document.getElementById('feePlansRowsContainer');
    const feePlansEmptyNotice = document.getElementById('feePlansEmptyNotice');
    const btnAddFeePlanRow = document.getElementById('btnAddFeePlanRow');
    const primaryPlanHidden = document.getElementById('create_fee_plan_id');
    const payableSummary = document.getElementById('feePlansPayableSummary');
    const grossAmountEl = document.getElementById('feePlansGrossAmount');
    const concessionAmountEl = document.getElementById('feePlansConcessionAmount');
    const totalAmountEl = document.getElementById('feePlansTotalAmount');
    const firstInvoiceAmountEl = document.getElementById('feePlansFirstInvoiceAmount');
    const installmentSummaryEl = document.getElementById('feePlansInstallmentSummary');
    const concessionSelect = document.getElementById('create_concession_type');
    const currencySymbol = window.INST_CURRENCY_SYMBOL || 'Rs.';

    function formatMoney(amount) {
        return currencySymbol + ' ' + Number(amount || 0).toLocaleString(undefined, {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    }

    function updateFeePlansEmptyState() {
        if (!feePlansContainer || !feePlansEmptyNotice) return;
        const rows = feePlansContainer.querySelectorAll('.fee-plan-row');
        feePlansEmptyNotice.style.display = rows.length === 0 ? 'block' : 'none';
    }

    function updatePayableSummary() {
        if (!feePlansContainer || !payableSummary) return;
        const rows = feePlansContainer.querySelectorAll('.fee-plan-row');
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
        concessionSelect.addEventListener('change', updatePayableSummary);
    }

    function buildFeePlanOptionsHtml(selectedId) {
        let html = '<option value="">-- Select Package --</option>';
        const plans = window.allFeePlansData || [];
        plans.forEach(plan => {
            const isSel = (selectedId && Number(selectedId) === Number(plan.id)) ? ' selected' : '';
            const label = plan.formatted_label || (plan.name + ' (' + (plan.plan_type || '') + ')');
            html += `<option value="${plan.id}" data-type="${escapeHtml(plan.plan_type || '')}" data-amount="${plan.total_amount || 0}" data-short-code="${escapeHtml(plan.short_code || '')}"${isSel}>${escapeHtml(label)}</option>`;
        });
        return html;
    }

    function addFeePlanRow(initialData) {
        if (!feePlansContainer) return;
        const index = feePlansContainer.querySelectorAll('.fee-plan-row').length;
        const planId = initialData?.fee_plan_id || '';
        const billingMode = initialData?.billing_mode || 'annual';
        const installmentCount = initialData?.installment_count || 8;
        const todayStr = new Date().toISOString().split('T')[0];
        const firstDueDate = initialData?.first_due_date || todayStr;

        const row = document.createElement('div');
        row.className = 'fee-plan-row';
        row.dataset.rowIndex = index;

        row.innerHTML = `
            <div class="fee-plan-row-inner">
                <div class="fee-plan-col-plan">
                    <div class="fee-plan-label">
                        <span>Package <span class="text-danger">*</span></span>
                        <span class="fee-plan-meta-badge plan-badge d-none"></span>
                    </div>
                    <select name="fee_plan_assignments[${index}][fee_plan_id]" class="form-select fee-plan-control fee-plan-select" required>
                        ${buildFeePlanOptionsHtml(planId)}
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

        // Event: Billing mode change
        modeSelect.addEventListener('change', function () {
            if (this.value === 'installments') {
                countWrapper.style.display = 'block';
            } else {
                countWrapper.style.display = 'none';
            }
            syncPrimaryPlan();
            updatePayableSummary();
        });

        // Event: Plan change (smart default billing mode)
        planSelect.addEventListener('change', function () {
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
            syncPrimaryPlan();
            updatePayableSummary();
        });

        const countInput = row.querySelector('.installment-count-input');
        countInput.addEventListener('input', updatePayableSummary);
        countInput.addEventListener('change', updatePayableSummary);

        const dueInput = row.querySelector('.first-due-input');
        dueInput.addEventListener('change', updatePayableSummary);

        // Event: Remove row
        const removeBtn = row.querySelector('.btn-remove-plan');
        removeBtn.addEventListener('click', function () {
            row.remove();
            reindexFeePlanRows();
            updateFeePlansEmptyState();
            syncPrimaryPlan();
            updatePayableSummary();
        });

        feePlansContainer.appendChild(row);
        updateRowMeta();
        updateFeePlansEmptyState();
        syncPrimaryPlan();
        updatePayableSummary();
    }

    function reindexFeePlanRows() {
        if (!feePlansContainer) return;
        const rows = feePlansContainer.querySelectorAll('.fee-plan-row');
        rows.forEach((row, idx) => {
            row.dataset.rowIndex = idx;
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

    function syncPrimaryPlan() {
        if (!primaryPlanHidden || !feePlansContainer) return;
        const rows = feePlansContainer.querySelectorAll('.fee-plan-row');
        let selectedPrimary = '';

        // Priority 1: installment/tuition plan
        for (const r of rows) {
            const planSelect = r.querySelector('.fee-plan-select');
            const modeSelect = r.querySelector('.billing-mode-select');
            const planId = planSelect?.value;
            const mode = modeSelect?.value;
            const text = (planSelect?.selectedOptions[0]?.text || '').toLowerCase();

            if (planId && (mode === 'installments' || text.includes('tuition') || text.includes('scholarship'))) {
                selectedPrimary = planId;
                break;
            }
        }

        // Priority 2: first assigned plan
        if (!selectedPrimary && rows.length > 0) {
            const firstPlan = rows[0].querySelector('.fee-plan-select')?.value;
            if (firstPlan) selectedPrimary = firstPlan;
        }

        primaryPlanHidden.value = selectedPrimary;
    }

    if (btnAddFeePlanRow) {
        btnAddFeePlanRow.addEventListener('click', function () {
            addFeePlanRow();
        });
    }

    // Initialize: if formData had a plan, add it, otherwise empty state
    const existingPlanId = primaryPlanHidden ? primaryPlanHidden.value : '';
    if (existingPlanId) {
        addFeePlanRow({ fee_plan_id: existingPlanId });
    } else {
        updateFeePlansEmptyState();
        updatePayableSummary();
    }

    // Event bindings for capacity enforcement & override
    if (overrideCheckbox) {
        overrideCheckbox.addEventListener('change', function () {
            if (overrideReasonGroup) {
                overrideReasonGroup.style.display = this.checked ? 'block' : 'none';
            }
            if (this.checked && overrideReasonInput) {
                overrideReasonInput.focus();
            }
            updateSubmitButtonState();
        });
    }

    if (overrideReasonInput) {
        overrideReasonInput.addEventListener('input', updateSubmitButtonState);
    }

    if (techSelect) {
        techSelect.addEventListener('change', scheduleCapacityCheck);
    }

    if (sessionInput) {
        sessionInput.addEventListener('change', function () {
            scheduleRollPreview();
            scheduleCapacityCheck();
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            if (currentCapacityState.isFull) {
                if (!currentCapacityState.canOverride) {
                    e.preventDefault();
                    showFeedback('Cannot register student: This program has reached maximum seat capacity.', true);
                    return;
                }
                if (!overrideCheckbox || !overrideCheckbox.checked) {
                    e.preventDefault();
                    showFeedback('Program seat capacity is full. Please check the Administrative Quota Override box and provide a reason to proceed.', true);
                    return;
                }
                if (!overrideReasonInput || !overrideReasonInput.value.trim()) {
                    e.preventDefault();
                    showFeedback('An administrative override reason is required to admit students beyond seat capacity.', true);
                    if (overrideReasonInput) overrideReasonInput.focus();
                    return;
                }
            }
        });
    }

    // Initial capacity check if technology is pre-selected
    scheduleCapacityCheck();

})();
