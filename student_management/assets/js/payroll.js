/**
 * ScholarAIMS - Staff Payroll & EOBI Client Interactions
 */

(function () {
    'use strict';

    async function parsePayrollResponse(res) {
        const text = await res.text();
        let data = {};
        let isJson = false;
        try {
            data = text ? JSON.parse(text) : {};
            isJson = true;
        } catch (e) {
            isJson = false;
        }

        if (!res.ok) {
            let errorMsg = '';
            if (isJson && data && (data.message || data.error)) {
                errorMsg = String(data.message || data.error);
            } else if (res.status === 403) {
                errorMsg = 'Access denied or session expired (403). Please refresh the page and try again.';
            } else if (res.status === 401) {
                errorMsg = 'Your session has expired. Please log in again.';
            } else if (res.status === 404) {
                errorMsg = 'The requested payroll endpoint was not found (404).';
            } else if (res.status >= 500) {
                errorMsg = 'Server error (' + res.status + '). Please contact the administrator.';
            } else if (text && !text.trim().startsWith('<') && text.trim().length < 200) {
                errorMsg = text.trim();
            } else {
                errorMsg = 'Payroll request failed (HTTP ' + res.status + ').';
            }
            throw new Error(errorMsg);
        }

        if (!isJson) {
            if (text && !text.trim().startsWith('<') && text.trim().length < 200) {
                return { status: 'error', message: text.trim() };
            }
            return { status: 'error', message: 'Received an unexpected response from the server.' };
        }

        return data;
    }

    function reloadPayrollModule(tab = 'runs') {
        if (typeof window.loadModule === 'function') {
            window.loadModule('payroll.php?tab=' + encodeURIComponent(tab));
        } else {
            window.location.reload();
        }
    }

    function showPayrollPanelSkeleton(id, label, columns) {
        const panel = document.getElementById(id);
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showPayrollSchedule(panel, columns);
        else if (window.SASkeleton) window.SASkeleton.show(panel, 'ledger', label);
        return panel;
    }

    function finishPayrollPanel(panel, errorMessage) {
        if (!panel) return;
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(panel);
        else if (window.SASkeleton) window.SASkeleton.hide(panel);
        if (errorMessage) {
            panel.innerHTML = '<div class="alert alert-danger border-0 rounded-4 p-3">' + escapeHtml(errorMessage) + '</div>';
        }
    }

    function openPayrollReportPreview(trigger, view = '') {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_staff_payroll_preview';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };

        const params = new URLSearchParams(window.location.search);
        const year = trigger?.dataset.year || params.get('year') || document.querySelector('.payroll-report-year-select')?.value || '';
        const runId = trigger?.dataset.runId || params.get('run_id') || document.querySelector('.payroll-report-run-select')?.value || window.activePayrollRunId || '';

        addInput('source', 'staff_payroll');
        addInput('doc_type', 'csv');
        addInput('csrf_token', document.querySelector('input[name="csrf_token"]')?.value || window.csrfToken || '');
        addInput('year', year);
        addInput('run_id', runId);
        if (view) addInput('view', view);

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        if (typeof showToast === 'function') {
            showToast('Opening payroll CSV preview in new tab...', 'success');
        }
    }

    function addIdempotentListener(el, event, handler, options) {
        if (!el) return;
        const key = 'listener_' + event;
        if (el.dataset && el.dataset[key]) return;
        if (el.dataset) el.dataset[key] = 'true';
        el.addEventListener(event, handler, options);
    }

    // 1. Live 63/17/10/5/5 Gross Salary Breakdown
    const grossInput = document.getElementById('grossSalaryInput');
    const lblBasic = document.getElementById('lblBasic');
    const lblHouse = document.getElementById('lblHouse');
    const lblMedical = document.getElementById('lblMedical');
    const lblConv = document.getElementById('lblConv');
    const lblUtility = document.getElementById('lblUtility');

    document.querySelectorAll('[data-payroll-tab]').forEach(tabBtn => {
        addIdempotentListener(tabBtn, 'shown.bs.tab', function () {
            const tabName = this.dataset.payrollTab || '';
            if (!tabName || !window.history || !window.URL) return;

            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabName);
            window.history.replaceState({}, '', url.toString());
        });
    });

    document.querySelectorAll('[data-statutory-view]').forEach(viewBtn => {
        addIdempotentListener(viewBtn, 'shown.bs.tab', function () {
            const viewName = this.dataset.statutoryView || '';
            const hiddenInput = document.getElementById('annualStatutoryViewInput');
            if (hiddenInput) {
                hiddenInput.value = viewName;
            }
            if (!viewName || !window.history || !window.URL) return;
            const url = new URL(window.location.href);
            url.searchParams.set('statutory_view', viewName);
            window.history.replaceState({}, '', url.toString());
        });
    });

    function updateBreakdown() {
        if (!grossInput) return;
        const gross = parseFloat(grossInput.value) || 0;
        if (gross <= 0) {
            if (lblBasic) lblBasic.textContent = 'Rs. 0';
            if (lblHouse) lblHouse.textContent = 'Rs. 0';
            if (lblMedical) lblMedical.textContent = 'Rs. 0';
            if (lblConv) lblConv.textContent = 'Rs. 0';
            if (lblUtility) lblUtility.textContent = 'Rs. 0';
            return;
        }

        const settings = window.payrollSettings || {};
        const basicRate = parseFloat(settings.basic_rate_percent) || 63;
        const houseRate = parseFloat(settings.house_rate_percent) || 17;
        const medicalRate = parseFloat(settings.medical_rate_percent) || 10;
        const convRate = parseFloat(settings.conveyance_rate_percent) || 5;

        const basic = Math.round(gross * (basicRate / 100));
        const house = Math.round(gross * (houseRate / 100));
        const medical = Math.round(gross * (medicalRate / 100));
        const conv = Math.round(gross * (convRate / 100));
        const utility = Math.round(gross - (basic + house + medical + conv));

        if (lblBasic) lblBasic.textContent = 'Rs. ' + basic.toLocaleString();
        if (lblHouse) lblHouse.textContent = 'Rs. ' + house.toLocaleString();
        if (lblMedical) lblMedical.textContent = 'Rs. ' + medical.toLocaleString();
        if (lblConv) lblConv.textContent = 'Rs. ' + conv.toLocaleString();
        if (lblUtility) lblUtility.textContent = 'Rs. ' + utility.toLocaleString();
    }

    if (grossInput) {
        addIdempotentListener(grossInput, 'input', updateBreakdown);
        addIdempotentListener(grossInput, 'change', updateBreakdown);
        addIdempotentListener(grossInput, 'keyup', updateBreakdown);
        if (grossInput.value) {
            updateBreakdown();
        }
    }

    // 2. Save Salary Structure Form
    const salaryForm = document.getElementById('salaryStructureForm');
    if (salaryForm) {
        addIdempotentListener(salaryForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const formData = new FormData(salaryForm);
            formData.append('action', 'configure_staff_salary');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(parsePayrollResponse)
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Salary structure saved!', 'success');
                    }
                    setTimeout(() => reloadPayrollModule('structures'), 700);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Error saving salary structure.', 'error');
                    }
                }
            })
            .catch(err => {
                if (typeof showToast === 'function') {
                    showToast(err.message || 'Network error while saving salary structure.', 'error');
                }
            });
        });
    }

    // 3. Compile Monthly Payroll Form
    const compileForm = document.getElementById('compilePayrollForm');
    if (compileForm) {
        addIdempotentListener(compileForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const yearInput = compileForm.querySelector('[name="year"]');
            const currentYear = new Date().getFullYear();
            const yearVal = parseInt(yearInput ? yearInput.value : '', 10);
            if (!yearVal || yearVal < 2000 || yearVal > currentYear + 1) {
                if (typeof showToast === 'function') {
                    showToast('Please enter a valid payroll year (2000 to ' + (currentYear + 1) + ').', 'error');
                }
                return;
            }
            const monthInput = compileForm.querySelector('[name="month"]');
            if (!monthInput || !monthInput.value.trim()) {
                if (typeof showToast === 'function') {
                    showToast('Please select a valid payroll month.', 'error');
                }
                return;
            }

            const formData = new FormData(compileForm);
            formData.append('action', 'generate_payroll');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(parsePayrollResponse)
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Monthly payroll compiled successfully!', 'success');
                    }
                    setTimeout(() => reloadPayrollModule('runs'), 700);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Error compiling payroll.', 'error');
                    }
                }
            })
            .catch(err => {
                if (typeof showToast === 'function') {
                    showToast(err.message || 'Network error while compiling payroll.', 'error');
                }
            });
        });
    }

    const payrollSettingsForm = document.getElementById('payrollSettingsForm');
    if (payrollSettingsForm) {
        addIdempotentListener(payrollSettingsForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const formData = new FormData(payrollSettingsForm);
            formData.append('action', 'save_payroll_settings');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Payroll settings saved.', data.status === 'success' ? 'success' : 'error');
                    }
                    if (data.status === 'success') {
                        setTimeout(() => {
                            if (typeof window.loadModule === 'function') {
                                window.loadModule('finance_settings.php?tab=salary_policy');
                            } else {
                                reloadPayrollModule('runs');
                            }
                        }, 700);
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message || 'Network error while saving payroll settings.', 'error');
                });
        });
    }

    const eobiSlabForm = document.getElementById('eobiSlabForm');
    if (eobiSlabForm) {
        addIdempotentListener(eobiSlabForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const formData = new FormData(eobiSlabForm);
            formData.append('action', 'save_eobi_slab');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'EOBI policy saved.', data.status === 'success' ? 'success' : 'error');
                    }
                    if (data.status === 'success') {
                        const modalEl = document.getElementById('eobiPolicyModal');
                        if (modalEl && window.bootstrap && bootstrap.Modal) {
                            const inst = bootstrap.Modal.getInstance(modalEl);
                            if (inst) inst.hide();
                        }
                        setTimeout(() => reloadPayrollModule('eobi'), 700);
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message || 'Network error while saving EOBI policy.', 'error');
                });
        });
    }

    function openEobiModal() {
        const modalEl = document.getElementById('eobiPolicyModal');
        if (!modalEl) return;
        if (window.bootstrap && bootstrap.Modal) {
            const modal = bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(modalEl) : new bootstrap.Modal(modalEl);
            modal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }
    }

    const btnAddEobi = document.getElementById('btnAddNewEobi');
    if (btnAddEobi) {
        addIdempotentListener(btnAddEobi, 'click', function () {
            const form = document.getElementById('eobiSlabForm');
            if (form) form.reset();
            const id = document.getElementById('eobiPolicyId');
            if (id) id.value = '0';
            const effFrom = document.getElementById('eobiEffectiveFrom');
            if (effFrom) effFrom.value = '1970-01-01';
            const wage = document.getElementById('eobiMinimumWage');
            if (wage) wage.value = '37000.00';
            const empRate = document.getElementById('eobiEmployeeRate');
            if (empRate) empRate.value = '1.00';
            const emprRate = document.getElementById('eobiEmployerRate');
            if (emprRate) emprRate.value = '5.00';
            const active = document.getElementById('eobiIsActive');
            if (active) active.checked = true;

            const modalTitle = document.getElementById('eobiModalTitle');
            if (modalTitle) {
                modalTitle.innerHTML = '<i class="fas fa-shield-alt me-2 text-primary"></i>Add Statutory EOBI Policy';
            }
            const submitBtn = document.getElementById('btnSubmitEobi');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save me-2"></i>Save EOBI Policy';
            }
            openEobiModal();
        });
    }

    if (!window.payrollEobiClickBound) {
        window.payrollEobiClickBound = true;
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-edit-eobi');
            if (!btn) return;
            e.preventDefault();

            const id = document.getElementById('eobiPolicyId');
            const name = document.getElementById('eobiPolicyName');
            const wage = document.getElementById('eobiMinimumWage');
            const basis = document.getElementById('eobiContributionBasis');
            const employee = document.getElementById('eobiEmployeeAmount');
            const employer = document.getElementById('eobiEmployerAmount');
            const employeeRate = document.getElementById('eobiEmployeeRate');
            const employerRate = document.getElementById('eobiEmployerRate');
            const effectiveFrom = document.getElementById('eobiEffectiveFrom');
            const effectiveTo = document.getElementById('eobiEffectiveTo');
            const active = document.getElementById('eobiIsActive');

            if (id) id.value = btn.dataset.id || '0';
            if (name) name.value = btn.dataset.name || '';
            if (wage) wage.value = btn.dataset.wage || '0';
            if (basis) basis.value = btn.dataset.basis || 'fixed';
            if (employee) employee.value = btn.dataset.employee || '0';
            if (employer) employer.value = btn.dataset.employer || '0';
            if (employeeRate) employeeRate.value = btn.dataset.employeeRate || '0';
            if (employerRate) employerRate.value = btn.dataset.employerRate || '0';
            if (effectiveFrom) effectiveFrom.value = btn.dataset.effectiveFrom || '1970-01-01';
            if (effectiveTo) effectiveTo.value = btn.dataset.effectiveTo || '';
            if (active) active.checked = btn.dataset.active === '1';

            const modalTitle = document.getElementById('eobiModalTitle');
            if (modalTitle) {
                modalTitle.innerHTML = '<i class="fas fa-shield-alt me-2 text-primary"></i>Edit EOBI Policy: ' + (btn.dataset.name || '');
            }

            const submitBtn = document.getElementById('btnSubmitEobi');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save me-2"></i>Update EOBI Policy';
            }

            openEobiModal();
        });
    }

    // ==========================================
    // 3b-2. SESSI Policy Management
    // ==========================================
    const sessiPolicyForm = document.getElementById('sessiPolicyForm');
    if (sessiPolicyForm) {
        addIdempotentListener(sessiPolicyForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const formData = new FormData(sessiPolicyForm);
            formData.append('action', 'save_sessi_policy');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'SESSI policy saved.', data.status === 'success' ? 'success' : 'error');
                    }
                    if (data.status === 'success') {
                        const modalEl = document.getElementById('sessiPolicyModal');
                        if (modalEl && window.bootstrap && bootstrap.Modal) {
                            const inst = bootstrap.Modal.getInstance(modalEl);
                            if (inst) inst.hide();
                        }
                        setTimeout(() => reloadPayrollModule('eobi'), 700);
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message || 'Network error while saving SESSI policy.', 'error');
                });
        });
    }

    function openSessiModal() {
        const modalEl = document.getElementById('sessiPolicyModal');
        if (!modalEl) return;
        if (window.bootstrap && bootstrap.Modal) {
            const modal = bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(modalEl) : new bootstrap.Modal(modalEl);
            modal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }
    }

    const btnAddSessi = document.getElementById('btnAddNewSessi');
    if (btnAddSessi) {
        addIdempotentListener(btnAddSessi, 'click', function () {
            const form = document.getElementById('sessiPolicyForm');
            if (form) form.reset();
            const id = document.getElementById('sessiPolicyId');
            if (id) id.value = '0';
            const effFrom = document.getElementById('sessiEffectiveFrom');
            if (effFrom) effFrom.value = '1970-01-01';
            const empRate = document.getElementById('sessiEmployeeRate');
            if (empRate) empRate.value = '0.00';
            const emprRate = document.getElementById('sessiEmployerRate');
            if (emprRate) emprRate.value = '0.00';
            const empFixed = document.getElementById('sessiEmployeeFixed');
            if (empFixed) empFixed.value = '0.00';
            const emprFixed = document.getElementById('sessiEmployerFixed');
            if (emprFixed) emprFixed.value = '0.00';
            const modalTitle = document.getElementById('sessiModalTitle');
            if (modalTitle) {
                modalTitle.innerHTML = '<i class="fas fa-shield-alt me-2 text-success"></i>Add New SESSI Policy';
            }
            const submitBtn = document.getElementById('btnSubmitSessi');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save me-2"></i>Save SESSI Policy';
            }
            openSessiModal();
        });
    }

    if (!window.payrollSessiClickBound) {
        window.payrollSessiClickBound = true;
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-edit-sessi');
            if (!btn) return;
            e.preventDefault();

            const id = document.getElementById('sessiPolicyId');
            const name = document.getElementById('sessiPolicyName');
            const basis = document.getElementById('sessiContributionBasis');
            const wage = document.getElementById('sessiWageCeiling');
            const empFixed = document.getElementById('sessiEmployeeFixed');
            const emprFixed = document.getElementById('sessiEmployerFixed');
            const empRate = document.getElementById('sessiEmployeeRate');
            const emprRate = document.getElementById('sessiEmployerRate');
            const effFrom = document.getElementById('sessiEffectiveFrom');
            const effTo = document.getElementById('sessiEffectiveTo');
            const active = document.getElementById('sessiIsActive');

            if (id) id.value = btn.dataset.id || '0';
            if (name) name.value = btn.dataset.name || '';
            if (basis) basis.value = btn.dataset.basis || 'fixed';
            if (wage) wage.value = btn.dataset.wageCeiling || '';
            if (empFixed) empFixed.value = btn.dataset.employeeFixed || '0.00';
            if (emprFixed) emprFixed.value = btn.dataset.employerFixed || '0.00';
            if (empRate) empRate.value = btn.dataset.employeeRate || '0.00';
            if (emprRate) emprRate.value = btn.dataset.employerRate || '0.00';
            if (effFrom) effFrom.value = btn.dataset.effectiveFrom || '1970-01-01';
            if (effTo) effTo.value = btn.dataset.effectiveTo || '';
            if (active) active.checked = btn.dataset.active === '1';

            const modalTitle = document.getElementById('sessiModalTitle');
            if (modalTitle) {
                modalTitle.innerHTML = '<i class="fas fa-shield-alt me-2 text-success"></i>Edit SESSI Policy: ' + (btn.dataset.name || '');
            }

            const submitBtn = document.getElementById('btnSubmitSessi');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save me-2"></i>Update SESSI Policy';
            }

            openSessiModal();
        });
    }

    // ==========================================
    // 3b. Income Tax Slab Management & Calculator
    // ==========================================
    const taxSlabForm = document.getElementById('taxSlabForm');
    if (taxSlabForm) {
        addIdempotentListener(taxSlabForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const formData = new FormData(taxSlabForm);
            formData.append('action', 'save_income_tax_slab');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Income tax slab saved.', data.status === 'success' ? 'success' : 'error');
                    }
                    if (data.status === 'success') {
                        const modalEl = document.getElementById('taxSlabModal');
                        if (modalEl && window.bootstrap && bootstrap.Modal) {
                            const inst = bootstrap.Modal.getInstance(modalEl);
                            if (inst) inst.hide();
                        }
                        setTimeout(() => {
                            if (typeof window.loadModule === 'function') {
                                window.loadModule('finance_settings.php?tab=tax_statutory');
                            } else {
                                reloadPayrollModule('runs');
                            }
                        }, 700);
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message || 'Network error while saving tax slab.', 'error');
                });
        });
    }

    function openTaxSlabModal() {
        const modalEl = document.getElementById('taxSlabModal');
        if (!modalEl) return;
        if (window.bootstrap && bootstrap.Modal) {
            const modal = bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(modalEl) : new bootstrap.Modal(modalEl);
            modal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }
    }

    const btnAddTaxSlab = document.getElementById('btnAddNewTaxSlab');
    if (btnAddTaxSlab) {
        addIdempotentListener(btnAddTaxSlab, 'click', function () {
            const form = document.getElementById('taxSlabForm');
            if (form) form.reset();
            const id = document.getElementById('taxSlabId');
            if (id) id.value = '0';
            const effFrom = document.getElementById('taxSlabEffectiveFrom');
            if (effFrom) effFrom.value = '1970-01-01';
            const modalTitle = document.getElementById('taxSlabModalTitle');
            if (modalTitle) {
                modalTitle.innerHTML = '<i class="fas fa-layer-group me-2 text-primary"></i>Add Income Tax Slab';
            }
            const submitBtn = document.getElementById('btnSubmitTaxSlab');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save me-2"></i>Save Tax Slab';
            }
            openTaxSlabModal();
        });
    }

    if (!window.payrollTaxClickBound) {
        window.payrollTaxClickBound = true;
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-edit-tax-slab');
            if (!btn) return;
            e.preventDefault();

            const id = document.getElementById('taxSlabId');
            const fy = document.getElementById('taxSlabFiscalYear');
            const name = document.getElementById('taxSlabName');
            const incomeFrom = document.getElementById('taxSlabIncomeFrom');
            const incomeTo = document.getElementById('taxSlabIncomeTo');
            const fixedTax = document.getElementById('taxSlabFixedTax');
            const ratePercent = document.getElementById('taxSlabRatePercent');
            const excessOver = document.getElementById('taxSlabExcessOver');
            const effectiveFrom = document.getElementById('taxSlabEffectiveFrom');
            const effectiveTo = document.getElementById('taxSlabEffectiveTo');
            const active = document.getElementById('taxSlabIsActive');

            if (id) id.value = btn.dataset.id || '0';
            if (fy) fy.value = btn.dataset.fiscalYear || '';
            if (name) name.value = btn.dataset.name || '';
            if (incomeFrom) incomeFrom.value = btn.dataset.incomeFrom || '0';
            if (incomeTo) incomeTo.value = btn.dataset.incomeTo || '';
            if (fixedTax) fixedTax.value = btn.dataset.fixedTax || '0';
            if (ratePercent) ratePercent.value = btn.dataset.ratePercent || '0';
            if (excessOver) excessOver.value = btn.dataset.excessOver || '0';
            if (effectiveFrom) effectiveFrom.value = btn.dataset.effectiveFrom || '1970-01-01';
            if (effectiveTo) effectiveTo.value = btn.dataset.effectiveTo || '';
            if (active) active.checked = btn.dataset.active === '1';

            const modalTitle = document.getElementById('taxSlabModalTitle');
            if (modalTitle) {
                modalTitle.innerHTML = '<i class="fas fa-layer-group me-2 text-primary"></i>Edit Income Tax Slab: ' + (btn.dataset.name || '');
            }

            const submitBtn = document.getElementById('btnSubmitTaxSlab');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save me-2"></i>Update Tax Slab';
            }

            openTaxSlabModal();
        });
    }

    // Income Tax Live Preview Calculator
    const btnRunTaxPreview = document.getElementById('btnRunTaxPreview');
    if (btnRunTaxPreview) {
        addIdempotentListener(btnRunTaxPreview, 'click', function () {
            const monthlyInput = document.getElementById('taxPreviewMonthlyInput');
            const fyInput = document.getElementById('taxPreviewFyInput');
            const monthlyVal = parseFloat(monthlyInput ? monthlyInput.value : 0) || 0;
            const fyVal = fyInput ? fyInput.value.trim() : '';

            const formData = new FormData();
            formData.append('action', 'calculate_tax_preview');
            formData.append('monthly_taxable', monthlyVal);
            formData.append('fiscal_year', fyVal);
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (data.status === 'success' && data.data) {
                        const d = data.data;
                        const box = document.getElementById('taxPreviewResultBox');
                        const annEl = document.getElementById('previewAnnualTaxable');
                        const slabEl = document.getElementById('previewMatchingSlab');
                        const annTaxEl = document.getElementById('previewAnnualTax');
                        const moTaxEl = document.getElementById('previewMonthlyTax');

                        if (annEl) annEl.textContent = Number(d.annual_taxable || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        if (slabEl) slabEl.textContent = d.matching_slab ? d.matching_slab.slab_name : 'No Slab Matched (0.00)';
                        if (annTaxEl) annTaxEl.textContent = Number(d.annual_tax || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        if (moTaxEl) moTaxEl.textContent = Number(d.monthly_tax || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

                        if (box) box.classList.remove('d-none');
                    } else {
                        if (typeof showToast === 'function') showToast(data.message || 'Failed to calculate tax preview.', 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message || 'Error running tax preview calculation.', 'error');
                });
        });
    }

    // 4. View Payroll Summary & Bank/Cheque Schedules
    window.viewPayrollSummary = function (runId) {
        window.activePayrollRunId = runId;
        const bankPanel = showPayrollPanelSkeleton('bankScheduleContent', 'Loading payroll bank schedule', 6);
        const chequePanel = showPayrollPanelSkeleton('chequeScheduleContent', 'Loading payroll cheque register', 9);
        const bankTabBtn = document.querySelector('[data-bs-target="#tab-bank"]');
        if (bankTabBtn && window.bootstrap && bootstrap.Tab) {
            (bootstrap.Tab.getOrCreateInstance ? bootstrap.Tab.getOrCreateInstance(bankTabBtn) : new bootstrap.Tab(bankTabBtn)).show();
        }
        const bankScheduleTabBtn = document.getElementById('subtab-bank-btn');
        if (bankScheduleTabBtn && window.bootstrap && bootstrap.Tab) {
            (bootstrap.Tab.getOrCreateInstance ? bootstrap.Tab.getOrCreateInstance(bankScheduleTabBtn) : new bootstrap.Tab(bankScheduleTabBtn)).show();
        }
        const formData = new FormData();
        formData.append('action', 'get_payroll_summary');
        formData.append('payroll_run_id', runId);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(parsePayrollResponse)
        .then(data => {
            if (data.status === 'success') {
                finishPayrollPanel(bankPanel);
                finishPayrollPanel(chequePanel);
                renderBankSchedule(data.data);
                if (data.data && Array.isArray(data.data.cheque_items)) {
                    renderChequeRegister({ register_items: data.data.cheque_items, total_net_salary: 0, staff_count: data.data.cheque_items.length });
                }
                const bankTabBtn = document.querySelector('[data-bs-target="#tab-bank"]');
                if (bankTabBtn) {
                    const tab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(bankTabBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(bankTabBtn) : null);
                    if (tab) tab.show();
                }
                const subBankBtn = document.getElementById('subtab-bank-btn');
                if (subBankBtn) {
                    const subTab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(subBankBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(subBankBtn) : null);
                    if (subTab) subTab.show();
                }
            } else {
                finishPayrollPanel(bankPanel, data.message || 'Error loading payroll summary.');
                finishPayrollPanel(chequePanel, data.message || 'Error loading payroll summary.');
                if (typeof showToast === 'function') showToast(data.message || 'Error loading payroll summary.', 'error');
            }
        })
        .catch(err => {
            finishPayrollPanel(bankPanel, err.message || 'Network error while loading payroll summary.');
            finishPayrollPanel(chequePanel, err.message || 'Network error while loading payroll summary.');
            if (typeof showToast === 'function') showToast(err.message || 'Network error while loading payroll summary.', 'error');
        });
    };

    // 4b. View Cheque Register (salary72.frx parity)
    window.viewChequeRegister = function (runId) {
        window.activePayrollRunId = runId;
        const chequePanel = showPayrollPanelSkeleton('chequeScheduleContent', 'Loading payroll cheque register');
        const formData = new FormData();
        formData.append('action', 'get_cheque_register');
        formData.append('payroll_run_id', runId);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(parsePayrollResponse)
        .then(data => {
            if (data.status === 'success') {
                finishPayrollPanel(chequePanel);
                renderChequeRegister(data.data);
                const bankTabBtn = document.querySelector('[data-bs-target="#tab-bank"]');
                if (bankTabBtn) {
                    const tab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(bankTabBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(bankTabBtn) : null);
                    if (tab) tab.show();
                }
                const chequeSubBtn = document.getElementById('subtab-cheque-btn');
                if (chequeSubBtn) {
                    const subTab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(chequeSubBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(chequeSubBtn) : null);
                    if (subTab) subTab.show();
                }
            } else {
                finishPayrollPanel(chequePanel, data.message || 'Error loading cheque register.');
                if (typeof showToast === 'function') showToast(data.message || 'Error loading cheque register.', 'error');
            }
        })
        .catch(err => {
            finishPayrollPanel(chequePanel, err.message || 'Network error while loading cheque register.');
            if (typeof showToast === 'function') showToast(err.message || 'Network error while loading cheque register.', 'error');
        });
    };

    function renderChequeRegister(data) {
        const container = document.getElementById('chequeScheduleContent');
        if (!container) return;

        const items = data.register_items || [];
        if (items.length === 0) {
            container.innerHTML = '<div class="alert alert-info border-0 rounded-4 p-3">No staff members configured for Cheque disbursement in this run.</div>';
            return;
        }

        let html = `
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="chequeScheduleTable">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-3 text-center" style="width: 45px;">SR #</th>
                        <th class="py-3 px-3">EMPLOYEE CODE</th>
                        <th class="py-3 px-3">STAFF NAME</th>
                        <th class="py-3 px-3">CNIC / ID</th>
                        <th class="py-3 px-3">DESIGNATION / DEPT</th>
                        <th class="py-3 px-3">BANK DRAWN ON</th>
                        <th class="py-3 px-3">CHEQUE / PO NO.</th>
                        <th class="py-3 px-3 text-end">NET SALARY (PKR)</th>
                        <th class="py-3 px-3 text-end">ACTION</th>
                    </tr>
                </thead>
                <tbody>`;

        let totalAmount = 0;
        let sr = 1;
        items.forEach(item => {
            const net = parseFloat(item.net_salary) || 0;
            totalAmount += net;
            const desigDept = [item.designation, item.department].filter(Boolean).join(' / ') || '-';
            html += `
            <tr>
                <td class="px-3 text-center text-muted fw-bold">${sr++}</td>
                <td class="px-3 fw-bold">${escapeHtml(item.employee_code || '-')}</td>
                <td class="px-3 fw-bold text-dark">${escapeHtml(item.staff_name)}</td>
                <td class="px-3 text-muted">${escapeHtml(item.cnic_no || '-')}</td>
                <td class="px-3 small">${escapeHtml(desigDept)}</td>
                <td class="px-3">${escapeHtml(item.bank_name || 'N/A')}</td>
                <td class="px-3 text-muted font-monospace">${escapeHtml(item.cheque_no || '_______________')}</td>
                <td class="px-3 fw-bold text-end text-success fs-6">Rs. ${net.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                <td class="px-3 text-end">
                    ${document.querySelector('[data-tour="payroll-container"]')?.dataset.canPrintSlips === '1' ? `<form method="POST" action="print_salary.php" target="_blank" class="d-inline print-salary-form">
                        <input type="hidden" name="csrf_token" value="${escapeHtml(window.csrfToken || '')}">
                        <input type="hidden" name="id" value="${parseInt(item.id, 10) || 0}">
                        <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill px-3" title="Print Salary Slip">
                            <i class="fas fa-print me-1"></i>Slip
                        </button>
                    </form>` : ''}
                </td>
            </tr>`;
        });

        html += `
                </tbody>
                <tfoot class="bg-light fw-bold">
                    <tr>
                        <td colspan="7" class="px-3 py-3 text-uppercase text-dark">TOTAL CHEQUE DISBURSEMENT VOLUME:</td>
                        <td class="px-3 py-3 text-end text-success fs-5">Rs. ${totalAmount.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>`;

        container.innerHTML = html;
    }

    function renderBankSchedule(data) {
        const container = document.getElementById('bankScheduleContent');
        if (!container) return;

        const bankItems = data.bank_items || [];
        if (bankItems.length === 0) {
            container.innerHTML = '<div class="alert alert-info border-0 rounded-4 p-3">No staff members configured for direct Bank transfer in this run.</div>';
            return;
        }

        let html = `
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="bankScheduleTable">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-3">EMPLOYEE CODE</th>
                        <th class="py-3 px-3">STAFF NAME</th>
                        <th class="py-3 px-3">CNIC / ID</th>
                        <th class="py-3 px-3">BANK ACCOUNT NO</th>
                        <th class="py-3 px-3 text-end">NET SALARY (PKR)</th>
                        <th class="py-3 px-3 text-end">ACTION</th>
                    </tr>
                </thead>
                <tbody>`;

        let totalAmount = 0;
        bankItems.forEach(item => {
            const net = parseFloat(item.net_salary) || 0;
            totalAmount += net;
            html += `
            <tr>
                <td class="px-3 fw-bold">${escapeHtml(item.employee_code || '-')}</td>
                <td class="px-3 fw-bold text-dark">${escapeHtml(item.staff_name)}</td>
                <td class="px-3 text-muted">${escapeHtml(item.cnic_no || '-')}</td>
                <td class="px-3 fw-bold text-primary">${escapeHtml(item.bank_account_no || 'N/A')}</td>
                <td class="px-3 fw-bold text-end text-success fs-6">Rs. ${net.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                <td class="px-3 text-end">
                    ${document.querySelector('[data-tour="payroll-container"]')?.dataset.canPrintSlips === '1' ? `<form method="POST" action="print_salary.php" target="_blank" class="d-inline print-salary-form">
                        <input type="hidden" name="csrf_token" value="${escapeHtml(window.csrfToken || '')}">
                        <input type="hidden" name="id" value="${parseInt(item.id, 10) || 0}">
                        <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill px-3" title="Print Salary Slip">
                            <i class="fas fa-print me-1"></i>Slip
                        </button>
                    </form>` : ''}
                </td>
            </tr>`;
        });

        html += `
                </tbody>
                <tfoot class="bg-light fw-bold">
                    <tr>
                        <td colspan="4" class="px-3 py-3 text-uppercase text-dark">TOTAL BANK TRANSFER VOLUME:</td>
                        <td class="px-3 py-3 text-end text-success fs-5">Rs. ${totalAmount.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>`;

        container.innerHTML = html;
    }

    // 5. View EOBI Schedule
    window.viewEobiSchedule = function (runId) {
        const eobiPanel = showPayrollPanelSkeleton('eobiScheduleContent', 'Loading EOBI schedule');
        const formData = new FormData();
        formData.append('action', 'get_eobi_schedule');
        formData.append('payroll_run_id', runId);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(parsePayrollResponse)
        .then(data => {
            if (data.status === 'success') {
                finishPayrollPanel(eobiPanel);
                renderEobiSchedule(data.data);
                const eobiTabBtn = document.querySelector('[data-bs-target="#tab-eobi"]');
                if (eobiTabBtn) {
                    const tab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(eobiTabBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(eobiTabBtn) : null);
                    if (tab) tab.show();
                }
                const eobiSubBtn = document.getElementById('subtab-eobi-btn');
                if (eobiSubBtn) {
                    const subTab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(eobiSubBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(eobiSubBtn) : null);
                    if (subTab) subTab.show();
                }
            } else {
                finishPayrollPanel(eobiPanel, data.message || 'Error loading EOBI schedule.');
                if (typeof showToast === 'function') showToast(data.message || 'Error loading EOBI schedule.', 'error');
            }
        })
        .catch(err => {
            finishPayrollPanel(eobiPanel, err.message || 'Network error while loading EOBI schedule.');
            if (typeof showToast === 'function') showToast(err.message || 'Network error while loading EOBI schedule.', 'error');
        });
    };

    function renderEobiSchedule(data) {
        const container = document.getElementById('eobiScheduleContent');
        if (!container) return;

        const items = data.schedule_items || [];
        if (items.length === 0) {
            container.innerHTML = '<div class="alert alert-info border-0 rounded-4 p-3">No active EOBI contributions in this payroll run.</div>';
            return;
        }

        let html = `
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-3">STAFF NAME</th>
                        <th class="py-3 px-3">CNIC / ID</th>
                        <th class="py-3 px-3">DESIGNATION</th>
                        <th class="py-3 px-3 text-end">BY EMPLOYEE</th>
                        <th class="py-3 px-3 text-end">BY EMPLOYER</th>
                        <th class="py-3 px-3 text-end">TOTAL DEPOSIT</th>
                    </tr>
                </thead>
                <tbody>`;

        items.forEach(item => {
            html += `
            <tr>
                <td class="px-3 fw-bold text-dark">${escapeHtml(item.staff_name)}</td>
                <td class="px-3 text-muted">${escapeHtml(item.cnic_no || '-')}</td>
                <td class="px-3">${escapeHtml(item.designation || '-')}</td>
                <td class="px-3 text-end text-danger fw-bold">Rs. ${parseFloat(item.eobi_employee).toFixed(2)}</td>
                <td class="px-3 text-end text-primary fw-bold">Rs. ${parseFloat(item.eobi_employer).toFixed(2)}</td>
                <td class="px-3 text-end text-success fw-bold">Rs. ${parseFloat(item.total_eobi).toFixed(2)}</td>
            </tr>`;
        });

        html += `
                </tbody>
                <tfoot class="bg-light fw-bold">
                    <tr>
                        <td colspan="3" class="px-3 py-3 text-dark text-uppercase">GRAND TOTAL STATUTORY REMITTANCE:</td>
                        <td class="px-3 py-3 text-end text-danger">Rs. ${parseFloat(data.total_employee).toFixed(2)}</td>
                        <td class="px-3 py-3 text-end text-primary">Rs. ${parseFloat(data.total_employer).toFixed(2)}</td>
                        <td class="px-3 py-3 text-end text-success fs-5">Rs. ${parseFloat(data.grand_total).toFixed(2)}</td>
                    </tr>
                </tfoot>
            </table>
        </div>`;

        container.innerHTML = html;
    }

    // 5b. View SESSI Schedule
    window.viewSessiSchedule = function (runId) {
        const sessiPanel = showPayrollPanelSkeleton('sessiScheduleContent', 'Loading SESSI schedule');
        const formData = new FormData();
        formData.append('action', 'get_sessi_schedule');
        formData.append('payroll_run_id', runId);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(parsePayrollResponse)
        .then(data => {
            if (data.status === 'success') {
                finishPayrollPanel(sessiPanel);
                renderSessiSchedule(data.data);
                const eobiTabBtn = document.querySelector('[data-bs-target="#tab-eobi"]');
                if (eobiTabBtn) {
                    const tab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(eobiTabBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(eobiTabBtn) : null);
                    if (tab) tab.show();
                }
                const sessiSubBtn = document.getElementById('subtab-sessi-btn');
                if (sessiSubBtn) {
                    const subTab = (window.bootstrap && bootstrap.Tab && bootstrap.Tab.getOrCreateInstance)
                        ? bootstrap.Tab.getOrCreateInstance(sessiSubBtn)
                        : (window.bootstrap && bootstrap.Tab ? new bootstrap.Tab(sessiSubBtn) : null);
                    if (subTab) subTab.show();
                }
            } else {
                finishPayrollPanel(sessiPanel, data.message || 'Error loading SESSI schedule.');
                if (typeof showToast === 'function') showToast(data.message || 'Error loading SESSI schedule.', 'error');
            }
        })
        .catch(err => {
            finishPayrollPanel(sessiPanel, err.message || 'Network error while loading SESSI schedule.');
            if (typeof showToast === 'function') showToast(err.message || 'Network error while loading SESSI schedule.', 'error');
        });
    };

    function renderSessiSchedule(data) {
        const container = document.getElementById('sessiScheduleContent');
        if (!container) return;

        const items = data.schedule_items || [];
        if (items.length === 0) {
            container.innerHTML = '<div class="alert alert-info border-0 rounded-4 p-3">No active SESSI contributions in this payroll run.</div>';
            return;
        }

        let html = `
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="py-3 px-3">STAFF NAME</th>
                        <th class="py-3 px-3">CNIC / ID</th>
                        <th class="py-3 px-3">DESIGNATION</th>
                        <th class="py-3 px-3 text-end">BY EMPLOYEE</th>
                        <th class="py-3 px-3 text-end">BY EMPLOYER</th>
                        <th class="py-3 px-3 text-end">TOTAL DEPOSIT</th>
                    </tr>
                </thead>
                <tbody>`;

        items.forEach(item => {
            html += `
            <tr>
                <td class="px-3 fw-bold text-dark">${escapeHtml(item.staff_name)}</td>
                <td class="px-3 text-muted">${escapeHtml(item.cnic_no || '-')}</td>
                <td class="px-3">${escapeHtml(item.designation || '-')}</td>
                <td class="px-3 text-end text-danger fw-bold">Rs. ${parseFloat(item.sessi_employee).toFixed(2)}</td>
                <td class="px-3 text-end text-primary fw-bold">Rs. ${parseFloat(item.sessi_employer).toFixed(2)}</td>
                <td class="px-3 text-end text-success fw-bold">Rs. ${parseFloat(item.total_sessi).toFixed(2)}</td>
            </tr>`;
        });

        html += `
                </tbody>
                <tfoot class="bg-light fw-bold">
                    <tr>
                        <td colspan="3" class="px-3 py-3 text-dark text-uppercase">GRAND TOTAL STATUTORY REMITTANCE:</td>
                        <td class="px-3 py-3 text-end text-danger">Rs. ${parseFloat(data.total_employee).toFixed(2)}</td>
                        <td class="px-3 py-3 text-end text-primary">Rs. ${parseFloat(data.total_employer).toFixed(2)}</td>
                        <td class="px-3 py-3 text-end text-success fs-5">Rs. ${parseFloat(data.grand_total).toFixed(2)}</td>
                    </tr>
                </tfoot>
            </table>
        </div>`;

        container.innerHTML = html;
    }


    // Staff Loans & Advances Ledger
    const staffLoanForm = document.getElementById('staffLoanForm');
    const staffLoanRecoveryForm = document.getElementById('staffLoanRecoveryForm');

    function resetStaffLoanForm() {
        if (!staffLoanForm) return;
        staffLoanForm.reset();
        const id = document.getElementById('staffLoanId');
        const issuedDate = document.getElementById('staffLoanIssuedDate');
        if (id) id.value = '0';
        if (issuedDate && !issuedDate.value) issuedDate.value = new Date().toISOString().slice(0, 10);
    }

    if (staffLoanForm) {
        addIdempotentListener(staffLoanForm, 'submit', function (e) {
            e.preventDefault();
            const formData = new FormData(staffLoanForm);
            formData.append('action', 'save_staff_loan');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (data.status === 'success') {
                        showToast(data.message || 'Loan account saved.', 'success');
                        setTimeout(() => reloadPayrollModule('loans'), 600);
                    } else {
                        showToast(data.message || 'Unable to save loan account.', 'error');
                    }
                })
                .catch(err => showToast(err.message || 'Network error while saving loan account.', 'error'));
        });
    }

    const resetLoanBtn = document.getElementById('btnResetStaffLoanForm');
    if (resetLoanBtn) {
        addIdempotentListener(resetLoanBtn, 'click', resetStaffLoanForm);
    }

    if (staffLoanRecoveryForm) {
        addIdempotentListener(staffLoanRecoveryForm, 'submit', function (e) {
            e.preventDefault();
            const formData = new FormData(staffLoanRecoveryForm);
            formData.append('action', 'record_staff_loan_recovery');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (data.status === 'success') {
                        showToast(data.message || 'Loan recovery posted.', 'success');
                        setTimeout(() => reloadPayrollModule('loans'), 600);
                    } else {
                        showToast(data.message || 'Unable to post recovery.', 'error');
                    }
                })
                .catch(err => showToast(err.message || 'Network error while posting recovery.', 'error'));
        });
    }

    if (!window.payrollLoanClickBound) {
        window.payrollLoanClickBound = true;
        document.addEventListener('click', function (e) {
            const editLoan = e.target.closest('.btn-edit-staff-loan');
            if (editLoan) {
                const map = {
                    staffLoanId: 'loanId',
                    loanStaffSelect: 'staffId',
                    staffLoanType: 'loanType',
                    staffLoanReference: 'referenceNo',
                    staffLoanPrincipal: 'principal',
                    staffLoanInstallment: 'installment',
                    staffLoanIssuedDate: 'issuedDate',
                    staffLoanStatus: 'status',
                    staffLoanNotes: 'notes'
                };
                Object.keys(map).forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.value = editLoan.dataset[map[id]] || '';
                });
                const tabBtn = document.querySelector('[data-bs-target="#tab-loans"]');
                if (tabBtn && window.bootstrap && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(tabBtn).show();
                }
                if (staffLoanForm) staffLoanForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }

            const recoveryBtn = e.target.closest('.btn-record-loan-recovery');
            if (recoveryBtn) {
                const loanId = document.getElementById('recoveryLoanId');
                const amount = document.getElementById('recoveryAmount');
                const hint = document.getElementById('recoveryLoanHint');
                if (loanId) loanId.value = recoveryBtn.dataset.loanId || '0';
                if (amount) {
                    amount.value = recoveryBtn.dataset.balance || '';
                    amount.max = recoveryBtn.dataset.balance || '';
                }
                if (hint) {
                    hint.textContent = 'Reference ' + (recoveryBtn.dataset.referenceNo || '-') + ' outstanding balance: Rs. ' + (recoveryBtn.dataset.balance || '0.00');
                }
                const modalEl = document.getElementById('staffLoanRecoveryModal');
                if (modalEl && window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
                return;
            }

            const statusBtn = e.target.closest('.btn-loan-status');
            if (statusBtn) {
                const runUpdate = function () {
                    const formData = new FormData();
                    formData.append('action', 'update_staff_loan_status');
                    formData.append('loan_id', statusBtn.dataset.loanId || '0');
                    formData.append('status', statusBtn.dataset.status || '');
                    formData.append('csrf_token', window.csrfToken || '');
                    fetch('payroll_ajax.php', { method: 'POST', body: formData })
                        .then(parsePayrollResponse)
                        .then(data => {
                            if (data.status === 'success') {
                                showToast(data.message || 'Loan status updated.', 'success');
                                setTimeout(() => reloadPayrollModule('loans'), 600);
                            } else {
                                showToast(data.message || 'Unable to update loan status.', 'error');
                            }
                        })
                        .catch(err => showToast(err.message || 'Network error while updating loan status.', 'error'));
                };

                if (typeof smartConfirm === 'function') {
                    smartConfirm(
                        'Update Loan Status?',
                        'This will update the staff loan account status without deleting its audit history.',
                        runUpdate,
                        { confirmText: 'Update Status', confirmClass: 'btn-primary' }
                    );
                } else {
                    showToast('Confirmation dialog is not available. Loan status was not changed.', 'error');
                }
            }
        });
    }

    // 6. Finalize & Lock Payroll Run
    window.finalizePayrollRun = function (runId) {
        const executeLock = () => {
            const formData = new FormData();
            formData.append('action', 'finalize_payroll');
            formData.append('payroll_run_id', runId);
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(parsePayrollResponse)
            .then(data => {
                if (data.status === 'success') {
                    if (typeof showToast === 'function') showToast(data.message || 'Payroll finalized and locked.', 'success');
                    setTimeout(() => reloadPayrollModule('runs'), 800);
                } else {
                    if (typeof showToast === 'function') showToast(data.message || 'Error finalizing payroll run.', 'error');
                }
            })
            .catch(err => {
                if (typeof showToast === 'function') showToast(err.message || 'Network error while finalizing payroll.', 'error');
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm(
                'Finalize Payroll Run?',
                'This will lock all salary figures and freeze calculations for this period. Are you sure?',
                executeLock
            );
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is not available. Payroll was not finalized.', 'error');
        }
    };

    // 6. Staff Monthly Leave & Attendance Adjustments (FoxPro leave_loan_100 parity)
    const monthAdjustmentForm = document.getElementById('monthAdjustmentForm');
    const adjFilterMonth = document.getElementById('adjFilterMonth');
    const adjFilterYear = document.getElementById('adjFilterYear');
    const btnRefreshAdjustments = document.getElementById('btnRefreshAdjustments');
    const monthAdjustmentsModal = document.getElementById('monthAdjustmentsModal');
    const monthAdjustmentsTableBody = document.getElementById('monthAdjustmentsTableBody');

    function loadMonthAdjustments() {
        if (!adjFilterMonth || !adjFilterYear || !monthAdjustmentsTableBody) return;
        const month = adjFilterMonth.value;
        const year = parseInt(adjFilterYear.value, 10) || new Date().getFullYear();

        const formMonth = document.getElementById('adjFormMonth');
        const formYear = document.getElementById('adjFormYear');
        if (formMonth) formMonth.value = month;
        if (formYear) formYear.value = year;

        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showPayrollAttendanceRows(monthAdjustmentsTableBody);
        else if (window.SASkeleton) window.SASkeleton.showRows(monthAdjustmentsTableBody, 7, 'Loading payroll attendance adjustments', 5);

        const formData = new FormData();
        formData.append('action', 'get_month_adjustments');
        formData.append('payroll_month', month);
        formData.append('payroll_year', year);
        formData.append('csrf_token', window.csrfToken || '');

        fetch('payroll_ajax.php', { method: 'POST', body: formData })
            .then(parsePayrollResponse)
            .then(data => {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(monthAdjustmentsTableBody);
                else if (window.SASkeleton) window.SASkeleton.hideRows(monthAdjustmentsTableBody);
                if (data.status === 'success') {
                    renderMonthAdjustments(data.data || []);
                } else {
                    monthAdjustmentsTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger">' + escapeHtml(data.message || 'Error loading adjustments.') + '</td></tr>';
                }
            })
            .catch(err => {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(monthAdjustmentsTableBody);
                else if (window.SASkeleton) window.SASkeleton.hideRows(monthAdjustmentsTableBody);
                monthAdjustmentsTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger">' + escapeHtml(err.message || 'Network error.') + '</td></tr>';
            });
    }

    function renderMonthAdjustments(items) {
        if (!monthAdjustmentsTableBody) return;
        const list = Array.isArray(items) ? items : Object.values(items || {});
        if (list.length === 0) {
            monthAdjustmentsTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No attendance adjustments recorded for this cycle yet.</td></tr>';
            return;
        }

        let html = '';
        list.forEach(adj => {
            const shiftText = parseFloat(adj.morning_excess_days || 0) + ' / ' + parseFloat(adj.evening_excess_days || 0);
            const lateJoinText = parseFloat(adj.late_joining_days || 0) + ' d';
            const unpaidDays = parseFloat(adj.excess_leave_days || 0);
            const overrideVal = (adj.manual_excess_leave_deduction !== null && adj.manual_excess_leave_deduction !== undefined && adj.manual_excess_leave_deduction !== '')
                ? 'Rs. ' + parseFloat(adj.manual_excess_leave_deduction).toFixed(2)
                : '-';
            const staffName = adj.staff_name || ('Staff #' + adj.staff_id);
            const role = adj.role ? ' (' + adj.role + ')' : '';

            html += '<tr>' +
                '<td class="px-3 fw-bold text-dark">' + escapeHtml(staffName + role) + '</td>' +
                '<td class="px-2 text-center text-danger small">' + shiftText + '</td>' +
                '<td class="px-2 text-center text-warning small">' + lateJoinText + '</td>' +
                '<td class="px-2 text-center fw-bold">' + unpaidDays + '</td>' +
                '<td class="px-3 text-end text-danger">' + escapeHtml(overrideVal) + '</td>' +
                '<td class="px-3 small text-muted">' + escapeHtml(adj.notes || '-') + '</td>' +
                '<td class="px-3 text-end">' +
                    '<button type="button" class="btn btn-sm btn-outline-primary rounded-circle me-1 btn-edit-adj" ' +
                        'data-staff-id="' + parseInt(adj.staff_id, 10) + '" ' +
                        'data-morning="' + (adj.morning_excess_days || 0) + '" ' +
                        'data-evening="' + (adj.evening_excess_days || 0) + '" ' +
                        'data-late-join="' + (adj.late_joining_days || 0) + '" ' +
                        'data-casual="' + (adj.casual_leave_days || 0) + '" ' +
                        'data-medical="' + (adj.medical_leave_days || 0) + '" ' +
                        'data-earned="' + (adj.earned_leave_days || 0) + '" ' +
                        'data-absent="' + (adj.absent_days || 0) + '" ' +
                        'data-excess-days="' + unpaidDays + '" ' +
                        'data-manual-deduct="' + (adj.manual_excess_leave_deduction !== null && adj.manual_excess_leave_deduction !== undefined ? adj.manual_excess_leave_deduction : '') + '" ' +
                        'data-notes="' + escapeHtml(adj.notes || '') + '" title="Edit Adjustment">' +
                        '<i class="fas fa-edit"></i>' +
                    '</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-danger rounded-circle btn-delete-adj" data-adj-id="' + (adj.id || '') + '" title="Remove Adjustment">' +
                        '<i class="fas fa-trash-alt"></i>' +
                    '</button>' +
                '</td>' +
            '</tr>';
        });
        monthAdjustmentsTableBody.innerHTML = html;

        monthAdjustmentsTableBody.querySelectorAll('.btn-delete-adj').forEach(btn => {
            btn.addEventListener('click', function () {
                const adjId = this.getAttribute('data-adj-id');
                if (!adjId) return;
                const doDelete = () => {
                    const fd = new FormData();
                    fd.append('action', 'delete_month_adjustment');
                    fd.append('adjustment_id', adjId);
                    fd.append('csrf_token', window.csrfToken || '');

                    fetch('payroll_ajax.php', { method: 'POST', body: fd })
                        .then(parsePayrollResponse)
                        .then(res => {
                            if (res.status === 'success') {
                                if (typeof showToast === 'function') showToast(res.message, 'success');
                                loadMonthAdjustments();
                            } else {
                                if (typeof showToast === 'function') showToast(res.message || 'Failed to remove', 'error');
                            }
                        })
                        .catch(err => {
                            if (typeof showToast === 'function') showToast(err.message, 'error');
                        });
                };

                if (typeof smartConfirm === 'function') {
                    smartConfirm('Remove Attendance Adjustment', 'Are you sure you want to remove this attendance adjustment?', doDelete);
                } else if (typeof showToast === 'function') {
                    showToast('Confirmation dialog is not available.', 'error');
                }
            });
        });
    }

    if (monthAdjustmentForm) {
        addIdempotentListener(monthAdjustmentForm, 'submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const formData = new FormData(monthAdjustmentForm);
            formData.append('action', 'save_month_adjustment');
            formData.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: formData })
                .then(parsePayrollResponse)
                .then(data => {
                    if (data.status === 'success') {
                        if (typeof showToast === 'function') showToast(data.message || 'Monthly adjustment saved.', 'success');
                        const manualInput = document.getElementById('adjManualDeduction');
                        const notesInput = document.getElementById('adjNotes');
                        if (manualInput) manualInput.value = '';
                        if (notesInput) notesInput.value = '';
                        loadMonthAdjustments();
                    } else {
                        if (typeof showToast === 'function') showToast(data.message || 'Error saving adjustment.', 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message || 'Network error.', 'error');
                });
        });
    }

    if (btnRefreshAdjustments) {
        addIdempotentListener(btnRefreshAdjustments, 'click', loadMonthAdjustments);
    }
    if (adjFilterMonth) {
        addIdempotentListener(adjFilterMonth, 'change', loadMonthAdjustments);
    }
    if (adjFilterYear) {
        addIdempotentListener(adjFilterYear, 'change', loadMonthAdjustments);
    }

    if (monthAdjustmentsModal) {
        addIdempotentListener(monthAdjustmentsModal, 'shown.bs.modal', function () {
            loadMonthAdjustments();
        });
    }

    if (!window.payrollActionsClickBound) {
        window.payrollActionsClickBound = true;
        document.addEventListener('click', function (e) {
            const editAdj = e.target.closest('.btn-edit-adj');
            if (editAdj) {
                const staffId = document.getElementById('adjStaffId');
                const morning = document.getElementById('adjMorningExcess');
                const evening = document.getElementById('adjEveningExcess');
                const lateJoin = document.getElementById('adjLateJoiningDays');
                const casual = document.getElementById('adjCasualLeave');
                const medical = document.getElementById('adjMedicalLeave');
                const earned = document.getElementById('adjEarnedLeave');
                const absent = document.getElementById('adjAbsentDays');
                const excessDays = document.getElementById('adjExcessDays');
                const manualDeduct = document.getElementById('adjManualDeduction');
                const notes = document.getElementById('adjNotes');

                if (staffId) staffId.value = editAdj.dataset.staffId || '';
                if (morning) morning.value = editAdj.dataset.morning || '0';
                if (evening) evening.value = editAdj.dataset.evening || '0';
                if (lateJoin) lateJoin.value = editAdj.dataset.lateJoin || '0';
                if (casual) casual.value = editAdj.dataset.casual || '0';
                if (medical) medical.value = editAdj.dataset.medical || '0';
                if (earned) earned.value = editAdj.dataset.earned || '0';
                if (absent) absent.value = editAdj.dataset.absent || '0';
                if (excessDays) excessDays.value = editAdj.dataset.excessDays || '0';
                if (manualDeduct) manualDeduct.value = editAdj.dataset.manualDeduct || '';
                if (notes) notes.value = editAdj.dataset.notes || '';
                if (monthAdjustmentForm) monthAdjustmentForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }

            const summaryBtn = e.target.closest('.btn-view-summary');
            if (summaryBtn) {
                e.preventDefault();
                window.viewPayrollSummary(parseInt(summaryBtn.dataset.runId || '0', 10));
                return;
            }

            const eobiBtn = e.target.closest('.btn-view-eobi');
            if (eobiBtn) {
                e.preventDefault();
                window.viewEobiSchedule(parseInt(eobiBtn.dataset.runId || '0', 10));
                return;
            }

            const sessiBtn = e.target.closest('.btn-view-sessi');
            if (sessiBtn) {
                e.preventDefault();
                window.viewSessiSchedule(parseInt(sessiBtn.dataset.runId || '0', 10));
                return;
            }

            const chequeBtn = e.target.closest('.btn-view-cheque');
            if (chequeBtn) {
                e.preventDefault();
                window.viewChequeRegister(parseInt(chequeBtn.dataset.runId || '0', 10));
                return;
            }

            const finalizeBtn = e.target.closest('.btn-finalize-run');
            if (finalizeBtn) {
                e.preventDefault();
                window.finalizePayrollRun(parseInt(finalizeBtn.dataset.runId || '0', 10));
                return;
            }

            const actionBtn = e.target.closest('[data-payroll-action]');
            if (!actionBtn) return;

            e.preventDefault();
            if (actionBtn.dataset.payrollAction === 'export-bank-csv') {
                openPayrollReportPreview(actionBtn, 'bank');
            } else if (actionBtn.dataset.payrollAction === 'export-cheque-csv') {
                openPayrollReportPreview(actionBtn, 'cheque');
            } else if (actionBtn.dataset.payrollAction === 'print-cheque-register') {
                window.printChequeRegister();
            } else if (actionBtn.dataset.payrollAction === 'export-statutory-csv') {
                const isSessi = document.getElementById('subtab-sessi-btn')?.classList.contains('active');
                if (isSessi) {
                    window.exportSessiScheduleCsv();
                } else {
                    window.exportEobiScheduleCsv();
                }
            } else if (actionBtn.dataset.payrollAction === 'preview-payroll-report') {
                openPayrollReportPreview(actionBtn);
            } else if (actionBtn.dataset.payrollAction === 'print-page' || actionBtn.dataset.payrollAction === 'print-annual' || actionBtn.dataset.payrollAction === 'print-certificate') {
                window.print();
            }
        });
    }

    document.querySelectorAll('[data-progress-percent]').forEach(progressBar => {
        const percent = Number(progressBar.dataset.progressPercent || 0);
        progressBar.style.width = Math.min(100, Math.max(0, percent)) + '%';
    });
    // Helper: export table rows to sanitized CSV
    function exportHtmlTableToCsv(table, defaultFilename) {
        let csv = [];
        const rows = table.querySelectorAll('tr');
        rows.forEach(row => {
            const cols = row.querySelectorAll('th, td');
            let rowData = [];
            cols.forEach(col => {
                let text = col.innerText.replace(/"/g, '""').trim();
                // Sanitize spreadsheet formula injection
                if (/^[=+\-@\t\r]/.test(text)) {
                    text = "'" + text;
                }
                rowData.push('"' + text + '"');
            });
            csv.push(rowData.join(','));
        });

        const csvContent = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv.join('\n'));
        const link = document.createElement('a');
        link.setAttribute('href', csvContent);
        link.setAttribute('download', defaultFilename);
        document.body.appendChild(link);
        link.click();
        window.reportStaffTransfer?.('payroll');
        document.body.removeChild(link);
    }

    // 7. Export Bank Schedule CSV
    window.exportBankScheduleCsv = function () {
        const table = document.getElementById('bankScheduleTable');
        if (!table) {
            if (typeof showToast === 'function') showToast('Please load a bank transfer schedule first.', 'warning');
            return;
        }
        exportHtmlTableToCsv(table, 'Salary_Bank_Advice_' + new Date().toISOString().slice(0, 10) + '.csv');
    };

    // 7b. Export Cheque Register CSV
    window.exportChequeScheduleCsv = function () {
        const table = document.getElementById('chequeScheduleTable');
        if (!table) {
            if (typeof showToast === 'function') showToast('Please load a cheque payroll register first.', 'warning');
            return;
        }
        exportHtmlTableToCsv(table, 'Cheque_Payroll_Register_' + new Date().toISOString().slice(0, 10) + '.csv');
    };

    // 7c. Print Cheque Register (salary72.frx)
    window.printChequeRegister = function () {
        const table = document.getElementById('chequeScheduleTable');
        if (!table) {
            if (typeof showToast === 'function') showToast('Please load a cheque payroll register first.', 'warning');
            return;
        }
        const runId = window.activePayrollRunId;
        if (runId && runId > 0) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'export_payroll.php';
            form.target = '_blank';

            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = window.csrfToken || '';
            form.appendChild(csrfInput);

            const typeInput = document.createElement('input');
            typeInput.type = 'hidden';
            typeInput.name = 'export_type';
            typeInput.value = 'cheque_register';
            form.appendChild(typeInput);

            const formatInput = document.createElement('input');
            formatInput.type = 'hidden';
            formatInput.name = 'format';
            formatInput.value = 'pdf';
            form.appendChild(formatInput);

            const runInput = document.createElement('input');
            runInput.type = 'hidden';
            runInput.name = 'run_id';
            runInput.value = String(runId);
            form.appendChild(runInput);

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        } else {
            window.print();
        }
    };

    // 8. Export EOBI Schedule CSV
    window.exportEobiScheduleCsv = function () {
        const table = document.querySelector('#eobiScheduleContent table');
        if (!table) {
            if (typeof showToast === 'function') showToast('Please load an EOBI statutory schedule first.', 'warning');
            return;
        }
        exportHtmlTableToCsv(table, 'EOBI_Statutory_Schedule_' + new Date().toISOString().slice(0, 10) + '.csv');
    };

    // 9. Export SESSI Schedule CSV
    window.exportSessiScheduleCsv = function () {
        const table = document.querySelector('#sessiScheduleContent table');
        if (!table) {
            if (typeof showToast === 'function') showToast('Please load a SESSI statutory schedule first.', 'warning');
            return;
        }
        exportHtmlTableToCsv(table, 'SESSI_Statutory_Schedule_' + new Date().toISOString().slice(0, 10) + '.csv');
    };

    // ----------------------------------------------------
    // 11. Provident Fund Policy & Schedules (FoxPro pf_rate.dbf parity)
    // ----------------------------------------------------
    const pfPolicyForm = document.getElementById('pfPolicyForm');
    if (pfPolicyForm) {
        pfPolicyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(pfPolicyForm);
            fd.append('action', 'save_pf_policy');
            fd.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: fd })
                .then(parsePayrollResponse)
                .then(res => {
                    if (res.status === 'success') {
                        if (typeof showToast === 'function') showToast(res.message, 'success');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        if (typeof showToast === 'function') showToast(res.message || 'Failed to save policy', 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message, 'error');
                });
        });
    }

    const pfCycleSelect = document.getElementById('pfCycleSelect');
    if (pfCycleSelect) {
        pfCycleSelect.addEventListener('change', function () {
            if (this.form) this.form.submit();
        });
    }

    // ----------------------------------------------------
    // 12. Bank Advice Letters Register (FoxPro bank_letter.dbf parity)
    // ----------------------------------------------------
    const generateBankLetterForm = document.getElementById('generateBankLetterForm');
    if (generateBankLetterForm) {
        generateBankLetterForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(generateBankLetterForm);
            fd.append('action', 'save_bank_letter');
            fd.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: fd })
                .then(parsePayrollResponse)
                .then(res => {
                    if (res.status === 'success') {
                        if (typeof showToast === 'function') showToast(res.message, 'success');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        if (typeof showToast === 'function') showToast(res.message || 'Failed to generate letter', 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message, 'error');
                });
        });
    }

    document.querySelectorAll('.btn-delete-bank-letter').forEach(btn => {
        btn.addEventListener('click', function () {
            const letterId = this.getAttribute('data-letter-id');
            if (!letterId) return;

            const doDelete = () => {
                const fd = new FormData();
                fd.append('action', 'delete_bank_letter');
                fd.append('letter_id', letterId);
                fd.append('csrf_token', window.csrfToken || '');

                fetch('payroll_ajax.php', { method: 'POST', body: fd })
                    .then(parsePayrollResponse)
                    .then(res => {
                        if (res.status === 'success') {
                            if (typeof showToast === 'function') showToast(res.message, 'success');
                            setTimeout(() => window.location.reload(), 700);
                        } else {
                            if (typeof showToast === 'function') showToast(res.message || 'Failed to delete', 'error');
                        }
                    })
                    .catch(err => {
                        if (typeof showToast === 'function') showToast(err.message, 'error');
                    });
            };

            if (typeof smartConfirm === 'function') {
                smartConfirm('Delete Bank Advice Letter', 'Are you sure you want to delete this bank advice letter?', doDelete);
            } else if (typeof showToast === 'function') {
                showToast('Confirmation dialog is not available.', 'error');
            }
        });
    });

    // ----------------------------------------------------
    // 13. Operational Advances Ledger & Settlement
    // ----------------------------------------------------
    const newAdvanceForm = document.getElementById('newAdvanceForm');
    if (newAdvanceForm) {
        newAdvanceForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(newAdvanceForm);
            fd.append('action', 'save_expense_advance');
            fd.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: fd })
                .then(parsePayrollResponse)
                .then(res => {
                    if (res.status === 'success') {
                        if (typeof showToast === 'function') showToast(res.message, 'success');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        if (typeof showToast === 'function') showToast(res.message || 'Failed to issue advance', 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message, 'error');
                });
        });
    }

    document.querySelectorAll('.btn-settle-advance').forEach(btn => {
        btn.addEventListener('click', function () {
            const advId = this.getAttribute('data-advance-id');
            const staffName = this.getAttribute('data-staff-name');
            const balance = this.getAttribute('data-balance');

            const idInput = document.getElementById('settleAdvId');
            const nameEl = document.getElementById('settleAdvStaffName');
            const balEl = document.getElementById('settleAdvBalance');
            const amtInput = document.getElementById('settleAdvAmountInput');

            if (idInput) idInput.value = advId;
            if (nameEl) nameEl.textContent = staffName;
            if (balEl) balEl.textContent = 'Rs. ' + parseFloat(balance).toFixed(2);
            if (amtInput) amtInput.value = balance;
        });
    });

    const settleAdvanceForm = document.getElementById('settleAdvanceForm');
    if (settleAdvanceForm) {
        settleAdvanceForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(settleAdvanceForm);
            fd.append('action', 'settle_expense_advance');
            fd.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: fd })
                .then(parsePayrollResponse)
                .then(res => {
                    if (res.status === 'success') {
                        if (typeof showToast === 'function') showToast(res.message, 'success');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        if (typeof showToast === 'function') showToast(res.message || 'Failed to settle advance', 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast(err.message, 'error');
                });
        });
    }

    // ----------------------------------------------------
    // 14. Historical Legacy DBF Search (salary3.dbf archive)
    // ----------------------------------------------------
    const historicalSearchForm = document.getElementById('historicalSearchForm');
    const historicalTableBody = document.getElementById('historicalTableBody');
    if (historicalSearchForm) {
        historicalSearchForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const resultsPanel = document.getElementById('historicalResultsTable')?.closest('.table-responsive');
            if (historicalTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showHistoricalPayrollRows(historicalTableBody);
            else if (window.SASkeleton) window.SASkeleton.show(resultsPanel, 'ledger', 'Searching historical payroll');
            const fd = new FormData(historicalSearchForm);
            fd.append('action', 'search_historical_payroll');
            fd.append('csrf_token', window.csrfToken || '');

            fetch('payroll_ajax.php', { method: 'POST', body: fd })
                .then(parsePayrollResponse)
                .then(res => {
                    if (historicalTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(historicalTableBody);
                    else if (window.SASkeleton) window.SASkeleton.hide(resultsPanel);
                    if (res.status === 'success' && historicalTableBody) {
                        renderHistoricalRows(res.data ? res.data.records || [] : []);
                    } else if (historicalTableBody) {
                        historicalTableBody.innerHTML = '<tr><td colspan="10" class="text-center py-5 text-danger">' + escapeHtml(res.message || 'Historical payroll search failed.') + '</td></tr>';
                    }
                })
                .catch(err => {
                    if (historicalTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(historicalTableBody);
                    else if (window.SASkeleton) window.SASkeleton.hide(resultsPanel);
                    if (historicalTableBody) historicalTableBody.innerHTML = '<tr><td colspan="10" class="text-center py-5 text-danger">' + escapeHtml(err.message || 'Historical payroll search failed.') + '</td></tr>';
                    if (typeof showToast === 'function') showToast(err.message, 'error');
                });
        });
    }

    function renderHistoricalRows(records) {
        if (!historicalTableBody) return;
        if (records.length === 0) {
            historicalTableBody.innerHTML = '<tr><td colspan="10" class="text-center py-5 text-muted">No historical records matched query.</td></tr>';
            return;
        }

        let html = '';
        records.forEach(r => {
            const empCode = r.employee_code || r.legacy_employee_code || '-';
            const staffName = r.staff_name || r.employee_name || 'Staff';
            const desig = r.designation || '-';
            const dept = r.department || '-';
            const basic = parseFloat(r.basic_salary || 0).toFixed(2);
            const gross = parseFloat(r.total_gross || r.gross_salary || 0).toFixed(2);
            const eobi = parseFloat(r.eobi_employee || r.eobi_deduction || 0).toFixed(2);
            const tax = parseFloat(r.income_tax || r.income_tax_deduction || 0).toFixed(2);
            const totDed = parseFloat(r.total_deductions || 0).toFixed(2);
            const net = parseFloat(r.net_salary || 0).toFixed(2);
            const srcTable = r.source_table || r.source_dbf_file || 'salary3';

            html += `
            <tr>
                <td class="px-3 fw-bold">${escapeHtml((r.payroll_month || '') + ' ' + (r.payroll_year || ''))}</td>
                <td class="px-3 text-dark">
                    <span class="badge bg-light text-dark border me-1">${escapeHtml(empCode)}</span>
                    <strong>${escapeHtml(staffName)}</strong>
                </td>
                <td class="px-3 small">${escapeHtml(desig)} <span class="text-muted">(${escapeHtml(dept)})</span></td>
                <td class="px-3 text-end">${basic}</td>
                <td class="px-3 text-end text-primary">${gross}</td>
                <td class="px-3 text-end text-info">${eobi}</td>
                <td class="px-3 text-end text-danger">${tax}</td>
                <td class="px-3 text-end text-danger">${totDed}</td>
                <td class="px-3 text-end fw-bold text-success">${net}</td>
                <td class="px-3 text-center small text-muted"><span class="badge bg-secondary">${escapeHtml(srcTable)}</span></td>
            </tr>`;
        });
        historicalTableBody.innerHTML = html;
    }

    // =========================================================================
    // 15. Salary Structures Tab: Global Search & Pagination (20 per page)
    // =========================================================================
    function initSalaryProfilesPagination() {
        const dataScript = document.getElementById('salaryStructuresData');
        const tableBody = document.getElementById('salaryProfilesTableBody');
        const searchInput = document.getElementById('salaryProfileSearchInput');
        const clearBtn = document.getElementById('btnClearSalarySearch');
        const countSummary = document.getElementById('salaryProfileCountSummary');
        const paginationInfo = document.getElementById('salaryProfilesPaginationInfo');
        const paginationList = document.getElementById('salaryProfilesPaginationList');
        const paginationWrapper = document.getElementById('salaryProfilesPaginationWrapper');

        if (!dataScript || !tableBody) return;

        let allProfiles = [];
        try {
            allProfiles = JSON.parse(dataScript.textContent || '[]');
        } catch (e) {
            console.error('Failed to parse salary structures data:', e);
            allProfiles = [];
        }

        const PER_PAGE = 20;
        let currentPage = 1;
        let currentSearch = '';
        const currency = window.currencySymbol || window.INST_CURRENCY_SYMBOL || 'Rs.';

        function formatMoney(num) {
            const val = parseFloat(num) || 0;
            return currency + ' ' + val.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function getFilteredProfiles() {
            if (!currentSearch) return allProfiles;
            const term = currentSearch.toLowerCase();
            return allProfiles.filter(p => {
                const name = String(p.staff_name || '').toLowerCase();
                const desig = String(p.user_designation || '').toLowerCase();
                const role = String(p.staff_role || '').toLowerCase();
                const dept = String(p.department_name || '').toLowerCase();
                const slab = String(p.slab_name || '').toLowerCase();
                const mode = String(p.disbursement_mode || '').toLowerCase();
                const bank = String(p.bank_account_no || '').toLowerCase();
                const code = String(p.employee_code || '').toLowerCase();
                return name.includes(term) ||
                       desig.includes(term) ||
                       role.includes(term) ||
                       dept.includes(term) ||
                       slab.includes(term) ||
                       mode.includes(term) ||
                       bank.includes(term) ||
                       code.includes(term);
            });
        }

        function renderTable() {
            const filtered = getFilteredProfiles();
            const totalRecords = filtered.length;
            const totalPages = Math.ceil(totalRecords / PER_PAGE) || 1;

            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;

            const startIndex = (currentPage - 1) * PER_PAGE;
            const endIndex = Math.min(startIndex + PER_PAGE, totalRecords);
            const pageRecords = filtered.slice(startIndex, endIndex);

            // Update summaries
            if (totalRecords === 0) {
                if (countSummary) countSummary.textContent = '0 profiles found';
                if (paginationInfo) paginationInfo.textContent = 'Page 0 of 0';
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">
                            <i class="fas fa-search fs-3 d-block mb-2 opacity-25"></i>
                            No salary profiles found matching "<strong>${escapeHtml(currentSearch)}</strong>".
                            <div class="mt-2">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="btnResetSalarySearch">
                                    Clear Search
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
                document.getElementById('btnResetSalarySearch')?.addEventListener('click', () => {
                    if (searchInput) searchInput.value = '';
                    currentSearch = '';
                    clearBtn?.classList.add('d-none');
                    currentPage = 1;
                    updateUrlParams();
                    renderTable();
                });
            } else {
                const searchNotice = currentSearch ? ` (filtered from ${allProfiles.length} total)` : '';
                const summaryText = `Showing ${startIndex + 1} to ${endIndex} of ${totalRecords} profiles${searchNotice}`;
                if (countSummary) countSummary.textContent = summaryText;
                if (paginationInfo) paginationInfo.textContent = `Page ${currentPage} of ${totalPages}`;

                let rowsHtml = '';
                pageRecords.forEach(str => {
                    const desigText = str.user_designation || (str.staff_role ? str.staff_role.charAt(0).toUpperCase() + str.staff_role.slice(1) : 'Staff');
                    const slabBadge = str.is_eobi_exempt == 1
                        ? `<span class="badge bg-secondary">Exempt</span>`
                        : `<span class="badge bg-info text-dark">${escapeHtml(str.slab_name || 'Tier 5 (Statutory)')}</span>`;
                    const modeBadge = str.disbursement_mode === 'Bank'
                        ? `<span class="badge bg-success">Bank</span>`
                        : `<span class="badge bg-warning text-dark">${escapeHtml(str.disbursement_mode || 'Cash')}</span>`;

                    rowsHtml += `
                        <tr>
                            <td class="px-3">
                                <div class="fw-bold text-dark">${escapeHtml(str.staff_name)}</div>
                                <div class="small text-muted">${escapeHtml(desigText)}</div>
                            </td>
                            <td class="px-3 fw-bold text-primary">${formatMoney(str.gross_salary)}</td>
                            <td class="px-3 text-dark">${formatMoney(str.basic_salary)}</td>
                            <td class="px-3">${slabBadge}</td>
                            <td class="px-3">${modeBadge}</td>
                        </tr>
                    `;
                });
                tableBody.innerHTML = rowsHtml;
            }

            // Render pagination buttons
            if (paginationList) {
                if (totalPages <= 1) {
                    paginationList.innerHTML = '';
                    if (paginationWrapper) {
                        paginationWrapper.style.display = totalRecords > 0 ? 'flex' : 'none';
                    }
                } else {
                    if (paginationWrapper) paginationWrapper.style.display = 'flex';
                    let pagesHtml = '';

                    // Previous button
                    pagesHtml += `
                        <li class="page-item ${currentPage <= 1 ? 'disabled' : ''}">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-struct-page="${currentPage - 1}" aria-label="Previous">
                                <i class="fas fa-chevron-left small"></i>
                            </button>
                        </li>
                    `;

                    // Smart pagination window
                    const maxButtons = 5;
                    let startPage = Math.max(1, currentPage - Math.floor(maxButtons / 2));
                    let endPage = Math.min(totalPages, startPage + maxButtons - 1);
                    if (endPage - startPage + 1 < maxButtons) {
                        startPage = Math.max(1, endPage - maxButtons + 1);
                    }

                    if (startPage > 1) {
                        pagesHtml += `
                            <li class="page-item">
                                <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-struct-page="1">1</button>
                            </li>
                        `;
                        if (startPage > 2) {
                            pagesHtml += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">…</span></li>`;
                        }
                    }

                    for (let p = startPage; p <= endPage; p++) {
                        const isActive = p === currentPage;
                        pagesHtml += `
                            <li class="page-item ${isActive ? 'active' : ''}">
                                <button type="button" class="page-link rounded-2 border-0 shadow-none ${isActive ? 'text-white' : 'bg-white text-dark'}" ${isActive ? 'style="background-color: #0056b3 !important;"' : ''} data-struct-page="${p}">${p}</button>
                            </li>
                        `;
                    }

                    if (endPage < totalPages) {
                        if (endPage < totalPages - 1) {
                            pagesHtml += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">…</span></li>`;
                        }
                        pagesHtml += `
                            <li class="page-item">
                                <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-struct-page="${totalPages}">${totalPages}</button>
                            </li>
                        `;
                    }

                    // Next button
                    pagesHtml += `
                        <li class="page-item ${currentPage >= totalPages ? 'disabled' : ''}">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-struct-page="${currentPage + 1}" aria-label="Next">
                                <i class="fas fa-chevron-right small"></i>
                            </button>
                        </li>
                    `;

                    paginationList.innerHTML = pagesHtml;
                }
            }
        }

        function updateUrlParams() {
            if (!window.history || !window.history.replaceState || !window.URL) return;
            const currentTab = document.querySelector('#payrollTabs .nav-link.active')?.dataset.payrollTab || '';
            if (currentTab !== 'structures') return;

            const url = new URL(window.location.href);
            url.searchParams.set('tab', 'structures');
            if (currentSearch) {
                url.searchParams.set('search', currentSearch);
            } else {
                url.searchParams.delete('search');
            }
            if (currentPage > 1) {
                url.searchParams.set('page', currentPage);
            } else {
                url.searchParams.delete('page');
            }
            window.history.replaceState({}, '', url.toString());
        }

        // Pagination click event delegation
        paginationList?.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-struct-page]');
            if (!btn) return;
            e.preventDefault();
            const targetPage = parseInt(btn.dataset.structPage, 10);
            if (targetPage && targetPage !== currentPage) {
                currentPage = targetPage;
                updateUrlParams();
                renderTable();
            }
        });

        // Search input handling
        let debounceTimeout = null;
        searchInput?.addEventListener('input', function () {
            const val = this.value.trim();
            if (val) {
                clearBtn?.classList.remove('d-none');
            } else {
                clearBtn?.classList.add('d-none');
            }
            clearTimeout(debounceTimeout);
            debounceTimeout = setTimeout(() => {
                currentSearch = val;
                currentPage = 1;
                updateUrlParams();
                renderTable();
            }, 200);
        });

        clearBtn?.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            currentSearch = '';
            clearBtn.classList.add('d-none');
            currentPage = 1;
            updateUrlParams();
            renderTable();
            searchInput?.focus();
        });

        // Read initial search or page from URL if present
        try {
            const urlParams = new URLSearchParams(window.location.search);
            const initialTab = urlParams.get('tab');
            if (initialTab === 'structures') {
                const initialSearch = (urlParams.get('search') || '').trim();
                const initialPage = parseInt(urlParams.get('page') || '', 10);
                if (initialSearch && searchInput) {
                    currentSearch = initialSearch;
                    searchInput.value = initialSearch;
                    clearBtn?.classList.remove('d-none');
                }
                if (initialPage > 1) {
                    currentPage = initialPage;
                }
            }
        } catch (e) {
            // Ignore URLSearchParams error
        }

        // Initial render
        renderTable();
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
        });
    }

    // Initialize on load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSalaryProfilesPagination);
    } else {
        initSalaryProfilesPagination();
    }

})();
