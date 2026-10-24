/**
 * ScholarAIMS - Accounting Daybook Client Controller
 * Module F Presentation & AJAX Orchestration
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

    async function parseDaybookResponse(res) {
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
                errorMsg = 'The requested daybook endpoint was not found (404).';
            } else if (res.status >= 500) {
                errorMsg = 'Server error (' + res.status + '). Please contact the administrator.';
            } else if (text && !text.trim().startsWith('<') && text.trim().length < 200) {
                errorMsg = text.trim();
            } else {
                errorMsg = 'Daybook request failed (HTTP ' + res.status + ').';
            }
            throw new Error(errorMsg);
        }

        if (!isJson) {
            if (text && !text.trim().startsWith('<') && text.trim().length < 200) {
                return { success: false, message: text.trim() };
            }
            return { success: false, message: 'Received an unexpected response from the server.' };
        }

        return data;
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    const currency = window.currencySymbol || 'Rs.';
    const accounts = Array.isArray(window.daybookAccounts) ? window.daybookAccounts : [];
    const voucherTypes = Array.isArray(window.daybookVoucherTypes) ? window.daybookVoucherTypes : [];

    // --------------------------------------------------------------------------
    // Tab Persistence & URL State Synchronization (matches Finance Settings)
    // --------------------------------------------------------------------------
    const tabButtons = document.querySelectorAll('#daybookTabs button[data-bs-toggle="tab"]');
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

    // ==========================================
    // DYNAMIC VOUCHER ENTRY ROWS & BALANCING
    // ==========================================
    const entriesTbody = document.getElementById('pvEntriesTbody');
    const btnAddEntryRow = document.getElementById('btnAddEntryRow');
    const pvBalanceBadge = document.getElementById('pvBalanceBadge');
    const pvBalanceText = document.getElementById('pvBalanceText');
    const pvTotalDebit = document.getElementById('pvTotalDebit');
    const pvTotalCredit = document.getElementById('pvTotalCredit');
    const pvDifference = document.getElementById('pvDifference');
    const btnSubmitVoucher = document.getElementById('btnSubmitVoucher');

    function createAccountOptions(selectedId = '') {
        let options = '<option value="">-- Select Account --</option>';
        accounts.forEach(acc => {
            const isSel = String(acc.id) === String(selectedId) ? 'selected' : '';
            const typeLabel = escapeHtml((acc.account_type || '').toUpperCase());
            const code = escapeHtml(acc.account_code || '');
            const name = escapeHtml(acc.account_name || '');
            const id = escapeHtml(String(acc.id || ''));
            options += `<option value="${id}" ${isSel}>${code} — ${name} (${typeLabel})</option>`;
        });
        return options;
    }

    function addEntryRow(accountId = '', desc = '', debit = '', credit = '') {
        if (!entriesTbody) return;

        const row = document.createElement('tr');
        row.className = 'pv-entry-row';
        row.innerHTML = `
            <td>
                <select class="form-select form-select-sm rounded-3 shadow-none pv-account-select" required>
                    ${createAccountOptions(accountId)}
                </select>
            </td>
            <td>
                <input type="text" class="form-control form-control-sm rounded-3 shadow-none pv-desc-input" 
                       placeholder="Optional line memo" value="${escapeHtml(desc)}">
            </td>
            <td>
                <input type="number" step="0.01" min="0" class="form-control form-control-sm rounded-3 shadow-none text-end font-monospace pv-debit-input" 
                       placeholder="0.00" value="${debit !== '' ? Number(debit).toFixed(2) : ''}">
            </td>
            <td>
                <input type="number" step="0.01" min="0" class="form-control form-control-sm rounded-3 shadow-none text-end font-monospace pv-credit-input" 
                       placeholder="0.00" value="${credit !== '' ? Number(credit).toFixed(2) : ''}">
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-link text-danger p-0 shadow-none btn-remove-row" title="Remove Entry">
                    <i class="ti ti-trash fs-5"></i>
                </button>
            </td>
        `;

        entriesTbody.appendChild(row);
        attachRowListeners(row);
        calculateBalancing();
    }

    function attachRowListeners(row) {
        const debitInput = row.querySelector('.pv-debit-input');
        const creditInput = row.querySelector('.pv-credit-input');
        const removeBtn = row.querySelector('.btn-remove-row');

        // Mutual exclusion: entering debit clears credit and vice-versa
        debitInput.addEventListener('input', function () {
            if (parseFloat(this.value) > 0) {
                creditInput.value = '';
            }
            calculateBalancing();
        });

        creditInput.addEventListener('input', function () {
            if (parseFloat(this.value) > 0) {
                debitInput.value = '';
            }
            calculateBalancing();
        });

        removeBtn.addEventListener('click', function () {
            const rowCount = entriesTbody.querySelectorAll('.pv-entry-row').length;
            if (rowCount <= 2) {
                showToastMsg('A voucher must contain at least 2 ledger entries.', 'warning');
                return;
            }
            row.remove();
            calculateBalancing();
        });
    }

    function calculateBalancing() {
        if (!entriesTbody) return;

        let totalDebit = 0;
        let totalCredit = 0;

        const rows = entriesTbody.querySelectorAll('.pv-entry-row');
        rows.forEach(row => {
            const deb = parseFloat(row.querySelector('.pv-debit-input').value) || 0;
            const cred = parseFloat(row.querySelector('.pv-credit-input').value) || 0;
            totalDebit += deb;
            totalCredit += cred;
        });

        totalDebit = Math.round(totalDebit * 100) / 100;
        totalCredit = Math.round(totalCredit * 100) / 100;
        const diff = Math.round(Math.abs(totalDebit - totalCredit) * 100) / 100;

        if (pvTotalDebit) pvTotalDebit.textContent = totalDebit.toFixed(2);
        if (pvTotalCredit) pvTotalCredit.textContent = totalCredit.toFixed(2);
        if (pvDifference) pvDifference.textContent = diff.toFixed(2);

        const isBalanced = diff < 0.005 && totalDebit > 0;

        if (isBalanced) {
            if (pvBalanceBadge) {
                pvBalanceBadge.className = 'badge rounded-pill bg-success-subtle text-success px-3 py-2 fw-bold fs-7';
                pvBalanceBadge.innerHTML = '<i class="ti ti-check me-1"></i>Balanced';
            }
            if (pvBalanceText) {
                pvBalanceText.textContent = 'Voucher is balanced and ready to post.';
            }
            if (pvDifference) {
                pvDifference.className = 'fw-bold text-success font-monospace fs-6';
            }
            if (btnSubmitVoucher) {
                btnSubmitVoucher.disabled = false;
            }
        } else {
            if (pvBalanceBadge) {
                pvBalanceBadge.className = 'badge rounded-pill bg-danger-subtle text-danger px-3 py-2 fw-bold fs-7';
                pvBalanceBadge.innerHTML = '<i class="ti ti-alert-circle me-1"></i>Unbalanced';
            }
            if (pvBalanceText) {
                pvBalanceText.textContent = totalDebit === 0 
                    ? 'Enter debit and credit amounts.' 
                    : `Difference: ${currency} ${diff.toFixed(2)}`;
            }
            if (pvDifference) {
                pvDifference.className = 'fw-bold text-danger font-monospace fs-6';
            }
            if (btnSubmitVoucher) {
                btnSubmitVoucher.disabled = true;
            }
        }
    }

    function reloadDaybookModule(tab = 'daybook') {
        if (typeof window.loadModule === 'function') {
            window.loadModule('daybook.php?tab=' + encodeURIComponent(tab));
        } else {
            window.location.reload();
        }
    }

    function openAccountingReportPreview(source, docType) {
        const reportForm = document.getElementById('accountingReportForm');
        const form = document.createElement('form');
        const startDate = reportForm?.querySelector('[name="start_date"]')?.value || '';
        const endDate = reportForm?.querySelector('[name="end_date"]')?.value || '';
        const fields = {
            source: source,
            doc_type: docType === 'csv' ? 'csv' : 'pdf',
            csrf_token: window.csrfToken || '',
            start_date: startDate,
            end_date: endDate
        };

        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_accounting_reports_preview';
        form.style.display = 'none';

        Object.entries(fields).forEach(([name, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();
    }

    const accountingReportForm = document.getElementById('accountingReportForm');
    if (accountingReportForm && !accountingReportForm.dataset.listenerBound) {
        accountingReportForm.dataset.listenerBound = 'true';
        accountingReportForm.addEventListener('submit', function (e) {
            if (typeof window.loadModule !== 'function') return;
            e.preventDefault();
            const params = new URLSearchParams(new FormData(accountingReportForm));
            window.loadModule('daybook.php?' + params.toString());
        });
    }

    if (btnAddEntryRow && !btnAddEntryRow.dataset.listenerBound) {
        btnAddEntryRow.dataset.listenerBound = 'true';
        btnAddEntryRow.addEventListener('click', function () {
            addEntryRow();
        });
    }

    // Initialize Post Voucher Modal with 2 empty rows on open
    const postVoucherModal = document.getElementById('postVoucherModal');
    if (postVoucherModal && !postVoucherModal.dataset.listenerBound) {
        postVoucherModal.dataset.listenerBound = 'true';
        postVoucherModal.addEventListener('show.bs.modal', function () {
            if (entriesTbody && entriesTbody.children.length === 0) {
                addEntryRow();
                addEntryRow();
            }
        });
    }

    // ==========================================
    // SUBMIT VOUCHER POSTING
    // ==========================================
    const postVoucherForm = document.getElementById('postVoucherForm');
    if (postVoucherForm && !postVoucherForm.dataset.listenerBound) {
        postVoucherForm.dataset.listenerBound = 'true';
        postVoucherForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            e.stopPropagation();

            const rows = entriesTbody.querySelectorAll('.pv-entry-row');
            if (rows.length < 2) {
                showToastMsg('A voucher requires at least two ledger entries.', 'warning');
                return;
            }

            const entries = [];
            let hasEmptyAccount = false;

            rows.forEach(row => {
                const accountId = parseInt(row.querySelector('.pv-account-select').value, 10);
                const desc = row.querySelector('.pv-desc-input').value.trim();
                const debit = parseFloat(row.querySelector('.pv-debit-input').value) || 0;
                const credit = parseFloat(row.querySelector('.pv-credit-input').value) || 0;

                if (!accountId) {
                    hasEmptyAccount = true;
                }
                if (debit > 0 || credit > 0) {
                    entries.push({
                        account_id: accountId,
                        description: desc,
                        debit: debit,
                        credit: credit
                    });
                }
            });

            if (hasEmptyAccount) {
                showToastMsg('Please select an account head for all entry rows.', 'warning');
                return;
            }

            if (entries.length < 2) {
                showToastMsg('Please enter valid debit or credit values for at least two entries.', 'warning');
                return;
            }

            const typeCode = document.getElementById('pv_voucher_type').value;
            const voucherDate = document.getElementById('pv_voucher_date').value;
            const description = document.getElementById('pv_description').value.trim();

            if (!typeCode || !voucherDate) {
                showToastMsg('Please select voucher type and date.', 'warning');
                return;
            }

            btnSubmitVoucher.disabled = true;
            btnSubmitVoucher.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Posting...';

            try {
                const formData = new FormData();
                formData.append('action', 'post_voucher');
                formData.append('csrf_token', window.csrfToken || '');
                formData.append('type_code', typeCode);
                formData.append('voucher_date', voucherDate);
                formData.append('description', description);
                formData.append('entries', JSON.stringify(entries));

                const res = await fetch('daybook.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                const data = await parseDaybookResponse(res);
                if (data.success) {
                    showToastMsg(`Voucher ${data.voucher_no} posted successfully.`, 'success');
                    const modalInstance = bootstrap.Modal.getInstance(postVoucherModal);
                    if (modalInstance) modalInstance.hide();
                    setTimeout(() => reloadDaybookModule('daybook'), 700);
                } else {
                    showToastMsg(data.message || 'Failed to post voucher.', 'error');
                    btnSubmitVoucher.disabled = false;
                    btnSubmitVoucher.innerHTML = '<i class="ti ti-check me-1"></i>Post Voucher';
                }
            } catch (err) {
                showToastMsg('Network error while posting voucher.', 'error');
                btnSubmitVoucher.disabled = false;
                btnSubmitVoucher.innerHTML = '<i class="ti ti-check me-1"></i>Post Voucher';
            }
        });
    }

    // ==========================================
    // ACCOUNT FORM & EDITING
    // ==========================================
    const accountForm = document.getElementById('accountForm');
    const accountModal = document.getElementById('accountModal');
    const btnOpenAddAccount = document.getElementById('btnOpenAddAccount');
    const accIsCash = document.getElementById('acc_is_cash');
    const accIsBank = document.getElementById('acc_is_bank');

    if (accIsCash && accIsBank && !accIsCash.dataset.listenerBound) {
        accIsCash.dataset.listenerBound = 'true';
        accIsCash.addEventListener('change', function () {
            if (this.checked) accIsBank.checked = false;
        });
        accIsBank.addEventListener('change', function () {
            if (this.checked) accIsCash.checked = false;
        });
    }

    if (btnOpenAddAccount && !btnOpenAddAccount.dataset.listenerBound) {
        btnOpenAddAccount.dataset.listenerBound = 'true';
        btnOpenAddAccount.addEventListener('click', function () {
            if (accountForm) {
                accountForm.reset();
                document.getElementById('acc_id').value = '0';
                document.getElementById('acc_code').readOnly = false;
            }
        });
    }

    window.openEditAccountModal = function(rawAccountData) {
        try {
            const acc = typeof rawAccountData === 'string' ? JSON.parse(rawAccountData) : rawAccountData;
            if (!acc) return;
            document.getElementById('acc_id').value = acc.id || '0';
            document.getElementById('acc_code').value = acc.account_code || '';
            document.getElementById('acc_code').readOnly = true;
            document.getElementById('acc_name').value = acc.account_name || '';
            document.getElementById('acc_type').value = acc.account_type || 'asset';
            document.getElementById('acc_normal_balance').value = acc.normal_balance || 'debit';
            document.getElementById('acc_opening_balance').value = parseFloat(acc.opening_balance || 0).toFixed(2);
            document.getElementById('acc_is_cash').checked = acc.is_cash_account == 1;
            document.getElementById('acc_is_bank').checked = acc.is_bank_account == 1;

            if (accountModal) {
                const modal = bootstrap.Modal.getOrCreateInstance(accountModal);
                modal.show();
            }
        } catch (e) {
            console.error('Error opening account modal', e);
        }
    };

    if (accountForm && !accountForm.dataset.listenerBound) {
        accountForm.dataset.listenerBound = 'true';
        accountForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            e.stopPropagation();
            const btn = document.getElementById('btnSaveAccount');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            try {
                const formData = new FormData(accountForm);
                formData.set('csrf_token', window.csrfToken || '');

                const res = await fetch('daybook.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await parseDaybookResponse(res);
                if (data.success) {
                    showToastMsg('Account saved successfully.', 'success');
                    const modalInstance = bootstrap.Modal.getInstance(accountModal);
                    if (modalInstance) modalInstance.hide();
                    setTimeout(() => reloadDaybookModule('accounts'), 700);
                } else {
                    showToastMsg(data.message || 'Failed to save account.', 'error');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="ti ti-device-floppy me-1"></i>Save Account';
                }
            } catch (err) {
                showToastMsg('Network error while saving account.', 'error');
                btn.disabled = false;
                btn.innerHTML = '<i class="ti ti-device-floppy me-1"></i>Save Account';
            }
        });
    }

    // ==========================================
    // VOUCHER TYPE FORM & EDITING
    // ==========================================
    const voucherTypeForm = document.getElementById('voucherTypeForm');
    const voucherTypeModal = document.getElementById('voucherTypeModal');
    const btnOpenAddVoucherType = document.getElementById('btnOpenAddVoucherType');
    const vtAffectsCash = document.getElementById('vt_affects_cash');
    const vtAffectsBank = document.getElementById('vt_affects_bank');

    if (vtAffectsCash && vtAffectsBank && !vtAffectsCash.dataset.listenerBound) {
        vtAffectsCash.dataset.listenerBound = 'true';
        vtAffectsCash.addEventListener('change', function () {
            if (this.checked) vtAffectsBank.checked = false;
        });
        vtAffectsBank.addEventListener('change', function () {
            if (this.checked) vtAffectsCash.checked = false;
        });
    }

    if (btnOpenAddVoucherType && !btnOpenAddVoucherType.dataset.listenerBound) {
        btnOpenAddVoucherType.dataset.listenerBound = 'true';
        btnOpenAddVoucherType.addEventListener('click', function () {
            if (voucherTypeForm) {
                voucherTypeForm.reset();
                document.getElementById('vt_id').value = '0';
                document.getElementById('vt_type_code').readOnly = false;
            }
        });
    }

    window.openEditVoucherTypeModal = function(rawVtData) {
        try {
            const vt = typeof rawVtData === 'string' ? JSON.parse(rawVtData) : rawVtData;
            if (!vt) return;
            document.getElementById('vt_id').value = vt.id || '0';
            document.getElementById('vt_type_code').value = vt.type_code || '';
            document.getElementById('vt_type_code').readOnly = true;
            document.getElementById('vt_label').value = vt.label || '';
            document.getElementById('vt_prefix').value = vt.prefix || '';
            document.getElementById('vt_affects_cash').checked = vt.affects_cashbook == 1;
            document.getElementById('vt_affects_bank').checked = vt.affects_bankbook == 1;

            if (voucherTypeModal) {
                const modal = bootstrap.Modal.getOrCreateInstance(voucherTypeModal);
                modal.show();
            }
        } catch (e) {
            console.error('Error opening voucher type modal', e);
        }
    };

    if (voucherTypeForm && !voucherTypeForm.dataset.listenerBound) {
        voucherTypeForm.dataset.listenerBound = 'true';
        voucherTypeForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            e.stopPropagation();
            const btn = document.getElementById('btnSaveVoucherType');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            try {
                const formData = new FormData(voucherTypeForm);
                formData.set('csrf_token', window.csrfToken || '');

                const res = await fetch('daybook.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await parseDaybookResponse(res);
                if (data.success) {
                    showToastMsg('Voucher type saved successfully.', 'success');
                    const modalInstance = bootstrap.Modal.getInstance(voucherTypeModal);
                    if (modalInstance) modalInstance.hide();
                    setTimeout(() => reloadDaybookModule('types'), 700);
                } else {
                    showToastMsg(data.message || 'Failed to save voucher type.', 'error');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="ti ti-device-floppy me-1"></i>Save Voucher Type';
                }
            } catch (err) {
                showToastMsg('Network error while saving voucher type.', 'error');
                btn.disabled = false;
                btn.innerHTML = '<i class="ti ti-device-floppy me-1"></i>Save Voucher Type';
            }
        });
    }

    // ==========================================
    // DAYBOOK DATE FILTER & SUMMARY REFRESH
    // ==========================================
    const daybookDateInput = document.getElementById('daybookDateInput');
    const btnTodayShortcut = document.getElementById('btnTodayShortcut');

    async function refreshDaybookSummary(dateVal) {
        if (!dateVal) return;
        try {
            const formData = new FormData();
            formData.append('action', 'fetch_daybook_summary');
            formData.append('date', dateVal);

            const res = await fetch('daybook.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await parseDaybookResponse(res);
            if (data.success && data.summary) {
                const s = data.summary;
                const updateElem = (id, val, prefix = '') => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = `${prefix}${currency} ${Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                };

                updateElem('dispCashOpening', s.cash_opening);
                updateElem('dispCashReceipts', s.cash_receipts, '+ ');
                updateElem('dispCashPayments', s.cash_payments, '- ');
                updateElem('dispCashClosing', s.cash_closing);

                updateElem('dispBankOpening', s.bank_opening);
                updateElem('dispBankReceipts', s.bank_receipts, '+ ');
                updateElem('dispBankPayments', s.bank_payments, '- ');
                updateElem('dispBankClosing', s.bank_closing);

                updateElem('metricCashClosing', s.cash_closing);
                updateElem('metricBankClosing', s.bank_closing);

                showToastMsg(`Reconciliation updated for ${dateVal}.`, 'info');
            }
        } catch (e) {
            console.error(e);
        }
    }

    if (daybookDateInput && !daybookDateInput.dataset.listenerBound) {
        daybookDateInput.dataset.listenerBound = 'true';
        daybookDateInput.addEventListener('change', function () {
            refreshDaybookSummary(this.value);
        });
    }

    if (btnTodayShortcut && !btnTodayShortcut.dataset.listenerBound) {
        btnTodayShortcut.dataset.listenerBound = 'true';
        btnTodayShortcut.addEventListener('click', function () {
            const today = new Date().toISOString().split('T')[0];
            if (daybookDateInput) {
                daybookDateInput.value = today;
            }
            refreshDaybookSummary(today);
        });
    }

    // ==========================================
    // VIEW VOUCHER DETAILS MODAL
    // ==========================================
    const viewVoucherModal = document.getElementById('viewVoucherModal');
    window.openVoucherDetailsModal = async function (voucherId) {
        if (!voucherId) return;

        const voucherModal = viewVoucherModal && typeof bootstrap !== 'undefined'
            ? bootstrap.Modal.getOrCreateInstance(viewVoucherModal)
            : null;
        const voucherModalBody = viewVoucherModal?.querySelector('.modal-body');
        if (voucherModal) voucherModal.show();
        if (voucherModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showVoucherDetails(voucherModalBody);
        else if (voucherModalBody && window.SASkeleton) window.SASkeleton.show(voucherModalBody, 'ledger', 'Loading accounting voucher details');

        try {
            const formData = new FormData();
            formData.append('action', 'get_voucher_details');
            formData.append('voucher_id', voucherId);

            const res = await fetch('daybook.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await parseDaybookResponse(res);
            if (data.success && data.voucher) {
                if (voucherModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(voucherModalBody);
                else if (voucherModalBody && window.SASkeleton) window.SASkeleton.hide(voucherModalBody);
                const v = data.voucher;
                document.getElementById('vvVoucherNo').textContent = v.voucher_no || '—';
                document.getElementById('vvVoucherType').textContent = `${v.prefix || ''} — ${v.voucher_type_label || ''}`;
                document.getElementById('vvVoucherDate').textContent = v.voucher_date || '—';
                document.getElementById('vvDescription').textContent = v.description || '—';
                document.getElementById('vvStatus').textContent = (v.status || 'posted').toUpperCase();

                const tbody = document.getElementById('vvEntriesTbody');
                tbody.innerHTML = '';
                let totDeb = 0;
                let totCred = 0;

                if (Array.isArray(v.entries)) {
                    v.entries.forEach(e => {
                        const deb = parseFloat(e.debit) || 0;
                        const cred = parseFloat(e.credit) || 0;
                        totDeb += deb;
                        totCred += cred;

                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td>
                                <div class="fw-bold text-dark">${escapeHtml(e.account_name)}</div>
                                <div class="small font-monospace text-muted">${escapeHtml(e.account_code)} (${escapeHtml((e.account_type || '').toUpperCase())})</div>
                            </td>
                            <td class="small text-muted">${escapeHtml(e.description || '—')}</td>
                            <td class="text-end font-monospace fw-semibold ${deb > 0 ? 'text-primary' : 'text-muted'}">
                                ${deb > 0 ? deb.toFixed(2) : '—'}
                            </td>
                            <td class="text-end font-monospace fw-semibold ${cred > 0 ? 'text-success' : 'text-muted'}">
                                ${cred > 0 ? cred.toFixed(2) : '—'}
                            </td>
                        `;
                        tbody.appendChild(tr);
                    });
                }

                document.getElementById('vvTotalDebit').textContent = `${currency} ${totDeb.toFixed(2)}`;
                document.getElementById('vvTotalCredit').textContent = `${currency} ${totCred.toFixed(2)}`;

            } else {
                if (voucherModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(voucherModalBody);
                else if (voucherModalBody && window.SASkeleton) window.SASkeleton.hide(voucherModalBody);
                if (voucherModal) voucherModal.hide();
                showToastMsg(data.message || 'Unable to fetch voucher details.', 'error');
            }
        } catch (err) {
            if (voucherModalBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(voucherModalBody);
            else if (voucherModalBody && window.SASkeleton) window.SASkeleton.hide(voucherModalBody);
            if (voucherModal) voucherModal.hide();
            showToastMsg('Error loading voucher details.', 'error');
        }
    };

    // Global Delegated Handler for Daybook Buttons
    if (!window.daybookDelegatedEventsBound) {
        window.daybookDelegatedEventsBound = true;
        document.addEventListener('click', function (e) {
            const reportExportBtn = e.target.closest('[data-ledger-export]');
            if (reportExportBtn && reportExportBtn.dataset.ledgerExport) {
                e.preventDefault();
                openAccountingReportPreview(
                    reportExportBtn.dataset.ledgerExport,
                    reportExportBtn.dataset.docType || 'csv'
                );
                return;
            }

            const viewVoucherBtn = e.target.closest('.btn-view-voucher');
            if (viewVoucherBtn && viewVoucherBtn.dataset.voucherId) {
                e.preventDefault();
                window.openVoucherDetailsModal(viewVoucherBtn.dataset.voucherId);
                return;
            }

            const editAccBtn = e.target.closest('.btn-edit-account');
            if (editAccBtn && editAccBtn.dataset.account) {
                e.preventDefault();
                window.openEditAccountModal(editAccBtn.dataset.account);
                return;
            }

            const editVtBtn = e.target.closest('.btn-edit-voucher-type');
            if (editVtBtn && editVtBtn.dataset.voucherType) {
                e.preventDefault();
                window.openEditVoucherTypeModal(editVtBtn.dataset.voucherType);
                return;
            }
        });
    }

    // ==========================================
    // AUTOMATED ACCOUNT MAPPINGS SUBMISSION
    // ==========================================
    const accountMappingsForm = document.getElementById('accountMappingsForm');
    if (accountMappingsForm && !accountMappingsForm.dataset.listenerBound) {
        accountMappingsForm.dataset.listenerBound = 'true';
        accountMappingsForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            e.stopPropagation();
            const btnSaveTop = document.getElementById('btnSaveMappingsTop');
            const btnSaveBottom = document.getElementById('btnSaveMappingsBottom');
            const selects = accountMappingsForm.querySelectorAll('.mapping-account-select');

            if (btnSaveTop) {
                btnSaveTop.disabled = true;
                btnSaveTop.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
            }
            if (btnSaveBottom) {
                btnSaveBottom.disabled = true;
                btnSaveBottom.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
            }

            let hasError = false;
            let errorMsg = '';

            try {
                for (const sel of selects) {
                    const mappingKey = sel.getAttribute('data-mapping-key');
                    const accountId = parseInt(sel.value, 10) || 0;

                    const formData = new FormData();
                    formData.append('action', 'save_account_mapping');
                    formData.append('csrf_token', window.csrfToken || '');
                    formData.append('mapping_key', mappingKey);
                    formData.append('account_id', accountId);

                    const res = await fetch('daybook.php', {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });

                    const data = await parseDaybookResponse(res);
                    if (!data.success) {
                        hasError = true;
                        errorMsg = data.message || `Failed to save mapping for ${mappingKey}`;
                        break;
                    }
                }

                if (!hasError) {
                    showToastMsg('Account mappings updated successfully.', 'success');
                    setTimeout(() => reloadDaybookModule('mappings'), 700);
                } else {
                    showToastMsg(errorMsg, 'error');
                }
            } catch (err) {
                showToastMsg('Network error while saving account mappings.', 'error');
            } finally {
                if (btnSaveTop) {
                    btnSaveTop.disabled = false;
                    btnSaveTop.innerHTML = '<i class="ti ti-device-floppy me-1"></i>Save All Mappings';
                }
                if (btnSaveBottom) {
                    btnSaveBottom.disabled = false;
                    btnSaveBottom.innerHTML = '<i class="ti ti-device-floppy me-1"></i>Save All Mappings';
                }
            }
        });
    }

})();
