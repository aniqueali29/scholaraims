/**
 * ScholarAIMS - Invoices Management Module Script
 * Externalized from fee_invoices.php monolith
 */

window.MODULE_SELF = window.MODULE_SELF || 'fee_invoices.php';
window.ACTION_HUB = window.ACTION_HUB || 'fees.php?ajax=1';
window.INST_CURRENCY_SYMBOL = window.INST_CURRENCY_SYMBOL || 'Rs.';
window.INST_CURRENCY_CODE = window.INST_CURRENCY_CODE || 'PKR';
window.currentCsrfToken = window.currentCsrfToken || '';

window.updateCsrfState = function(token) {
    if (!token || window.currentCsrfToken === token) return;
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

    function isCsrfError(data) {
        return data && data.status === 'error' && /security token/i.test(data.message || '');
    }

    function resetExportMenuPosition(menu) {
        menu.style.position = '';
        menu.style.top = '';
        menu.style.left = '';
        menu.style.right = '';
        menu.style.minWidth = '';
        menu.style.zIndex = '';
    }

    function positionExportMenu(button, menu) {
        const rect = button.getBoundingClientRect();
        const viewportGap = 12;
        const menuWidth = Math.max(menu.offsetWidth || 0, 190);
        const left = Math.max(
            viewportGap,
            Math.min(window.innerWidth - menuWidth - viewportGap, rect.right - menuWidth)
        );

        menu.style.position = 'fixed';
        menu.style.top = `${rect.bottom + 6}px`;
        menu.style.left = `${left}px`;
        menu.style.right = 'auto';
        menu.style.minWidth = `${menuWidth}px`;
        menu.style.zIndex = '2000';
    }

    function closeExportMenus() {
        document.querySelectorAll('.sa-export-dropdown .dropdown-menu.show').forEach(menu => {
            menu.classList.remove('show');
            resetExportMenuPosition(menu);
            menu.closest('.sa-export-dropdown')?.querySelector('.sa-btn-export')?.setAttribute('aria-expanded', 'false');
        });
    }

    function toggleExportMenu(button) {
        const wrap = button ? button.closest('.sa-export-dropdown') : null;
        const menu = wrap ? wrap.querySelector('.dropdown-menu') : null;
        if (!menu) return;
        const willOpen = !menu.classList.contains('show');
        closeExportMenus();
        if (willOpen) {
            menu.classList.add('show');
            positionExportMenu(button, menu);
        } else {
            menu.classList.remove('show');
            resetExportMenuPosition(menu);
        }
        button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    }

async function parseFeeResponse(response) {
    let text = '';
    try {
        text = await response.text();
    } catch (e) {
        return { status: 'error', message: 'Failed to read server response.' };
    }
    let data = null;
    try {
        data = JSON.parse(text);
    } catch (e) {
        return {
            status: 'error',
            message: response.ok
                ? 'Unexpected server response format.'
                : `Server error (${response.status}): ${response.statusText || 'Request failed'}.`
        };
    }
    if (data && data.new_csrf) {
        window.updateCsrfState(data.new_csrf);
    }
    if (!response.ok && (!data || data.status !== 'error')) {
        return {
            status: 'error',
            message: (data && data.message) ? data.message : `Request failed with status ${response.status}.`
        };
    }
    return data;
}

function safeConfirm(title, message, onConfirm) {
    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm(title, message, onConfirm);
    } else if (typeof smartConfirm === 'function') {
        smartConfirm(title, message, onConfirm);
    } else {
        if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Action cancelled.', 'danger');
        }
    }
}

window.FinanceModule = window.FinanceModule || {};

(function(fm) {
    window.invoiceNavInflight = false;

    fm.payModal = fm.payModal || null;
    fm.bulkModal = fm.bulkModal || null;
    fm.createInvModal = fm.createInvModal || null;
    fm.createAdmissionVoucherModal = fm.createAdmissionVoucherModal || null;
    fm.vRefModal = fm.vRefModal || null;

    function getModal(id) {
        var el = document.querySelector('#module-content #' + id) || document.getElementById(id);
        if (!el || typeof bootstrap === 'undefined') return null;
        if (el.parentNode !== document.body) {
            document.querySelectorAll('body > #' + id).forEach(node => {
                if (node !== el) { const old = bootstrap.Modal.getInstance(node); if (old) old.dispose(); node.remove(); }
            });
            document.body.appendChild(el);
        }
        return bootstrap.Modal.getOrCreateInstance(el, { backdrop: true, keyboard: true, focus: true });
    }

    // --- Payment ---
    window.openPaymentModal = function(inv) {
        const form = document.getElementById('recordPaymentForm');
        if (form) form.reset();
        const defaultMethod = document.getElementById('selectedMethod')?.value || 'voucher';
        document.querySelectorAll('#payModal .method-card').forEach(card => {
            card.classList.toggle('active', card.dataset.method === defaultMethod);
        });
        document.getElementById('payInvId').value = inv.id;
        document.getElementById('payStudentName').innerText = inv.student_name;
        const meta = document.getElementById('payStudentMeta');
        if (meta) meta.innerText = (inv.class_name || 'N/A') + ' Class | Roll #' + (inv.roll_no || 'N/A');
        const ref = document.getElementById('payInvRef');
        if (ref) ref.innerText = '#' + inv.id + (inv.consumer_number ? ' (' + inv.consumer_number + ')' : '');
        const pending = parseFloat(inv.total_amount) - parseFloat(inv.paid_amount);
        document.getElementById('payOutstanding').innerText = window.INST_CURRENCY_SYMBOL + ' ' + pending.toFixed(2);
        document.getElementById('payAmount').value = pending.toFixed(2);
        const paid = document.getElementById('payAlreadyPaid');
        if (paid) paid.innerText = window.INST_CURRENCY_SYMBOL + ' ' + parseFloat(inv.paid_amount).toFixed(2);
        var modal = getModal('payModal');
        if (modal) { fm.payModal = modal; modal.show(); }
    };

    window.submitPayment = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';

        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Recording...';
        }

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                if (fm.payModal) fm.payModal.hide();
                if (typeof showToast === 'function') showToast(d.message || 'Payment recorded', 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
                if (typeof showToast === 'function') showToast(d.message || 'Error recording payment', 'danger');
            }
        }).catch(err => {
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            console.error("Payment Submission Error:", err);
            if (typeof showToast === 'function') showToast('System Error: Failed to process payment record.', 'danger');
        });

        return false;
    };

    // --- Bulk Generate ---
    window.showBulkModal = function() {
        var modal = getModal('bulkModal');
        if (modal) {
            fm.bulkModal = modal;
            modal.show();
            const form = document.getElementById('bulkForm');
            if (form) {
                form.reset();
                const modeSelect = document.getElementById('bulkBillingMode');
                if (modeSelect) window.toggleBulkBilling(modeSelect);
                const msg = document.getElementById('bulkMsg');
                if (msg) msg.innerHTML = '';
                window.updateBulkCount();
            }
        }
    };

    window.submitBulkGen = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        const originalText = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                if (fm.bulkModal) fm.bulkModal.hide();
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText || '<i class="fas fa-magic me-2"></i>Generate Invoices';
                }
                if (typeof showToast === 'function') showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                btn.disabled = false; btn.innerHTML = originalText;
                const msg = document.getElementById('bulkMsg');
                if (msg) {
                    msg.innerHTML = '<div class="alert alert-danger border-0 small py-2 mt-2"><i class="fas fa-exclamation-circle me-2"></i><span></span></div>';
                    msg.querySelector('span').textContent = d.message || 'Error';
                }
            }
        }).catch(err => {
            console.error(err);
            btn.disabled = false; btn.innerHTML = originalText;
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.innerHTML = `<div class="alert alert-danger border-0 small py-2 mt-2">Network Error: Failed to reach server.</div>`;
        });
    };

    window.updateBulkCount = function() {
        const form = document.getElementById('bulkForm');
        if (!form) return;
        const countBadge = document.getElementById('bulkStudentCount');
        if (countBadge) countBadge.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

        const fd = new FormData(form);
        fd.set('action', 'get_bulk_student_count');
        fd.set('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                if (countBadge) countBadge.innerText = d.count;
            }
        }).catch(() => { if (countBadge) countBadge.innerText = '0'; });
    };

    // --- Create Invoice ---
    window.showCreateInvoiceModal = function() {
        var modal = getModal('createInvoiceModal');
        if (modal) { fm.createInvModal = modal; modal.show(); }
    };

    window.showAdmissionVoucherModal = function() {
        var modal = getModal('createAdmissionVoucherModal');
        if (modal) { fm.createAdmissionVoucherModal = modal; modal.show(); }
    };

    window.submitAdmissionVoucher = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';

        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                if (fm.createAdmissionVoucherModal) fm.createAdmissionVoucherModal.hide();
                form.reset();
                if (typeof showToast === 'function') showToast(d.message || 'Admission form voucher created.', 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                btn.disabled = false;
                btn.innerHTML = originalText;
                if (typeof showToast === 'function') showToast(d.message || 'Unable to create admission form voucher.', 'danger');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            console.error(err);
            if (typeof showToast === 'function') showToast('System Error: Failed to create admission form voucher.', 'danger');
        });
    };

    window.submitCreateInvoice = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        const originalText = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';

        const fd = new FormData(form);
        const planId = fd.get('fee_plan_id');

        if (!fd.get('student_id')) {
            if (typeof showToast === 'function') showToast('Please select a student', 'warning');
            btn.disabled = false; btn.innerHTML = originalText; return;
        }

        if (planId) {
            const checkedPlanItems = form.querySelectorAll('#itemsList input[name="fee_plan_item_ids[]"]:checked');
            if (checkedPlanItems.length === 0) {
                if (typeof showToast === 'function') showToast('Please select at least one fee package item', 'warning');
                btn.disabled = false; btn.innerHTML = originalText; return;
            }
        } else {
            if (!fd.get('title')) {
                if (typeof showToast === 'function') showToast('Invoice Title is required', 'warning');
                btn.disabled = false; btn.innerHTML = originalText; return;
            }
            if (!fd.get('amount') || parseFloat(fd.get('amount')) <= 0) {
                if (typeof showToast === 'function') showToast('Valid Amount is required', 'warning');
                btn.disabled = false; btn.innerHTML = originalText; return;
            }
        }

        if (!fd.get('due_date')) {
            if (typeof showToast === 'function') showToast('Due Date is required', 'warning');
            btn.disabled = false; btn.innerHTML = originalText; return;
        }

        fd.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                if (fm.createInvModal) fm.createInvModal.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                btn.disabled = false; btn.innerHTML = originalText;
                if (typeof showToast === 'function') showToast(d.message || 'Error creating invoice', 'danger');
            }
        }).catch(err => { btn.disabled = false; btn.innerHTML = originalText; console.error(err); });
    };

    // --- Collect by Voucher Ref ---
    window.openVoucherRefModal = function() {
        var modal = getModal('voucherRefModal');
        if (modal) {
            fm.vRefModal = modal;
            document.getElementById('voucherRefInput').value = '';
            document.getElementById('voucherLookupMsg').innerText = '';
            const afvBox = document.getElementById('admissionVoucherCollectBox');
            if (afvBox) afvBox.classList.add('d-none');
            modal.show();
        }
    };

    window.showAdmissionVoucherCollect = function(voucher) {
        const box = document.getElementById('admissionVoucherCollectBox');
        if (!box || !voucher) return;
        const candidate = document.getElementById('admissionVoucherCandidate');
        const meta = document.getElementById('admissionVoucherMeta');
        const amount = document.getElementById('admissionVoucherAmount');
        const btn = document.getElementById('collectAdmissionVoucherBtn');
        if (candidate) candidate.textContent = voucher.candidate_name || 'Candidate';
        if (meta) {
            meta.textContent = [
                voucher.voucher_no || '',
                voucher.father_name ? 'Father: ' + voucher.father_name : '',
                voucher.session_name || '',
                voucher.technology_name || ''
            ].filter(Boolean).join(' | ');
        }
        if (amount) amount.textContent = window.INST_CURRENCY_SYMBOL + ' ' + parseFloat(voucher.amount || 0).toFixed(2);
        if (btn) {
            btn.dataset.ref = voucher.voucher_no || '';
            btn.disabled = (voucher.status_text || '').toLowerCase() === 'paid';
            btn.innerHTML = btn.disabled
                ? '<i class="fas fa-check-circle me-1"></i> Already Paid'
                : '<i class="fas fa-check-circle me-1"></i> Collect Form Fee';
        }
        box.classList.remove('d-none');
    };

    window.collectAdmissionVoucher = function(button) {
        const ref = button && button.dataset ? (button.dataset.ref || '') : '';
        if (!ref) return;
        if (!button.closest('#voucherRefModal')) {
            window.openVoucherRefModal();
            const input = document.getElementById('voucherRefInput');
            if (input) input.value = ref;
            return window.findInvoiceByRef();
        }
        const originalText = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Collecting...';

        const fd = new FormData();
        fd.append('action', 'collect_admission_form_voucher');
        fd.append('ref', ref);
        fd.append('method', document.getElementById('admissionVoucherMethod')?.value || 'cash');
        fd.append('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message || 'Admission form fee collected.', 'success');
                if (fm.vRefModal) fm.vRefModal.hide();
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                button.disabled = false;
                button.innerHTML = originalText;
                if (typeof showToast === 'function') showToast(d.message || 'Unable to collect admission form fee.', 'danger');
            }
        })
        .catch(err => {
            button.disabled = false;
            button.innerHTML = originalText;
            console.error(err);
            if (typeof showToast === 'function') showToast('System Error: Failed to collect admission form fee.', 'danger');
        });
    };

    window.findInvoiceByRef = function(e, retried) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const ref = document.getElementById('voucherRefInput').value.trim();
        const btn = document.getElementById('findVoucherBtn');
        const msg = document.getElementById('voucherLookupMsg');
        btn.disabled = true; btn.innerText = 'Searching...'; msg.innerText = '';
        const fd = new FormData();
        fd.append('action', 'find_invoice_by_ref');
        fd.append('ref', ref);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (isCsrfError(d) && !retried) {
                return window.findInvoiceByRef(e, true);
            }
            btn.disabled = false; btn.innerText = 'Find & Collect';
            if (d.status === 'success') {
                if (d.type === 'admission_form_voucher') {
                    window.showAdmissionVoucherCollect(d.admission_voucher);
                } else {
                    if (fm.vRefModal) fm.vRefModal.hide();
                    setTimeout(() => openPaymentModal(d.invoice), 350);
                }
            } else {
                msg.className = 'text-danger'; msg.textContent = d.message;
            }
        }).catch(err => { btn.disabled = false; btn.innerText = 'Find & Collect'; console.error(err); });
    };

    // --- Delete Invoice ---
    window.deleteInvoice = function(id) {
        safeConfirm('Delete Invoice', 'Are you sure you want to delete this invoice? This cannot be undone.', function() {
            const fd = new FormData();
            fd.append('action', 'delete_invoice');
            fd.append('id', id);
            fd.append('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message || 'Invoice deleted.', 'success');
                    if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger');
                }
            });
        });
    };

    // --- Bulk Operations ---
    window.toggleAllInvoices = function(source) {
        document.querySelectorAll('.invoice-check').forEach(cb => cb.checked = source.checked);
        window.updateToolbar();
    };

    window.updateToolbar = function() {
        const allChecks = document.querySelectorAll('.invoice-check');
        const checkboxes = document.querySelectorAll('.invoice-check:checked');
        let toolbar = document.getElementById('invoiceToolbar');
        const countSpan = document.getElementById('selectedCount');

        allChecks.forEach(cb => {
            const row = cb.closest('tr.invoice-row, tr');
            if (row) row.classList.toggle('is-selected', cb.checked);
        });

        if (toolbar) {
            if (checkboxes.length > 0) { toolbar.classList.add('active'); if (countSpan) countSpan.innerText = checkboxes.length; }
            else { toolbar.classList.remove('active'); }
        }
        const selectAll = document.getElementById('selectAllInvoices');
        if (selectAll) {
            selectAll.checked = (allChecks.length > 0 && checkboxes.length === allChecks.length);
            selectAll.indeterminate = (checkboxes.length > 0 && checkboxes.length < allChecks.length);
        }
    };

    window.deleteSelectedInvoices = function() {
        const checkboxes = document.querySelectorAll('.invoice-check:checked');
        if (checkboxes.length === 0) return;
        const ids = Array.from(checkboxes).map(cb => cb.value);
        safeConfirm('Bulk Delete', `Are you sure you want to delete ${ids.length} invoices?`, () => {
            const fd = new FormData();
            fd.append('action', 'bulk_delete_invoices');
            ids.forEach(id => fd.append('ids[]', id));
            fd.append('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger');
                }
            }).catch(err => console.error(err));
        });
    };

    window.bulkMarkAsPaid = function() {
        const checkboxes = document.querySelectorAll('.invoice-check:checked');
        if (checkboxes.length === 0) return;
        const ids = Array.from(checkboxes).map(cb => cb.value);
        const method = document.getElementById('bulkPaymentMethod')?.value || 'cash';
        safeConfirm('Bulk Mark Paid', `Are you sure you want to mark ${ids.length} invoices as fully PAID? This will update their balance to zero.`, () => {
            const fd = new FormData();
            fd.append('action', 'bulk_mark_paid');
            ids.forEach(id => fd.append('ids[]', id));
            fd.append('method', method);
            fd.append('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger');
                }
            }).catch(err => console.error(err));
        });
    };

    window.bulkPrintSelected = function() {
        const checkboxes = document.querySelectorAll('.invoice-check:checked');
        if (checkboxes.length === 0) return;
        const ids = Array.from(checkboxes).map(cb => cb.value);

        const fd = new FormData();
        fd.append('action', 'bulk_get_tokens');
        ids.forEach(id => fd.append('ids[]', id));
        fd.append('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success' && d.tokens && d.tokens.length > 0) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = (window.SAUrls && typeof window.SAUrls.appPath === 'function')
                    ? window.SAUrls.appPath('print-bulk-challans')
                    : (typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl('print_bulk_challans.php') : 'print-bulk-challans');
                form.target = '_blank';

                d.tokens.forEach((token) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'tokens[]';
                    input.value = token;
                    form.appendChild(input);
                });

                const csrf = document.createElement('input');
                csrf.type = 'hidden';
                csrf.name = 'csrf_token';
                csrf.value = window.currentCsrfToken || '';
                form.appendChild(csrf);

                document.body.appendChild(form);
                form.submit();
                form.remove();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Failed to prepare bulk print', 'danger');
            }
        }).catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Network error while preparing bulk print.', 'danger');
        });
    };

    // --- Resend Email/SMS ---
    window.resendInvoiceEmail = function(id) {
        const fd = new FormData();
        fd.append('action', 'resend_invoice_email');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'danger');
        })
        .catch(err => { console.error(err); if (typeof showToast === 'function') showToast('Network error while resending email.', 'danger'); });
    };

    window.resendInvoiceSMS = function(id) {
        const fd = new FormData();
        fd.append('action', 'resend_invoice_sms');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'danger');
        })
        .catch(err => { console.error(err); if (typeof showToast === 'function') showToast('Network error while resending SMS.', 'danger'); });
    };

    // --- Student Search ---
    var stdSearchTimer = null;
    var stdSearchRequestId = 0;
    window.filterStudents = function(input) {
        if (!input) return;
        const q = input.value;
        const list = document.getElementById('stdMatchList');
        const dropdown = document.getElementById('stdDropdown');
        if (stdSearchTimer) clearTimeout(stdSearchTimer);
        if (q.length < 1) { dropdown.classList.add('d-none'); return; }
        stdSearchTimer = setTimeout(() => {
            const requestId = ++stdSearchRequestId;
            const fd = new FormData();
            fd.append('action', 'search_students');
            fd.append('q', q);
            fd.append('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (requestId !== stdSearchRequestId || !list || !dropdown) return;
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                list.innerHTML = '';
                if (data.status !== 'success') {
                    dropdown.classList.add('d-none');
                    if (typeof showToast === 'function') showToast(data.message || 'Unable to search students.', 'danger');
                    return;
                }
                const students = Array.isArray(data.students) ? data.students : [];
                if (students.length > 0) {
                    students.forEach(s => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action cursor-pointer';
                        li.addEventListener('click', () => selectStudent(s.id, s.name, s.class_name, s.roll_number, s.fee_plan_id));
                        const safeName = escapeHtml(s.name);
                        const safeClass = escapeHtml(s.class_name);
                        const safeRoll = escapeHtml(s.roll_number);
                        li.innerHTML = `<div class="fw-bold text-dark">${safeName}</div><div class="text-muted small">Roll #: ${safeRoll} • ${safeClass} Class</div>`;
                        list.appendChild(li);
                    });
                    dropdown.classList.remove('d-none');
                } else { dropdown.classList.add('d-none'); }
            })
            .catch(err => {
                if (requestId !== stdSearchRequestId) return;
                console.error('Student search failed:', err);
                dropdown.classList.add('d-none');
                if (typeof showToast === 'function') showToast('Unable to search students. Please try again.', 'danger');
            });
        }, 300);
    };

    window.selectStudent = function(id, name, cls, roll, planId) {
        document.getElementById('stdSearchInput').value = name + ' (Roll: ' + roll + ')';
        document.getElementById('hiddenStudentId').value = id;
        document.getElementById('stdDropdown').classList.add('d-none');

        const planSelect = document.getElementById('feePlanSelect');
        if (planSelect) {
            planSelect.value = planId || planSelect.value || "";
            window.autoFillFromPlan(planSelect);
        }
    };

    window.FinanceInvoiceDropdownCloseHandler = window.FinanceInvoiceDropdownCloseHandler || function(e) {
        const dd = document.getElementById('stdDropdown');
        if (dd && dd.parentElement && !dd.parentElement.contains(e.target)) {
            dd.classList.add('d-none');
        }
    };

    window.toggleBulkBilling = function(select) {
        const val = select.value;
        document.getElementById('bulkPlanSection').classList.toggle('d-none', val !== 'plan');
        document.getElementById('bulkFixedSection').classList.toggle('d-none', val !== 'fixed');

        document.getElementById('bulkPlanSelect').required = (val === 'plan');
        document.getElementById('bulkStructureSelect').required = (val === 'fixed');
    };

    window.autoFillInvoice = function(select) {
        const opt = select.options[select.selectedIndex];
        const form = select.closest('form');
        if (opt.value) {
            const titleInput = form.querySelector('input[name="title"]');
            const amountInput = form.querySelector('input[name="amount"]');
            if (titleInput) {
                titleInput.value = opt.getAttribute('data-title') || '';
                titleInput.readOnly = false;
                titleInput.classList.remove('bg-light');
            }
            if (amountInput) {
                amountInput.value = opt.getAttribute('data-amount') || '';
                amountInput.readOnly = false;
                amountInput.classList.remove('bg-light');
            }
            const planSelect = document.getElementById('feePlanSelect');
            if (planSelect) planSelect.value = "";
            const breakdown = document.getElementById('planItemsBreakdown');
            if (breakdown) breakdown.classList.add('d-none');
            const itemsList = document.getElementById('itemsList');
            if (itemsList) itemsList.innerHTML = '';
            document.getElementById('planTitleHint')?.classList.add('d-none');
            document.getElementById('planAmountHint')?.classList.add('d-none');
        }
    };

    window.autoFillFromPlan = function(select, context = 'single') {
        const planId = select.value;
        const form = select.closest('form');
        const breakdown = (context === 'bulk') ? document.getElementById('bulkPlanBreakdown') : document.getElementById('planItemsBreakdown');
        const itemsList = (context === 'bulk') ? document.getElementById('bulkItemsList') : document.getElementById('itemsList');

        if (!planId) {
            if (breakdown) breakdown.classList.add('d-none');
            if (itemsList) itemsList.innerHTML = '';
            if (context === 'single' && form) {
                const titleInput = form.querySelector('input[name="title"]');
                const amountInput = form.querySelector('input[name="amount"]');
                if (titleInput) {
                    titleInput.readOnly = false;
                    titleInput.classList.remove('bg-light');
                }
                if (amountInput) {
                    amountInput.readOnly = false;
                    amountInput.classList.remove('bg-light');
                }
                document.getElementById('planTitleHint')?.classList.add('d-none');
                document.getElementById('planAmountHint')?.classList.add('d-none');
            }
            return;
        }

        const planSection = (context === 'bulk') ? document.getElementById('bulkPlanSection') : document.getElementById('quickPlanSection');
        if (planSection) planSection.style.opacity = '0.5';

        const fd = new FormData();
        fd.append('action', 'get_fee_plan_details');
        fd.append('plan_id', planId);
        if (context === 'single') {
            const stdId = document.getElementById('hiddenStudentId')?.value;
            if (stdId) fd.append('student_id', stdId);
        }
        fd.append('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (planSection) planSection.style.opacity = '1';
            if (d.status === 'success') {
                const form = select.closest('form');

                if (context === 'single' && form) {
                    const titleInput = form.querySelector('input[name="title"]');
                    const amountInput = form.querySelector('input[name="amount"]');
                    if (titleInput) {
                        titleInput.value = d.plan.name;
                        titleInput.readOnly = true;
                        titleInput.classList.add('bg-light');
                    }
                    if (amountInput) {
                        amountInput.value = d.plan.total_amount;
                        amountInput.readOnly = true;
                        amountInput.classList.add('bg-light');
                    }
                    document.getElementById('planTitleHint')?.classList.remove('d-none');
                    document.getElementById('planAmountHint')?.classList.remove('d-none');
                }

                if (breakdown && itemsList && d.items) {
                    itemsList.innerHTML = '';
                    d.items.forEach((item) => {
                        const div = document.createElement('div');
                        div.className = 'd-flex align-items-center justify-content-between p-1 border-bottom border-light';
                        const checkAttr = (context === 'bulk')
                            ? 'checked disabled'
                            : `checked data-fee-action="recalculate-plan-total" data-context="${context}"`;
                        const nameAttr = (context === 'single') ? 'name="fee_plan_item_ids[]"' : '';

                        div.innerHTML = `
                            <div class="d-flex align-items-center gap-2">
                                <input type="checkbox" class="form-check-input plan-item-check" ${nameAttr} value="${item.id}" data-amount="${item.amount}" ${checkAttr}>
                                <span class="small text-dark">${escapeHtml(item.label)}</span>
                            </div>
                            <span class="small fw-bold text-primary">${window.INST_CURRENCY_SYMBOL} ${parseFloat(item.amount).toLocaleString()}</span>
                        `;
                        itemsList.appendChild(div);
                    });

                    if (context === 'bulk') {
                        const totalDisp = document.getElementById('bulkPlanTotalDisplay');
                        const totalVal = parseFloat(d.plan.total_amount);
                        if (totalDisp) totalDisp.innerText = window.INST_CURRENCY_SYMBOL + ' ' + totalVal.toLocaleString();

                        const customInput = document.getElementById('bulkCustomAmount');
                        if (customInput) customInput.value = totalVal;
                    }

                    breakdown.classList.remove('d-none');
                }

                const manualSelect = document.getElementById('feeTypeSelect');
                if (manualSelect) manualSelect.value = "";
            }
        }).catch(() => { if (planSection) planSection.style.opacity = '1'; });
    };

    window.recalculatePlanTotal = function(context = 'single') {
        let total = 0;
        const itemsSelector = (context === 'bulk') ? '#bulkItemsList .plan-item-check:checked' : '#itemsList .plan-item-check:checked';
        document.querySelectorAll(itemsSelector).forEach(cb => {
            const amt = parseFloat(cb.dataset.amount || cb.value) || 0;
            total += amt;
        });

        if (context === 'bulk') {
            const totalDisp = document.getElementById('bulkPlanTotalDisplay');
            if (totalDisp) totalDisp.innerText = window.INST_CURRENCY_SYMBOL + ' ' + total.toLocaleString();

            const customInput = document.getElementById('bulkCustomAmount');
            if (customInput) customInput.value = total;
        } else {
            const amountInput = document.querySelector('#createInvoiceForm input[name="amount"]');
            if (amountInput) amountInput.value = total.toFixed(2);
        }
    };

    window.resetFeeDropdown = function(input) {
        const form = input.closest('form');
        const select = form ? form.querySelector('select') : null;
        if (select) select.value = "";
    };

    // --- Payment Method ---
    window.selectMethod = function(val, el) {
        document.getElementById('selectedMethod').value = val;
        document.querySelectorAll('.method-card').forEach(c => c.classList.remove('active'));
        el.classList.add('active');
    };

    // --- Sort Table ---
    window.sortFeeInvoicesTable = function(colIdx, th) {
        const table = th.closest('table');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const rows = Array.from(tbody.querySelectorAll('tr'));
        const asc = th.dataset.sort !== 'asc';
        th.dataset.sort = asc ? 'asc' : 'desc';
        rows.sort((a, b) => {
            const aText = a.cells[colIdx]?.textContent.trim() ?? '';
            const bText = b.cells[colIdx]?.textContent.trim() ?? '';
            const aNum = parseFloat(aText.replace(/[^0-9.-]/g, ''));
            const bNum = parseFloat(bText.replace(/[^0-9.-]/g, ''));
            if (!isNaN(aNum) && !isNaN(bNum)) return asc ? aNum - bNum : bNum - aNum;
            return asc ? aText.localeCompare(bText) : bText.localeCompare(aText);
        });
        rows.forEach(r => tbody.appendChild(r));
    };

    // --- Search & Filter ---
    var searchTimer = null;
    window.searchInvoices = function(e, page = 1) {
        if (searchTimer) clearTimeout(searchTimer);
        const input = document.getElementById('invoiceSearch');
        const filter = document.getElementById('filterDeptTech');
        const sessFilter = document.getElementById('filterSession');
        const statusFilter = document.getElementById('filterStatus');
        const typeFilter = document.getElementById('filterRecordType');
        const q = input ? input.value.trim() : "";
        const dt = filter ? filter.value : "";
        const fs = sessFilter ? sessFilter.value : "all";
        const st = statusFilter ? statusFilter.value : "all";
        const ft = typeFilter ? typeFilter.value : "all";
        const url = `fee_invoices.php?q_inv=${encodeURIComponent(q)}&filter_dt=${encodeURIComponent(dt)}&f_sess=${encodeURIComponent(fs)}&f_status=${encodeURIComponent(st)}&f_type=${encodeURIComponent(ft)}&page=${page}&limit=${window.currentLimit || 25}`;

        const executeNav = () => {
            if (window.invoiceNavInflight) return;
            window.invoiceNavInflight = true;
            if (typeof loadModule === 'function') {
                loadModule(url);
            } else {
                window.location.href = url;
            }
            setTimeout(() => { window.invoiceNavInflight = false; }, 350);
        };

        if (e && (e.key === 'Enter' || e.type === 'change')) {
            executeNav();
        } else if (!e) {
            executeNav();
        } else {
            searchTimer = setTimeout(executeNav, 400);
        }
    };

    // --- CSV Export (Opens in Preview) ---
    window.exportToCsv = function() {
        const input = document.getElementById('invoiceSearch');
        const sessFilter = document.getElementById('filterSession');
        const dtFilter = document.getElementById('filterDeptTech');
        const statusFilter = document.getElementById('filterStatus');
        const typeFilter = document.getElementById('filterRecordType');

        const q = input ? input.value.trim() : "";
        const fs = sessFilter ? sessFilter.value : "all";
        const dt = dtFilter ? dtFilter.value : "";
        const stat = statusFilter ? statusFilter.value : "all";
        const type = typeFilter ? typeFilter.value : "all";

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_invoice_preview';

        const fields = {
            source: 'invoices',
            doc_type: 'csv',
            csrf_token: window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '',
            q_inv: q,
            f_sess: fs,
            filter_dt: dt,
            f_status: stat,
            f_type: type
        };

        for (const [key, val] of Object.entries(fields)) {
            const inputEl = document.createElement('input');
            inputEl.type = 'hidden';
            inputEl.name = key;
            inputEl.value = val;
            form.appendChild(inputEl);
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();

        if (typeof window.showToast === 'function') {
            window.showToast('Opening CSV preview in new tab...', 'success');
        }
    };

    // --- PDF Export (Opens in Preview) ---
    window.exportToPdf = function() {
        const input = document.getElementById('invoiceSearch');
        const sessFilter = document.getElementById('filterSession');
        const dtFilter = document.getElementById('filterDeptTech');
        const statusFilter = document.getElementById('filterStatus');
        const typeFilter = document.getElementById('filterRecordType');

        const q = input ? input.value.trim() : "";
        const fs = sessFilter ? sessFilter.value : "all";
        const dt = dtFilter ? dtFilter.value : "";
        const stat = statusFilter ? statusFilter.value : "all";
        const type = typeFilter ? typeFilter.value : "all";

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_invoice_preview';

        const fields = {
            source: 'invoices',
            doc_type: 'pdf',
            csrf_token: window.currentCsrfToken || document.querySelector('input[name="csrf_token"]')?.value || '',
            q_inv: q,
            f_sess: fs,
            filter_dt: dt,
            f_status: stat,
            f_type: type
        };

        for (const [key, val] of Object.entries(fields)) {
            const inputEl = document.createElement('input');
            inputEl.type = 'hidden';
            inputEl.name = key;
            inputEl.value = val;
            form.appendChild(inputEl);
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();

        if (typeof window.showToast === 'function') {
            window.showToast('Opening PDF document preview in new tab...', 'success');
        }
    };

    // --- Discount ---
    window.openDiscountModal = function(id) {
        document.getElementById('discInvId').value = id;
        var modal = new bootstrap.Modal(document.getElementById('discountModal'));
        modal.show();
    };

    window.submitDiscount = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const btn = e.target.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('discountModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(d.message || 'Discount applied successfully', 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                if (typeof showToast === 'function') showToast(d.message, 'danger');
                if (btn) btn.disabled = false;
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Network error while applying discount.', 'danger');
            if (btn) btn.disabled = false;
        });
    };

    // --- Split Invoice ---
    if (typeof currentSplitTotal === 'undefined') var currentSplitTotal = 0;
    if (typeof currentInvoiceDueDate === 'undefined') var currentInvoiceDueDate = '';

    window.splitInvoice = function(id, total, originalDueDate) {
        safeConfirm('Split Invoice', 'Are you sure you want to split this invoice? You will be able to set custom due dates.', function() {
            document.getElementById('splitInvId').value = id;
            currentSplitTotal = total;
            currentInvoiceDueDate = originalDueDate || new Date().toISOString().split('T')[0];
            document.getElementById('splitTotalDisplay').innerText = total.toLocaleString();
            document.getElementById('splitParts').value = 2;
            window.updateSplitPreview();
            let modalEl = document.getElementById('splitModal');
            if (modalEl && modalEl.parentNode !== document.body) document.body.appendChild(modalEl);
            new bootstrap.Modal(document.getElementById('splitModal')).show();
        });
    };

    window.updateSplitPreview = function() {
        const parts = parseInt(document.getElementById('splitParts').value);
        const container = document.getElementById('datesContainer');
        container.innerHTML = '';
        const baseAmount = Math.round((currentSplitTotal / parts) * 100) / 100;
        const remainder = Math.round((currentSplitTotal - (baseAmount * parts)) * 100) / 100;
        let baseDateObj = new Date(currentInvoiceDueDate);
        for (let i = 1; i <= parts; i++) {
            let amount = baseAmount;
            if (i === 1) amount += remainder;
            let rowDate = new Date(baseDateObj);
            if (i > 1) rowDate.setMonth(baseDateObj.getMonth() + (i - 1));
            let dateStr = rowDate.toISOString().split('T')[0];
            const row = document.createElement('div');
            row.className = 'd-flex align-items-center gap-2 mb-2';
            row.innerHTML = `<div class="badge bg-white text-secondary border split-badge-num">#${i}</div><div class="flex-grow-1"><input type="date" name="due_dates[]" class="form-control form-control-sm fw-bold text-dark" value="${dateStr}" required></div><div class="fw-bold text-dark small split-amount-col">${amount.toLocaleString()}</div>`;
            container.appendChild(row);
        }
    };

    window.submitSplit = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const btn = e.target.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...'; }
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('splitModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                setTimeout(() => { if (typeof loadModule === 'function') loadModule(window.MODULE_SELF); }, 500);
            } else {
                if (typeof showToast === 'function') showToast(d.message, 'danger');
                if (btn) { btn.disabled = false; btn.innerHTML = 'Confirm &amp; Split'; }
            }
        }).catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Network error while splitting invoice.', 'danger');
            if (btn) { btn.disabled = false; btn.innerHTML = 'Confirm &amp; Split'; }
        });
    };

    // --- Late Fee Scanner ---
    window.openScannerModal = function() {
        var el = document.getElementById('scannerModal');
        var modal = bootstrap.Modal.getOrCreateInstance(el);
        modal.show();

        document.getElementById('scanInit').classList.remove('d-none');
        document.getElementById('scanLoading').classList.add('d-none');
        document.getElementById('scanResult').classList.add('d-none');
        document.getElementById('scanZero').classList.add('d-none');
    };

    window.startScannerScan = function() {
        document.getElementById('scanInit').classList.add('d-none');
        document.getElementById('scanLoading').classList.remove('d-none');
        document.getElementById('scanResult').classList.add('d-none');
        document.getElementById('scanZero').classList.add('d-none');

        const fd = new FormData();
        fd.append('action', 'scan_late_fees');
        fd.append('csrf_token', window.currentCsrfToken);

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            document.getElementById('scanLoading').classList.add('d-none');
            if (d.count > 0) {
                document.getElementById('lateCount').innerText = d.count;
                document.getElementById('lateVol').innerText = parseFloat(d.pending_vol).toLocaleString();
                document.getElementById('scanResult').classList.remove('d-none');
            } else {
                const zeroMsg = document.querySelector('#scanZero .text-muted');
                if (zeroMsg) zeroMsg.innerText = d.message || 'No overdue invoices found.';
                document.getElementById('scanZero').classList.remove('d-none');
            }
        }).catch(() => {
            document.getElementById('scanLoading').classList.add('d-none');
            document.getElementById('scanInit').classList.remove('d-none');
            if (typeof showToast === 'function') showToast('Scanner failed to reach server.', 'danger');
        });
    };

    window.submitLateFee = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const btn = e.target.querySelector('button[type="submit"]');
        safeConfirm('Apply Late Fees', 'Are you sure you want to apply penalties to all overdue invoices?', function() {
            if (btn) { btn.disabled = true; btn.innerText = 'Applying...'; }
            const fd = new FormData(e.target);
            fd.set('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('scannerModal'));
                    if (modal) modal.hide();
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger');
                    if (btn) { btn.disabled = false; btn.innerText = 'Process Automatic Late Fees'; }
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof showToast === 'function') showToast('Network error while applying late fees.', 'danger');
                if (btn) { btn.disabled = false; btn.innerText = 'Process Automatic Late Fees'; }
            });
        });
    };

    // --- Student Ledger ---
    window.openLedger = function(studentId, retried) {
        const modal = new bootstrap.Modal(document.getElementById('ledgerModal'));
        modal.show();
        const body = document.getElementById('ledgerTableBody');
        body.innerHTML = '<tr><td colspan="6" class="text-center py-5"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';
        const fd = new FormData();
        fd.append('action', 'get_student_ledger');
        fd.append('student_id', studentId);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (isCsrfError(d) && !retried) {
                return window.openLedger(studentId, true);
            }
            if (d.status === 'success') {
                document.getElementById('ledgerStudentName').innerText = d.student.name;
                document.getElementById('ledgerStudentMeta').innerText = `${d.student.class_name} Class | Roll No: ${d.student.roll_no}`;
                document.getElementById('lgTotalBilled').innerText = window.INST_CURRENCY_CODE + ' ' + parseFloat(d.summary.total_billed).toLocaleString();
                document.getElementById('lgTotalPaid').innerText = window.INST_CURRENCY_CODE + ' ' + parseFloat(d.summary.total_paid).toLocaleString();
                document.getElementById('lgBalance').innerText = window.INST_CURRENCY_CODE + ' ' + parseFloat(d.summary.balance).toLocaleString();
                body.innerHTML = '';
                if (!d.history || d.history.length === 0) { body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted small">No history found.</td></tr>'; }
                else {
                    d.history.forEach(row => {
                        const rawDate = row.created_at ? new Date(row.created_at) : null;
                        const date = (rawDate && !isNaN(rawDate) && rawDate.getFullYear() > 0) ? rawDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'N/A';
                        const safeTitle = escapeHtml(row.title || '');
                        let statusBadge = `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger px-3 fees-status-small">Unpaid</span>`;
                        if (row.status === 'paid') statusBadge = `<span class="badge rounded-pill bg-success bg-opacity-10 text-success px-3 fees-status-small">Paid</span>`;
                        if (row.status === 'partial') statusBadge = `<span class="badge rounded-pill bg-warning bg-opacity-10 text-warning px-3 fees-status-small">Partial</span>`;
                        const tr = document.createElement('tr');
                        tr.innerHTML = `<td class="small py-3 ps-3 text-muted">${date}</td><td><div class="fw-bold text-dark small">${safeTitle}</div></td><td class="small fw-bold text-end">${window.INST_CURRENCY_CODE} ${parseFloat(row.total_amount).toLocaleString()}</td><td class="small text-muted text-end">${window.INST_CURRENCY_CODE} ${parseFloat(row.discount_amount || 0).toLocaleString()}</td><td class="small text-success fw-bold text-end">${window.INST_CURRENCY_CODE} ${parseFloat(row.paid_amount).toLocaleString()}</td><td class="text-center">${statusBadge}</td>`;
                        body.appendChild(tr);
                    });
                }
                const payBody = document.getElementById('ledgerPaymentBody');
                payBody.innerHTML = '';
                if (d.payments && d.payments.length > 0) {
                    d.payments.forEach(pay => {
                        const rawPayDate = pay.payment_date ? new Date(pay.payment_date) : null;
                        const payDate = (rawPayDate && !isNaN(rawPayDate) && rawPayDate.getFullYear() > 0) ? rawPayDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'N/A';
                        const safePayTitle = escapeHtml(pay.invoice_title || '');
                        const safeMethod = escapeHtml(pay.payment_method || '');
                        const tr = document.createElement('tr');
                        tr.innerHTML = `<td class="py-3 ps-3 text-muted ledger-date-cell">${payDate}</td><td class="py-3 fw-bold text-dark">${safePayTitle} <span class="text-muted">#${pay.invoice_id}</span></td><td><span class="badge bg-light text-dark border">${safeMethod.toUpperCase()}</span></td><td class="py-3 text-end fw-bold text-success pe-3"><div class="d-flex align-items-center justify-content-end gap-3"><span>${window.INST_CURRENCY_SYMBOL} ${parseFloat(pay.amount).toLocaleString()}</span><button type="button" class="btn btn-link text-danger p-0 text-decoration-none small" data-fee-action="void-payment" data-id="${pay.id}" data-amount="${parseFloat(pay.amount)}" title="Void Payment"><i class="fas fa-undo-alt"></i></button></div></td>`;
                        payBody.appendChild(tr);
                    });
                } else { payBody.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted small">No payment records found.</td></tr>'; }
            } else { if (typeof showToast === 'function') showToast(d.message, 'danger'); }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Network error while loading student ledger.', 'danger');
        });
    };

    window.voidPayment = function(payId, amount) {
        safeConfirm('Void Payment', `Void this payment of ${amount}? This will revert the invoice balance.`, function() {
            const fd = new FormData();
            fd.append('action', 'void_payment');
            fd.append('payment_id', payId);
            fd.append('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status === 'success') {
                    if (typeof showToast === 'function') showToast(d.message, 'success');
                    const modalEl = document.getElementById('ledgerModal');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                } else { if (typeof showToast === 'function') showToast(d.message, 'danger'); }
            })
            .catch(err => {
                console.error(err);
                if (typeof showToast === 'function') showToast('Network error while voiding payment.', 'danger');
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
        const logoUrl = window.institutionLogo ? new URL(window.institutionLogo, window.location.href).href : '';
        const instLogo = logoUrl ? `<img src="${escapeHtml(logoUrl)}" class="inst-logo" alt="">` : '';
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

    // --- Print Challan ---
    function postPrintChallan(token) {
        const form = document.createElement('form');
        form.method = 'POST';

        const targetUrl = window.SAUrls ? window.SAUrls.appPath('print-challan') : 'print-challan';

        form.action = targetUrl;
        form.target = '_blank';

        const tokenInput = document.createElement('input');
        tokenInput.type = 'hidden';
        tokenInput.name = 'token';
        tokenInput.value = token || '';
        form.appendChild(tokenInput);

        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = 'csrf_token';
        csrfInput.value = window.currentCsrfToken || '';
        form.appendChild(csrfInput);

        document.body.appendChild(form);
        form.submit();
        form.remove();
    }

    function postBulkPrintTokens(tokens) {
        const cleanTokens = Array.isArray(tokens)
            ? tokens.map(token => String(token || '').trim()).filter(Boolean)
            : [];
        if (cleanTokens.length === 0) {
            if (typeof showToast === 'function') showToast('No printable installment vouchers found.', 'warning');
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (window.SAUrls && typeof window.SAUrls.appPath === 'function')
            ? window.SAUrls.appPath('print-bulk-challans')
            : (typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl('print_bulk_challans.php') : 'print-bulk-challans');
        form.target = '_blank';

        cleanTokens.forEach((token) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'tokens[]';
            input.value = token;
            form.appendChild(input);
        });

        const csrf = document.createElement('input');
        csrf.type = 'hidden';
        csrf.name = 'csrf_token';
        csrf.value = window.currentCsrfToken || '';
        form.appendChild(csrf);

        document.body.appendChild(form);
        form.submit();
        form.remove();
    }

    function escapeSelectorValue(value) {
        return window.CSS && typeof window.CSS.escape === 'function'
            ? window.CSS.escape(String(value))
            : String(value).replace(/["\\]/g, '\\$&');
    }

    window.toggleInstallmentGroup = function(groupId, button) {
        if (!groupId) return;
        const escapedGroupId = escapeSelectorValue(groupId);
        const rows = document.querySelectorAll(`.invoice-installment-child[data-parent-group="${escapedGroupId}"]`);
        if (rows.length === 0) {
            if (typeof showToast === 'function') showToast('No voucher rows found for this invoice.', 'warning');
            return;
        }

        const willOpen = Array.from(rows).some(row => row.classList.contains('d-none'));
        rows.forEach(row => row.classList.toggle('d-none', !willOpen));

        const parentRow = button ? button.closest('.invoice-installment-summary') : document.querySelector(`.invoice-installment-summary[data-installment-group="${escapedGroupId}"]`);
        if (parentRow) parentRow.classList.toggle('is-open', willOpen);

        if (button) {
            button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            button.setAttribute('title', willOpen ? 'Hide vouchers' : 'Show vouchers');
            const icon = button.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-chevron-down', !willOpen);
                icon.classList.toggle('fa-chevron-up', willOpen);
            }
        }
    };

    window.printInstallmentGroup = function(tokenCsv) {
        postBulkPrintTokens(String(tokenCsv || '').split(','));
    };

    // --- Global Event Listeners ---
    if (window.FinanceInvoiceClickHandler) document.removeEventListener('click', window.FinanceInvoiceClickHandler);
    if (window.FinanceInvoiceSubmitHandler) document.removeEventListener('submit', window.FinanceInvoiceSubmitHandler, true);
    if (window.FinanceInvoiceChangeHandler) document.removeEventListener('change', window.FinanceInvoiceChangeHandler);
    if (window.FinanceInvoiceSearchKeyHandler) document.removeEventListener('keydown', window.FinanceInvoiceSearchKeyHandler);

    window.FinanceInvoiceClickHandler = function(e) {
        const clearSearch = e.target.closest('.btn-search-clear');
        if (clearSearch) {
            const input = clearSearch.parentElement?.querySelector('#invoiceSearch');
            if (input) {
                input.value = '';
                clearSearch.classList.remove('is-visible');
                input.focus();
            }
            return;
        }

        const trigger = e.target.closest('[data-fee-action]');
        if (!trigger) {
            if (!e.target.closest('.sa-export-dropdown')) closeExportMenus();
            return;
        }
        if (!trigger.closest('.finance-container, .modal, #invoiceToolbar')) return;

        const action = trigger.dataset.feeAction;
        if (action !== 'recalculate-plan-total') e.preventDefault();

        switch (action) {
            case 'toggle-export-menu':
                e.stopPropagation();
                return toggleExportMenu(trigger);
            case 'open-voucher-ref': return window.openVoucherRefModal();
            case 'collect-admission-voucher': return window.collectAdmissionVoucher(trigger);
            case 'show-bulk-modal': return window.showBulkModal();
            case 'show-create-invoice-modal': return window.showCreateInvoiceModal();
            case 'show-admission-voucher-modal': return window.showAdmissionVoucherModal();
            case 'open-scanner-modal': return window.openScannerModal();
            case 'start-scanner-scan': return window.startScannerScan();
            case 'export-csv':
                closeExportMenus();
                return window.exportToCsv();
            case 'export-pdf':
                closeExportMenus();
                return window.exportToPdf();
            case 'refresh-module': return (typeof loadModule === 'function') ? loadModule(window.MODULE_SELF || 'fee_invoices.php') : null;
            case 'sort-table': return window.sortFeeInvoicesTable(Number(trigger.dataset.column), trigger);
            case 'open-payment-modal':
                return window.openPaymentModal(JSON.parse(trigger.dataset.invoice || '{}'));
            case 'split-invoice':
                return window.splitInvoice(Number(trigger.dataset.id), Number(trigger.dataset.total), trigger.dataset.dueDate);
            case 'open-discount-modal': return window.openDiscountModal(trigger.dataset.id);
            case 'print-challan': return postPrintChallan(trigger.dataset.token);
            case 'toggle-installment-group': return window.toggleInstallmentGroup(trigger.dataset.groupId, trigger);
            case 'print-installment-group': return window.printInstallmentGroup(trigger.dataset.tokens);
            case 'open-ledger': return window.openLedger(Number(trigger.dataset.studentId));
            case 'resend-email': return window.resendInvoiceEmail(Number(trigger.dataset.id));
            case 'resend-sms': return window.resendInvoiceSMS(Number(trigger.dataset.id));
            case 'delete-invoice': return window.deleteInvoice(Number(trigger.dataset.id));
            case 'page-search': return window.searchInvoices(null, Number(trigger.dataset.page || 1));
            case 'bulk-print': return window.bulkPrintSelected();
            case 'bulk-mark-paid': return window.bulkMarkAsPaid();
            case 'bulk-delete': return window.deleteSelectedInvoices();
            case 'select-method': return window.selectMethod(trigger.dataset.method, trigger);
            case 'toggle-manual-fields':
                return document.getElementById('manualFields')?.classList.toggle('d-none');
            case 'recalculate-plan-total':
                return setTimeout(() => window.recalculatePlanTotal(trigger.dataset.context || 'single'), 0);
            case 'print-ledger': return window.printLedger();
            case 'void-payment': return window.voidPayment(Number(trigger.dataset.id), Number(trigger.dataset.amount));
        }
    };

    window.FinanceInvoiceSubmitHandler = function(e) {
        const form = e.target.closest('form[data-fee-submit]');
        if (!form) return;

        switch (form.dataset.feeSubmit) {
            case 'submit-payment': return window.submitPayment(e);
            case 'find-invoice-by-ref': return window.findInvoiceByRef(e);
            case 'submit-bulk-gen': return window.submitBulkGen(e);
            case 'submit-admission-voucher': return window.submitAdmissionVoucher(e);
            case 'submit-create-invoice': return window.submitCreateInvoice(e);
            case 'submit-split': return window.submitSplit(e);
            case 'submit-discount': return window.submitDiscount(e);
            case 'submit-late-fee': return window.submitLateFee(e);
        }
    };

    window.FinanceInvoiceChangeHandler = function(e) {
        const el = e.target;
        if (['filterSession', 'filterDeptTech', 'filterStatus', 'filterRecordType'].includes(el.id)) return window.searchInvoices(e);
        if (el.id === 'selectAllInvoices') return window.toggleAllInvoices(el);
        if (el.classList.contains('invoice-check')) return window.updateToolbar();
        if (el.id === 'bulkBillingMode') { window.toggleBulkBilling(el); return window.updateBulkCount(); }
        if (el.id === 'feePlanSelect') return window.autoFillFromPlan(el);
        if (el.id === 'bulkPlanSelect') return window.autoFillFromPlan(el, 'bulk');
        if (el.id === 'feeTypeSelect') return window.autoFillInvoice(el);
    };

    window.FinanceInvoiceSearchKeyHandler = function(e) {
        if (e.key !== 'Enter') return;
        if (e.target.id === 'invoiceSearch') {
            e.preventDefault();
            return window.searchInvoices(e);
        }
        if (e.target.id === 'stdSearchInput') {
            e.preventDefault();
            return window.filterStudents(e.target);
        }
    };

    window.FinanceInvoiceInputHandler = function(e) {
        if (e.target && e.target.id === 'invoiceSearch') {
            e.target.closest('.search-input-clearable')?.classList.toggle('has-value', !!e.target.value);
            e.target.parentElement?.querySelector('.btn-search-clear')?.classList.toggle('is-visible', !!e.target.value);
            return;
        }
        if (e.target && e.target.id === 'stdSearchInput') {
            return window.filterStudents(e.target);
        }
    };

    if (!window.feeInvoicesDelegatedEventsBound) {
        window.feeInvoicesDelegatedEventsBound = true;
        document.addEventListener('click', function(e) {
            if (typeof window.FinanceInvoiceDropdownCloseHandler === 'function') {
                window.FinanceInvoiceDropdownCloseHandler(e);
            }
            if (typeof window.FinanceInvoiceClickHandler === 'function') {
                window.FinanceInvoiceClickHandler(e);
            }
        });
        document.addEventListener('submit', function(e) {
            if (typeof window.FinanceInvoiceSubmitHandler === 'function') {
                window.FinanceInvoiceSubmitHandler(e);
            }
        }, true);
        document.addEventListener('change', function(e) {
            if (typeof window.FinanceInvoiceChangeHandler === 'function') {
                window.FinanceInvoiceChangeHandler(e);
            }
        });
        document.addEventListener('keydown', function(e) {
            if (typeof window.FinanceInvoiceSearchKeyHandler === 'function') {
                window.FinanceInvoiceSearchKeyHandler(e);
            }
        });
        document.addEventListener('input', function(e) {
            if (typeof window.FinanceInvoiceInputHandler === 'function') {
                window.FinanceInvoiceInputHandler(e);
            }
        });
        window.addEventListener('resize', closeExportMenus);
    }

    // Restore focus if search is populated
    if (document.getElementById('invoiceSearch')) {
        const searchVal = document.getElementById('invoiceSearch').value;
        if (searchVal) {
            document.getElementById('invoiceSearch').focus();
            document.getElementById('invoiceSearch').setSelectionRange(searchVal.length, searchVal.length);
        }
    }

    const autoOpenPaymentId = Number(window.AUTO_OPEN_PAYMENT_INVOICE_ID || 0);
    if (autoOpenPaymentId > 0) {
        window.AUTO_OPEN_PAYMENT_INVOICE_ID = 0;
        const paymentButton = Array.from(document.querySelectorAll('.invoice-btn-pay[data-invoice]')).find(button => {
            try {
                return Number(JSON.parse(button.dataset.invoice || '{}').id || 0) === autoOpenPaymentId;
            } catch (_) {
                return false;
            }
        });
        if (paymentButton) {
            try {
                window.openPaymentModal(JSON.parse(paymentButton.dataset.invoice || '{}'));
            } catch (_) {
                if (typeof showToast === 'function') showToast('Unable to open this invoice for payment.', 'error');
            }
        }
    }
})(window.FinanceModule);
