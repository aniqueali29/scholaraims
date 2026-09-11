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
    const rollNoInput = document.getElementById('create_roll_no');
    const oldRollNoInput = document.getElementById('create_old_roll_no');
    const rollNumberHint = document.getElementById('rollNumberHint');
    const imgInput = document.getElementById('create_image_input');
    const imgPreview = document.getElementById('create_img_preview');
    let rollPreviewTimer = null;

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

        selectFirstRealOption(techSelect);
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

    selectFirstRealOption(deptSelect);
    if (deptSelect && deptSelect.value) {
        filterTechByDept(deptSelect.value);
    } else {
        selectFirstRealOption(techSelect);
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
            selectFirstRealOption(sectionSelect);
        }
        sectionSelect.dataset.selectedSection = '';
        scheduleRollPreview();
    }

    if (classSelect && sectionSelect) {
        selectFirstRealOption(classSelect);
        classSelect.addEventListener('change', refreshSectionsForClass);
        sectionSelect.addEventListener('change', scheduleRollPreview);
        refreshSectionsForClass();
    }

    if (techSelect) {
        techSelect.addEventListener('change', scheduleRollPreview);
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

        const className = classSelect ? classSelect.value : '';
        const section = sectionSelect ? sectionSelect.value : '';
        const technologyId = (techSelect && techSelect.value) ? techSelect.value : (window.USER_TECH_ID || '');

        if (!className || !section || !technologyId) {
            rollNoInput.value = '';
            if (oldRollNoInput) oldRollNoInput.value = '';
            setRollHint('Select class, section, and program to generate the next roll number.', false);
            return;
        }

        const fd = new FormData();
        fd.append('action', 'preview_roll_number');
        fd.append('class_name', className);
        fd.append('section', section);
        fd.append('technology_id', technologyId);
        fd.append('shift', 'Morning');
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

            let isValid = true;

            // Reset validation classes
            [rollNoInput, nameInput, emailInput].forEach(el => {
                if (el) el.classList.remove('is-invalid');
            });

            // Validate Roll Number
            const rollVal = rollNoInput ? rollNoInput.value.trim() : '';
            if (!rollVal || !/^[a-zA-Z0-9\s\-]+$/.test(rollVal) || rollVal.length > 64) {
                if (rollNoInput) rollNoInput.classList.add('is-invalid');
                isValid = false;
            }

            // Validate Student Full Name
            const nameVal = nameInput ? nameInput.value.trim() : '';
            if (!nameVal || !/^[a-zA-Z\s\.\'\-]+$/.test(nameVal) || nameVal.length > 100) {
                if (nameInput) nameInput.classList.add('is-invalid');
                isValid = false;
            }

            // Validate Email (if provided)
            const emailVal = emailInput ? emailInput.value.trim() : '';
            if (emailVal && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
                if (emailInput) emailInput.classList.add('is-invalid');
                isValid = false;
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

    // 5. Assigned Fee Plan Live Concession Policy Preview
    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

})();
