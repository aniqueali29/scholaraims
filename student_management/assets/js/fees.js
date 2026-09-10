/**
 * ScholarAIMS - Fees & Finance Management Client JavaScript
 * Comprehensive Controller for Modals, Expenses, Payroll, Fee Plans, POS, and Ledgers.
 */

(function() {
    'use strict';

    window.FinanceModule = window.FinanceModule || {};
    window.currentCsrfToken = window.currentCsrfToken || '';

    // --- CSRF SYNC LOGIC ---
    window.updateCsrfState = function(token) {
        if (!token) return;
        window.currentCsrfToken = token;
        document.querySelectorAll('input[name="csrf_token"]').forEach(el => el.value = token);
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function safeConfirm(title, message, callback) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(title, message, callback);
            return;
        }
        if (typeof smartConfirm === 'function') {
            smartConfirm(title, message, callback);
            return;
        }
        console.warn('smartConfirm not available; failing closed for safety.');
        if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog unavailable. Action blocked for safety.', 'warning');
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog unavailable. Action blocked for safety.', 'warning');
        }
    }

    function parseFeeResponse(response) {
        return response.text().then(text => {
            let data = null;
            try {
                data = JSON.parse(text);
            } catch (err) {
                const preview = text.slice(0, 160).replace(/\s+/g, ' ').trim();
                throw new Error(preview ? `Invalid server response: ${preview}` : 'Empty response from server');
            }
            if (!response.ok && (!data || !data.message)) {
                throw new Error(`Server returned HTTP ${response.status}`);
            }
            return data;
        });
    }

    function getModal(id) {
        const el = document.getElementById(id);
        if (!el) return null;
        if (typeof bootstrap === 'undefined') {
            console.error('Bootstrap JS not loaded');
            return null;
        }
        return bootstrap.Modal.getOrCreateInstance(el);
    }

    const fm = window.FinanceModule;
    fm.expModal = null;
    fm.bulkModal = null;
    fm.payModal = null;
    fm.createInvModal = null;
    fm.structModal = null;
    fm.vRefModal = null;
    fm.editStructModal = null;
    fm.planModal = null;
    fm.cloneModal = null;

    // --- EXPENSES & VENDORS MANAGEMENT ---
    function escapeExpenseHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m];
        });
    }

    window.openExpenseModal = function() {
        const modal = getModal('expenseModal');
        if (modal) {
            fm.expModal = modal;
            modal.show();
        }
    };

    window.openVendorModal = function(vendor) {
        const modal = getModal('vendorModal');
        if (!modal) return;
        const form = document.getElementById('vendorForm');
        const titleEl = document.getElementById('vendorModalActionLabel');
        const submitBtn = document.getElementById('saveVendorSubmitBtn');

        if (vendor && vendor.id) {
            if (titleEl) titleEl.innerText = 'Edit Vendor';
            if (submitBtn) submitBtn.innerText = 'Update Vendor';
            document.getElementById('vendorIdInput').value = vendor.id;
            document.getElementById('vendorNameInput').value = vendor.vendor_name || '';
            document.getElementById('vendorContactInput').value = vendor.contact_person || '';
            document.getElementById('vendorPhoneInput').value = vendor.phone || '';
            document.getElementById('vendorEmailInput').value = vendor.email || '';
            document.getElementById('vendorNtnInput').value = vendor.ntn_tax_number || '';
            document.getElementById('vendorAddressInput').value = vendor.address || '';
            const sw = document.getElementById('vendorActiveSwitch');
            if (sw) sw.checked = Number(vendor.is_active) === 1;
        } else {
            if (titleEl) titleEl.innerText = 'Add New Vendor';
            if (submitBtn) submitBtn.innerText = 'Save Vendor';
            if (form) form.reset();
            document.getElementById('vendorIdInput').value = 0;
            const sw = document.getElementById('vendorActiveSwitch');
            if (sw) sw.checked = true;
        }
        modal.show();
    };

    window.saveVendor = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

        fetch(targetUrl, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('vendorModal'));
                if (modal) modal.hide();
                setTimeout(() => {
                    const redirectUrl = window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php';
                    if (typeof loadModule === 'function') loadModule(redirectUrl);
                    else window.location.href = redirectUrl;
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving vendor', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    };

    window.deleteVendor = function(id, name) {
        safeConfirm('Delete Vendor', 'Are you sure you want to delete or deactivate vendor "' + name + '"?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_vendor');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

            fetch(targetUrl, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    const redirectUrl = window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php';
                    if (typeof loadModule === 'function') loadModule(redirectUrl);
                    else window.location.href = redirectUrl;
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting vendor', 'danger');
                }
            });
        });
    };

    window.addExpenseLineItem = function(desc, cat, qty, price, amt) {
        const tbody = document.getElementById('expenseLineItemsBody');
        const container = document.getElementById('expenseLineItemsContainer');
        const clearBtn = document.getElementById('btnClearLineItems');
        if (!tbody) return;

        const d = desc || '';
        const c = cat || 'General';
        const q = (qty && qty > 0) ? qty : 1;
        const p = (price && price > 0) ? price : '';
        const a = (amt && amt > 0) ? amt : '';

        const tr = document.createElement('tr');
        tr.className = 'expense-item-row';
        tr.innerHTML = `
            <td><input type="text" class="form-control form-control-sm item-desc" placeholder="Item description" value="${escapeExpenseHtml(d)}" required></td>
            <td>
                <select class="form-select form-select-sm item-cat">
                    <option value="General"${c === 'General' ? ' selected' : ''}>General</option>
                    <option value="Utilities"${c === 'Utilities' ? ' selected' : ''}>Utilities</option>
                    <option value="Office Supplies"${c === 'Office Supplies' ? ' selected' : ''}>Office Supplies</option>
                    <option value="Maintenance"${c === 'Maintenance' ? ' selected' : ''}>Maintenance</option>
                    <option value="Rent"${c === 'Rent' ? ' selected' : ''}>Rent</option>
                    <option value="Marketing"${c === 'Marketing' ? ' selected' : ''}>Marketing</option>
                    <option value="Other"${c === 'Other' ? ' selected' : ''}>Other</option>
                </select>
            </td>
            <td><input type="number" class="form-control form-control-sm text-center item-qty" step="1" min="1" value="${q}"></td>
            <td><input type="number" class="form-control form-control-sm text-end item-price" step="0.01" min="0" placeholder="0.00" value="${p}"></td>
            <td><input type="number" class="form-control form-control-sm text-end item-amt" step="0.01" min="0.01" placeholder="0.00" value="${a}" required></td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0" data-fees-action="remove-expense-item" title="Remove Item">
                    <i class="fas fa-times"></i>
                </button>
            </td>
        `;

        const recalcRow = function() {
            const rowQty = parseFloat(tr.querySelector('.item-qty').value) || 1;
            const rowPrice = parseFloat(tr.querySelector('.item-price').value) || 0;
            const amtInput = tr.querySelector('.item-amt');
            if (rowPrice > 0 && (!amtInput.dataset.manual || amtInput.dataset.manual === '0')) {
                amtInput.value = (rowQty * rowPrice).toFixed(2);
            }
            window.recalcExpenseLineItems();
        };

        tr.querySelector('.item-qty').addEventListener('input', recalcRow);
        tr.querySelector('.item-price').addEventListener('input', function() {
            tr.querySelector('.item-amt').dataset.manual = '0';
            recalcRow();
        });
        tr.querySelector('.item-amt').addEventListener('input', function() {
            tr.querySelector('.item-amt').dataset.manual = '1';
            window.recalcExpenseLineItems();
        });

        tbody.appendChild(tr);
        if (container) container.classList.remove('d-none');
        if (clearBtn) clearBtn.classList.remove('d-none');
        window.recalcExpenseLineItems();
    };

    window.recalcExpenseLineItems = function() {
        const rows = document.querySelectorAll('#expenseLineItemsBody .expense-item-row');
        const amountInput = document.getElementById('expenseAmountInput');
        const sumDisplay = document.getElementById('lineItemsSumDisplay');
        const syncNotice = document.getElementById('amountSyncNotice');
        const cur = window.INST_CURRENCY_SYMBOL || 'Rs.';

        if (rows.length === 0) {
            if (amountInput) {
                amountInput.readOnly = false;
                amountInput.classList.remove('bg-light');
            }
            if (sumDisplay) sumDisplay.innerText = cur + ' 0.00';
            if (syncNotice) syncNotice.innerText = '';
            return;
        }

        let total = 0;
        rows.forEach(function(r) {
            const a = parseFloat(r.querySelector('.item-amt').value) || 0;
            total += a;
        });

        const formatted = total.toFixed(2);
        if (sumDisplay) {
            sumDisplay.innerText = cur + ' ' + Number(formatted).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
        if (amountInput) {
            amountInput.value = formatted;
            amountInput.readOnly = true;
            amountInput.classList.add('bg-light');
        }
        if (syncNotice) {
            syncNotice.innerText = 'Header amount locked to line items total (' + rows.length + ' item' + (rows.length > 1 ? 's' : '') + ')';
        }
    };

    window.clearExpenseLineItems = function() {
        const tbody = document.getElementById('expenseLineItemsBody');
        const container = document.getElementById('expenseLineItemsContainer');
        const clearBtn = document.getElementById('btnClearLineItems');
        if (tbody) tbody.innerHTML = '';
        if (container) container.classList.add('d-none');
        if (clearBtn) clearBtn.classList.add('d-none');
        window.recalcExpenseLineItems();
    };

    window.viewBillDetails = function(id) {
        const modal = getModal('viewBillModal');
        if (!modal) return;

        const cur = window.INST_CURRENCY_SYMBOL || 'Rs.';
        const fd = new FormData();
        fd.append('action', 'get_expense_details');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);

        const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

        fetch(targetUrl, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success' && d.expense) {
                const exp = d.expense;
                const titleEl = document.getElementById('billDetailTitle');
                const subEl = document.getElementById('billDetailSubtitle');
                const dateEl = document.getElementById('billDetailDate');
                const methEl = document.getElementById('billDetailMethod');
                const amtEl = document.getElementById('billDetailAmount');

                if (titleEl) titleEl.innerText = exp.title || 'Expense Bill Details';
                if (subEl) subEl.innerText = 'Expense ID #' + exp.id + (exp.bill_number ? ' | Bill #' + exp.bill_number : '');
                if (dateEl) dateEl.innerText = exp.expense_date || '—';
                if (methEl) methEl.innerText = (exp.payment_method || 'CASH').toUpperCase();
                if (amtEl) amtEl.innerText = cur + ' ' + Number(exp.amount).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});

                // Status badge
                const st = (exp.status || 'paid').toLowerCase();
                const stBadge = document.getElementById('billDetailStatusBadge');
                if (stBadge) {
                    stBadge.className = 'badge expense-status-badge expense-status-' + st;
                    stBadge.innerText = st.toUpperCase();
                }

                // Vendor info
                const vName = document.getElementById('billDetailVendorName');
                const vContact = document.getElementById('billDetailVendorContact');
                const vNtn = document.getElementById('billDetailVendorNtn');
                if (vName) vName.innerText = exp.vendor_name || 'Direct / Internal Expense';
                if (vContact) vContact.innerText = exp.vendor_phone ? 'Phone: ' + exp.vendor_phone : (exp.vendor_email || '');
                if (vNtn) vNtn.innerText = exp.vendor_ntn ? 'NTN: ' + exp.vendor_ntn : '';

                // Daybook voucher info
                const vInfo = document.getElementById('billDetailVoucherInfo');
                const vBill = document.getElementById('billDetailBillNo');
                if (vInfo) {
                    if (exp.voucher_no) {
                        vInfo.innerHTML = '<span class="badge expense-voucher-badge fs-6"><i class="fas fa-check-circle text-success me-1"></i>Voucher ' + escapeExpenseHtml(exp.voucher_no) + ' (' + escapeExpenseHtml(exp.voucher_type || 'CPV') + ')</span>';
                    } else {
                        vInfo.innerHTML = '<span class="badge bg-light text-muted border">Unposted</span>';
                    }
                }
                if (vBill) vBill.innerText = exp.bill_number ? 'Supplier Bill #: ' + exp.bill_number : '';

                // Line items
                const tbody = document.getElementById('billItemsTableBody');
                const sumFoot = document.getElementById('billItemsSumTotal');
                if (tbody) {
                    tbody.innerHTML = '';
                    if (exp.items && exp.items.length > 0) {
                        let iSum = 0;
                        exp.items.forEach(function(it, idx) {
                            const iAmt = parseFloat(it.amount) || 0;
                            iSum += iAmt;
                            const tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td class="text-center text-muted">${idx + 1}</td>
                                <td class="fw-semibold text-dark">${escapeExpenseHtml(it.item_description)}</td>
                                <td><span class="badge bg-light text-dark border">${escapeExpenseHtml(it.category || 'General')}</span></td>
                                <td class="text-center">${Number(it.quantity).toFixed(0)}</td>
                                <td class="text-end">${cur} ${Number(it.unit_price).toFixed(2)}</td>
                                <td class="text-end fw-bold">${cur} ${Number(iAmt).toFixed(2)}</td>
                            `;
                            tbody.appendChild(tr);
                        });
                        if (sumFoot) sumFoot.innerText = cur + ' ' + Number(iSum).toFixed(2);
                    } else {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-3 text-muted">No line items recorded for this bill. Direct expense recorded at header level.</td></tr>';
                        if (sumFoot) sumFoot.innerText = cur + ' ' + Number(exp.amount).toFixed(2);
                    }
                }

                // Notes
                const notesWrap = document.getElementById('billDetailNotesWrap');
                const notesEl = document.getElementById('billDetailNotes');
                if (notesWrap && notesEl) {
                    const notesText = [exp.description, exp.notes].filter(Boolean).join('\n');
                    if (notesText) {
                        notesEl.innerText = notesText;
                        notesWrap.classList.remove('d-none');
                    } else {
                        notesWrap.classList.add('d-none');
                    }
                }

                // Modal footer actions
                const btnBox = document.getElementById('billDetailActionButtons');
                if (btnBox) {
                    btnBox.innerHTML = '';
                    if (st === 'draft' || st === 'submitted') {
                        btnBox.innerHTML += `<button type="button" class="btn btn-success btn-sm rounded-pill px-3" data-fees-action="quick-approve-expense" data-id="${exp.id}"><i class="fas fa-check me-1"></i>Approve Bill</button>`;
                        btnBox.innerHTML += `<button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 ms-2" data-fees-action="quick-reject-expense" data-id="${exp.id}"><i class="fas fa-times me-1"></i>Reject</button>`;
                    } else if (st === 'approved') {
                        btnBox.innerHTML += `<button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-fees-action="quick-pay-expense" data-id="${exp.id}"><i class="fas fa-money-bill-wave me-1"></i>Mark as Paid</button>`;
                    }
                    if (!exp.voucher_no && (st === 'approved' || st === 'paid')) {
                        btnBox.innerHTML += `<button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 ms-2" data-fees-action="quick-post-voucher" data-id="${exp.id}"><i class="fas fa-book me-1"></i>Post Daybook Voucher</button>`;
                    }
                }

                modal.show();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error loading expense details', 'danger');
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Failed to load bill details', 'danger');
        });
    };

    window.updateExpenseStatus = function(id, newStatus, reason) {
        const fd = new FormData();
        fd.append('action', 'update_status');
        fd.append('id', id);
        fd.append('status', newStatus);
        if (reason) fd.append('reason', reason);
        fd.append('csrf_token', window.currentCsrfToken);

        const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

        fetch(targetUrl, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('viewBillModal'));
                if (modal) modal.hide();
                setTimeout(() => {
                    const redirectUrl = window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php';
                    if (typeof loadModule === 'function') loadModule(redirectUrl);
                    else window.location.href = redirectUrl;
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Status update failed', 'danger');
            }
        });
    };

    window.postExpenseVoucher = function(id) {
        safeConfirm('Post Daybook Voucher', 'Do you want to post an accounting Daybook voucher (CPV/BPV) for this expense?', function() {
            const fd = new FormData();
            fd.append('action', 'post_voucher');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

            fetch(targetUrl, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    const modal = bootstrap.Modal.getInstance(document.getElementById('viewBillModal'));
                    if (modal) modal.hide();
                    setTimeout(() => {
                        const redirectUrl = window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php';
                        if (typeof loadModule === 'function') loadModule(redirectUrl);
                        else window.location.href = redirectUrl;
                    }, 300);
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Failed to post voucher', 'danger');
                }
            });
        });
    };

    window.recordExpense = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';

        // Collect line items if any
        const itemRows = document.querySelectorAll('#expenseLineItemsBody .expense-item-row');
        const items = [];
        let itemsSum = 0;
        let hasItemError = false;

        itemRows.forEach(function(r, idx) {
            const desc = r.querySelector('.item-desc').value.trim();
            const cat = r.querySelector('.item-cat').value;
            const qty = parseFloat(r.querySelector('.item-qty').value) || 1;
            const price = parseFloat(r.querySelector('.item-price').value) || 0;
            const amt = parseFloat(r.querySelector('.item-amt').value) || 0;

            if (!desc) {
                hasItemError = true;
                if (typeof showToast === 'function') showToast('Please enter a description for item row #' + (idx + 1), 'warning');
                return;
            }
            if (amt <= 0) {
                hasItemError = true;
                if (typeof showToast === 'function') showToast('Item row #' + (idx + 1) + ' amount must be greater than zero', 'warning');
                return;
            }

            itemsSum += amt;
            items.push({
                description: desc,
                category: cat,
                quantity: qty,
                unit_price: price,
                amount: amt
            });
        });

        if (hasItemError) return;

        const headerAmount = parseFloat(form.querySelector('[name="amount"]').value) || 0;
        if (items.length > 0 && Math.abs(headerAmount - itemsSum) > 0.01) {
            if (typeof showToast === 'function') showToast('Header amount (' + headerAmount.toFixed(2) + ') does not match line items sum (' + itemsSum.toFixed(2) + ')', 'warning');
            return;
        }

        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
        }

        const fd = new FormData(form);
        if (items.length > 0) {
            fd.set('items', JSON.stringify(items));
        }
        fd.set('csrf_token', window.currentCsrfToken);

        const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

        fetch(targetUrl, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('expenseModal'));
                if (modal) modal.hide();
                setTimeout(() => {
                    const redirectUrl = window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php';
                    if (typeof loadModule === 'function') loadModule(redirectUrl);
                    else window.location.href = redirectUrl;
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error recording expense', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    };

    window.deleteExpense = function(id) {
        safeConfirm('Delete Expense', 'Are you sure you want to delete this expense record?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_expense');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            const targetUrl = window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1';

            fetch(targetUrl, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    const redirectUrl = window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php';
                    if (typeof loadModule === 'function') loadModule(redirectUrl);
                    else window.location.href = redirectUrl;
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting expense', 'danger');
                }
            });
        });
    };

    // --- PAYMENT SETTINGS & CSV IMPORT ---
    window.saveSettings = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) btn.disabled = false;
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast('Settings saved successfully.', 'success');
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('finance_settings.php?tab=voucher_bank');
                    else window.location.href = 'finance_settings.php?tab=voucher_bank';
                }, 200);
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving settings', 'danger');
            }
        })
        .catch(err => {
            if (btn) btn.disabled = false;
            console.error(err);
        });
    };

    window.clearPaymentSettings = function() {
        safeConfirm('Remove Integration', 'Are you sure you want to remove payment settings?', function() {
            const pref = document.getElementById('pref_in');
            const key = document.getElementById('key_in');
            if (pref) pref.value = '';
            if (key) key.value = '';

            const form = document.getElementById('settingsForm');
            if (form) {
                const fd = new FormData(form);
                fd.set('csrf_token', window.currentCsrfToken);
                fetch('fees.php?ajax=1', { method: 'POST', body: fd })
                .then(parseFeeResponse)
                .then(d => {
                    if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                    if (typeof showToast === 'function') showToast('Settings cleared.', 'success');
                    if (typeof loadModule === 'function') loadModule('finance_settings.php?tab=voucher_bank');
                });
            }
        });
    };

    window.importHistoricalData = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const origBtnHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Importing...';
            btn.disabled = true;
        }

        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php', { method: 'POST', body: formData })
        .then(parseFeeResponse)
        .then(data => {
            if (btn) {
                btn.innerHTML = origBtnHtml;
                btn.disabled = false;
            }
            if (data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status === 'success') {
                if (typeof showToast === 'function') showToast(data.message, 'success', 7000);
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('finance_settings.php?tab=data_import');
                    else window.location.reload();
                }, 1500);
            } else if (data.status === 'warning') {
                if (typeof showToast === 'function') showToast(data.message, 'warning', 8000);
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Import failed. Please check your file.', 'danger', 8000);
            }
        })
        .catch(err => {
            if (btn) {
                btn.innerHTML = origBtnHtml;
                btn.disabled = false;
            }
            if (typeof showToast === 'function') showToast('Network error during import. Please try again.', 'danger', 8000);
            console.error('[Import Error]', err);
        });
    };

    window.toggleLateFeeUnit = function() {
        const typeEl = document.getElementById('lateFeeType');
        const unitSpan = document.getElementById('lateFeeUnit');
        if (!typeEl || !unitSpan) return;
        if (typeEl.value === 'percentage') {
            unitSpan.textContent = '%';
        } else {
            unitSpan.textContent = window.INST_CURRENCY_SYMBOL || 'PKR';
        }
    };

    // --- QUICK FEE TYPES & STRUCTURES ---
    window.openStructureModal = function() {
        const modal = getModal('structModal');
        if (modal) {
            fm.structModal = modal;
            modal.show();
        }
    };

    window.submitStructureManual = function() {
        const form = document.getElementById('structForm');
        if (!form) return;

        const title = document.getElementById('structTitle').value.trim();
        const amount = document.getElementById('structAmount').value.trim();

        if (!title || !amount) {
            if (typeof showToast === 'function') showToast('Please fill in both title and amount.', 'warning');
            return;
        }
        const btn = form.querySelector('button[type="button"], button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            if (d.status === 'success') {
                form.reset();
                if (fm.structModal) fm.structModal.hide();
                if (typeof showToast === 'function') showToast('Fee structure saved successfully.', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving structure', 'danger');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            console.error(err);
        });
    };

    window.openEditStructureModal = function(st) {
        if (typeof st === 'string') {
            try { st = JSON.parse(st); } catch(e) { return; }
        }

        document.getElementById('editStructId').value       = st.id || '';
        document.getElementById('editStructTitle').value    = st.title || '';
        document.getElementById('editStructAmount').value   = st.amount || '';
        document.getElementById('editStructCategory').value = st.category || 'General';
        document.getElementById('editStructDesc').value     = st.description || '';

        const freqSel = document.getElementById('editStructFreq');
        if (freqSel) freqSel.value = st.frequency || 'monthly';

        const dtSel = document.getElementById('editStructDeptTech');
        if (dtSel) {
            const dtVal = (st.department_id || '') + '_' + (st.technology_id || '');
            let matched = false;
            for (const opt of dtSel.options) {
                if (opt.value === dtVal) { dtSel.value = opt.value; matched = true; break; }
            }
            if (!matched && st.department_id) dtSel.value = st.department_id + '_';
            if (!matched && !st.department_id) dtSel.value = '';
        }

        const modal = getModal('editStructModal');
        if (modal) {
            fm.editStructModal = modal;
            modal.show();
        }
    };

    window.submitEditStructure = function() {
        const form = document.getElementById('editStructForm');
        if (!form) return;

        const title = document.getElementById('editStructTitle').value.trim();
        const amount = document.getElementById('editStructAmount').value.trim();

        if (!title || !amount) {
            if (typeof showToast === 'function') showToast('Please fill in both title and amount.', 'warning');
            return;
        }
        const btn = form.querySelector('button[type="button"], button[type="submit"]');
        const orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            if (d.status === 'success') {
                if (fm.editStructModal) fm.editStructModal.hide();
                if (typeof showToast === 'function') showToast('Fee type updated successfully.', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error updating fee type', 'danger');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            console.error(err);
        });
    };

    window.deleteStructure = function(id) {
        safeConfirm('Delete Fee Type', 'Are you sure you want to delete this fee structure?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_structure');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast('Fee structure deleted.', 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting structure', 'danger');
                }
            });
        });
    };

    // --- FEE PLAN MANAGEMENT ---
    window.openCloneModal = function(id, name) {
        document.getElementById('cloneSourceId').value = id;
        document.getElementById('cloneSourceName').value = name;
        document.getElementById('cloneNewName').value = name + ' (Clone)';
        const modal = getModal('clonePlanModal');
        if (modal) { fm.cloneModal = modal; modal.show(); }
    };

    window.submitClonePlan = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Cloning...';
        }
        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (fm.cloneModal) fm.cloneModal.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
                if (typeof showToast === 'function') showToast(d.message || 'Error cloning plan', 'danger');
            }
        })
        .catch(err => {
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            console.error(err);
        });
    };

    let _planItemIdx = 0;
    function buildPlanItemRow(label, amount, notes, mandatory, installmentNo, academicYearNo, skipDirectEntry, feeHeadId) {
        const idx = _planItemIdx++;
        const instVal = (installmentNo !== null && installmentNo !== undefined && installmentNo !== '') ? parseInt(installmentNo, 10) : '';
        const acadVal = (academicYearNo !== null && academicYearNo !== undefined && academicYearNo !== '') ? parseInt(academicYearNo, 10) : '';
        const skipChecked = (skipDirectEntry && skipDirectEntry != 0 && skipDirectEntry !== '0' && skipDirectEntry !== 'false') ? 'checked' : '';
        const linkedHeadId = feeHeadId ? parseInt(feeHeadId, 10) : 0;

        // Fee Head selector - built with DOM nodes to avoid innerHTML injection from admin-controlled titles
        function buildHeadSelect(nameAttr, selectedId) {
            const sel = document.createElement('select');
            sel.name = nameAttr;
            sel.className = 'form-select form-select-sm rounded-3 plan-item-head-select';
            sel.title = 'Link to fee head catalog (optional)';
            const blank = document.createElement('option');
            blank.value = '';
            blank.textContent = '-- Custom / Free Text --';
            sel.appendChild(blank);
            const heads = Array.isArray(window.AVAILABLE_FEE_HEADS) ? window.AVAILABLE_FEE_HEADS : [];
            heads.forEach(h => {
                const opt = document.createElement('option');
                opt.value = h.id;
                opt.dataset.label  = h.title || '';
                opt.dataset.amount = parseFloat(h.default_amount || 0).toFixed(2);
                opt.textContent = (h.title || h.head_code || 'Head #' + h.id).substring(0, 30);
                if (selectedId && parseInt(h.id, 10) === selectedId) opt.selected = true;
                sel.appendChild(opt);
            });
            return sel;
        }

        // Options for Academic Period / Year (generic: blank / Any, Period 1, Period 2, Period 3)
        let periodOpts = '<option value="">Any / General</option>';
        for (let y = 1; y <= 3; y++) {
            periodOpts += `<option value="${y}" ${acadVal === y ? 'selected' : ''}>Period ${y}</option>`;
        }

        // Options for Installment No (generic: blank / General, Inst 1 through Inst 14)
        let instOpts = '<option value="">General</option>';
        for (let i = 1; i <= 14; i++) {
            instOpts += `<option value="${i}" ${instVal === i ? 'selected' : ''}>Inst ${i}</option>`;
        }

        const row = document.createElement('div');
        row.className = 'd-flex align-items-center px-3 py-2 border-top plan-item-row';
        row.innerHTML = `
            <div class="plan-item-label-cell">
                <input type="text" name="item_label[]" class="form-control form-control-sm rounded-3" placeholder="e.g. Admission Fee" value="${(label||'').replace(/"/g,'&quot;')}" required>
            </div>
            <div class="plan-item-head-cell plan-item-head-container"></div>
            <div class="plan-item-amount-cell">
                <input type="number" step="0.01" name="item_amount[]" class="form-control form-control-sm rounded-3 plan-item-amt" placeholder="0.00" value="${parseFloat(amount||0).toFixed(2)}">
            </div>
            <div class="plan-item-period-cell">
                <select name="item_academic_year_no[]" class="form-select form-select-sm rounded-3 text-secondary" title="Academic Period / Year">
                    ${periodOpts}
                </select>
            </div>
            <div class="plan-item-installment-cell">
                <select name="item_installment_no[]" class="form-select form-select-sm rounded-3 text-secondary" title="Installment Schedule">
                    ${instOpts}
                </select>
            </div>
            <div class="plan-item-direct-cell">
                <div class="form-check d-flex justify-content-center mb-0" title="Exclude for Direct / Transfer Entry">
                    <input class="form-check-input" type="checkbox" name="item_skip_for_direct_entry[${idx}]" ${skipChecked} value="1">
                </div>
            </div>
            <div class="plan-item-notes-cell">
                <input type="text" name="item_notes[]" class="form-control form-control-sm rounded-3" placeholder="Optional note" value="${(notes||'').replace(/"/g,'&quot;')}">
            </div>
            <div class="plan-item-required-cell">
                <div class="form-check d-flex justify-content-center mb-0" title="Mandatory item">
                    <input class="form-check-input" type="checkbox" name="item_mandatory[${idx}]" ${mandatory !== false && mandatory != 0 ? 'checked' : ''} value="1">
                </div>
            </div>
            <div class="plan-item-remove-cell">
                <button type="button" class="btn btn-sm plan-item-remove-btn" data-fees-action="remove-plan-item" title="Remove Item">
                    <i class="fas fa-trash-can plan-item-remove-icon"></i>
                </button>
            </div>`;
        // Inject the DOM-built head select safely (avoids innerHTML injection from admin-controlled titles)
        const headCell = row.querySelector('.plan-item-head-container');
        if (headCell) {
            const headSelectEl = buildHeadSelect(`item_fee_head_id[${idx}]`, linkedHeadId);
            headCell.appendChild(headSelectEl);
        }
        // Auto-fill label and amount when a fee head is selected
        const headSel = row.querySelector('.plan-item-head-select');
        const labelInp = row.querySelector('input[name="item_label[]"]');
        const amtInp = row.querySelector('input[name="item_amount[]"]');
        if (headSel) {
            headSel.addEventListener('change', () => {
                const opt = headSel.options[headSel.selectedIndex];
                if (opt && opt.value) {
                    const hLabel = opt.dataset.label || '';
                    const hAmt   = parseFloat(opt.dataset.amount || 0);
                    if (labelInp && (!labelInp.value.trim() || labelInp.value.trim() === (labelInp.dataset.prevHead||''))) {
                        labelInp.value = hLabel;
                    }
                    labelInp.dataset.prevHead = hLabel;
                    if (amtInp && (parseFloat(amtInp.value||0) === 0 || amtInp.dataset.prevHeadAmt === amtInp.value)) {
                        amtInp.value = hAmt.toFixed(2);
                        window.recalcPlanTotal && window.recalcPlanTotal();
                    }
                    amtInp.dataset.prevHeadAmt = amtInp.value;
                } else {
                    // Cleared — remove tracking markers
                    delete labelInp.dataset.prevHead;
                    delete amtInp.dataset.prevHeadAmt;
                }
            });
        }
        return row;
    }

    window.recalcPlanTotal = function() {
        let total = 0;
        document.querySelectorAll('#planItemsContainer .plan-item-amt').forEach(inp => {
            total += parseFloat(inp.value || 0);
        });
        const el = document.getElementById('planTotal');
        if (el) el.textContent = (window.INST_CURRENCY_SYMBOL || 'PKR') + ' ' + total.toLocaleString('en-PK', {minimumFractionDigits:2, maximumFractionDigits:2});
    };

    window.addPlanItem = function(label, amount, notes, mandatory, installmentNo, academicYearNo, skipDirectEntry, feeHeadId) {
        const container = document.getElementById('planItemsContainer');
        if (!container) return;
        container.appendChild(buildPlanItemRow(label, amount, notes, mandatory, installmentNo, academicYearNo, skipDirectEntry, feeHeadId));
        window.recalcPlanTotal();
    };

    window.openPlanModal = function(id) {
        const title = document.getElementById('planModalTitle');
        const form  = document.getElementById('planForm');
        const container = document.getElementById('planItemsContainer');

        if (form) form.reset();
        if (container) container.innerHTML = '';
        document.getElementById('planId').value = 0;
        if (title) title.innerHTML = '<i class="fas fa-layer-group me-2 text-primary"></i>Create Fee Plan';
        _planItemIdx = 0;
        window.recalcPlanTotal();

        const modal = getModal('planModal');
        if (!modal) return;
        fm.planModal = modal;

        if (id) {
            const fd = new FormData();
            fd.append('action', 'get_plan_details');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.status !== 'success') {
                    if (typeof showToast === 'function') showToast(d.message || 'Failed to load plan', 'danger');
                    return;
                }
                const p = d.plan;
                if (title) title.innerHTML = '<i class="fas fa-pen me-2 text-primary"></i>Edit Fee Plan';
                document.getElementById('planId').value    = p.id;
                document.getElementById('planName').value  = p.name || '';
                document.getElementById('planType').value  = p.plan_type || 'custom';
                document.getElementById('planDesc').value  = p.description || '';
                document.getElementById('planClass').value = p.applies_to_class || '';

                const dtSel = document.getElementById('planDeptTech');
                if (dtSel) {
                    const dtVal = (p.department_id || '') + '_' + (p.technology_id || '');
                    let matched = false;
                    for (const opt of dtSel.options) { if (opt.value === dtVal) { dtSel.value = opt.value; matched = true; break; } }
                    if (!matched && p.department_id) dtSel.value = p.department_id + '_';
                    if (!matched && !p.department_id) dtSel.value = '';
                }

                (d.items || []).forEach(item => {
                    window.addPlanItem(
                        item.label,
                        item.amount,
                        item.notes,
                        item.is_mandatory,
                        item.installment_no,
                        item.academic_year_no,
                        item.skip_for_direct_entry,
                        item.fee_head_id
                    );
                });
                modal.show();
            })
            .catch(() => { if (typeof showToast === 'function') showToast('Network error loading plan.', 'danger'); });
            return;
        }

        window.addPlanItem('', 0, '', true, '', '', 0);
        window.addPlanItem('', 0, '', true, '', '', 0);
        modal.show();
    };

    window.reindexPlanItems = function() {
        const rows = document.querySelectorAll('#planItemsContainer .plan-item-row');
        rows.forEach((row, i) => {
            const mand = row.querySelector('input[type="checkbox"][name^="item_mandatory"]');
            if (mand) mand.name = `item_mandatory[${i}]`;
            const skip = row.querySelector('input[type="checkbox"][name^="item_skip_for_direct_entry"]');
            if (skip) skip.name = `item_skip_for_direct_entry[${i}]`;
            const head = row.querySelector('select[name^="item_fee_head_id"]');
            if (head) head.name = `item_fee_head_id[${i}]`;
        });
    };

    window.submitPlanForm = function() {
        const form = document.getElementById('planForm');
        if (!form || !form.checkValidity()) { if (form) form.reportValidity(); return; }

        const items = document.querySelectorAll('#planItemsContainer .plan-item-row');
        if (items.length === 0) {
            if (typeof showToast === 'function') showToast('Please add at least one fee item.', 'warning');
            return;
        }

        window.reindexPlanItems();

        const saveBtn = document.querySelector('#planModal [data-fees-action="submit-plan-form"]') || form.parentElement.querySelector('[data-fees-action="submit-plan-form"]');
        const orig = saveBtn ? saveBtn.innerHTML : '';
        if (saveBtn) { saveBtn.disabled = true; saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...'; }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = orig; }
            if (d.status === 'success') {
                if (fm.planModal) fm.planModal.hide();
                if (typeof showToast === 'function') showToast('Fee plan saved successfully!', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving plan', 'danger');
            }
        })
        .catch(() => {
            if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = orig; }
            if (typeof showToast === 'function') showToast('Network error. Please try again.', 'danger');
        });
    };

    window.deletePlan = function(id) {
        safeConfirm('Delete Fee Plan', 'This will permanently delete the fee plan and all its line items. Continue?', function() {
            const fd = new FormData();
            fd.append('action', 'delete_plan');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast('Fee plan deleted.', 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php?tab=structures');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting plan', 'danger');
                }
            });
        });
    };

    window.saveConcessionPolicy = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message || 'Concession policy saved.', 'success');
                const offcanvasEl = document.getElementById('concessionPolicyOffcanvas');
                if (offcanvasEl && typeof bootstrap !== 'undefined' && bootstrap.Offcanvas) {
                    const oc = bootstrap.Offcanvas.getInstance(offcanvasEl);
                    if (oc) oc.hide();
                }
                if (typeof loadModule === 'function') loadModule('fees.php?tab=structures&subview=concessions');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving concession policy', 'danger');
            }
        })
        .catch(() => {
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            if (typeof showToast === 'function') showToast('Network error. Please try again.', 'danger');
        });
    };

    window.openConcessionModal = function(policy = null) {
        const offcanvasEl = document.getElementById('concessionPolicyOffcanvas');
        if (!offcanvasEl) return;
        const form = document.getElementById('concessionPolicyForm');
        const titleEl = document.getElementById('concessionOffcanvasTitle');
        const submitText = document.getElementById('concessionSubmitBtnText');

        if (form) form.reset();

        if (policy && policy.id) {
            if (titleEl) titleEl.textContent = 'Edit Concession Policy';
            if (submitText) submitText.textContent = 'Update Policy';
            const idInput = document.getElementById('concessionPolicyId');
            const nameInput = document.getElementById('concessionPolicyName');
            const planSelect = document.getElementById('concessionPolicyPlanId');
            const typeSelect = document.getElementById('concessionPolicyType');
            const valInput = document.getElementById('concessionPolicyValue');
            const reasonInput = document.getElementById('concessionPolicyReason');
            const activeCheck = document.getElementById('concessionPolicyActive');

            if (idInput) idInput.value = policy.id;
            if (nameInput) nameInput.value = policy.name || '';
            if (planSelect) planSelect.value = policy.fee_plan_id || '';
            if (typeSelect) typeSelect.value = policy.discount_type || 'percent';
            if (valInput) valInput.value = policy.discount_value || '';
            if (reasonInput) reasonInput.value = policy.reason || '';
            if (activeCheck) activeCheck.checked = (parseInt(policy.is_active, 10) === 1);
        } else {
            if (titleEl) titleEl.textContent = 'Add Concession Policy';
            if (submitText) submitText.textContent = 'Save Policy';
            const idInput = document.getElementById('concessionPolicyId');
            if (idInput) idInput.value = '';
            const activeCheck = document.getElementById('concessionPolicyActive');
            if (activeCheck) activeCheck.checked = true;
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Offcanvas) {
            let oc = bootstrap.Offcanvas.getInstance(offcanvasEl);
            if (!oc) oc = new bootstrap.Offcanvas(offcanvasEl);
            oc.show();
        }
    };

    window.toggleConcessionPolicy = function(policyId, triggerEl) {
        if (!policyId) return;
        const fd = new FormData();
        fd.append('action', 'toggle_concession_policy');
        fd.append('policy_id', policyId);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message || 'Policy status updated.', 'success');
                const row = triggerEl ? triggerEl.closest('.concession-table-row') : document.querySelector(`.concession-table-row[data-policy-id="${policyId}"]`);
                if (row) {
                    const isActive = parseInt(d.is_active, 10) === 1;
                    row.setAttribute('data-status', isActive ? 'active' : 'inactive');
                    const badge = row.querySelector('.concession-status-badge');
                    if (badge) {
                        badge.className = 'badge rounded-pill ' + (isActive ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border') + ' concession-status-badge';
                        badge.innerHTML = `<i class="fas ${isActive ? 'fa-check-circle' : 'fa-pause-circle'} me-1"></i><span>${isActive ? 'Active' : 'Inactive'}</span>`;
                    }
                    if (triggerEl) {
                        const icon = triggerEl.querySelector('i');
                        if (icon) {
                            icon.className = `fas ${isActive ? 'fa-toggle-on text-success' : 'fa-toggle-off text-muted'}`;
                        }
                        triggerEl.title = isActive ? 'Disable Policy' : 'Enable Policy';
                    }
                }
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Failed to toggle policy status.', 'danger');
            }
        })
        .catch(() => {
            if (typeof showToast === 'function') showToast('Network error while toggling policy.', 'danger');
        });
    };

    window.deleteConcessionPolicy = function(policyId, policyName) {
        if (!policyId) return;
        const confirmTitle = 'Delete Concession Policy';
        const confirmMsg = `Are you sure you want to delete the concession policy "${escapeHtml(policyName)}"? This will detach the discount rule from its fee plan.`;

        const doDelete = function() {
            const fd = new FormData();
            fd.append('action', 'delete_concession_policy');
            fd.append('policy_id', policyId);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message || 'Concession policy deleted.', 'success');
                    const row = document.querySelector(`.concession-table-row[data-policy-id="${policyId}"]`);
                    if (row) row.remove();
                    const badge = document.querySelector('#subtab-concessions-btn .count-pill');
                    if (badge) {
                        const remaining = document.querySelectorAll('.concession-table-row').length;
                        badge.textContent = remaining;
                    }
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error deleting concession policy.', 'danger');
                }
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Network error deleting policy.', 'danger');
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm(confirmTitle, confirmMsg, doDelete);
        } else {
            doDelete();
        }
    };

    window.switchStructuresSubview = function(subview) {
        if (!subview) subview = 'plans';
        // Update nav buttons
        document.querySelectorAll('#structuresSubTabs [data-fees-subview]').forEach(btn => {
            if (btn.dataset.feesSubview === subview) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });

        // Hide all subview panels, show active
        document.querySelectorAll('.fees-subview-panel').forEach(panel => {
            panel.classList.add('d-none');
            panel.classList.remove('active');
        });
        const activePanel = document.getElementById('subview-' + subview);
        if (activePanel) {
            activePanel.classList.remove('d-none');
            activePanel.classList.add('active');
        }

        // Update primary action button
        const primaryBtn = document.getElementById('structuresPrimaryBtn');
        const plansToggle = document.getElementById('feePlansLayoutToggle');

        if (primaryBtn) {
            if (subview === 'plans') {
                primaryBtn.dataset.feesAction = 'open-plan-modal';
                primaryBtn.setAttribute('data-tour', 'fees-btn-create-plan');
                primaryBtn.className = 'btn btn-fee-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2';
                primaryBtn.innerHTML = '<i class="fas fa-layer-group"></i><span id="structuresPrimaryBtnText">Create Fee Plan</span>';
                if (plansToggle) plansToggle.classList.remove('d-none');
            } else if (subview === 'concessions') {
                primaryBtn.dataset.feesAction = 'open-concession-modal';
                primaryBtn.removeAttribute('data-tour');
                primaryBtn.className = 'btn btn-success rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 fw-bold';
                primaryBtn.innerHTML = '<i class="fas fa-plus"></i><span id="structuresPrimaryBtnText">Add Policy</span>';
                if (plansToggle) plansToggle.classList.add('d-none');
            } else if (subview === 'catalog') {
                primaryBtn.dataset.feesAction = 'open-structure-modal';
                primaryBtn.removeAttribute('data-tour');
                primaryBtn.className = 'btn btn-fee-outline rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2';
                primaryBtn.innerHTML = '<i class="fas fa-bolt"></i><span id="structuresPrimaryBtnText">Quick Fee Type</span>';
                if (plansToggle) plansToggle.classList.add('d-none');
            }
        }

        if (typeof window.applyStructuresLiveFilter === 'function') {
            window.applyStructuresLiveFilter();
        }
    };

    window.applyStructuresLiveFilter = function() {
        const searchInput = document.getElementById('structuresLiveSearch');
        const statusSelect = document.getElementById('structuresStatusFilter');
        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const status = statusSelect ? statusSelect.value : 'all';

        const activePanel = document.querySelector('.fees-subview-panel.active');
        if (!activePanel) return;

        if (activePanel.id === 'subview-plans') {
            document.querySelectorAll('#plansTableBody .fees-plan-row').forEach(row => {
                const textMatch = !query || (row.dataset.searchText && row.dataset.searchText.includes(query));
                const statusMatch = (status === 'all') || (row.dataset.status === status);
                row.style.display = (textMatch && statusMatch) ? '' : 'none';
            });
            document.querySelectorAll('#plansGridView .fees-plan-grid-col').forEach(col => {
                const title = col.querySelector('.fees-plan-title')?.textContent.toLowerCase() || '';
                const searchText = col.dataset.searchText || '';
                const textMatch = !query || searchText.includes(query) || title.includes(query);
                const statusMatch = (status === 'all') || (col.dataset.status === status);
                col.style.display = (textMatch && statusMatch) ? '' : 'none';
            });
        } else if (activePanel.id === 'subview-concessions') {
            document.querySelectorAll('#concessionsTableBody .concession-table-row').forEach(row => {
                const textMatch = !query || (row.dataset.searchText && row.dataset.searchText.includes(query));
                const statusMatch = (status === 'all') || (row.dataset.status === status);
                row.style.display = (textMatch && statusMatch) ? '' : 'none';
            });
        } else if (activePanel.id === 'subview-catalog') {
            const activeChip = document.querySelector('.btn-category-chip.active');
            const activeCat = activeChip ? activeChip.dataset.filterCat : 'all';

            document.querySelectorAll('#catalogStructuresGrid .fee-structure-catalog-col').forEach(col => {
                const textMatch = !query || (col.dataset.searchText && col.dataset.searchText.includes(query));
                const statusMatch = (status === 'all') || (col.dataset.status === status);
                const catMatch = (activeCat === 'all') || (col.dataset.cat && col.dataset.cat.toUpperCase() === activeCat.toUpperCase());
                col.style.display = (textMatch && statusMatch && catMatch) ? '' : 'none';
            });
        }
    };

    // --- BULK INVOICING ---
    window.showBulkModal = function() {
        const modal = getModal('bulkModal');
        if (modal) {
            fm.bulkModal = modal;
            modal.show();
            const form = document.getElementById('bulkForm');
            if (form) form.reset();
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.innerText = '';
        }
    };

    window.submitBulkGen = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerText : '';
        if (btn) {
            btn.disabled = true;
            btn.innerText = 'Processing... (This may take time)';
        }

        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (fm.bulkModal) fm.bulkModal.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule('fees.php');
                else window.location.reload();
            } else {
                if (btn) {
                    btn.disabled = false;
                    btn.innerText = originalText;
                }
                const msg = document.getElementById('bulkMsg');
                if (msg) {
                    msg.innerHTML = '<span class="text-danger"></span>';
                    msg.querySelector('span').textContent = d.message || 'Error generating invoices';
                }
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerText = originalText;
            }
            console.error(err);
        });
    };

    // --- CREATE SINGLE INVOICE ---
    let searchTimer = null;
    window.filterStudents = function(input) {
        const q = input.value;
        const list = document.getElementById('stdMatchList');
        const dropdown = document.getElementById('stdDropdown');

        if (searchTimer) clearTimeout(searchTimer);
        if (q.length < 1) {
            if (dropdown) dropdown.classList.add('d-none');
            return;
        }

        searchTimer = setTimeout(() => {
            const fd = new FormData();
            fd.append('action', 'search_students');
            fd.append('q', q);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (!list) return;
                list.innerHTML = '';
                if (data.length > 0) {
                    data.forEach(s => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action cursor-pointer';
                        li.addEventListener('click', () => window.selectStudent(s.id, s.name, s.class_name, s.roll_number));
                        const safeName = escapeHtml(s.name);
                        const safeClass = escapeHtml(s.class_name);
                        const safeRoll = escapeHtml(s.roll_number);
                        const safeTech = escapeHtml(s.tech_name || '');

                        li.innerHTML = `<div class="fw-bold text-dark">${safeName}</div>
                                        <div class="text-muted small">Roll #: ${safeRoll} \u2022 ${safeClass} Class ${safeTech ? '\u2022 ' + safeTech : ''}</div>`;
                        list.appendChild(li);
                    });
                    dropdown.classList.remove('d-none');
                } else {
                    dropdown.classList.add('d-none');
                }
            });
        }, 300);
    };

    window.selectStudent = function(id, name, cls, roll) {
        const inp = document.getElementById('stdSearchInput');
        if (inp) inp.value = name + ' (Roll: ' + roll + ')';
        const hiddenInp = document.getElementById('hiddenStudentId');
        if (hiddenInp) hiddenInp.value = id;
        const dd = document.getElementById('stdDropdown');
        if (dd) dd.classList.add('d-none');
    };

    window.showCreateInvoiceModal = function() {
        const modal = getModal('createInvoiceModal');
        if (modal) { fm.createInvModal = modal; modal.show(); }
    };

    window.submitCreateInvoice = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        if (!btn) return;
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';

        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                 if (fm.createInvModal) fm.createInvModal.hide();
                 if (typeof showToast === 'function') showToast(d.message, 'success');
                 if (typeof loadModule === 'function') loadModule('fees.php');
                 else window.location.reload();
            } else {
                 btn.disabled = false;
                 btn.innerHTML = originalText;
                 if (typeof showToast === 'function') showToast(d.message || 'Error creating invoice', 'danger');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            console.error(err);
        });
    };

    window.autoFillInvoice = function(select) {
        const opt = select.options[select.selectedIndex];
        const form = select.closest('form');
        if (opt.value) {
            form.querySelector('input[name="title"]').value = opt.getAttribute('data-title');
            form.querySelector('input[name="amount"]').value = opt.getAttribute('data-amount');
        } else {
            form.querySelector('input[name="title"]').value = '';
            form.querySelector('input[name="amount"]').value = '';
        }
    };

    window.resetFeeDropdown = function(input) {
        const form = input.closest('form');
        const select = form.querySelector('select');
        if (select) select.value = "";
    };

    // --- VOUCHER REF LOOKUP & PAYMENT ---
    window.openVoucherRefModal = function() {
        const modal = getModal('voucherRefModal');
        if (modal) {
            fm.vRefModal = modal;
            document.getElementById('voucherRefInput').value = '';
            document.getElementById('voucherLookupMsg').innerText = '';
            modal.show();
        }
    };

    window.findInvoiceByRef = function(e) {
        e.preventDefault();
        const ref = document.getElementById('voucherRefInput').value.trim();
        const btn = document.getElementById('findVoucherBtn');
        const msg = document.getElementById('voucherLookupMsg');

        btn.disabled = true;
        btn.innerText = 'Searching...';
        msg.innerText = '';

        const fd = new FormData();
        fd.append('action', 'find_invoice_by_ref');
        fd.append('ref', ref);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            btn.disabled = false;
            btn.innerText = 'Find & Collect';
            if (d.status === 'success') {
                if (fm.vRefModal) fm.vRefModal.hide();
                setTimeout(() => {
                    window.openPaymentModal(d.invoice);
                }, 350);
            } else {
                msg.className = 'mt-3 text-center small fw-bold text-danger';
                msg.textContent = d.message;
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerText = 'Find & Collect';
            console.error(err);
        });
    };

    window.selectMethod = function(val, el) {
        document.getElementById('selectedMethod').value = val;
        document.querySelectorAll('.method-card').forEach(c => c.classList.remove('active'));
        el.classList.add('active');
    };

    window.openPaymentModal = function(inv) {
        document.getElementById('payInvId').value = inv.id;
        document.getElementById('payStudentName').innerText = inv.student_name;

        const meta = document.getElementById('payStudentMeta');
        if (meta) meta.innerText = (inv.class_name || 'N/A') + ' Class | Roll #' + (inv.roll_no || 'N/A');

        const ref = document.getElementById('payInvRef');
        if (ref) {
            let refText = '#' + inv.id;
            if (inv.consumer_number) refText += ' (' + inv.consumer_number + ')';
            ref.innerText = refText;
        }

        const total = parseFloat(inv.total_amount || 0);
        const paidAm = parseFloat(inv.paid_amount || 0);
        const pending = Math.max(0, total - paidAm);

        const outEl = document.getElementById('payOutstanding');
        if (outEl) outEl.innerText = (window.INST_CURRENCY_SYMBOL || 'PKR') + ' ' + pending.toFixed(2);

        const payInp = document.getElementById('payAmount');
        if (payInp) payInp.value = pending.toFixed(2);

        const paidEl = document.getElementById('payAlreadyPaid');
        if (paidEl) paidEl.innerText = (window.INST_CURRENCY_SYMBOL || 'PKR') + ' ' + paidAm.toFixed(2);

        const modal = getModal('payModal');
        if (modal) {
            fm.payModal = modal;
            modal.show();
        }
    };

    window.submitPayment = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Recording...';
        }
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                if (fm.payModal) fm.payModal.hide();
                if (typeof showToast === 'function') showToast(d.message || 'Payment recorded successfully', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php');
                else window.location.reload();
            } else {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
                if (typeof showToast === 'function') showToast(d.message || 'Error recording payment', 'danger');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            console.error(err);
        });
    };

    // --- SPLIT INVOICE ---
    let currentSplitTotal = 0;
    let currentInvoiceDueDate = '';

    window.splitInvoice = function(id, total, originalDueDate) {
        safeConfirm('Split Invoice', 'Are you sure you want to split this invoice? You will be able to set custom due dates.', function() {
            document.getElementById('splitInvId').value = id;
            currentSplitTotal = total;
            currentInvoiceDueDate = originalDueDate || new Date().toISOString().split('T')[0];

            document.getElementById('splitTotalDisplay').innerText = total.toLocaleString();
            document.getElementById('splitParts').value = 2;
            window.updateSplitPreview();

            const modal = getModal('splitModal');
            if (modal) modal.show();
        });
    };

    window.updateSplitPreview = function() {
        const partsEl = document.getElementById('splitParts');
        if (!partsEl) return;
        const parts = parseInt(partsEl.value);
        const container = document.getElementById('datesContainer');
        if (!container) return;
        container.innerHTML = '';

        const baseAmount = Math.round((currentSplitTotal / parts) * 100) / 100;
        const remainder = Math.round((currentSplitTotal - (baseAmount * parts)) * 100) / 100;
        let baseDateObj = new Date(currentInvoiceDueDate || new Date());

        for (let i = 1; i <= parts; i++) {
            let amount = baseAmount;
            if (i === 1) amount += remainder;

            let rowDate = new Date(baseDateObj);
            if (i > 1) {
                rowDate.setMonth(baseDateObj.getMonth() + (i - 1));
            }
            let dateStr = rowDate.toISOString().split('T')[0];

            const row = document.createElement('div');
            row.className = 'd-flex align-items-center gap-2 mb-2';
            row.innerHTML = `
                <div class="badge bg-white text-secondary border fees-date-number">#${i}</div>
                <div class="flex-grow-1">
                    <input type="date" name="due_dates[]" class="form-control form-control-sm fw-bold text-dark" value="${dateStr}" required>
                </div>
                <div class="fw-bold text-dark small fees-date-amount">
                    ${amount.toLocaleString()}
                </div>
            `;
            container.appendChild(row);
        }
    };

    window.submitSplit = function(e) {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
        }

        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: formData })
        .then(parseFeeResponse)
        .then(data => {
            if (data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status === 'success') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('splitModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                setTimeout(() => {
                    if (typeof loadModule === 'function') loadModule('fees.php');
                    else window.location.reload();
                }, 500);
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'Error splitting invoice', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        })
        .catch(err => {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    };

    // --- DISCOUNT & LATE FEES ---
    window.openDiscountModal = function(id) {
        document.getElementById('discInvId').value = id;
        const modal = getModal('discountModal');
        if (modal) modal.show();
    };

    window.submitDiscount = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('discountModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast('Discount applied successfully', 'success');
                if (typeof loadModule === 'function') loadModule('fees.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error applying discount', 'danger');
                if (btn) btn.disabled = false;
            }
        });
    };

    window.openScannerModal = function() {
        const modal = getModal('scannerModal');
        if (!modal) return;
        modal.show();

        const scanLoading = document.getElementById('scanLoading');
        const scanResult = document.getElementById('scanResult');
        const scanZero = document.getElementById('scanZero');

        if (scanLoading) scanLoading.classList.remove('d-none');
        if (scanResult) scanResult.classList.add('d-none');
        if (scanZero) scanZero.classList.add('d-none');

        const fd = new FormData();
        fd.append('action', 'scan_late_fees');
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (scanLoading) scanLoading.classList.add('d-none');
            if (d.count > 0) {
                const lateCount = document.getElementById('lateCount');
                const lateVol = document.getElementById('lateVol');
                if (lateCount) lateCount.innerText = d.count;
                if (lateVol) lateVol.innerText = parseFloat(d.pending_vol).toLocaleString();
                if (scanResult) scanResult.classList.remove('d-none');
            } else {
                if (scanZero) scanZero.classList.remove('d-none');
            }
        });
    };

    window.submitLateFee = function(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerText : '';

        safeConfirm('Apply Late Fees', 'Are you sure you want to apply penalties to all overdue invoices?', function() {
            if (btn) {
                btn.disabled = true;
                btn.innerText = 'Applying...';
            }

            const fd = new FormData(e.target);
            fd.set('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('scannerModal'));
                    if (modal) modal.hide();
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule('fees.php');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error applying late fees', 'danger');
                    if (btn) {
                        btn.disabled = false;
                        btn.innerText = originalText;
                    }
                }
            })
            .catch(err => {
                console.error(err);
                if (btn) {
                    btn.disabled = false;
                    btn.innerText = originalText;
                }
            });
        });
    };

    // --- STUDENT LEDGER & PRINTING ---
    window.openLedger = function(studentId) {
        const modal = getModal('ledgerModal');
        if (modal) modal.show();

        const body = document.getElementById('ledgerTableBody');
        if (body) body.innerHTML = '<tr><td colspan="6" class="text-center py-5"><div class="spinner-border spinner-border-sm text-primary"></div><p class="small text-muted mt-2">Generating account statement...</p></td></tr>';

        const fd = new FormData();
        fd.append('action', 'get_student_ledger');
        fd.append('student_id', studentId);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                const nameEl = document.getElementById('ledgerStudentName');
                if (nameEl) nameEl.innerText = d.student.name;
                const metaEl = document.getElementById('ledgerStudentMeta');
                if (metaEl) metaEl.innerText = `${d.student.class_name} Class` + (d.student.section ? ` (${d.student.section})` : '') + ` | Roll No: ${d.student.roll_no}`;

                const cur = window.INST_CURRENCY_CODE || 'PKR';
                const billedEl = document.getElementById('lgTotalBilled');
                if (billedEl) billedEl.innerText = cur + ' ' + parseFloat(d.summary.total_billed).toLocaleString();
                const paidEl = document.getElementById('lgTotalPaid');
                if (paidEl) paidEl.innerText = cur + ' ' + parseFloat(d.summary.total_paid).toLocaleString();
                const balEl = document.getElementById('lgBalance');
                if (balEl) balEl.innerText = cur + ' ' + parseFloat(d.summary.balance).toLocaleString();

                if (body) {
                    body.innerHTML = '';
                    if (!d.history || d.history.length === 0) {
                        body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted small">No invoice history found.</td></tr>';
                    } else {
                        d.history.forEach(row => {
                            const date = new Date(row.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                            const safeTitle = escapeHtml(row.title || '');
                            let statusBadge = `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger px-3 fees-status-small">Unpaid</span>`;
                            if (row.status === 'paid') statusBadge = `<span class="badge rounded-pill bg-success bg-opacity-10 text-success px-3 fees-status-small">Paid</span>`;
                            if (row.status === 'partial') statusBadge = `<span class="badge rounded-pill bg-warning bg-opacity-10 text-warning px-3 fees-status-small">Partial</span>`;

                            const tr = document.createElement('tr');
                            tr.className = "border-bottom-0";
                            tr.innerHTML = `
                                <td class="small py-3 ps-3 text-muted">${date}</td>
                                <td><div class="fw-bold text-dark small">${safeTitle}</div></td>
                                <td class="small fw-bold text-end text-dark">${cur} ${parseFloat(row.total_amount).toLocaleString()}</td>
                                <td class="small text-muted text-end">${cur} ${parseFloat(row.discount_amount || 0).toLocaleString()}</td>
                                <td class="small text-success fw-bold text-end">${cur} ${parseFloat(row.paid_amount).toLocaleString()}</td>
                                <td class="text-center">${statusBadge}</td>
                            `;
                            body.appendChild(tr);
                        });
                    }
                }
            } else {
                if (typeof showToast === 'function') showToast(d.message, 'danger');
            }
        });
    };

    window.voidPayment = function(payId, amount) {
        safeConfirm('Void Payment', `Are you sure you want to void this payment of ${amount}? This will increase the invoice balance and revert its status.`, function() {
            const fd = new FormData();
            fd.append('action', 'void_payment');
            fd.append('payment_id', payId);
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    const modalEl = document.getElementById('ledgerModal');
                    if (modalEl) {
                        const modal = bootstrap.Modal.getInstance(modalEl);
                        if (modal) modal.hide();
                    }
                    if (typeof loadModule === 'function') loadModule('fees.php');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(d.message, 'danger');
                }
            });
        });
    };

    window.printLedger = function() {
        const escapeHtml = (unsafe) => {
            return String(unsafe || '').replace(/[&<"'>]/g, function (m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        };

        const student = escapeHtml(document.getElementById('ledgerStudentName')?.innerText || 'Student');
        const meta = escapeHtml(document.getElementById('ledgerStudentMeta')?.innerText || 'Student Financial Ledger');
        const totalBilled = escapeHtml(document.getElementById('lgTotalBilled')?.innerText || 'PKR 0');
        const totalPaid = escapeHtml(document.getElementById('lgTotalPaid')?.innerText || 'PKR 0');
        const balance = escapeHtml(document.getElementById('lgBalance')?.innerText || 'PKR 0');

        const win = window.open('', '_blank');
        if (!win) {
            if (typeof showToast === 'function') showToast('Popup blocked! Please allow popups for this site.', 'warning');
            return;
        }

        const invoicesTable = document.getElementById('ledgerTable')?.cloneNode(true);
        const paymentsTable = document.getElementById('ledgerPaymentTable')?.cloneNode(true);

        if (invoicesTable) {
            invoicesTable.querySelectorAll('.no-print, button, .btn-link').forEach(el => el.remove());
        }
        if (paymentsTable) {
            paymentsTable.querySelectorAll('.no-print, button, .btn-link').forEach(el => el.remove());
        }

        const instName = escapeHtml(window.institutionName || 'ScholarAIMS');
        const instAddr = escapeHtml(window.institutionAddress || 'Official Student Statement');
        const logoUrl = window.institutionLogo ? (window.institutionLogo.startsWith('http') ? window.institutionLogo : (window.location.origin + '/' + window.institutionLogo.replace(/^\.\.\//, ''))) : '';
        const instLogo = logoUrl ? `<img src="${escapeHtml(logoUrl)}" class="inst-logo" alt="">` : `<div class="inst-brand-text">${instName}</div>`;
        const cspNonce = document.querySelector('script[nonce]')?.nonce || document.querySelector('style[nonce]')?.nonce || '';

        const htmlPayload = `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Account Statement - ${student}</title>
    <style nonce="${cspNonce}">
        @page { size: A4 portrait; margin: 12mm 15mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; color: #1e293b; background: #eef2f7; padding: 42px 24px; font-size: 13px; line-height: 1.5; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .preview-actions { max-width: 960px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
        .preview-actions button { min-height: 38px; padding: 8px 16px; border: 1px solid #cbd5e1; border-radius: 9px; background: #fff; color: #334155; font: inherit; font-weight: 700; cursor: pointer; }
        .preview-actions .primary { border-color: #2563eb; background: #2563eb; color: #fff; }
        .statement-wrap { max-width: 960px; margin: 0 auto; padding: 42px 48px 32px; border: 1px solid #dbe3ee; border-radius: 8px; background: #fff; box-shadow: 0 18px 45px rgba(15, 23, 42, 0.12); }
        .header-section { display: flex; justify-content: space-between; align-items: flex-start; gap: 32px; border-bottom: 3px solid #172554; padding-bottom: 24px; margin-bottom: 0; }
        .doc-heading { text-align: right; }
        .doc-kicker { margin-bottom: 5px; color: #64748b; font-size: 10px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
        .doc-title { font-size: 27px; font-weight: 750; color: #0f172a; letter-spacing: -0.7px; margin-bottom: 4px; }
        .doc-subtitle { color: #64748b; font-size: 12px; }
        .inst-info-box { display: flex; align-items: center; gap: 12px; max-width: 420px; text-align: left; }
        .inst-brand-text { font-size: 17px; font-weight: 750; color: #0f172a; line-height: 1.25; }
        .inst-logo { max-height: 52px; max-width: 150px; object-fit: contain; }
        .inst-addr { font-size: 11px; color: #64748b; margin-top: 3px; }
        .info-grid { display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: 20px 0; margin-bottom: 0; border-bottom: 1px solid #e2e8f0; width: 100%; }
        .info-card { min-width: 0; }
        .info-card.statement-meta { flex: 0 0 auto; text-align: right; }
        .info-label { font-size: 10px; text-transform: uppercase; font-weight: 700; color: #64748b; letter-spacing: 0.7px; margin-bottom: 4px; }
        .info-value { font-size: 16px; font-weight: 750; color: #0f172a; }
        .info-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .summary-box { display: flex; margin: 24px 0 30px; width: 100%; border: 1px solid #dbe3ee; border-radius: 12px; background: #f8fafc; overflow: hidden; }
        .summary-card { flex: 1; padding: 17px 20px; border-right: 1px solid #dbe3ee; }
        .summary-card:last-child { border-right: 0; }
        .summary-card .s-label { font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 4px; }
        .summary-card .s-val { font-size: 20px; font-weight: 750; color: #0f172a; }
        .summary-card.paid .s-val { color: #047857; }
        .summary-card.balance .s-val { color: #b91c1c; }
        .section-title { display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 750; color: #0f172a; margin-top: 26px; margin-bottom: 9px; }
        .section-title::after { content: ''; height: 1px; flex: 1; background: #e2e8f0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 12px; }
        th { background: #f8fafc !important; color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 9.5px; letter-spacing: 0.6px; padding: 10px 12px; border-top: 1px solid #dbe3ee; border-bottom: 1px solid #dbe3ee; text-align: left; }
        td { padding: 11px 12px; border-bottom: 1px solid #e8edf4; color: #334155; vertical-align: middle; }
        .text-end, th.text-end, td.text-end { text-align: right !important; }
        .text-center, th.text-center, td.text-center { text-align: center !important; }
        .text-muted { color: #64748b; }
        .fw-bold { font-weight: 700; }
        .badge, .inv-status, [class*="bg-danger"], [class*="bg-success"], [class*="bg-warning"], [class*="bg-light"] { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge.text-danger, [class*="bg-danger"], [class*="status-unpaid"] { background: #fee2e2 !important; color: #b91c1c !important; }
        .badge.text-success, [class*="bg-success"], [class*="status-paid"] { background: #dcfce7 !important; color: #15803d !important; }
        .badge.text-warning, [class*="bg-warning"], [class*="status-partial"] { background: #fef3c7 !important; color: #b45309 !important; }
        .text-success { color: #047857 !important; }
        .border { border: 1px solid #cbd5e1; }
        .empty-records-text { color: #64748b; font-style: italic; margin: 8px 0; }
        .footer-note { display: flex; justify-content: space-between; gap: 24px; font-size: 10.5px; color: #94a3b8; margin-top: 34px; border-top: 1px solid #e2e8f0; padding-top: 15px; line-height: 1.5; }
        .footer-note strong { color: #64748b; }
        @media (max-width: 700px) { body { padding: 0; } .preview-actions { padding: 10px; margin: 0; } .statement-wrap { padding: 24px 18px; border-right: 0; border-left: 0; border-radius: 0; } .header-section, .info-grid, .summary-box, .footer-note { flex-direction: column; } .doc-heading, .info-card.statement-meta { text-align: left; } .inst-info-box { max-width: none; } .info-card, .summary-card { width: 100%; } .summary-card { border-right: 0; border-bottom: 1px solid #dbe3ee; } .summary-card:last-child { border-bottom: 0; } }
        @media print { body { padding: 0; background: #fff; } .no-print { display: none !important; } .statement-wrap { max-width: none; padding: 0; border: 0; border-radius: 0; box-shadow: none; } }
    </style>
</head>
<body>
    <div class="preview-actions no-print">
        <button type="button" id="previewCloseBtn">Close preview</button>
        <button type="button" class="primary" id="previewPrintBtn">Print statement</button>
    </div>
    <div class="statement-wrap">
        <div class="header-section">
            <div class="inst-info-box">
                ${instLogo}
                <div><div class="inst-brand-text">${instName}</div><div class="inst-addr">${instAddr}</div></div>
            </div>
            <div class="doc-heading">
                <div class="doc-kicker">Official financial record</div>
                <h1 class="doc-title">Account Statement</h1>
                <p class="doc-subtitle">Issued ${new Date().toLocaleDateString('en-US', { dateStyle: 'long' })}</p>
            </div>
        </div>

        <div class="info-grid">
            <div class="info-card">
                <div class="info-label">Statement for</div>
                <div class="info-value">${student}</div>
                <div class="info-sub">${meta}</div>
            </div>
            <div class="info-card statement-meta">
                <div class="info-label">Statement period</div>
                <div class="info-value">All transactions</div>
                <div class="info-sub">Currency: ${escapeHtml(window.INST_CURRENCY_CODE || 'PKR')}</div>
            </div>
        </div>

        <div class="summary-box">
            <div class="summary-card billed">
                <div class="s-label">Total billed</div>
                <div class="s-val">${totalBilled}</div>
            </div>
            <div class="summary-card paid">
                <div class="s-label">Payments received</div>
                <div class="s-val">${totalPaid}</div>
            </div>
            <div class="summary-card balance">
                <div class="s-label">Amount outstanding</div>
                <div class="s-val">${balance}</div>
            </div>
        </div>

        <div class="section-title">Invoice history</div>
        ${invoicesTable ? invoicesTable.outerHTML : '<p class="empty-records-text">No invoices recorded.</p>'}

        <div class="section-title">Payment activity</div>
        ${paymentsTable ? paymentsTable.outerHTML : '<p class="empty-records-text">No payment records found.</p>'}

        <div class="footer-note">
            <span>This computer-generated statement is valid without a physical signature.</span>
            <span><strong>ScholarAIMS Finance</strong><br>Generated ${new Date().toLocaleString()}</span>
        </div>
    </div>
    <script nonce="${cspNonce}">
        document.getElementById('previewCloseBtn')?.addEventListener('click', function() { window.close(); });
        document.getElementById('previewPrintBtn')?.addEventListener('click', function() { window.print(); });
        document.querySelector('.inst-logo')?.addEventListener('error', function() { this.style.display = 'none'; });
    </script>
</body>
</html>`;

        win.document.open();
        win.document.write(htmlPayload);
        win.document.close();

        try {
            win.document.getElementById('previewCloseBtn')?.addEventListener('click', () => win.close());
            win.document.getElementById('previewPrintBtn')?.addEventListener('click', () => win.print());
            win.document.querySelector('.inst-logo')?.addEventListener('error', function() { this.style.display = 'none'; });
        } catch (e) {}

        setTimeout(() => {
            win.focus();
            win.print();
        }, 300);
    };

    // --- DELEGATED EVENT LISTENERS ---
    if (!window.feesDelegatedEventsBound) {
        window.feesDelegatedEventsBound = true;

        document.addEventListener('show.bs.collapse', function(e) {
            if (e.target && e.target.classList.contains('fees-card-collapse')) {
                const btn = e.target.closest('.fees-plan-card')?.querySelector('.fees-card-collapse-toggle');
                if (btn) {
                    btn.querySelector('.show-label')?.classList.add('d-none');
                    btn.querySelector('.hide-label')?.classList.remove('d-none');
                }
            }
        });
        document.addEventListener('hide.bs.collapse', function(e) {
            if (e.target && e.target.classList.contains('fees-card-collapse')) {
                const btn = e.target.closest('.fees-plan-card')?.querySelector('.fees-card-collapse-toggle');
                if (btn) {
                    btn.querySelector('.show-label')?.classList.remove('d-none');
                    btn.querySelector('.hide-label')?.classList.add('d-none');
                }
            }
        });

        document.addEventListener('click', function(e) {
            const subviewBtn = e.target.closest('[data-fees-subview]');
            if (subviewBtn) {
                const sub = subviewBtn.dataset.feesSubview;
                if (typeof window.switchStructuresSubview === 'function') {
                    window.switchStructuresSubview(sub);
                }
            }

            const catChip = e.target.closest('.btn-category-chip');
            if (catChip) {
                document.querySelectorAll('.btn-category-chip').forEach(c => c.classList.remove('active'));
                catChip.classList.add('active');
                if (typeof window.applyStructuresLiveFilter === 'function') {
                    window.applyStructuresLiveFilter();
                }
            }

            const planViewBtn = e.target.closest('[data-plans-view]');
            if (planViewBtn) {
                document.querySelectorAll('[data-plans-view]').forEach(b => b.classList.remove('active'));
                planViewBtn.classList.add('active');
                const view = planViewBtn.dataset.plansView;
                const tableWrap = document.getElementById('plansTableView');
                const gridWrap = document.getElementById('plansGridView');
                if (view === 'grid') {
                    tableWrap?.classList.add('d-none');
                    gridWrap?.classList.remove('d-none');
                } else {
                    gridWrap?.classList.add('d-none');
                    tableWrap?.classList.remove('d-none');
                }
            }

            const el = e.target.closest('[data-fees-action]');
            if (!el) return;

            const action = el.dataset.feesAction;
            if (action === 'load-module') {
                if (typeof loadModule === 'function') loadModule(el.dataset.module || 'fees.php');
                else window.location.href = el.dataset.module || 'fees.php';
            }
            if (action === 'open-plan-modal') window.openPlanModal(el.dataset.id || null);
            if (action === 'open-structure-modal') window.openStructureModal();
            if (action === 'open-clone-modal') window.openCloneModal(el.dataset.id, el.dataset.name || '');
            if (action === 'delete-plan') window.deletePlan(el.dataset.id);
            if (action === 'open-concession-modal') window.openConcessionModal();
            if (action === 'edit-concession-policy') {
                try {
                    window.openConcessionModal(JSON.parse(el.dataset.policy || '{}'));
                } catch(err) {
                    if (typeof showToast === 'function') showToast('Failed to load concession details.', 'danger');
                }
            }
            if (action === 'toggle-concession-policy') window.toggleConcessionPolicy(el.dataset.id, el);
            if (action === 'delete-concession-policy') window.deleteConcessionPolicy(el.dataset.id, el.dataset.name || '');
            if (action === 'toggle-plan-breakdown') {
                const targetSelector = el.dataset.target;
                if (targetSelector) {
                    const row = document.querySelector(targetSelector);
                    if (row) {
                        row.classList.toggle('d-none');
                        const icon = el.querySelector('.toggle-icon');
                        if (icon) {
                            icon.classList.toggle('fa-chevron-down');
                            icon.classList.toggle('fa-chevron-up');
                        }
                    }
                }
            }
            if (action === 'open-edit-structure-modal') {
                try {
                    window.openEditStructureModal(JSON.parse(el.dataset.structure || '{}'));
                } catch (err) {
                    if (typeof showToast === 'function') showToast('Unable to load fee type details.', 'danger');
                }
            }
            if (action === 'delete-structure') window.deleteStructure(el.dataset.id);
            if (action === 'open-expense-modal') window.openExpenseModal();
            if (action === 'delete-expense') window.deleteExpense(el.dataset.id);
            if (action === 'open-vendor-modal') window.openVendorModal();
            if (action === 'edit-vendor') {
                try {
                    window.openVendorModal(JSON.parse(el.dataset.vendor || '{}'));
                } catch(err) {
                    if (typeof showToast === 'function') showToast('Failed to load vendor details.', 'danger');
                }
            }
            if (action === 'delete-vendor') window.deleteVendor(el.dataset.id, el.dataset.name || '');
            if (action === 'view-bill-details') window.viewBillDetails(el.dataset.id);
            if (action === 'post-expense-voucher') window.postExpenseVoucher(el.dataset.id);
            if (action === 'quick-approve-expense') window.updateExpenseStatus(el.dataset.id, 'approved');
            if (action === 'quick-pay-expense') window.updateExpenseStatus(el.dataset.id, 'paid');
            if (action === 'quick-reject-expense') window.updateExpenseStatus(el.dataset.id, 'rejected');
            if (action === 'quick-post-voucher') window.postExpenseVoucher(el.dataset.id);
            if (action === 'remove-expense-item') {
                el.closest('.expense-item-row')?.remove();
                if (typeof window.recalcExpenseLineItems === 'function') window.recalcExpenseLineItems();
            }
            if (action === 'submit-plan-form') window.submitPlanForm();
            if (action === 'add-plan-item') window.addPlanItem();
            if (action === 'submit-structure-manual') window.submitStructureManual();
            if (action === 'submit-edit-structure') window.submitEditStructure();
            if (action === 'select-method') window.selectMethod(el.dataset.method || 'cash', el);
            if (action === 'print-ledger') window.printLedger();
            if (action === 'void-payment') window.voidPayment(el.dataset.id, parseFloat(el.dataset.amount || 0));
            if (action === 'remove-plan-item') {
                el.closest('.plan-item-row')?.remove();
                if (typeof window.recalcPlanTotal === 'function') window.recalcPlanTotal();
                if (typeof window.reindexPlanItems === 'function') window.reindexPlanItems();
            }
        });

        document.addEventListener('click', function(e) {
            if (e.target.closest('#btnAddExpenseLineItem')) {
                if (typeof window.addExpenseLineItem === 'function') window.addExpenseLineItem();
            }
            if (e.target.closest('#btnClearLineItems')) {
                if (typeof window.clearExpenseLineItems === 'function') window.clearExpenseLineItems();
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-fees-submit]');
            if (!form) return;
            e.stopImmediatePropagation();

            if (form.dataset.feesSubmit === 'record-expense') window.recordExpense(e);
            if (form.dataset.feesSubmit === 'save-vendor') window.saveVendor(e);
            if (form.dataset.feesSubmit === 'save-settings') window.saveSettings(e);
            if (form.dataset.feesSubmit === 'import-historical-data') window.importHistoricalData(e);
            if (form.dataset.feesSubmit === 'submit-payment') window.submitPayment(e);
            if (form.dataset.feesSubmit === 'submit-bulk-gen') window.submitBulkGen(e);
            if (form.dataset.feesSubmit === 'submit-create-invoice') window.submitCreateInvoice(e);
            if (form.dataset.feesSubmit === 'find-invoice-by-ref') window.findInvoiceByRef(e);
            if (form.dataset.feesSubmit === 'submit-clone-plan') window.submitClonePlan(e);
            if (form.dataset.feesSubmit === 'save-concession-policy') window.saveConcessionPolicy(e);
            if (form.dataset.feesSubmit === 'submit-split') window.submitSplit(e);
            if (form.dataset.feesSubmit === 'submit-discount') window.submitDiscount(e);
            if (form.dataset.feesSubmit === 'submit-late-fee') window.submitLateFee(e);
            if (form.dataset.feesSubmit === 'upload-bank-scroll' || form.id === 'bankScrollUploadForm') window.submitBankScrollUpload(e);
        });

        document.addEventListener('change', function(e) {
            if (e.target.matches('#lateFeeType')) window.toggleLateFeeUnit();
            if (e.target.matches('#feeTypeSelect')) window.autoFillInvoice(e.target);
            if (e.target.matches('#splitParts')) window.updateSplitPreview();
            if (e.target.matches('#structuresStatusFilter')) window.applyStructuresLiveFilter();
        });

        document.addEventListener('input', function(e) {
            if (e.target.matches('#planItemsContainer .plan-item-amt') && typeof window.recalcPlanTotal === 'function') window.recalcPlanTotal();
            if (e.target.matches('[data-fees-input="reset-fee-dropdown"]')) window.resetFeeDropdown(e.target);
            if (e.target.matches('#stdSearchInput')) window.filterStudents(e.target);
            if (e.target.matches('#structuresLiveSearch')) window.applyStructuresLiveFilter();
        });

        document.addEventListener('keydown', function(e) {
            if (!e.target.matches('#stdSearchInput') || e.key !== 'Enter') return;
            e.preventDefault();
            window.filterStudents(e.target);
        });
    }

    // ==========================================
    // BANK SCROLL RECONCILIATION CLIENT MODULE
    // ==========================================
    let activeBatchId = null;
    let currentBatchRows = [];
    let currentFilter = '';

    function getBadgeHtml(status) {
        switch (status) {
            case 'matched':
                return '<span class="badge badge-scroll-matched rounded-pill px-3 py-1"><i class="fas fa-check-circle me-1"></i>Matched</span>';
            case 'partial':
                return '<span class="badge badge-scroll-partial rounded-pill px-3 py-1"><i class="fas fa-adjust me-1"></i>Partial</span>';
            case 'duplicate':
                return '<span class="badge badge-scroll-duplicate rounded-pill px-3 py-1"><i class="fas fa-copy me-1"></i>Duplicate</span>';
            case 'unmatched':
                return '<span class="badge badge-scroll-unmatched rounded-pill px-3 py-1"><i class="fas fa-question-circle me-1"></i>Unmatched</span>';
            case 'invalid':
                return '<span class="badge badge-scroll-invalid rounded-pill px-3 py-1"><i class="fas fa-exclamation-triangle me-1"></i>Invalid</span>';
            case 'posted':
                return '<span class="badge badge-scroll-posted rounded-pill px-3 py-1"><i class="fas fa-check-double me-1"></i>Posted</span>';
            default:
                return `<span class="badge bg-light text-dark rounded-pill px-3 py-1">${escapeHtml(status)}</span>`;
        }
    }

    let isScrollBatchesLoading = false;
    window.loadScrollBatches = function() {
        const tbody = document.getElementById('bankScrollBatchesTbody');
        if (!tbody || isScrollBatchesLoading) return;
        isScrollBatchesLoading = true;
        tbody.innerHTML = '<tr><td colspan="11" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading statement batches...</td></tr>';

        const fd = new FormData();
        fd.append('action', 'get_bank_scroll_batches');
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (res.new_csrf) window.updateCsrfState(res.new_csrf);
                if (res.status !== 'success') {
                    tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Failed to load batches')}</td></tr>`;
                    return;
                }

                const batches = res.data?.batches || [];
                let totalScanned = 0;
                let totalPosted = 0;
                let totalExceptions = 0;

                batches.forEach(b => {
                    totalScanned += parseInt(b.total_rows || 0, 10);
                    totalPosted += parseInt(b.posted_rows || 0, 10);
                    totalExceptions += parseInt(b.exception_rows || 0, 10);
                });

                const statBatchesEl = document.getElementById('scrollStatBatches');
                const statTotalRowsEl = document.getElementById('scrollStatTotalRows');
                const statPostedEl = document.getElementById('scrollStatPosted');
                const statExceptionsEl = document.getElementById('scrollStatExceptions');

                if (statBatchesEl) statBatchesEl.textContent = batches.length;
                if (statTotalRowsEl) statTotalRowsEl.textContent = totalScanned.toLocaleString();
                if (statPostedEl) statPostedEl.textContent = totalPosted.toLocaleString();
                if (statExceptionsEl) statExceptionsEl.textContent = totalExceptions.toLocaleString();

                const countBadge = document.getElementById('batchCountBadge');
                if (countBadge) countBadge.textContent = `${batches.length} batch${batches.length === 1 ? '' : 'es'}`;

                if (batches.length === 0) {
                    tbody.innerHTML = `<tr>
                        <td colspan="11" class="text-center py-5">
                            <div class="py-4">
                                <div class="mb-3">
                                    <span class="p-3 rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center shadow-2xs" style="width: 56px; height: 56px;">
                                        <i class="fas fa-university fa-2x"></i>
                                    </span>
                                </div>
                                <h5 class="fw-bold text-dark mb-1">No Bank Scrolls Uploaded Yet</h5>
                                <p class="text-muted small mb-3">Upload your bank statement CSV file to automatically reconcile challan payments against student records.</p>
                                <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#uploadBankScrollModal">
                                    <i class="fas fa-cloud-upload-alt me-1.5"></i>Upload Bank Scroll (CSV)
                                </button>
                            </div>
                        </td>
                    </tr>`;
                    return;
                }

                let html = '';
                batches.forEach(b => {
                    const totalRows = parseInt(b.total_rows || 0, 10);
                    const matchedRows = parseInt(b.matched_rows || 0, 10);
                    const excRows = parseInt(b.exception_rows || 0, 10);
                    const postedRows = parseInt(b.posted_rows || 0, 10);

                    let statusBadge = '';
                    if (b.status === 'posted') {
                        statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-check-double me-1"></i>Posted</span>';
                    } else if (b.status === 'reviewed') {
                        statusBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-tasks me-1"></i>Reviewed</span>';
                    } else {
                        statusBadge = '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-clock me-1"></i>Uploaded</span>';
                    }

                    const excBadge = excRows > 0
                        ? `<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1 fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>${excRows}</span>`
                        : `<span class="text-muted small fw-semibold">0</span>`;

                    const postBadge = postedRows > 0
                        ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-bold"><i class="fas fa-check me-1"></i>${postedRows}</span>`
                        : `<span class="text-muted small fw-semibold">0</span>`;

                    const matchedBadge = matchedRows > 0
                        ? `<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-bold"><i class="fas fa-check-circle me-1"></i>${matchedRows}</span>`
                        : `<span class="text-muted small fw-semibold">0</span>`;

                    html += `<tr class="bank-batch-row" data-batch-status="${escapeHtml(b.status || '')}" data-search-text="${escapeHtml(b.bank_name || '')} ${escapeHtml(b.original_filename || '')} #${b.id}">
                        <td class="ps-4">
                            <span class="badge bg-light text-primary border font-monospace px-2.5 py-1.5 fw-bold">#${b.id}</span>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2.5">
                                <div class="bank-avatar-sm rounded-circle d-flex align-items-center justify-content-center bg-primary-subtle text-primary flex-shrink-0">
                                    <i class="fas fa-university"></i>
                                </div>
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark d-block mb-0 bank-entity-title">${escapeHtml(b.bank_name || 'Bank Statement')}</span>
                                    <span class="text-muted font-monospace small" style="font-size: 0.75rem;">Batch Ref #${b.id}</span>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="text-secondary small fw-semibold d-inline-flex align-items-center gap-1.5">
                                <i class="far fa-calendar-alt opacity-75 text-primary"></i>${escapeHtml(b.statement_date || 'N/A')}
                            </span>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-file-csv text-success fa-lg flex-shrink-0"></i>
                                <span class="fw-semibold text-truncate bank-scroll-filename-cell text-dark" title="${escapeHtml(b.original_filename)}">${escapeHtml(b.original_filename)}</span>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-secondary-subtle text-secondary rounded-pill px-2.5 py-1 fw-bold font-monospace">${totalRows}</span>
                        </td>
                        <td class="text-center">${matchedBadge}</td>
                        <td class="text-center">${excBadge}</td>
                        <td class="text-center">${postBadge}</td>
                        <td>${statusBadge}</td>
                        <td>
                            <div class="d-flex flex-column">
                                <span class="small fw-semibold text-dark">${escapeHtml((b.created_at || '').substring(0, 10))}</span>
                                <span class="text-muted small" style="font-size:0.75rem;">${escapeHtml((b.created_at || '').substring(11, 16))}</span>
                            </div>
                        </td>
                        <td class="text-end pe-4">
                            <div class="d-inline-flex align-items-center justify-content-end gap-1.5">
                                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1.5 shadow-2xs d-inline-flex align-items-center gap-1.5 btn-review-batch" data-batch-id="${b.id}">
                                    <i class="fas fa-tasks"></i><span>Reconcile</span>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1.5 btn-export-exceptions" data-batch-id="${b.id}" title="Download Exceptions CSV">
                                    <i class="fas fa-download"></i>
                                </button>
                            </div>
                        </td>
                    </tr>`;
                });
                tbody.innerHTML = html;
            })
            .catch(err => {
                tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            })
            .finally(() => {
                isScrollBatchesLoading = false;
            });
    };

    window.openBatchReview = function(batchId) {
        activeBatchId = batchId;
        const container = document.getElementById('batchReviewContainer');
        const rowsTbody = document.getElementById('scrollRowsTbody');
        if (!container || !rowsTbody) return;

        rowsTbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading batch transactions...</td></tr>';

        // Show centered Bootstrap modal without jumping or scrolling the page
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const modalInstance = bootstrap.Modal.getOrCreateInstance(container);
            modalInstance.show();
        }

        const fd = new FormData();
        fd.append('action', 'get_bank_scroll_batch_rows');
        fd.append('batch_id', batchId);
        fd.append('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (res.new_csrf) window.updateCsrfState(res.new_csrf);
                if (res.status !== 'success') {
                    if (typeof window.showToast === 'function') window.showToast(res.message || 'Failed to load rows', 'danger');
                    return;
                }

                const batch = res.batch;
                currentBatchRows = res.rows || [];

                const idBadge = document.getElementById('reviewBatchIdBadge');
                const fnEl = document.getElementById('reviewBatchFilename');
                const metaEl = document.getElementById('reviewBatchMeta');

                if (idBadge) idBadge.textContent = `Batch #${batch.id}`;
                if (fnEl) fnEl.textContent = batch.original_filename;
                if (metaEl) {
                    const bName = escapeHtml(batch.bank_name || 'N/A');
                    const sDate = escapeHtml(batch.statement_date || 'N/A');
                    const uName = escapeHtml(batch.uploader_name || batch.uploader_email || 'System');
                    metaEl.innerHTML = `
                        <span class="bank-scroll-meta-item"><i class="fas fa-university text-primary opacity-75 me-1"></i><strong>Bank:</strong>&nbsp;${bName}</span>
                        <span class="bank-scroll-meta-dot">•</span>
                        <span class="bank-scroll-meta-item"><i class="far fa-calendar-alt text-primary opacity-75 me-1"></i><strong>Date:</strong>&nbsp;${sDate}</span>
                        <span class="bank-scroll-meta-dot">•</span>
                        <span class="bank-scroll-meta-item"><i class="far fa-user text-primary opacity-75 me-1"></i><strong>Uploaded by:</strong>&nbsp;${uName}</span>
                    `;
                }
                // Update filter pill counts
                const counts = { all: currentBatchRows.length, matched: 0, partial: 0, duplicate: 0, unmatched: 0, invalid: 0, posted: 0 };
                currentBatchRows.forEach(r => {
                    if (counts[r.match_status] !== undefined) counts[r.match_status]++;
                });

                document.getElementById('countFilterAll').textContent = counts.all;
                document.getElementById('countFilterMatched').textContent = counts.matched;
                document.getElementById('countFilterPartial').textContent = counts.partial;
                document.getElementById('countFilterDuplicate').textContent = counts.duplicate;
                document.getElementById('countFilterUnmatched').textContent = counts.unmatched;
                document.getElementById('countFilterInvalid').textContent = counts.invalid;
                document.getElementById('countFilterPosted').textContent = counts.posted;

                currentFilter = '';
                document.querySelectorAll('.scroll-filter-btn').forEach(btn => {
                    btn.classList.toggle('active', (btn.getAttribute('data-status') || '') === '');
                });

                renderBatchRows('');
                window.loadScrollBatches();
            })
            .catch(err => {
                rowsTbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            });
    };

    function renderBatchRows(filterStatus) {
        const tbody = document.getElementById('scrollRowsTbody');
        if (!tbody) return;

        const filtered = filterStatus
            ? currentBatchRows.filter(r => r.match_status === filterStatus)
            : currentBatchRows;

        if (filtered.length === 0) {
            tbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-muted">No rows match the selected filter (${filterStatus || 'all'}).</td></tr>`;
            return;
        }

        let html = '';
        filtered.forEach(r => {
            const sym = window.INST_CURRENCY_SYMBOL || 'Rs.';
            const amtStr = `${sym} ${parseFloat(r.paid_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            const invText = r.matched_invoice_id
                ? `<span class="fw-bold text-primary">#${r.matched_invoice_id}</span> - ${escapeHtml(r.invoice_title || 'Fee')}`
                : '<span class="text-muted fst-italic">None</span>';
            const stdText = r.student_name
                ? `${escapeHtml(r.student_name)} <span class="badge bg-light text-dark ms-1">${escapeHtml(r.student_roll_no || '')}</span>`
                : '<span class="text-muted">--</span>';
            const detailText = r.match_status === 'posted'
                ? `<span class="text-success"><i class="fas fa-receipt me-1"></i>Payment #${r.posted_payment_id || ''}</span>`
                : (r.exception_reason ? `<span class="text-danger small">${escapeHtml(r.exception_reason)}</span>` : '<span class="text-success small">Ready to post</span>');

            const canPost = (r.match_status === 'matched' || r.match_status === 'partial') && !r.posted_payment_id;
            const actionBtn = canPost
                ? `<button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 btn-post-single-row" data-row-id="${r.id}">Post</button>`
                : (r.match_status === 'posted' ? '<i class="fas fa-check text-success"></i>' : '--');

            html += `<tr>
                <td class="ps-4 text-muted">${r.row_number}</td>
                <td class="fw-bold font-monospace">${escapeHtml(r.reference_no)}</td>
                <td class="text-end fw-bold">${amtStr}</td>
                <td>${escapeHtml(r.paid_date || 'N/A')}</td>
                <td>${invText}</td>
                <td>${stdText}</td>
                <td class="text-center">${getBadgeHtml(r.match_status)}</td>
                <td>${detailText}</td>
                <td class="text-end pe-4">${actionBtn}</td>
            </tr>`;
        });
        tbody.innerHTML = html;
    }

    window.submitBankScrollUpload = function(e) {
        if (e && typeof e.preventDefault === 'function') e.preventDefault();
        const form = e ? (e.target.closest('form') || e.target) : document.getElementById('bankScrollUploadForm');
        const btn = document.getElementById('btnSubmitBankScroll');
        const origBtnText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Uploading & Scanning...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch('fees.php?ajax=1', { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origBtnText;
                }
                if (res.new_csrf) window.updateCsrfState(res.new_csrf);

                if (res.status === 'success') {
                    if (typeof window.showToast === 'function') {
                        window.showToast(res.message || 'Scroll uploaded successfully', 'success');
                    }
                    const modalEl = document.getElementById('uploadBankScrollModal');
                    if (modalEl && typeof bootstrap !== 'undefined') {
                        const m = bootstrap.Modal.getInstance(modalEl);
                        if (m) m.hide();
                    }
                    form.reset();
                    if (res.batch_id) {
                        window.openBatchReview(res.batch_id);
                    } else {
                        window.loadScrollBatches();
                    }
                } else {
                    if (typeof window.showToast === 'function') {
                        window.showToast(res.message || 'Upload failed', 'danger');
                    }
                }
            })
            .catch(err => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origBtnText;
                }
                if (typeof window.showToast === 'function') {
                    window.showToast(err.message || 'Upload request failed', 'danger');
                }
            });
    };

    window.postBatchMatchedRows = function(rowIds) {
        if (!activeBatchId) return;
        const rowList = Array.isArray(rowIds) ? rowIds : [];
        const promptMsg = rowList.length > 0
            ? 'Post this payment record to the student ledger and Daybook?'
            : 'Post all eligible matched and partial payment rows in this batch to student invoices and Daybook?';

        safeConfirm('Confirm Bank Payment Posting', promptMsg, function() {
            const btn = document.getElementById('btnPostBatchMatched');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Posting...';
            }

            const fd = new FormData();
            fd.append('action', 'post_bank_scroll_rows');
            fd.append('batch_id', activeBatchId);
            if (rowList.length > 0) {
                rowList.forEach(id => fd.append('row_ids[]', id));
            }
            fd.append('csrf_token', window.currentCsrfToken);

            fetch('fees.php?ajax=1', { method: 'POST', body: fd })
                .then(parseFeeResponse)
                .then(res => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Post All Matched Rows';
                    }
                    if (res.new_csrf) window.updateCsrfState(res.new_csrf);

                    if (res.status === 'success') {
                        if (typeof window.showToast === 'function') {
                            window.showToast(res.message || 'Bank payments posted successfully', 'success');
                        }
                        window.openBatchReview(activeBatchId);
                    } else {
                        if (typeof window.showToast === 'function') {
                            window.showToast(res.message || 'Posting failed', 'danger');
                        }
                    }
                })
                .catch(err => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Post All Matched Rows';
                    }
                    if (typeof window.showToast === 'function') {
                        window.showToast(err.message || 'Posting request failed', 'danger');
                    }
                });
        });
    };

    window.downloadBatchExceptions = function(batchId) {
        const bId = batchId || activeBatchId;
        if (!bId) return;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'fees.php';
        form.className = 'd-none';

        const aInput = document.createElement('input');
        aInput.type = 'hidden';
        aInput.name = 'action';
        aInput.value = 'export_bank_scroll_exceptions';
        form.appendChild(aInput);

        const bInput = document.createElement('input');
        bInput.type = 'hidden';
        bInput.name = 'batch_id';
        bInput.value = bId;
        form.appendChild(bInput);

        const cInput = document.createElement('input');
        cInput.type = 'hidden';
        cInput.name = 'csrf_token';
        cInput.value = window.currentCsrfToken;
        form.appendChild(cInput);

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    };

    // Bank Scroll Event Listeners
    if (!window.feesBankScrollEventsBound) {
        window.feesBankScrollEventsBound = true;
        document.addEventListener('click', function(e) {
            const reviewBtn = e.target.closest('.btn-review-batch');
            if (reviewBtn) {
                const bId = parseInt(reviewBtn.getAttribute('data-batch-id'), 10);
                if (bId > 0) window.openBatchReview(bId);
                return;
            }

            const exportBtn = e.target.closest('.btn-export-exceptions');
            if (exportBtn) {
                const bId = parseInt(exportBtn.getAttribute('data-batch-id'), 10);
                if (bId > 0) window.downloadBatchExceptions(bId);
                return;
            }

            const postSingleBtn = e.target.closest('.btn-post-single-row');
            if (postSingleBtn) {
                const rId = parseInt(postSingleBtn.getAttribute('data-row-id'), 10);
                if (rId > 0) window.postBatchMatchedRows([rId]);
                return;
            }

            if (e.target.closest('#btnRefreshScrollBatches')) {
                window.loadScrollBatches();
                return;
            }

            if (e.target.closest('#btnCloseBatchReview')) {
                const container = document.getElementById('batchReviewContainer');
                if (container && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const m = bootstrap.Modal.getInstance(container);
                    if (m) m.hide();
                }
                activeBatchId = null;
                return;
            }

            if (e.target.closest('#btnPostBatchMatched')) {
                window.postBatchMatchedRows();
                return;
            }

            if (e.target.closest('#btnDownloadBatchExceptions')) {
                window.downloadBatchExceptions();
                return;
            }

            const filterBtn = e.target.closest('.scroll-filter-btn');
            if (filterBtn) {
                document.querySelectorAll('.scroll-filter-btn').forEach(b => b.classList.remove('active'));
                filterBtn.classList.add('active');
                const status = filterBtn.getAttribute('data-status') || '';
                currentFilter = status;
                renderBatchRows(status);
                return;
            }
        });
    }

    const bankScrollTabBtn = document.querySelector('button[data-bs-target="#bank_scroll"]');
    if (bankScrollTabBtn && !bankScrollTabBtn.dataset.listenerBound) {
        bankScrollTabBtn.dataset.listenerBound = 'true';
        bankScrollTabBtn.addEventListener('shown.bs.tab', function() {
            window.loadScrollBatches();
        });
    }

    const reviewModalEl = document.getElementById('batchReviewContainer');
    if (reviewModalEl && !reviewModalEl.dataset.reviewModalBound) {
        reviewModalEl.dataset.reviewModalBound = 'true';
        reviewModalEl.addEventListener('hidden.bs.modal', function() {
            activeBatchId = null;
        });
    }

    if (document.querySelector('#bank_scroll.active')) {
        window.loadScrollBatches();
    }

    // --- TAB PERSISTENCE ---
    const tabButtons = document.querySelectorAll('#financeTabs button[data-bs-toggle="tab"]');
    tabButtons.forEach(btn => {
        if (!btn.dataset.tabListenerBound) {
            btn.dataset.tabListenerBound = 'true';
            btn.addEventListener('shown.bs.tab', function(e) {
                const tabId = e.target.getAttribute('data-bs-target').replace('#', '');
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabId);
                window.history.replaceState(window.history.state, '', url);
            });
        }
    });

})(window.FinanceModule);

