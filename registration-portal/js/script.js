document.addEventListener('DOMContentLoaded', async () => {
    const form = document.getElementById('registrationForm') || document.getElementById('regForm');
    const successScreen = document.getElementById('successScreen');
    const sidebarList = document.querySelector('.progress-steps');
    
    let currentStep = 1;
    let formConfig = null;
    let displaySteps = [];
    var emailCheckTimeout;

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    if (!form) {
        return; // Registration is closed or form container not present on this page
    }

    // 1. Fetch Configuration with Cache Buster
    try {
        const response = await fetch(`../api/get_config.php?t=${Date.now()}`);
        const text = await response.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            console.error('Fetching config: SyntaxError. Raw Response:', text);
            return;
        }

        if (data.success) {
            formConfig = data;
            renderForm(data.steps);
        } else {
            console.error('Failed to load form config');
        }
    } catch (error) {
        console.error('Error fetching config:', error);
    }

    function renderForm(steps) {
        if (!form) return;
        // Clear existing static content if any
        form.innerHTML = '';
        if (sidebarList) {
            sidebarList.innerHTML = '';
        }

        displaySteps = [...steps];

        displaySteps.forEach((step, index) => {
            const stepNum = index + 1;
            
            // Render Sidebar Step
            if (sidebarList) {
                const sidebarItem = document.createElement('li');
                sidebarItem.className = `step ${stepNum === 1 ? 'active' : ''}`;
                sidebarItem.dataset.step = stepNum;
                sidebarItem.innerHTML = `
                    <span class="step-num">${stepNum}</span>
                    <div class="step-label">
                        <span class="title">${escapeHtml(step.title)}</span>
                    </div>
                `;
                sidebarList.appendChild(sidebarItem);
            }

            // Render Form Step
            const stepDiv = document.createElement('div');
            stepDiv.className = `form-step ${stepNum === 1 ? 'active' : ''}`;
            stepDiv.id = `step${stepNum}`;
            
            let fieldsHtml = '';

            const isLastStep = (stepNum === displaySteps.length);

            if (isLastStep) {
                // Always render the full review summary for the last step
                // Build terms/checkbox fields from step.fields using styled terms-container
                let termsHtml = '';
                if (step.fields && step.fields.length > 0) {
                    step.fields.forEach(field => {
                        if (field.field_type === 'checkbox') {
                            // Render checkbox fields as styled terms-container
                            termsHtml += `
                                <div class="terms-container">
                                    <label class="checkbox-wrapper">
                                        <input type="checkbox" id="${escapeHtml(field.field_name)}" name="${escapeHtml(field.field_name)}" ${parseInt(field.is_required) === 1 ? 'required' : ''}>
                                        <span class="checkmark"></span>
                                        <span class="label-text">${escapeHtml(field.placeholder || field.field_label)}</span>
                                    </label>
                                </div>
                            `;
                        } else {
                            // Render other field types normally
                            const isFullWidth = (field.field_type === 'textarea') ? 'full-width' : '';
                            const isFile = field.field_type === 'file';
                            termsHtml += `
                                <div class="input-group ${isFullWidth} ${isFile ? 'file-group' : ''}">
                                    ${!isFile ? `<label for="${escapeHtml(field.field_name)}">${escapeHtml(field.field_label)}</label>` : ''}
                                    ${isFile ? renderFieldInput(field) : `<div class="input-wrapper">${renderFieldInput(field)}</div>`}
                                </div>
                            `;
                        }
                    });
                }

                // Fallback if last step has no fields at all
                if (!termsHtml) {
                    termsHtml = `
                        <div class="terms-container">
                            <label class="checkbox-wrapper">
                                <input type="checkbox" id="terms" name="terms" required>
                                <span class="checkmark"></span>
                                <span class="label-text">I confirm that the information provided is accurate and agree to institution admission policies.</span>
                            </label>
                        </div>
                    `;
                }

                fieldsHtml = `
                    <div class="review-summary">
                        ${displaySteps.map((s, i) => {
                            if (i === displaySteps.length - 1) return ''; // Don't show review step itself
                            return `
                                <div class="review-section">
                                    <h3>${escapeHtml(s.title)} <button type="button" class="edit-btn" data-goto="${i + 1}"><i class="fas fa-edit"></i> Edit</button></h3>
                                    <div id="review-step-${i + 1}"></div>
                                </div>
                            `;
                        }).join('')}
                        ${termsHtml}
                    </div>
                `;
            } else if (step.fields && step.fields.length > 0) {
                fieldsHtml += `<div class="form-grid">`;
                step.fields.forEach(field => {
                    const isFullWidth = (field.field_type === 'textarea') ? 'full-width' : '';
                    const isFile = field.field_type === 'file';
                    
                    fieldsHtml += `
                        <div class="input-group ${isFullWidth} ${isFile ? 'file-group' : ''}" 
                             data-field-name="${escapeHtml(field.field_name)}"
                             ${field.is_conditional ? 'style="display:none;" data-conditional="true"' : ''}>
                            ${!isFile ? `<label for="${escapeHtml(field.field_name)}">${escapeHtml(field.field_label)}</label>` : ''}
                            ${isFile ? renderFieldInput(field) : `<div class="input-wrapper">${renderFieldInput(field)}</div>`}
                        </div>
                    `;
                });
                fieldsHtml += `</div>`;
            }

            stepDiv.innerHTML = `
                <div class="step-header">
                    <h1>${escapeHtml(step.title)}</h1>
                    <p>${escapeHtml(step.description || '')}</p>
                </div>
                ${fieldsHtml}
                <div class="form-footer">
                    ${stepNum > 1 ? `<button type="button" class="btn btn-secondary btn-prev">Back</button>` : '<div></div>'}
                    ${stepNum < displaySteps.length ? 
                        `<button type="button" class="btn btn-primary btn-next">Continue</button>` : 
                        `<button type="submit" class="btn btn-success btn-submit">Submit Application</button>`
                    }
                </div>
            `;
            form.appendChild(stepDiv);
        });

        attachEventListeners();
    }

    function renderFieldInput(field) {
        const isRequired = parseInt(field.is_required) === 1;
        const required = isRequired ? 'required' : '';
        const icon = getIconForField(field.field_name, field.field_type);
        
        switch (field.field_type) {
            case 'textarea':
                return `
                    <textarea id="${escapeHtml(field.field_name)}" name="${escapeHtml(field.field_name)}" placeholder="${escapeHtml(field.placeholder || '')}" rows="3" ${required}></textarea>
                    <i class="${icon}"></i>
                `;
            case 'dropdown':
                let options = (field.field_options || []).map(opt => `<option value="${escapeHtml(opt.trim())}">${escapeHtml(opt.trim())}</option>`).join('');
                return `
                    <select id="${escapeHtml(field.field_name)}" name="${escapeHtml(field.field_name)}" ${required}>
                        <option value="" disabled selected>${escapeHtml(field.placeholder || 'Select option')}</option>
                        ${options}
                    </select>
                    <i class="${icon}"></i>
                `;
            case 'file':
                return `
                    <div class="upload-box">
                        <div class="icon"><i class="${icon}"></i></div>
                        <div class="upload-info">
                            <h3>${escapeHtml(field.field_label)}</h3>
                            <p>${escapeHtml(field.placeholder || 'Upload file')}</p>
                        </div>
                        <input type="file" id="${escapeHtml(field.field_name)}" name="${escapeHtml(field.field_name)}" class="file-input" accept=".jpg,.jpeg,.png,.pdf" ${required}>
                        <span class="file-name">Add File</span>
                    </div>
                `;
            default:
                const validationHtml = field.field_name === 'email' ? `<span id="email-validation-msg" style="position: absolute; bottom: -18px; left: 0; font-size: 0.75rem; font-weight: 600;"></span>` : '';
                return `
                    <input type="${escapeHtml(field.field_type)}" id="${escapeHtml(field.field_name)}" name="${escapeHtml(field.field_name)}" placeholder="${escapeHtml(field.placeholder || '')}" ${required}>
                    <i class="${icon}"></i>
                    ${validationHtml}
                `;
        }
    }

    function getIconForField(name, type) {
        if (name.toLowerCase().includes('name')) return 'fas fa-user';
        if (name.toLowerCase().includes('email')) return 'fas fa-envelope';
        if (name.toLowerCase().includes('phone')) return 'fas fa-phone';
        if (name.toLowerCase().includes('dob') || type === 'date') return 'fas fa-calendar';
        if (name.toLowerCase().includes('address')) return 'fas fa-map-marker-alt';
        if (name.toLowerCase().includes('institution')) return 'fas fa-school';
        if (name.toLowerCase().includes('qualification')) return 'fas fa-award';
        if (name.toLowerCase().includes('course')) return 'fas fa-book-open';
        if (type === 'file') return 'fas fa-file-upload';
        return 'fas fa-edit';
    }

    function attachEventListeners() {
        const nextButtons = document.querySelectorAll('.btn-next');
        const prevButtons = document.querySelectorAll('.btn-prev');
        const fileInputs = document.querySelectorAll('.file-input');

        // File Inputs
        fileInputs.forEach(input => {
            input.addEventListener('change', (e) => {
                const parent = e.target.parentElement;
                const fileNameSpan = parent.querySelector('.file-name');
                const iconDiv = parent.querySelector('.icon');
                
                if (e.target.files.length > 0) {
                    const file = e.target.files[0];
                    fileNameSpan.textContent = file.name;
                    parent.style.borderColor = 'var(--primary)';
                    
                    // Simple feedback for progress
                    fileNameSpan.style.color = 'var(--success)';
                    fileNameSpan.innerHTML = '<i class="fas fa-check-circle"></i> Ready';

                    // Image Preview Logic with safe DOM elements
                    if (file.type.startsWith('image/')) {
                        const reader = new FileReader();
                        reader.onload = (event) => {
                            iconDiv.innerHTML = '';
                            const img = document.createElement('img');
                            img.src = event.target.result;
                            img.style.width = '100%';
                            img.style.height = '100%';
                            img.style.objectFit = 'cover';
                            img.style.borderRadius = '50%';
                            iconDiv.appendChild(img);
                        };
                        reader.readAsDataURL(file);
                    } else if (file.type === 'application/pdf') {
                        iconDiv.innerHTML = '<i class="fas fa-file-pdf" style="color:#ef4444 !important;"></i>';
                    } else {
                        iconDiv.innerHTML = '<i class="fas fa-file-alt"></i>';
                    }
                } else {
                    fileNameSpan.textContent = 'Add File';
                    parent.style.borderColor = 'var(--border)';
                    iconDiv.innerHTML = '<i class="fas fa-file-upload"></i>';
                }
                saveToLocalStorage();
            });
        });

        // Auto-save on input
        form.querySelectorAll('input, select, textarea').forEach(input => {
            input.addEventListener('input', () => {
                saveToLocalStorage();
                if (input.name === 'email') checkEmailAvailability(input.value);
                applyConditionalLogic();
            });
            input.addEventListener('change', () => {
                applyConditionalLogic();
            });
        });

        // Initialize conditional logic
        applyConditionalLogic();

        // Next Step
        nextButtons.forEach(button => {
            button.addEventListener('click', () => {
                if (validateStep(currentStep)) {
                    currentStep++;
                    updateStep();
                    if (currentStep === document.querySelectorAll('.form-step').length) {
                        populateReview();
                    }
                }
            });
        });

        // Previous Step
        prevButtons.forEach(button => {
            button.addEventListener('click', () => {
                currentStep--;
                updateStep();
            });
        });

        // Edit button in Review
        document.addEventListener('click', (e) => {
            if (e.target.closest('.edit-btn')) {
                currentStep = parseInt(e.target.closest('.edit-btn').dataset.goto, 10);
                updateStep();
            }
        });

        // Form Submission
        form.onsubmit = async (e) => {
            e.preventDefault();
            const submitBtn = form.querySelector('.btn-submit');
            const originalText = submitBtn.innerHTML;
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';

            try {
                const formData = new FormData(form);
                // Ensure CSRF token is included even if form innerHTML was wiped
                if (window.CSRF_TOKEN && !formData.has('csrf_token')) {
                    formData.append('csrf_token', window.CSRF_TOKEN);
                }
                const response = await fetch('../api/register.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                if (result.success) {
                    localStorage.removeItem('scholarAimsFormData'); // Clear on success
                    form.style.display = 'none';
                    successScreen.classList.add('active');
                    document.getElementById('refId').textContent = result.refId;
                    successScreen.querySelectorAll('.payment-cta-box, .admit-cta-box').forEach(el => el.remove());
                    
                    let ctaHtml = '';
                    if (formConfig.payment && formConfig.payment.enabled && formConfig.payment.fee > 0) {
                        ctaHtml = `
                            <div class="payment-cta-box">
                                <div class="info-wrap">
                                    <p>Your application is submitted! Please download your challan and pay the registration fee at the bank or campus to complete your process.</p>
                                </div>
                                <div class="success-actions">
                                    <a href="challan/${encodeURIComponent(result.refId)}" target="_blank" class="btn-challan btn-print">
                                         <i class="fas fa-file-invoice-dollar"></i> Print Challan
                                     </a>
                                     <a href="admit-card/${encodeURIComponent(result.refId)}" target="_blank" class="btn-challan btn-admit">
                                         <i class="fas fa-id-card"></i> Admit Card
                                     </a>
                                </div>
                            </div>
                        `;
                    } else {
                        ctaHtml = `
                            <div class="admit-cta-box" style="margin-top: 20px;">
                                 <a href="admit-card/${encodeURIComponent(result.refId)}" target="_blank" class="btn-challan btn-admit btn-admit-pulse full-width">
                                    Download Your Admit Card
                                 </a>
                            </div>
                        `;
                    }
                    document.getElementById('refId').parentElement.insertAdjacentHTML('afterend', ctaHtml);

                    // Update Done button to also act as a final trigger for Admit Card if they missed it
                    const doneBtn = document.querySelector('.btn-done');
                    doneBtn.onclick = () => {
                        doneBtn.disabled = true;
                        doneBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Finalizing...';
                        
                        const msg = document.createElement('p');
                        msg.style.fontSize = '0.8rem';
                        msg.style.color = 'var(--text-muted)';
                        msg.style.marginTop = '10px';
                        msg.textContent = 'Starting download...';
                        doneBtn.parentElement.appendChild(msg);

                        // Force download without opening a new tab
                        window.location.href = `admit-card/${encodeURIComponent(result.refId)}?dl=1`;
                        setTimeout(resetPortalForm, 1200);
                    };
                    
                    document.querySelectorAll('.step').forEach(ind => ind.classList.add('completed'));
                } else {
                    if (typeof showToast === 'function') showToast('Error: ' + result.message, 'danger');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            } catch (error) {
                console.error('Submission error:', error);
                if (typeof showToast === 'function') showToast('An error occurred. Please try again later.', 'danger');
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        };

        // Load saved data if any
        loadFromLocalStorage();
    }

    function saveToLocalStorage() {
        const formData = new FormData(form);
        const data = {};
        const sensitiveFields = ['cnic', 'dob', 'address', 'phone', 'password', 'confirm_password', 'father_cnic'];
        
        formData.forEach((value, key) => {
            if (!(value instanceof File) && !sensitiveFields.includes(key)) {
                data[key] = value;
            }
        });
        localStorage.setItem('scholarAimsFormData', JSON.stringify(data));
    }

    function loadFromLocalStorage() {
        const saved = localStorage.getItem('scholarAimsFormData');
        if (saved) {
            const data = JSON.parse(saved);
            Object.keys(data).forEach(key => {
                const input = form.querySelector(`[name="${key}"]`);
                if (input && input.type !== 'file') {
                    input.value = data[key];
                    if (input.name === 'email') checkEmailAvailability(data[key]);
                }
            });
        }
    }

    async function checkEmailAvailability(email) {
        const msg = document.getElementById('email-validation-msg');
        if (!msg) return;

        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!email || !emailRegex.test(email)) {
            msg.textContent = '';
            return;
        }

        clearTimeout(emailCheckTimeout);
        emailCheckTimeout = setTimeout(async () => {
            try {
                const res = await fetch(`../api/check_email.php?email=${encodeURIComponent(email)}`);
                const text = await res.text();
                let data;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Invalid JSON from check_email.php:', text);
                    return;
                }
                const emailInput = document.getElementById('email');
                
                if (data.available) {
                    msg.textContent = 'Email is available';
                    msg.style.color = '#10b981';
                    if (emailInput) emailInput.style.borderColor = '#10b981';
                } else {
                    msg.textContent = 'Email already registered';
                    msg.style.color = '#ef4444';
                    if (emailInput) emailInput.style.borderColor = '#ef4444';
                }
            } catch (e) {
                console.error('Email check failed');
            }
        }, 500);
    }

    function applyConditionalLogic() {
        if (!formConfig) return;

        const formData = new FormData(form);
        const data = {};
        formData.forEach((value, key) => {
            if (!(value instanceof File)) data[key] = value;
        });

        formConfig.steps.forEach(step => {
            step.fields.forEach(field => {
                if (field.is_conditional && field.logic_rules) {
                    const group = form.querySelector(`.input-group[data-field-name="${field.field_name}"]`);
                    if (!group) return;

                    const rules = field.logic_rules;
                    const dependField = rules.field;
                    const expectedValue = rules.value;
                    const actualValue = data[dependField];

                    if (actualValue === expectedValue) {
                        group.style.display = 'flex';
                        const input = group.querySelector('input, select, textarea');
                        if (field.is_required) input.setAttribute('required', 'required');
                    } else {
                        group.style.display = 'none';
                        const input = group.querySelector('input, select, textarea');
                        if (input) input.removeAttribute('required');
                    }
                }
            });
        });
    }

    function updateStep() {
        const steps = document.querySelectorAll('.form-step');
        const stepIndicators = document.querySelectorAll('.step');

        steps.forEach(step => step.classList.remove('active'));
        const activeStepEl = document.getElementById(`step${currentStep}`);
        if (activeStepEl) activeStepEl.classList.add('active');

        stepIndicators.forEach(indicator => {
            const stepNum = parseInt(indicator.dataset.step, 10);
            indicator.classList.remove('active', 'completed');
            if (stepNum === currentStep) {
                indicator.classList.add('active');
            } else if (stepNum < currentStep) {
                indicator.classList.add('completed');
            }
        });

        const card = document.querySelector('.registration-card');
        if (card) card.scrollIntoView({ behavior: 'smooth' });
    }

    function resetPortalForm() {
        localStorage.removeItem('scholarAimsFormData');
        currentStep = 1;
        if (successScreen) successScreen.classList.remove('active');
        if (form) {
            form.style.display = '';
            if (formConfig && Array.isArray(formConfig.steps)) {
                renderForm(formConfig.steps);
            } else {
                form.reset();
                updateStep();
            }
        }
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) sidebar.style.display = '';
    }

    function validateStep(stepIndex) {
        const currentStepEl = document.getElementById(`step${stepIndex}`);
        if (!currentStepEl) return true;
        const inputs = currentStepEl.querySelectorAll('input[required], select[required], textarea[required]');
        let isValid = true;

        inputs.forEach(input => {
            if (!input.value.trim()) {
                isValid = false;
                input.style.borderColor = '#ef4444';
                input.oninput = () => input.style.borderColor = 'var(--border)';
            } else {
                input.style.borderColor = 'var(--border)';
            }
        });

        return isValid;
    }

    function populateReview() {
        const formData = new FormData(form);
        
        displaySteps.forEach((step, index) => {
            if (index + 1 === displaySteps.length) return; // Skip review step
            
            const reviewDiv = document.getElementById(`review-step-${index + 1}`);
            if (!reviewDiv) return;

            reviewDiv.innerHTML = '';
            step.fields.forEach(field => {
                let val = formData.get(field.field_name);
                if (field.field_type === 'file') {
                    const fileInput = document.getElementById(field.field_name);
                    const file = fileInput && fileInput.files ? fileInput.files[0] : null;
                    val = file ? file.name : 'No file uploaded';
                }
                
                const item = document.createElement('div');
                item.className = 'review-item';
                
                const labelSpan = document.createElement('span');
                labelSpan.className = 'label';
                labelSpan.textContent = field.field_label || '';
                
                const valueSpan = document.createElement('span');
                valueSpan.className = 'value';
                valueSpan.textContent = val || 'N/A';
                
                item.appendChild(labelSpan);
                item.appendChild(document.createTextNode(' '));
                item.appendChild(valueSpan);
                
                reviewDiv.appendChild(item);
            });
        });
    }

    // Global Tracking Functions
    function showTracking() {
        const form = document.getElementById('registrationForm');
        const successScreen = document.getElementById('successScreen');
        const sidebar = document.querySelector('.sidebar');
        const trackingScreen = document.getElementById('trackingScreen');

        if (form) form.style.display = 'none';
        if (successScreen) successScreen.classList.remove('active');
        if (sidebar) sidebar.style.display = 'none';
        if (trackingScreen) trackingScreen.style.display = 'flex';
    }

    function hideTracking() {
        const form = document.getElementById('registrationForm');
        const sidebar = document.querySelector('.sidebar');
        const trackingScreen = document.getElementById('trackingScreen');

        if (trackingScreen) trackingScreen.style.display = 'none';
        if (sidebar) sidebar.style.display = 'flex';
        if (form) form.style.display = 'block';
    }

    async function checkStatus() {
        const input = document.getElementById('trackRefId');
        if (!input) return;
        input.value = input.value.toUpperCase(); // Force uppercase on search
        const refId = input.value.trim();
        const resultDiv = document.getElementById('statusResult');
        const btn = document.querySelector('#trackingScreen .btn-primary') || document.getElementById('trackSearchBtn');
        
        if (!refId) {
            if (typeof showToast === 'function') showToast('Please enter a Reference ID', 'warning');
            return;
        }

        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Searching...';
        }
        if (resultDiv) resultDiv.style.display = 'none';

        try {
            const res = await fetch(`../api/check_status.php?ref_id=${encodeURIComponent(refId)}`);
            const json = await res.json();
            
            if (json.success) {
                const d = json.data;
                const rawColor = d.statusColor || '#3b82f6';
                const statusColor = /^#[0-9A-Fa-f]{3,8}$/.test(rawColor) ? rawColor : '#3b82f6';
                
                resultDiv.className = 'status-card';
                resultDiv.innerHTML = `
                    <div style="margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px dashed #e2e8f0;">
                        <span class="info-label">Applicant Details</span>
                        <span class="info-val applicant-name" style="font-size: 1.25rem; color: #0f172a;"></span>
                        <span style="font-size: 0.85rem; color: #64748b; display: block; margin-top: 2px;">
                            <i class="fas fa-envelope" style="font-size: 0.75rem; margin-right: 4px; opacity: 0.7;"></i>
                            <span class="applicant-email"></span>
                        </span>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 5px;">
                        <div>
                            <span class="info-label">Current Status</span>
                            <div class="status-badge applicant-status" style="background: ${statusColor}20; color: ${statusColor};">
                                <i class="fas fa-circle"></i>
                                <span class="status-text"></span>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <span class="info-label">Reference ID</span>
                            <span class="info-val ref-value applicant-ref"></span>
                        </div>
                    </div>

                    <div class="grid-info">
                        <div>
                            <span class="info-label">Academic Session</span>
                            <span class="info-val applicant-session"></span>
                        </div>
                        <div>
                            <span class="info-label">Payment Balance</span>
                            <span class="info-val applicant-payment"></span>
                        </div>
                    </div>

                    ${(d.status || '').toLowerCase() === 'rejected' ? `
                        <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px 14px; border-radius: 8px; font-size: 0.82rem; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 8px; text-align: center; margin-top: 10px;">
                            <i class="fas fa-ban text-danger"></i> Application Rejected — Admit Card Unavailable
                        </div>
                    ` : `
                        <div style="display: flex; gap: 12px;" class="status-actions">
                            <a href="admit-card/${encodeURIComponent(d.refId)}" target="_blank" class="btn-status-action btn-admit-card">
                                Admit Card
                            </a>
                            ${d.paymentStatus === 'Pending' ? `
                                <a href="challan/${encodeURIComponent(d.refId)}" target="_blank" class="btn-status-action btn-challan-outline">
                                    Print Challan
                                </a>
                            ` : ''}
                        </div>
                    `}
                `;
                
                // Sanitize via textContent to prevent XSS
                resultDiv.querySelector('.applicant-name').textContent = d.studentName || '';
                resultDiv.querySelector('.applicant-email').textContent = d.studentEmail || '';
                resultDiv.querySelector('.status-text').textContent = d.status || '';
                resultDiv.querySelector('.applicant-ref').textContent = d.refId || '';
                resultDiv.querySelector('.applicant-session').textContent = d.session || 'Active Session';
                
                const paymentEl = resultDiv.querySelector('.applicant-payment');
                if (paymentEl) {
                    paymentEl.textContent = d.paymentStatus || '';
                    paymentEl.style.color = d.paymentStatus === 'Paid' ? '#10b981' : '#f59e0b';
                }

                resultDiv.style.display = 'block';
            } else {
                if (typeof showToast === 'function') showToast(json.message, 'danger');
            }
        } catch (error) {
            console.error('Tracking error:', error);
            if (typeof showToast === 'function') showToast('An error occurred. Please try again.', 'danger');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = 'Search Status';
            }
        }
    }

    window.showTracking = showTracking;
    window.hideTracking = hideTracking;
    window.checkStatus = checkStatus;

    // Delegated click listeners
    document.addEventListener('click', function(e) {
        if (e.target.closest('#sidebarTrackingBtn') || e.target.closest('.btn-track')) {
            showTracking();
        }
        if (e.target.closest('#trackBackBtn')) {
            hideTracking();
        }
        if (e.target.closest('#trackSearchBtn')) {
            checkStatus();
        }
        if (e.target.closest('#registrationDoneBtn')) {
            resetPortalForm();
        }
    });

    // Auto-open tracking if URL parameter is present
    const urlParams = new URLSearchParams(window.location.search);
    const trackId = urlParams.get('track');
    if (trackId) {
        showTracking();
        const refInput = document.getElementById('trackRefId');
        if (refInput) refInput.value = trackId;
        setTimeout(() => {
            checkStatus();
        }, 500); // Small delay to ensure UI is ready
    }
});
