/**
 * ScholarAIMS - Finance Settings Client Controller
 * Handles tab persistence, AJAX form submissions, modal bindings, and CSRF synchronization.
 */

(function () {
    'use strict';

    function showToastMsg(msg, type = 'info') {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
        } else {
            console.log(`[Toast ${type}]: ${msg}`);
        }
    }

    function updateCsrf(token) {
        if (!token) return;
        window.currentCsrfToken = token;
        window.csrfToken = token;
        document.querySelectorAll('input[name="csrf_token"]').forEach(el => {
            el.value = token;
        });
    }

    async function parseJsonResponse(res) {
        const text = await res.text();
        let data = {};
        try {
            data = text ? JSON.parse(text) : {};
        } catch (e) {
            data = { status: 'error', message: text.substring(0, 200) || 'Server returned invalid response.' };
        }
        if (data.new_csrf) updateCsrf(data.new_csrf);
        return data;
    }

    // --------------------------------------------------------------------------
    // 1. Tab Persistence & Unit Toggles
    // --------------------------------------------------------------------------
    const tabButtons = document.querySelectorAll('#financeSettingsTabs button[data-bs-toggle="tab"]');
    tabButtons.forEach(btn => {
        btn.addEventListener('shown.bs.tab', function (e) {
            const tabName = e.target.getAttribute('data-tab-name') || '';
            if (tabName) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabName);
                window.history.replaceState(window.history.state, '', url);
            }
        });
    });

    const lateFeeTypeSelect = document.getElementById('lateFeeType');
    const lateFeeUnit = document.getElementById('lateFeeUnit');
    if (lateFeeTypeSelect && lateFeeUnit) {
        lateFeeTypeSelect.addEventListener('change', function () {
            lateFeeUnit.textContent = this.value === 'percentage' ? '%' : (window.INST_CURRENCY_SYMBOL || 'Rs.');
        });
    }

    // --------------------------------------------------------------------------
    // 2. Generic AJAX Form Submit Handler
    // --------------------------------------------------------------------------
    function bindAjaxForm(formId, targetUrl, successCallback) {
        const form = document.getElementById(formId);
        if (!form) return;

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            e.stopPropagation();

            const submitBtn = form.querySelector('button[type="submit"]');
            const origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
            }

            try {
                const formData = new FormData(form);
                if (!formData.has('csrf_token') && window.currentCsrfToken) {
                    formData.append('csrf_token', window.currentCsrfToken);
                }

                const res = await fetch(targetUrl, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                const data = await parseJsonResponse(res);
                if (data.status === 'success' || data.success) {
                    showToastMsg(data.message || 'Settings saved successfully.', 'success');
                    if (typeof successCallback === 'function') {
                        successCallback(data);
                    }
                } else {
                    showToastMsg(data.message || 'Failed to save settings.', 'danger');
                }
            } catch (err) {
                showToastMsg(err.message || 'Network error while saving settings.', 'danger');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHtml;
                }
            }
        });
    }

    bindAjaxForm('voucherBankForm', 'finance_settings.php');
    bindAjaxForm('manualBankVerificationForm', 'finance_settings.php', function () {
        setTimeout(() => window.location.reload(), 500);
    });
    bindAjaxForm('challanPrintForm', 'finance_settings.php');
    bindAjaxForm('dueDateDefaultsForm', 'finance_settings.php');
    bindAjaxForm('accountingPeriodForm', 'finance_settings.php', function () {
        setTimeout(() => window.location.reload(), 500);
    });
    bindAjaxForm('payrollPolicyForm', 'finance_settings.php');
    bindAjaxForm('taxPolicyForm', 'finance_settings.php');

    // --------------------------------------------------------------------------
    // 3. Historical Data Import Form
    // --------------------------------------------------------------------------
    const importForm = document.getElementById('importFinanceForm');
    if (importForm) {
        importForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            e.stopPropagation();

            const btn = document.getElementById('btnSubmitImport');
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Importing...';
            }

            try {
                const formData = new FormData(importForm);
                if (!formData.has('csrf_token') && window.currentCsrfToken) {
                    formData.append('csrf_token', window.currentCsrfToken);
                }

                const res = await fetch('finance_settings.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                const data = await parseJsonResponse(res);
                if (data.status === 'success') {
                    showToastMsg(data.message || 'CSV imported successfully.', 'success');
                    importForm.reset();
                } else if (data.status === 'warning') {
                    showToastMsg(data.message || 'CSV imported with warnings.', 'warning');
                } else {
                    showToastMsg(data.message || 'CSV import failed. Please check the file format.', 'danger');
                }
            } catch (err) {
                showToastMsg(err.message || 'Network error while uploading CSV.', 'danger');
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }
        });
    }

    // --------------------------------------------------------------------------
    // 4. EOBI Policy Modal & Form Bindings
    // --------------------------------------------------------------------------
    const btnAddNewEobi = document.getElementById('btnAddNewEobi');
    if (btnAddNewEobi) {
        btnAddNewEobi.addEventListener('click', function () {
            const form = document.getElementById('eobiSlabForm');
            if (form) form.reset();
            const idInput = document.getElementById('eobiPolicyId');
            if (idInput) idInput.value = '0';
            const title = document.getElementById('eobiModalTitle');
            if (title) title.innerHTML = '<i class="fas fa-shield-alt me-2 text-primary"></i>Add New EOBI Policy';
        });
    }

    document.querySelectorAll('.btn-edit-eobi').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id') || '0';
            const name = this.getAttribute('data-name') || '';
            const wage = this.getAttribute('data-wage') || '0';
            const basis = this.getAttribute('data-basis') || 'fixed';
            const empAmt = this.getAttribute('data-employee') || '0';
            const emprAmt = this.getAttribute('data-employer') || '0';
            const empRate = this.getAttribute('data-employee-rate') || '0';
            const emprRate = this.getAttribute('data-employer-rate') || '0';
            const effFrom = this.getAttribute('data-effective-from') || '1970-01-01';
            const effTo = this.getAttribute('data-effective-to') || '';
            const active = this.getAttribute('data-active') === '1';

            const idInput = document.getElementById('eobiPolicyId');
            if (idInput) idInput.value = id;
            const nameInput = document.getElementById('eobiPolicyName');
            if (nameInput) nameInput.value = name;
            const wageInput = document.getElementById('eobiMinimumWage');
            if (wageInput) wageInput.value = wage;
            const basisInput = document.getElementById('eobiContributionBasis');
            if (basisInput) basisInput.value = basis;
            const empAmtInput = document.getElementById('eobiEmployeeAmount');
            if (empAmtInput) empAmtInput.value = empAmt;
            const emprAmtInput = document.getElementById('eobiEmployerAmount');
            if (emprAmtInput) emprAmtInput.value = emprAmt;
            const empRateInput = document.getElementById('eobiEmployeeRate');
            if (empRateInput) empRateInput.value = empRate;
            const emprRateInput = document.getElementById('eobiEmployerRate');
            if (emprRateInput) emprRateInput.value = emprRate;
            const effFromInput = document.getElementById('eobiEffectiveFrom');
            if (effFromInput) effFromInput.value = effFrom;
            const effToInput = document.getElementById('eobiEffectiveTo');
            if (effToInput) effToInput.value = effTo;
            const activeInput = document.getElementById('eobiIsActive');
            if (activeInput) activeInput.checked = active;

            const title = document.getElementById('eobiModalTitle');
            if (title) title.innerHTML = '<i class="fas fa-edit me-2 text-primary"></i>Edit EOBI Policy';

            const modalEl = document.getElementById('eobiPolicyModal');
            if (modalEl && window.bootstrap && bootstrap.Modal) {
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            }
        });
    });

    bindAjaxForm('eobiSlabForm', 'finance_settings.php', function () {
        const modalEl = document.getElementById('eobiPolicyModal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
        }
        setTimeout(() => window.location.reload(), 600);
    });

    // --------------------------------------------------------------------------
    // 5. Income Tax Slab Modal & Form Bindings
    // --------------------------------------------------------------------------
    const btnAddNewTaxSlab = document.getElementById('btnAddNewTaxSlab');
    if (btnAddNewTaxSlab) {
        btnAddNewTaxSlab.addEventListener('click', function () {
            const form = document.getElementById('taxSlabForm');
            if (form) form.reset();
            const idInput = document.getElementById('taxSlabId');
            if (idInput) idInput.value = '0';
            const title = document.getElementById('taxSlabModalTitle');
            if (title) title.innerHTML = '<i class="fas fa-layer-group me-2 text-primary"></i>Add Income Tax Slab';
        });
    }

    document.querySelectorAll('.btn-edit-tax-slab').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id') || '0';
            const fy = this.getAttribute('data-fiscal-year') || '';
            const name = this.getAttribute('data-name') || '';
            const min = this.getAttribute('data-income-from') || '0';
            const max = this.getAttribute('data-income-to') || '';
            const fixed = this.getAttribute('data-fixed-tax') || '0';
            const rate = this.getAttribute('data-rate-percent') || '0';
            const excess = this.getAttribute('data-excess-over') || '0';
            const effFrom = this.getAttribute('data-effective-from') || '1970-01-01';
            const effTo = this.getAttribute('data-effective-to') || '';
            const active = this.getAttribute('data-active') === '1';

            const idInput = document.getElementById('taxSlabId');
            if (idInput) idInput.value = id;
            const fyInput = document.getElementById('taxSlabFiscalYear');
            if (fyInput && fy) fyInput.value = fy;
            const nameInput = document.getElementById('taxSlabName');
            if (nameInput) nameInput.value = name;
            const minInput = document.getElementById('taxSlabIncomeFrom');
            if (minInput) minInput.value = min;
            const maxInput = document.getElementById('taxSlabIncomeTo');
            if (maxInput) maxInput.value = max;
            const fixedInput = document.getElementById('taxSlabFixedTax');
            if (fixedInput) fixedInput.value = fixed;
            const rateInput = document.getElementById('taxSlabRatePercent');
            if (rateInput) rateInput.value = rate;
            const excessInput = document.getElementById('taxSlabExcessOver');
            if (excessInput) excessInput.value = excess;
            const effFromInput = document.getElementById('taxSlabEffectiveFrom');
            if (effFromInput) effFromInput.value = effFrom;
            const effToInput = document.getElementById('taxSlabEffectiveTo');
            if (effToInput) effToInput.value = effTo;
            const activeInput = document.getElementById('taxSlabIsActive');
            if (activeInput) activeInput.checked = active;

            const title = document.getElementById('taxSlabModalTitle');
            if (title) title.innerHTML = '<i class="fas fa-edit me-2 text-primary"></i>Edit Income Tax Slab';

            const modalEl = document.getElementById('taxSlabModal');
            if (modalEl && window.bootstrap && bootstrap.Modal) {
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            }
        });
    });

    bindAjaxForm('taxSlabForm', 'finance_settings.php', function () {
        const modalEl = document.getElementById('taxSlabModal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
        }
        setTimeout(() => window.location.reload(), 600);
    });

    // --------------------------------------------------------------------------
    // 6. Live Income Tax Preview Calculator
    // --------------------------------------------------------------------------
    const btnRunTaxPreview = document.getElementById('btnRunTaxPreview');
    if (btnRunTaxPreview) {
        btnRunTaxPreview.addEventListener('click', async function () {
            const monthlyInput = document.getElementById('taxPreviewMonthlyInput');
            const fyInput = document.getElementById('taxPreviewFyInput');
            const monthlyVal = parseFloat(monthlyInput ? monthlyInput.value : 0) || 0;
            const fyVal = fyInput ? fyInput.value.trim() : '';

            const origHtml = btnRunTaxPreview.innerHTML;
            btnRunTaxPreview.disabled = true;
            btnRunTaxPreview.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Calculating...';

            try {
                const formData = new FormData();
                formData.append('action', 'calculate_tax_preview');
                formData.append('monthly_taxable', monthlyVal);
                formData.append('fiscal_year', fyVal);
                if (window.currentCsrfToken) formData.append('csrf_token', window.currentCsrfToken);

                const res = await fetch('finance_settings.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await parseJsonResponse(res);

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
                    showToastMsg(data.message || 'Failed to calculate tax preview.', 'danger');
                }
            } catch (err) {
                showToastMsg(err.message || 'Error running tax preview calculation.', 'danger');
            } finally {
                btnRunTaxPreview.disabled = false;
                btnRunTaxPreview.innerHTML = origHtml;
            }
        });
    }

    // --------------------------------------------------------------------------
    // 7. SESSI Statutory Policy Modal & Form Bindings
    // --------------------------------------------------------------------------
    const btnAddNewSessi = document.getElementById('btnAddNewSessi');
    if (btnAddNewSessi) {
        btnAddNewSessi.addEventListener('click', function () {
            const form = document.getElementById('sessiPolicyForm');
            if (form) form.reset();
            const idInput = document.getElementById('sessiPolicyId');
            if (idInput) idInput.value = '0';
            const title = document.getElementById('sessiModalTitle');
            if (title) title.innerHTML = '<i class="fas fa-shield-alt me-2 text-success"></i>Add New SESSI Policy';
        });
    }

    document.querySelectorAll('.btn-edit-sessi').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id') || '0';
            const name = this.getAttribute('data-name') || '';
            const basis = this.getAttribute('data-basis') || 'fixed';
            const empFixed = this.getAttribute('data-employee-fixed') || '0';
            const emprFixed = this.getAttribute('data-employer-fixed') || '0';
            const empRate = this.getAttribute('data-employee-rate') || '0';
            const emprRate = this.getAttribute('data-employer-rate') || '0';
            const ceiling = this.getAttribute('data-wage-ceiling') || '';
            const effFrom = this.getAttribute('data-effective-from') || '1970-01-01';
            const effTo = this.getAttribute('data-effective-to') || '';
            const active = this.getAttribute('data-active') === '1';

            const idInput = document.getElementById('sessiPolicyId');
            if (idInput) idInput.value = id;
            const nameInput = document.getElementById('sessiPolicyName');
            if (nameInput) nameInput.value = name;
            const basisInput = document.getElementById('sessiContributionBasis');
            if (basisInput) basisInput.value = basis;
            const ceilingInput = document.getElementById('sessiWageCeiling');
            if (ceilingInput) ceilingInput.value = ceiling;
            const empFixedInput = document.getElementById('sessiEmployeeFixed');
            if (empFixedInput) empFixedInput.value = empFixed;
            const emprFixedInput = document.getElementById('sessiEmployerFixed');
            if (emprFixedInput) emprFixedInput.value = emprFixed;
            const empRateInput = document.getElementById('sessiEmployeeRate');
            if (empRateInput) empRateInput.value = empRate;
            const emprRateInput = document.getElementById('sessiEmployerRate');
            if (emprRateInput) emprRateInput.value = emprRate;
            const effFromInput = document.getElementById('sessiEffectiveFrom');
            if (effFromInput) effFromInput.value = effFrom;
            const effToInput = document.getElementById('sessiEffectiveTo');
            if (effToInput) effToInput.value = effTo;
            const activeInput = document.getElementById('sessiIsActive');
            if (activeInput) activeInput.checked = active;

            const title = document.getElementById('sessiModalTitle');
            if (title) title.innerHTML = '<i class="fas fa-edit me-2 text-success"></i>Edit SESSI Policy';

            const modalEl = document.getElementById('sessiPolicyModal');
            if (modalEl && window.bootstrap && bootstrap.Modal) {
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            }
        });
    });

    bindAjaxForm('sessiPolicyForm', 'finance_settings.php', function () {
        const modalEl = document.getElementById('sessiPolicyModal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
        }
        setTimeout(() => window.location.reload(), 600);
    });

})();
