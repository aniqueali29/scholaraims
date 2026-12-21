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

function formatDisplayDate(value, fallback = '—') {
    const raw = String(value ?? '').trim();
    if (!raw || raw.startsWith('0000-00-00')) return fallback;
    const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    const date = match
        ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
        : new Date(raw);
    if (Number.isNaN(date.getTime())) return fallback;
    const month = new Intl.DateTimeFormat('en-US', { month: 'short' }).format(date);
    return `${String(date.getDate()).padStart(2, '0')}-${month}-${date.getFullYear()}`;
}

function formatDisplayMonth(value, fallback = '—') {
    const raw = String(value ?? '').trim();
    if (!raw) return fallback;
    const match = raw.match(/^(\d{4})-(\d{2})/);
    if (!match) return fallback;
    const date = new Date(Number(match[1]), Number(match[2]) - 1, 1);
    const month = new Intl.DateTimeFormat('en-US', { month: 'short' }).format(date);
    return `${month}-${date.getFullYear()}`;
}

function formatDisplayPeriodText(value) {
    return String(value ?? '').replace(/(^|\D)(\d{4})-(0[1-9]|1[0-2])(?!-\d)/g, (match, prefix, year, month) => (
        `${prefix}${formatDisplayMonth(`${year}-${month}`, `${year}-${month}`)}`
    ));
}

    function isCsrfError(data) {
        return data && data.status === 'error' && /security token/i.test(data.message || '');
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
    const MAX_BULK_INVOICE_ACTIONS = 200;
    window.invoiceNavInflight = false;

    window.openDeferredInvoicePayment = function() {
        const autoOpenPaymentId = Number(window.AUTO_OPEN_PAYMENT_INVOICE_ID || 0);
        if (autoOpenPaymentId <= 0) return;
        const paymentButton = Array.from(document.querySelectorAll('.invoice-btn-pay[data-invoice]')).find(button => {
            try {
                return Number(JSON.parse(button.dataset.invoice || '{}').id || 0) === autoOpenPaymentId;
            } catch (_) {
                return false;
            }
        });
        if (!paymentButton) return;
        window.AUTO_OPEN_PAYMENT_INVOICE_ID = 0;
        try {
            window.openPaymentModal(JSON.parse(paymentButton.dataset.invoice || '{}'));
        } catch (_) {
            if (typeof showToast === 'function') showToast('Unable to open this invoice for payment.', 'error');
        }
    };

    window.loadInitialInvoices = async function() {
        const root = document.getElementById('invoiceDeferredRoot');
        if (!root || root.dataset.loading === '1' || root.dataset.loaded === '1') return;
        root.dataset.loading = '1';
        try {
            const response = await fetch(root.dataset.url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }
            });
            if (!response.ok) throw new Error(`Invoices request failed (${response.status}).`);
            if (!root.isConnected) return;
            root.innerHTML = await response.text();
            root.dataset.loaded = '1';
            root.classList.remove('invoice-loading-shell', 'placeholder-glow');
            root.removeAttribute('aria-busy');
            const fragment = root.querySelector('#invoice-list-fragment');
            window.currentPage = Number(fragment?.dataset.currentPage || window.currentPage || 1);
            window.currentLimit = Number(fragment?.dataset.currentLimit || window.currentLimit || 25);
            document.querySelectorAll('[data-invoice-deferred-action]').forEach(button => { button.disabled = false; });
            if (typeof window.enhanceSearchBoxes === 'function') window.enhanceSearchBoxes(root);
            window.openDeferredInvoicePayment();
        } catch (error) {
            if (!root.isConnected) return;
            root.innerHTML = `<div class="alert alert-danger d-flex align-items-center justify-content-between gap-3"><span>${escapeHtml(error.message || 'Unable to load invoices.')}</span><button type="button" class="btn btn-sm btn-outline-danger" data-fee-action="retry-invoice-content">Retry</button></div>`;
        } finally {
            if (root.isConnected) root.dataset.loading = '0';
        }
    };

    fm.payModal = fm.payModal || null;
    fm.bulkModal = fm.bulkModal || null;
    fm.scheduledBillingModal = fm.scheduledBillingModal || null;
    fm.createInvModal = fm.createInvModal || null;
    fm.vRefModal = fm.vRefModal || null;
    fm.paymentVoucherBalance = 0;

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
        const transactionReference = document.getElementById('paymentTransactionRef');
        if (transactionReference) transactionReference.required = defaultMethod !== 'cash';
        document.getElementById('paymentReferenceRequired')?.classList.toggle('d-none', defaultMethod === 'cash');
        document.querySelectorAll('#payModal .method-card').forEach(card => {
            card.classList.toggle('active', card.dataset.method === defaultMethod);
        });
        window.updateBankClaimMode?.(defaultMethod);
        document.getElementById('payInvId').value = inv.id;
        document.getElementById('payStudentName').innerText = inv.student_name;
        const meta = document.getElementById('payStudentMeta');
        if (meta) meta.innerText = (inv.class_name || 'N/A') + ' Class | Roll #' + (inv.roll_no || 'N/A');
        const ref = document.getElementById('payInvRef');
        if (ref) ref.innerText = '#' + inv.id + (inv.consumer_number ? ' (' + inv.consumer_number + ')' : '');
        const pending = Math.max(0, parseFloat(inv.balance_amount ?? (parseFloat(inv.total_amount) - parseFloat(inv.paid_amount))));
        const payable = pending + Math.max(0, Number(inv.carried_balance || 0));
        fm.paymentVoucherBalance = payable;
        document.getElementById('payOutstanding').innerText = window.INST_CURRENCY_SYMBOL + ' ' + payable.toFixed(2);
        const amountInput = document.getElementById('payAmount');
        amountInput.value = payable.toFixed(2);
        amountInput.oninput = window.updatePaymentOverridePanel;
        const overrideOtp = document.getElementById('paymentOverrideOtp');
        if (overrideOtp) overrideOtp.value = '';
        const documentedMultiInvoice = document.getElementById('documentedMultiInvoice');
        if (documentedMultiInvoice) {
            documentedMultiInvoice.checked = false;
            documentedMultiInvoice.onchange = window.updatePaymentOverridePanel;
        }
        if (transactionReference) transactionReference.oninput = window.updatePaymentOverridePanel;
        window.updatePaymentOverridePanel();
        const paid = document.getElementById('payAlreadyPaid');
        if (paid) paid.innerText = window.INST_CURRENCY_SYMBOL + ' ' + parseFloat(inv.paid_amount).toFixed(2);
        const paymentDate = document.getElementById('paymentDate');
        if (paymentDate) {
            paymentDate.value = window.INSTITUTION_TODAY || paymentDate.defaultValue;
            paymentDate.max = window.INSTITUTION_TODAY || paymentDate.max;
        }
        var modal = getModal('payModal');
        if (modal) { fm.payModal = modal; modal.show(); }
    };

    window.updatePaymentOverridePanel = function() {
        const amount = Number(document.getElementById('payAmount')?.value || 0);
        const isExcess = amount > Number(fm.paymentVoucherBalance || 0) + 0.004;
        const panel = document.getElementById('paymentOverridePanel');
        const otp = document.getElementById('paymentOverrideOtp');
        const documented = document.getElementById('documentedMultiInvoice');
        const otpWrap = document.getElementById('paymentOverrideOtpWrap');
        const collectionHint = document.getElementById('documentedCollectionHint');
        const method = document.getElementById('selectedMethod')?.value || 'cash';
        const reference = document.getElementById('paymentTransactionRef')?.value.trim() || '';
        const documentedReady = isExcess && Boolean(documented?.checked) && method !== 'cash' && reference !== '';
        const needsImmediateOverride = isExcess && method === 'cash';
        panel?.classList.toggle('d-none', !needsImmediateOverride);
        otpWrap?.classList.toggle('d-none', documentedReady);
        if (otp) {
            otp.required = needsImmediateOverride && !documentedReady;
            if (!isExcess) otp.value = '';
        }
        if (collectionHint && isExcess && documented?.checked) {
            collectionHint.textContent = method === 'cash'
                ? 'Cash above the selected balance still requires staff-email verification.'
                : (reference === ''
                    ? 'Enter the physical voucher or deposit reference below to use documented allocation.'
                    : 'Ready: this single collection will be allocated in order and remain one collection in reports.');
        } else if (collectionHint) {
            collectionHint.textContent = 'Select this only when the full amount, received date, and unique reference match the physical voucher.';
        }
    };

    window.requestPaymentOverrideOtp = function() {
        const invoiceId = Number(document.getElementById('payInvId')?.value || 0);
        const button = document.getElementById('paymentOverrideSendOtp');
        if (!invoiceId || !button || button.disabled) return;
        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Sending...';

        const data = new FormData();
        data.set('action', 'request_payment_override_otp');
        data.set('invoice_id', String(invoiceId));
        data.set('csrf_token', window.currentCsrfToken || '');
        fetch(window.ACTION_HUB, { method: 'POST', body: data })
            .then(parseFeeResponse)
            .then(result => {
                if (result.status !== 'success') throw new Error(result.message || 'Unable to send verification code.');
                const hint = document.getElementById('paymentOverrideHint');
                if (hint && result.otp_email) hint.textContent = `Code sent to ${result.otp_email}.`;
                document.getElementById('paymentOverrideOtp')?.focus();
                if (typeof showToast === 'function') showToast(result.message, 'success');
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to send verification code.', 'danger');
            })
            .finally(() => {
                button.disabled = false;
                button.innerHTML = original;
            });
    };

    window.submitPayment = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        if (btn?.disabled) return false;
        const unconfirmed = 'Payment not confirmed. Check payment history and bank reconciliation before retrying.';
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
            const claimId = Number(d?.claim_id);
            const receiptId = Number(d?.payment_id);
            const isClaim = Number.isSafeInteger(claimId) && claimId > 0;
            if (d?.status === 'success' && (isClaim || (Number.isSafeInteger(receiptId) && receiptId > 0))) {
                if (fm.payModal) fm.payModal.hide();
                const message = isClaim
                    ? 'Bank claim #' + claimId + '. ' + (d.message || 'Check bank reconciliation before collecting again.')
                    : 'Receipt #' + receiptId + '. ' + (d.message || 'Payment recorded.');
                if (typeof showToast === 'function') showToast(message, isClaim ? 'warning' : 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            } else {
                if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
                if (typeof showToast === 'function') showToast(d?.status === 'error' && d.message ? d.message + ' ' + unconfirmed : unconfirmed, 'danger');
            }
        }).catch(err => {
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            console.error("Payment Submission Error:", err);
            if (typeof showToast === 'function') showToast(unconfirmed, 'danger');
        });

        return false;
    };

    // --- Bulk Generate ---
    window.showBulkModal = function() {
        if (document.getElementById('scheduledBillingModal')?.classList.contains('show') && fm.scheduledBillingModal) {
            fm.scheduledBillingModal.hide();
        }
        var modal = getModal('bulkModal');
        if (modal) {
            fm.bulkModal = modal;
            modal.show();
            const form = document.getElementById('bulkForm');
            if (form) {
                form.reset();
                const msg = document.getElementById('bulkMsg');
                if (msg) msg.innerHTML = '';
                window.updateBulkOneOffSummary(0);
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
        const btn = document.getElementById('bulkStandaloneBtn');
        if (!btn) return;
        const fd = bulkOneOffFormData('bulk_generate');
        if (!fd) return;
        if (fd.get('billing_mode') !== 'fixed') {
            return false;
        }
        const structure = document.getElementById('bulkStructureSelect');
        if (!structure?.value || !form.reportValidity()) return false;
        fd.set('csrf_token', window.currentCsrfToken);
        const option = structure.options[structure.selectedIndex];
        const templateTitle = option?.textContent?.trim() || 'the selected fee';
        const countElement = document.getElementById('bulkStudentCount');
        const count = Number(countElement?.dataset.count || 0);
        const dueDate = String(fd.get('due_date') || '');

        safeConfirm(
            'Issue Bulk One-off Fees',
            `Issue ${templateTitle} to ${count.toLocaleString()} selected student(s) with due date ${dueDate}? Duplicate invoices will be skipped.`,
            () => {
                const originalText = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Issuing...';
                fetch(window.ACTION_HUB, { method: 'POST', body: fd })
                .then(parseFeeResponse)
                .then(d => {
                    if (d.status === 'success') {
                        if (fm.bulkModal) fm.bulkModal.hide();
                        if (typeof showToast === 'function') showToast(d.message, 'success');
                        if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                    } else {
                        const msg = document.getElementById('bulkMsg');
                        if (msg) {
                            msg.innerHTML = '<div class="alert alert-danger border-0 small py-2 mt-2"><i class="fas fa-exclamation-circle me-2"></i><span></span></div>';
                            msg.querySelector('span').textContent = d.message || 'Error';
                        }
                    }
                }).catch(err => {
                    console.error(err);
                    const msg = document.getElementById('bulkMsg');
                    if (msg) msg.innerHTML = `<div class="alert alert-danger border-0 small py-2 mt-2">Network Error: Failed to reach server.</div>`;
                }).finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                });
            }
        );
        return false;
    };

    window.updateBulkOneOffSummary = function(count) {
        const select = document.getElementById('bulkStructureSelect');
        const option = select?.options[select.selectedIndex];
        const amount = Number(option?.dataset.amount || 0);
        const safeCount = Number.isFinite(Number(count)) ? Number(count) : 0;
        const head = option?.value ? (option.dataset.head || option.textContent.trim()) : 'Not selected';
        const headEl = document.getElementById('bulkSelectedHead');
        const totalEl = document.getElementById('bulkProjectedTotal');
        if (headEl) headEl.textContent = head;
        if (totalEl) {
            totalEl.textContent = `${window.INST_CURRENCY_SYMBOL} ${(amount * safeCount).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        }
    };

    function resetBulkOneOffPreview() {
        const key = document.getElementById('bulkOneOffPreviewKey');
        if (key) key.value = '';
        const countBadge = document.getElementById('bulkStudentCount');
        if (countBadge) {
            countBadge.textContent = '0';
            countBadge.dataset.count = '0';
        }
        const eligible = document.getElementById('bulkEligibleCount');
        if (eligible) eligible.textContent = '';
        document.getElementById('bulkOneOffStudentPreview')?.classList.add('d-none');
        const bulkRows = document.getElementById('bulkOneOffStudentRows');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(bulkRows);
        bulkRows?.replaceChildren();
        const selectAll = document.getElementById('selectAllBulkOneOff');
        if (selectAll) { selectAll.checked = false; selectAll.indeterminate = false; }
        const issueButton = document.getElementById('bulkStandaloneBtn');
        const exportButton = document.getElementById('exportBulkOneOffBtn');
        if (issueButton) issueButton.disabled = true;
        if (exportButton) exportButton.disabled = true;
        window.updateBulkOneOffSummary(0);
    }

    function bulkOneOffFormData(action) {
        const form = document.getElementById('bulkForm');
        if (!form) return null;
        const fd = new FormData(form);
        fd.set('action', action);
        fd.set('csrf_token', window.currentCsrfToken);
        document.querySelectorAll('.bulk-one-off-student-check:checked').forEach(input => {
            fd.append('selected_student_ids[]', input.value);
        });
        return fd;
    }

    function updateBulkOneOffSelectionState() {
        const checks = Array.from(document.querySelectorAll('.bulk-one-off-student-check'));
        const selected = checks.filter(input => input.checked);
        const countBadge = document.getElementById('bulkStudentCount');
        if (countBadge) {
            countBadge.textContent = selected.length.toLocaleString();
            countBadge.dataset.count = String(selected.length);
        }
        const eligible = document.getElementById('bulkEligibleCount');
        if (eligible) eligible.textContent = `${checks.length.toLocaleString()} eligible`;
        const total = selected.reduce((sum, input) => sum + Number(input.dataset.amount || 0), 0);
        const totalEl = document.getElementById('bulkProjectedTotal');
        if (totalEl) totalEl.textContent = `${window.INST_CURRENCY_SYMBOL} ${total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        const selectAll = document.getElementById('selectAllBulkOneOff');
        if (selectAll) {
            selectAll.checked = checks.length > 0 && selected.length === checks.length;
            selectAll.indeterminate = selected.length > 0 && selected.length < checks.length;
        }
        const enabled = selected.length > 0;
        const issueButton = document.getElementById('bulkStandaloneBtn');
        const exportButton = document.getElementById('exportBulkOneOffBtn');
        if (issueButton) issueButton.disabled = !enabled;
        if (exportButton) exportButton.disabled = !enabled;
    }

    function renderBulkOneOffStudents(rows) {
        const tbody = document.getElementById('bulkOneOffStudentRows');
        const preview = document.getElementById('bulkOneOffStudentPreview');
        if (!tbody || !preview) return;
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(tbody);
        tbody.replaceChildren();
        rows.forEach(row => {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td><input type="checkbox" class="form-check-input bulk-one-off-student-check" value="${Number(row.student_id || 0)}" data-amount="${Number(row.amount || 0)}" checked aria-label="Select ${escapeHtml(row.student_name || 'student')}"></td>`
                + `<td><div class="fw-bold">${escapeHtml(row.student_name)}</div><div class="small text-muted">${escapeHtml(row.roll_no || 'No roll number')}</div></td>`
                + `<td>${escapeHtml(row.class_name || '')}${row.section ? ` <span class="small text-muted">(${escapeHtml(row.section)})</span>` : ''}</td>`
                + `<td>${escapeHtml(row.technology_name || row.department_name || '')}</td>`
                + `<td class="text-end fw-bold">${escapeHtml(window.INST_CURRENCY_SYMBOL)} ${Number(row.amount || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>`
                + `<td class="text-primary fw-bold">${escapeHtml(row.status_label || 'Ready')}</td>`;
            tbody.appendChild(tr);
        });
        preview.classList.toggle('d-none', rows.length === 0);
        tbody.querySelectorAll('.bulk-one-off-student-check').forEach(input => {
            input.addEventListener('change', updateBulkOneOffSelectionState);
        });
        const selectAll = document.getElementById('selectAllBulkOneOff');
        if (selectAll) {
            selectAll.onchange = () => {
                tbody.querySelectorAll('.bulk-one-off-student-check').forEach(input => { input.checked = selectAll.checked; });
                updateBulkOneOffSelectionState();
            };
        }
        updateBulkOneOffSelectionState();
    }

    window.previewBulkOneOffRun = function(button) {
        const form = document.getElementById('bulkForm');
        if (!form) return;
        const countBadge = document.getElementById('bulkStudentCount');
        const issueButton = document.getElementById('bulkStandaloneBtn');
        const exportButton = document.getElementById('exportBulkOneOffBtn');
        const structure = document.getElementById('bulkStructureSelect');
        if (!structure?.value) {
            resetBulkOneOffPreview();
            return;
        }
        if (!form.reportValidity()) return;
        const original = button?.innerHTML || '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Previewing';
        }
        if (countBadge) countBadge.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        if (issueButton) issueButton.disabled = true;
        if (exportButton) exportButton.disabled = true;
        const preview = document.getElementById('bulkOneOffStudentPreview');
        const previewRows = document.getElementById('bulkOneOffStudentRows');
        preview?.classList.remove('d-none');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showBulkOneOffRows(previewRows);
        const fd = bulkOneOffFormData('preview_bulk_one_off_run');

        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.status === 'success') {
                const count = Number(d.count || 0);
                const previewKey = document.getElementById('bulkOneOffPreviewKey');
                if (previewKey) previewKey.value = String(d.preview_key || '');
                renderBulkOneOffStudents(Array.isArray(d.rows) ? d.rows : []);
                const msg = document.getElementById('bulkMsg');
                if (msg) msg.textContent = count > 0 ? 'Preview is ready for audit, export, or issuance.' : 'No eligible students remain for this fee and due date.';
            } else {
                resetBulkOneOffPreview();
                const msg = document.getElementById('bulkMsg');
                if (msg) msg.textContent = d.message || 'Unable to preview one-off fee candidates.';
            }
        }).catch(() => {
            resetBulkOneOffPreview();
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.textContent = 'Network error while previewing one-off fee candidates.';
        }).finally(() => {
            if (button) {
                button.disabled = false;
                button.innerHTML = original;
            }
        });
    };

    window.updateBulkCount = function() {
        resetBulkOneOffPreview();
        window.previewBulkOneOffRun();
    };

    function resetPackageBalancePreview() {
        const key = document.getElementById('bulkPreviewKey');
        if (key) key.value = '';
        document.getElementById('bulkPackagePreview')?.classList.add('d-none');
        const issue = document.getElementById('bulkIssueBtn');
        if (issue) { issue.disabled = true; issue.classList.add('d-none'); }
    }

    function packageBalanceFormData(action) {
        const form = document.getElementById('bulkForm');
        if (!form) return null;
        const fd = new FormData(form);
        fd.set('action', action);
        fd.set('csrf_token', window.currentCsrfToken);
        return fd;
    }

    window.previewPackageBalanceRun = function(button) {
        const fd = packageBalanceFormData('preview_package_balance_run');
        if (!fd) return;
        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Previewing';
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (data.status !== 'success') throw new Error(data.message || 'Unable to preview package charges.');
                const count = Number(data.count || 0);
                const total = Number(data.total || 0);
                const skipped = Number(data.skipped_count || 0);
                const key = document.getElementById('bulkPreviewKey');
                if (key) key.value = String(data.preview_key || '');
                const preview = document.getElementById('bulkPackagePreview');
                if (preview) {
                    preview.textContent = `${count.toLocaleString()} invoices • ${window.INST_CURRENCY_SYMBOL} ${total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}${skipped ? ` • ${skipped} skipped because their arrangement needs editing` : ''}`;
                    preview.classList.remove('d-none');
                }
                const countBadge = document.getElementById('bulkStudentCount');
                if (countBadge) countBadge.textContent = count.toLocaleString();
                const issue = document.getElementById('bulkIssueBtn');
                if (issue) { issue.disabled = count < 1; issue.classList.remove('d-none'); }
            })
            .catch(error => {
                resetPackageBalancePreview();
                const msg = document.getElementById('bulkMsg');
                if (msg) msg.textContent = error.message;
            })
            .finally(() => { button.disabled = false; button.innerHTML = original; });
    };

    window.issuePackageBalanceRun = function(button) {
        const fd = packageBalanceFormData('issue_package_balance_run');
        if (!fd || button.disabled) return;
        safeConfirm('Issue Package Invoices', 'Create exactly the package charges shown in the preview and open them for printing?', () => {
            const original = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Issuing';
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
                .then(parseFeeResponse)
                .then(data => {
                    if (data.status !== 'success') throw new Error(data.message || 'Unable to issue package invoices.');
                    fm.bulkModal?.hide();
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    if (Array.isArray(data.tokens) && data.tokens.length) postBulkPrintTokens(data.tokens);
                    if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                })
                .catch(error => {
                    const msg = document.getElementById('bulkMsg');
                    if (msg) msg.textContent = error.message;
                    button.disabled = false;
                })
                .finally(() => { button.innerHTML = original; });
        });
    };

    // --- Scheduled installments / promised balances ---
    function resetScheduledBillingPreview() {
        const previewKey = document.getElementById('scheduledBillingPreviewKey');
        if (previewKey) previewKey.value = '';
        document.getElementById('scheduledBillingEmpty')?.classList.remove('d-none');
        document.getElementById('scheduledBillingPreview')?.classList.add('d-none');
        const rows = document.getElementById('scheduledBillingRows');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(rows);
        if (rows) rows.replaceChildren();
        const selectAll = document.getElementById('selectAllScheduledBilling');
        if (selectAll) { selectAll.checked = false; selectAll.indeterminate = false; }
        const issueBtn = document.getElementById('issueScheduledBillingBtn');
        if (issueBtn) issueBtn.disabled = true;
        const exportBtn = document.getElementById('exportScheduledBillingBtn');
        if (exportBtn) exportBtn.disabled = true;
        const msg = document.getElementById('scheduledBillingMsg');
        if (msg) msg.replaceChildren();
    }

    function syncScheduledBillingMonthControl() {
        const form = document.getElementById('scheduledBillingForm');
        if (!form) return;
        const monthInput = form.elements.billing_month;
        const isFinalSettlement = form.elements.run_type?.value === 'final_settlement';
        const isPromisedBalances = form.elements.run_type?.value === 'promised_balances';
        document.getElementById('scheduledBillingMonthField')?.classList.toggle('d-none', isFinalSettlement);
        document.getElementById('scheduledSettlementMonthNote')?.classList.toggle('d-none', !isFinalSettlement);
        document.getElementById('scheduledPromiseSetup')?.classList.toggle('d-none', !isPromisedBalances);
        if (!isPromisedBalances) setPromiseManagerActive(false);
        if (monthInput) {
            monthInput.disabled = isFinalSettlement;
            monthInput.required = !isFinalSettlement;
        }
        const closingMonth = Math.max(1, Math.min(12, Number(form.dataset.finalSettlementMonth || 4)));
        const monthName = new Intl.DateTimeFormat(undefined, { month: 'long' }).format(new Date(2000, closingMonth - 1, 1));
        const text = document.getElementById('scheduledSettlementMonthText');
        if (text) text.textContent = `${monthName} — year determined by the active academic session`;
    }

    function selectedPromiseAssignmentIds() {
        return Array.from(document.querySelectorAll('.promise-candidate-check:checked'))
            .map(input => Number(input.value || 0))
            .filter(id => id > 0);
    }

    function updatePromiseSelectionState() {
        const selected = selectedPromiseAssignmentIds().length;
        const button = document.getElementById('assignPromiseDatesBtn');
        if (button) {
            button.disabled = selected === 0;
            button.textContent = selected > 0 ? `Assign date to selected (${selected})` : 'Assign date to selected';
        }
        const all = document.getElementById('selectAllPromiseCandidates');
        const enabled = Array.from(document.querySelectorAll('.promise-candidate-check:not(:disabled)'));
        if (all) {
            all.checked = enabled.length > 0 && enabled.every(input => input.checked);
            all.indeterminate = enabled.some(input => input.checked) && !all.checked;
        }
    }

    function syncPromiseOverrideSelection() {
        const override = document.getElementById('bulkPromiseOverride')?.checked === true;
        document.querySelectorAll('.promise-candidate-check[data-existing="1"]').forEach(input => {
            input.disabled = !override;
            if (!override) input.checked = false;
        });
        updatePromiseSelectionState();
    }

    function clearPromiseCandidates() {
        document.getElementById('promiseCandidateArea')?.classList.add('d-none');
        document.getElementById('promiseCandidateRows')?.replaceChildren();
        const summary = document.getElementById('promiseCandidateSummary');
        if (summary) summary.textContent = '';
        updatePromiseSelectionState();
    }

    function setPromiseManagerMessage(message, type) {
        const target = document.getElementById('promiseManagerMsg');
        if (!target) return;
        target.replaceChildren();
        if (!message) return;
        const alert = document.createElement('div');
        alert.className = `alert alert-${type || 'danger'} py-2 mb-0`;
        alert.textContent = message;
        target.appendChild(alert);
    }

    function setPromiseManagerActive(active) {
        document.querySelector('#scheduledBillingModal .billing-run-modal')?.classList.toggle('promise-manager-active', Boolean(active));
        if (active) setPromiseManagerMessage('', 'danger');
    }

    window.closePromiseDateManager = function() {
        setPromiseManagerActive(false);
        clearPromiseCandidates();
    };

    window.loadPromiseDateCandidates = function(button) {
        const fd = scheduledBillingFormData('get_promise_date_candidates');
        if (!fd || !button) return;
        setPromiseManagerActive(true);
        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Loading';
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (data.status !== 'success') throw new Error(data.message || 'Unable to load eligible students.');
                const rows = Array.isArray(data.rows) ? data.rows : [];
                const tbody = document.getElementById('promiseCandidateRows');
                if (tbody) {
                    tbody.replaceChildren();
                    rows.forEach(row => {
                        const tr = document.createElement('tr');
                        const hasExisting = Boolean(row.has_existing_promise);
                        tr.innerHTML = `<td><input type="checkbox" class="form-check-input promise-candidate-check" value="${Number(row.assignment_id || 0)}" data-existing="${hasExisting ? '1' : '0'}" aria-label="Select ${escapeHtml(row.student_name || 'student')}"></td>`
                            + `<td><div class="fw-bold">${escapeHtml(row.student_name || '')}</div><div class="small text-muted">${escapeHtml(row.roll_no || 'No roll number')}</div></td>`
                            + `<td>${escapeHtml(row.plan_name || 'Fee package')}</td>`
                            + `<td class="text-end fw-bold">${escapeHtml(window.INST_CURRENCY_SYMBOL)} ${Number(row.unbilled_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>`
                            + `<td>${hasExisting ? escapeHtml(formatDisplayDate(row.promise_due_date || row.next_due_date || '', 'Not set')) : '<span class="text-muted">Not set</span>'}</td>`;
                        tbody.appendChild(tr);
                    });
                    if (!rows.length) {
                        const tr = document.createElement('tr');
                        tr.innerHTML = '<td colspan="5" class="text-center text-muted py-3">No eligible deferred balances were found.</td>';
                        tbody.appendChild(tr);
                    }
                }
                const summary = document.getElementById('promiseCandidateSummary');
                if (summary) {
                    const blocked = Number(data.blocked_open_count || 0);
                    summary.textContent = `${rows.length.toLocaleString()} eligible${blocked ? ` · ${blocked.toLocaleString()} excluded because an open challan already exists` : ''}`;
                }
                document.getElementById('promiseCandidateArea')?.classList.remove('d-none');
                syncPromiseOverrideSelection();
            })
            .catch(error => setPromiseManagerMessage(error.message || 'Unable to load eligible students.', 'danger'))
            .finally(() => { button.disabled = false; button.innerHTML = original; });
    };

    window.assignPromiseDates = function(button) {
        const assignmentIds = selectedPromiseAssignmentIds();
        const promiseDate = document.getElementById('bulkPromiseDueDate')?.value || '';
        const reason = document.getElementById('bulkPromiseReason')?.value?.trim() || '';
        if (!assignmentIds.length) return setPromiseManagerMessage('Select at least one eligible student.', 'warning');
        if (!/^\d{4}-\d{2}-\d{2}$/.test(promiseDate)) return setPromiseManagerMessage('Choose a promise due date.', 'warning');
        if (reason.length < 5) return setPromiseManagerMessage('Enter a clear reason of at least 5 characters.', 'warning');
        safeConfirm('Assign Promise Date', `Assign ${promiseDate} to ${assignmentIds.length} selected arrangement(s)? No invoice will be created until you preview and issue the run.`, () => {
            const fd = new FormData();
            fd.set('action', 'assign_promise_dates');
            fd.set('csrf_token', window.currentCsrfToken);
            fd.set('promise_due_date', promiseDate);
            fd.set('reason', reason);
            if (document.getElementById('bulkPromiseOverride')?.checked) fd.set('override_existing', '1');
            assignmentIds.forEach(id => fd.append('assignment_ids[]', String(id)));
            const original = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Assigning';
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
                .then(parseFeeResponse)
                .then(data => {
                    if (data.status !== 'success') throw new Error(data.message || 'Unable to assign promise dates.');
                    const form = document.getElementById('scheduledBillingForm');
                    if (form?.elements?.billing_month) form.elements.billing_month.value = promiseDate.slice(0, 7);
                    setPromiseManagerActive(false);
                    clearPromiseCandidates();
                    resetScheduledBillingPreview();
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    window.previewScheduledBillingRun(document.querySelector('[data-fee-action="preview-scheduled-billing"]'));
                })
                .catch(error => setPromiseManagerMessage(error.message || 'Unable to assign promise dates.', 'danger'))
                .finally(() => { button.disabled = false; button.innerHTML = original; });
        });
    };

    function scheduledBillingFormData(action) {
        const form = document.getElementById('scheduledBillingForm');
        if (!form) return null;
        const fd = new FormData(form);
        fd.set('action', action);
        fd.set('csrf_token', window.currentCsrfToken);
        document.querySelectorAll('.scheduled-billing-check:checked').forEach(input => {
            fd.append('selected_assignment_ids[]', input.value);
        });
        return fd;
    }

    function updateScheduledBillingSelectionState() {
        const checks = Array.from(document.querySelectorAll('.scheduled-billing-check'));
        const selected = checks.filter(input => input.checked);
        const countEl = document.getElementById('scheduledBillingCount');
        const countLabelEl = document.getElementById('scheduledBillingCountLabel');
        const unissuedEl = document.getElementById('scheduledBillingUnissued');
        const totalEl = document.getElementById('scheduledBillingTotal');
        const accountTotalEl = document.getElementById('scheduledBillingAccountTotal');
        if (countLabelEl) countLabelEl.textContent = 'Selected records';
        if (countEl) countEl.textContent = selected.length.toLocaleString();
        if (unissuedEl) unissuedEl.textContent = selected.length.toLocaleString();
        const total = selected.reduce((sum, input) => sum + Number(input.dataset.amount || 0), 0);
        const accountTotal = selected.reduce((sum, input) => sum + Number(input.dataset.accountOutstanding || 0), 0);
        if (totalEl) totalEl.textContent = `${window.INST_CURRENCY_SYMBOL} ${total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        if (accountTotalEl) accountTotalEl.textContent = `${window.INST_CURRENCY_SYMBOL} ${accountTotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        const selectAll = document.getElementById('selectAllScheduledBilling');
        if (selectAll) {
            selectAll.checked = checks.length > 0 && selected.length === checks.length;
            selectAll.indeterminate = selected.length > 0 && selected.length < checks.length;
        }
        const enabled = selected.length > 0;
        const issueBtn = document.getElementById('issueScheduledBillingBtn');
        const exportBtn = document.getElementById('exportScheduledBillingBtn');
        if (issueBtn) issueBtn.disabled = !enabled;
        if (exportBtn) exportBtn.disabled = !enabled;
    }

    function setScheduledBillingMessage(message, type) {
        const target = document.getElementById('scheduledBillingMsg');
        if (!target) return;
        target.replaceChildren();
        if (!message) return;
        const alert = document.createElement('div');
        alert.className = `alert alert-${type || 'danger'} py-2 mb-0`;
        alert.textContent = message;
        target.appendChild(alert);
    }

    function renderScheduledBillingPreview(data) {
        const previewKey = document.getElementById('scheduledBillingPreviewKey');
        if (previewKey) previewKey.value = String(data.preview_key || '');
        if (data.run_type === 'final_settlement' && /^\d{4}-\d{2}$/.test(String(data.month || ''))) {
            const [year, month] = String(data.month).split('-').map(Number);
            const period = formatDisplayMonth(`${year}-${String(month).padStart(2, '0')}`);
            const settlementText = document.getElementById('scheduledSettlementMonthText');
            if (settlementText) settlementText.textContent = `${period} — from Finance Settings`;
        }
        const empty = document.getElementById('scheduledBillingEmpty');
        const preview = document.getElementById('scheduledBillingPreview');
        if (empty) empty.classList.add('d-none');
        if (preview) preview.classList.remove('d-none');
        const count = Number(data.count || 0);
        const unissued = Number(data.unissued_count || 0);
        const total = Number(data.total || 0);
        const accountTotal = Number(data.account_outstanding_total || 0);
        const existingOpenCount = Number(data.existing_open_count || 0);
        const existingOpenTotal = Number(data.existing_open_total || 0);
        const coveredStudentCount = Number(data.covered_student_count || count);
        const countEl = document.getElementById('scheduledBillingCount');
        const countLabelEl = document.getElementById('scheduledBillingCountLabel');
        const unissuedEl = document.getElementById('scheduledBillingUnissued');
        const totalEl = document.getElementById('scheduledBillingTotal');
        const accountTotalEl = document.getElementById('scheduledBillingAccountTotal');
        if (countEl) countEl.textContent = (data.run_type === 'final_settlement' ? coveredStudentCount : count).toLocaleString();
        if (countLabelEl) countLabelEl.textContent = data.run_type === 'final_settlement' ? 'Students covered' : 'Due records';
        if (unissuedEl) unissuedEl.textContent = unissued.toLocaleString();
        if (totalEl) totalEl.textContent = `${window.INST_CURRENCY_SYMBOL} ${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        if (accountTotalEl) accountTotalEl.textContent = `${window.INST_CURRENCY_SYMBOL} ${accountTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

        const tbody = document.getElementById('scheduledBillingRows');
        if (tbody) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(tbody);
            tbody.replaceChildren();
            const rows = Array.isArray(data.rows) ? data.rows : [];
            rows.forEach(row => {
                    const tr = document.createElement('tr');
                    const status = row.issued_at ? 'Already issued' : 'Ready';
                    const statusClass = row.issued_at ? 'text-muted' : 'text-primary fw-bold';
                    tr.innerHTML = `<td><input type="checkbox" class="form-check-input scheduled-billing-check" value="${Number(row.assignment_id || 0)}" data-amount="${Number(row.balance_amount || 0)}" data-account-outstanding="${Number(row.account_outstanding_amount || 0)}" checked aria-label="Select ${escapeHtml(row.student_name || 'student')}"></td>`
                        + `<td><div class="fw-bold">${escapeHtml(row.student_name)}</div><div class="small text-muted">${escapeHtml(row.roll_no || 'No roll number')}</div></td>`
                        + `<td>${escapeHtml(row.arrangement_label)} <span class="small text-muted">${escapeHtml(row.installment_no || '')}/${escapeHtml(row.installment_count || '')}</span></td>`
                        + `<td>${escapeHtml(formatDisplayDate(row.due_date))}</td>`
                        + `<td class="text-end">${escapeHtml(window.INST_CURRENCY_SYMBOL)} ${Number(row.existing_open_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>`
                        + `<td class="text-end">${escapeHtml(window.INST_CURRENCY_SYMBOL)} ${Number(row.unbilled_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>`
                        + `<td class="text-end fw-bold">${escapeHtml(window.INST_CURRENCY_SYMBOL)} ${Number(row.balance_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>`
                        + `<td class="${statusClass}">${status}</td>`;
                    tbody.appendChild(tr);
                });
            tbody.querySelectorAll('.scheduled-billing-check').forEach(input => input.addEventListener('change', updateScheduledBillingSelectionState));
            const selectAll = document.getElementById('selectAllScheduledBilling');
            if (selectAll) {
                selectAll.onchange = () => {
                    tbody.querySelectorAll('.scheduled-billing-check').forEach(input => { input.checked = selectAll.checked; });
                    updateScheduledBillingSelectionState();
                };
            }
            if (rows.length === 0) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 8;
                td.className = 'text-center text-muted py-4';
                td.textContent = 'No eligible unbilled charge exists for this run. Existing invoices are not duplicated.';
                tr.appendChild(td);
                tbody.appendChild(tr);
            }
            updateScheduledBillingSelectionState();
        }
        const skipped = Number(data.skipped_count || 0);
        if (data.run_type === 'final_settlement' && existingOpenCount > 0) {
            setScheduledBillingMessage(
                `${existingOpenCount.toLocaleString()} student(s) already have unpaid challans totalling ${window.INST_CURRENCY_SYMBOL} ${existingOpenTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}. Those balances are included in Account outstanding and will not be invoiced twice.`,
                'info'
            );
        } else if (skipped > 0) {
            const reasons = Object.entries(data.skipped_reasons || {})
                .map(([reason, value]) => `${String(reason).replaceAll('_', ' ')}: ${Number(value).toLocaleString()}`)
                .join('; ');
            setScheduledBillingMessage(`${skipped.toLocaleString()} arrangement(s) were skipped safely${reasons ? ` (${reasons})` : ''}.`, 'warning');
        }
    }

    window.showScheduledBillingModal = function(studentId = 0, runType = 'monthly_installments', studentLabel = '') {
        const modal = getModal('scheduledBillingModal');
        if (!modal) return;
        fm.scheduledBillingModal = modal;
        resetScheduledBillingPreview();
        const form = document.getElementById('scheduledBillingForm');
        const studentInput = document.getElementById('scheduledBillingStudentId');
        const studentScope = document.getElementById('scheduledBillingStudentScope');
        const normalizedStudentId = Number(studentId || 0);
        if (studentInput) studentInput.value = normalizedStudentId > 0 ? String(normalizedStudentId) : '';
        if (form?.elements?.run_type) form.elements.run_type.value = runType || 'monthly_installments';
        const promiseDate = document.getElementById('bulkPromiseDueDate');
        if (promiseDate) {
            const now = new Date();
            promiseDate.min = new Date(now.getTime() - (now.getTimezoneOffset() * 60000)).toISOString().slice(0, 10);
        }
        setPromiseManagerActive(false);
        setPromiseManagerMessage('', 'danger');
        clearPromiseCandidates();
        syncScheduledBillingMonthControl();
        if (studentScope) {
            studentScope.textContent = normalizedStudentId > 0
                ? `Student-only run: ${studentLabel || `Student #${normalizedStudentId}`}`
                : '';
            studentScope.classList.toggle('d-none', normalizedStudentId <= 0);
        }
        if (document.getElementById('bulkModal')?.classList.contains('show') && fm.bulkModal) {
            fm.bulkModal.hide();
            window.setTimeout(() => modal.show(), 180);
            return;
        }
        modal.show();
    };

    window.previewScheduledBillingRun = function(button) {
        const fd = scheduledBillingFormData('preview_scheduled_billing_run');
        if (!fd) return;
        const original = button ? button.innerHTML : '';
        if (button) { button.disabled = true; button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Previewing'; }
        setScheduledBillingMessage('', 'danger');
        document.getElementById('scheduledBillingEmpty')?.classList.add('d-none');
        document.getElementById('scheduledBillingPreview')?.classList.remove('d-none');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showScheduledBillingRows(document.getElementById('scheduledBillingRows'));
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (data.status !== 'success') {
                    resetScheduledBillingPreview();
                    setScheduledBillingMessage(data.message || 'Unable to preview the billing run.', 'danger');
                    return;
                }
                renderScheduledBillingPreview(data);
            })
            .catch(() => {
                resetScheduledBillingPreview();
                setScheduledBillingMessage('Network error while previewing the billing run.', 'danger');
            })
            .finally(() => { if (button) { button.disabled = false; button.innerHTML = original; } });
    };

    async function downloadPreviewCsv(fd, button) {
        const original = button?.innerHTML || '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Exporting';
        }
        try {
            const response = await fetch(window.ACTION_HUB, { method: 'POST', body: fd });
            const contentType = String(response.headers.get('content-type') || '');
            if (!response.ok || contentType.includes('application/json')) {
                const data = await response.json().catch(() => ({}));
                throw new Error(data.message || 'Unable to export this preview.');
            }
            const blob = await response.blob();
            const disposition = String(response.headers.get('content-disposition') || '');
            const match = disposition.match(/filename="?([^";]+)"?/i);
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = match?.[1] || 'billing-preview.csv';
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(link.href);
        } finally {
            if (button) {
                button.disabled = false;
                button.innerHTML = original;
            }
        }
    }

    window.exportScheduledBillingPreview = function(button) {
        const fd = scheduledBillingFormData('export_scheduled_billing_preview');
        if (!fd || !fd.get('preview_key')) return;
        downloadPreviewCsv(fd, button).catch(error => setScheduledBillingMessage(error.message, 'danger'));
    };

    window.exportBulkOneOffPreview = function(button) {
        const fd = bulkOneOffFormData('export_bulk_one_off_preview');
        if (!fd || !fd.get('preview_key')) return;
        downloadPreviewCsv(fd, button).catch(error => {
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.textContent = error.message;
        });
    };

    window.issueScheduledBillingRun = function(button) {
        const fd = scheduledBillingFormData('issue_scheduled_billing_run');
        if (!fd || !button || button.disabled) return;
        safeConfirm(
            'Issue Bulk Scheduled Challans',
            'Issue only the reviewed charges shown in this preview, queue the selected notifications, and open them for printing?',
            () => {
                const original = button.innerHTML;
                button.disabled = true;
                button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Issuing';
                fetch(window.ACTION_HUB, { method: 'POST', body: fd })
                    .then(parseFeeResponse)
                    .then(data => {
                        if (data.status !== 'success') {
                            setScheduledBillingMessage(data.message || 'Unable to issue scheduled challans.', 'danger');
                            button.disabled = false;
                            return;
                        }
                        if (fm.scheduledBillingModal) fm.scheduledBillingModal.hide();
                        if (typeof showToast === 'function') showToast(data.message || 'Scheduled challans issued.', 'success');
                        if (data.run_type === 'final_settlement' && data.billing_run_key) {
                            postFinalSettlementStatements(data.billing_run_key);
                        } else if (Array.isArray(data.tokens) && data.tokens.length > 0) {
                            postBulkPrintTokens(data.tokens);
                        }
                        if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                    })
                    .catch(() => {
                        setScheduledBillingMessage('Network error while issuing scheduled challans.', 'danger');
                        button.disabled = false;
                    })
                    .finally(() => { button.innerHTML = original; });
            }
        );
    };

    // --- Create Invoice ---
    window.showCreateInvoiceModal = function() {
        var modal = getModal('createInvoiceModal');
        if (modal) { fm.createInvModal = modal; modal.show(); }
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
        const assignmentId = fd.get('fee_assignment_id');

        if (!fd.get('student_id')) {
            if (typeof showToast === 'function') showToast('Please select a student', 'warning');
            btn.disabled = false; btn.innerHTML = originalText; return;
        }

        if (assignmentId) {
            if (fd.get('package_amount_mode') === 'fixed' && (!fd.get('package_fixed_amount') || parseFloat(fd.get('package_fixed_amount')) <= 0)) {
                if (typeof showToast === 'function') showToast('Enter a valid package charge amount', 'warning');
                btn.disabled = false; btn.innerHTML = originalText; return;
            }
        } else if (fd.get('invoice_scope') === 'package') {
            if (typeof showToast === 'function') showToast('Select an assigned fee package', 'warning');
            btn.disabled = false; btn.innerHTML = originalText; return;
        } else if (planId) {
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
            const lookupMessage = document.getElementById('voucherLookupMsg');
            if (window.SASkeleton) window.SASkeleton.hide(lookupMessage);
            if (lookupMessage) lookupMessage.innerText = '';
            const afvBox = document.getElementById('admissionVoucherCollectBox');
            if (afvBox) afvBox.classList.add('d-none');
            const paymentNotes = document.getElementById('admissionVoucherPaymentNotes');
            if (paymentNotes) paymentNotes.value = '';
            const emergencyBox = document.getElementById('emergencyVoucherCollectBox');
            if (emergencyBox) emergencyBox.classList.add('d-none');
            document.getElementById('emergencyStudentMatch')?.classList.add('d-none');
            ['emergencyVoucherVerificationCode', 'emergencyVoucherRollNo', 'emergencyVoucherAmount', 'emergencyVoucherNotes', 'emergencyVoucherPurpose', 'emergencyVoucherFeeDescription'].forEach(id => {
                const input = document.getElementById(id);
                if (input) input.value = '';
            });
            const emergencyAmountMode = document.getElementById('emergencyVoucherAmountMode');
            if (emergencyAmountMode) emergencyAmountMode.value = 'due';
            const emergencyAmount = document.getElementById('emergencyVoucherAmount');
            if (emergencyAmount) emergencyAmount.disabled = true;
            const emergencyTarget = document.getElementById('emergencyVoucherFeeTarget');
            if (emergencyTarget) {
                if (window.jQuery && jQuery.fn.select2 && jQuery(emergencyTarget).hasClass('select2-hidden-accessible')) jQuery(emergencyTarget).select2('destroy');
                emergencyTarget.innerHTML = '<option value="">Find the student first</option>';
                emergencyTarget.disabled = true;
            }
            const emergencyHint = document.getElementById('emergencyVoucherAmountHint');
            if (emergencyHint) emergencyHint.textContent = 'Select a fee above to see the amount due.';
            const emergencyPurpose = document.getElementById('emergencyVoucherPurpose');
            if (emergencyPurpose && window.jQuery && jQuery.fn.select2 && jQuery(emergencyPurpose).hasClass('select2-hidden-accessible')) jQuery(emergencyPurpose).val([]).trigger('change');
            modal.show();
        }
    };

    window.showEmergencyVoucherCollect = function(voucher) {
        const box = document.getElementById('emergencyVoucherCollectBox');
        if (!box || !voucher) return;
        document.getElementById('admissionVoucherCollectBox')?.classList.add('d-none');
        const code = voucher.receipt_code || '';
        box.dataset.receiptCode = code;
        const number = document.getElementById('emergencyVoucherNumber');
        if (number) number.textContent = code;
        document.getElementById('emergencyStudentMatch')?.classList.add('d-none');
        const roll = document.getElementById('emergencyVoucherRollNo');
        if (roll) { roll.value = ''; setTimeout(() => roll.focus(), 100); }
        box.classList.remove('d-none');
    };

    window.findEmergencyVoucherStudent = function(button) {
        const box = document.getElementById('emergencyVoucherCollectBox');
        const receiptCode = box?.dataset.receiptCode || '';
        const verificationCode = document.getElementById('emergencyVoucherVerificationCode')?.value.trim() || '';
        const rollNo = document.getElementById('emergencyVoucherRollNo')?.value.trim() || '';
        if (!receiptCode || !verificationCode || !rollNo) {
            if (typeof showToast === 'function') showToast('Enter the security code and the student roll, PA/form reference, or system voucher number.', 'danger');
            return;
        }
        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Searching...';
        const data = new FormData();
        data.set('action', 'lookup_emergency_voucher_student');
        data.set('receipt_code', receiptCode);
        data.set('verification_code', verificationCode);
        data.set('roll_no', rollNo);
        data.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: data })
            .then(parseFeeResponse)
            .then(result => {
                if (result.status !== 'success') throw new Error(result.message || 'Student was not found.');
                const student = result.student || {};
                document.getElementById('emergencyStudentName').textContent = student.name || 'Student';
                document.getElementById('emergencyStudentMeta').textContent = [student.roll_no, student.class_name, student.shift].filter(Boolean).join(' | ');
                const target = document.getElementById('emergencyVoucherFeeTarget');
                if (target) {
                    if (window.jQuery && jQuery.fn.select2 && jQuery(target).hasClass('select2-hidden-accessible')) jQuery(target).select2('destroy');
                    target.innerHTML = '';
                    const targets = result.fee_targets || [];
                    const plans = new Map(targets.filter(item => item.kind === 'assignment').map(item => [Number(item.id), item]));
                    const invoices = targets.filter(item => item.kind === 'invoice');
                    const money = value => `Rs. ${Number(value || 0).toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                    const placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = 'Choose a raised invoice or fee plan';
                    target.appendChild(placeholder);
                    if (invoices.length > 1) {
                        const all = document.createElement('option');
                        all.value = 'invoices:all';
                        all.dataset.kind = 'invoices';
                        all.dataset.ids = invoices.map(item => item.id).join(',');
                        all.dataset.dueAmount = String(invoices.reduce((sum, item) => sum + Number(item.available_amount || 0), 0));
                        all.dataset.fullAmount = all.dataset.dueAmount;
                        all.textContent = `${money(all.dataset.dueAmount)} due · All raised invoices`;
                        target.appendChild(all);
                    }
                    targets.forEach(item => {
                        const option = document.createElement('option');
                        option.value = `${item.kind}:${item.id}`;
                        option.dataset.kind = item.kind;
                        option.dataset.id = item.id;
                        const plan = plans.get(Number(item.assignment_id || 0));
                        option.dataset.dueAmount = String(item.kind === 'assignment' ? item.suggested_amount : item.available_amount || 0);
                        option.dataset.fullAmount = String(item.kind === 'invoice' && plan ? plan.available_amount : item.available_amount || 0);
                        option.textContent = item.kind === 'invoice'
                            ? `${money(item.available_amount)} due · Invoice ${item.label}`
                            : item.kind === 'assignment'
                                ? `${money(item.available_amount)} remaining · Fee plan ${item.label}`
                                : item.label;
                        target.appendChild(option);
                    });
                    target.disabled = false;
                    const syncEmergencyAmount = () => {
                        const mode = document.getElementById('emergencyVoucherAmountMode')?.value || 'due';
                        const selected = target.selectedOptions[0];
                        const due = Number(selected?.dataset.dueAmount || 0);
                        const full = Number(selected?.dataset.fullAmount || 0);
                        const amountInput = document.getElementById('emergencyVoucherAmount');
                        if (amountInput) amountInput.disabled = !selected?.dataset.kind;
                        if (amountInput && mode !== 'custom') amountInput.value = (mode === 'full' ? full : due) > 0 ? (mode === 'full' ? full : due).toFixed(2) : '';
                        const hint = document.getElementById('emergencyVoucherAmountHint');
                        if (hint) hint.textContent = !selected?.dataset.kind
                            ? 'Choose the fee above to see its raised amount and full balance.'
                            : selected.dataset.kind === 'unapplied'
                            ? 'This receipt will remain as student credit until it is allocated to an invoice.'
                            : `${selected.dataset.kind === 'assignment' ? 'Next scheduled installment' : 'Raised invoice due'}: ${money(due)}. Full selected balance: ${money(full)}. Any excess stays as student credit.`;
                    };
                    target.onchange = syncEmergencyAmount;
                    const amountMode = document.getElementById('emergencyVoucherAmountMode');
                    if (amountMode) amountMode.onchange = syncEmergencyAmount;
                    const amountInput = document.getElementById('emergencyVoucherAmount');
                    if (amountInput) amountInput.oninput = () => { if (amountMode) amountMode.value = 'custom'; };
                    const matchedInvoiceId = Number(result.matched_invoice_id || 0);
                    const availablePlans = targets.filter(item => item.kind === 'assignment');
                    target.value = matchedInvoiceId > 0 && targets.some(item => item.kind === 'invoice' && Number(item.id) === matchedInvoiceId)
                        ? `invoice:${matchedInvoiceId}`
                        : invoices.length === 1 ? `invoice:${invoices[0].id}`
                            : invoices.length === 0 && availablePlans.length === 1 ? `assignment:${availablePlans[0].id}` : '';
                    syncEmergencyAmount();
                }
                document.getElementById('emergencyStudentMatch')?.classList.remove('d-none');
                if (window.jQuery && jQuery.fn.select2) {
                    const $purpose = jQuery('#emergencyVoucherPurpose');
                    if (!$purpose.hasClass('select2-hidden-accessible')) $purpose.select2({ width: '100%', dropdownParent: jQuery('#voucherRefModal'), placeholder: 'Select one or more' });
                }
                document.getElementById('emergencyVoucherAmount')?.focus();
            })
            .catch(error => {
                document.getElementById('emergencyStudentMatch')?.classList.add('d-none');
                if (typeof showToast === 'function') showToast(error.message, 'danger');
            })
            .finally(() => { button.disabled = false; button.innerHTML = original; });
    };

    window.collectEmergencyVoucher = function(button) {
        const box = document.getElementById('emergencyVoucherCollectBox');
        const amount = document.getElementById('emergencyVoucherAmount')?.value || '';
        const receivedDate = document.getElementById('emergencyVoucherDate')?.value || '';
        const targetOption = document.getElementById('emergencyVoucherFeeTarget')?.selectedOptions[0];
        const purposes = Array.from(document.getElementById('emergencyVoucherPurpose')?.selectedOptions || []).map(option => option.value).filter(Boolean);
        const feeDescription = document.getElementById('emergencyVoucherFeeDescription')?.value.trim() || '';
        if (Number(amount) <= 0 || !receivedDate || !targetOption?.dataset.kind || !purposes.length || !feeDescription) {
            if (typeof showToast === 'function') showToast('Enter the amount, date, at least one handwritten purpose, description, and official fee target.', 'danger');
            return;
        }
        const original = button.innerHTML;
        const receiptWindow = window.open('about:blank', '_blank');
        if (receiptWindow) receiptWindow.opener = null;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Recording...';
        const data = new FormData();
        data.set('action', 'collect_emergency_voucher');
        data.set('receipt_code', box?.dataset.receiptCode || '');
        data.set('verification_code', document.getElementById('emergencyVoucherVerificationCode')?.value.trim() || '');
        data.set('roll_no', document.getElementById('emergencyVoucherRollNo')?.value.trim() || '');
        data.set('amount', amount);
        data.set('received_date', receivedDate);
        data.set('notes', document.getElementById('emergencyVoucherNotes')?.value.trim() || '');
        data.set('target_kind', targetOption.dataset.kind === 'invoices' ? 'invoice' : targetOption.dataset.kind);
        data.set('target_id', targetOption.dataset.kind === 'invoices' ? (targetOption.dataset.ids || '').split(',')[0] : targetOption.dataset.id || '0');
        if (targetOption.dataset.kind === 'invoices') (targetOption.dataset.ids || '').split(',').filter(Boolean).forEach(id => data.append('target_ids[]', id));
        else if (targetOption.dataset.kind === 'invoice') data.append('target_ids[]', targetOption.dataset.id || '0');
        purposes.forEach(purpose => data.append('fee_purposes[]', purpose));
        data.set('fee_description', feeDescription);
        data.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: data })
            .then(parseFeeResponse)
            .then(result => {
                if (result.status !== 'success') throw new Error(result.message || 'Unable to collect the emergency voucher.');
                if (fm.vRefModal) fm.vRefModal.hide();
                if (typeof showToast === 'function') showToast(result.message || 'Emergency voucher collected.', 'success');
                if (result.receipt_url && receiptWindow) receiptWindow.location.replace(result.receipt_url);
                else if (receiptWindow) receiptWindow.close();
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            })
            .catch(error => {
                if (receiptWindow) receiptWindow.close();
                button.disabled = false;
                button.innerHTML = original;
                if (typeof showToast === 'function') showToast(error.message, 'danger');
            });
    };

    window.showAdmissionVoucherCollect = function(voucher) {
        const box = document.getElementById('admissionVoucherCollectBox');
        if (!box || !voucher) return;
        document.getElementById('emergencyVoucherCollectBox')?.classList.add('d-none');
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
            const voucherStatus = (voucher.status_text || '').toLowerCase();
            btn.disabled = voucherStatus !== 'unpaid';
            btn.innerHTML = btn.disabled
                ? (voucherStatus === 'paid' ? '<i class="fas fa-check-circle me-1"></i> Already Paid' : '<i class="fas fa-lock me-1"></i> Voucher Locked')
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
        fd.append('payment_notes', document.getElementById('admissionVoucherPaymentNotes')?.value || '');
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
        document.getElementById('admissionVoucherCollectBox')?.classList.add('d-none');
        const btn = document.getElementById('findVoucherBtn');
        const msg = document.getElementById('voucherLookupMsg');
        btn.disabled = true; btn.innerText = 'Searching...';
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showVoucherLookup(msg);
        else if (window.SASkeleton) window.SASkeleton.show(msg, 'lookup', 'Searching for voucher');
        else msg.innerText = 'Searching...';
        const fd = new FormData();
        fd.append('action', 'find_invoice_by_ref');
        fd.append('ref', ref);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(msg);
            else if (window.SASkeleton) window.SASkeleton.hide(msg);
            if (isCsrfError(d) && !retried) {
                return window.findInvoiceByRef(e, true);
            }
            btn.disabled = false; btn.innerText = 'Find & Collect';
            if (d.status === 'success') {
                msg.className = 'mt-3 text-center small fw-bold';
                msg.textContent = '';
                if (d.type === 'emergency_voucher') {
                    window.showEmergencyVoucherCollect(d.emergency_voucher);
                } else if (d.type === 'admission_form_voucher') {
                    window.showAdmissionVoucherCollect(d.admission_voucher);
                } else {
                    if (fm.vRefModal) fm.vRefModal.hide();
                    setTimeout(() => openPaymentModal(d.invoice), 350);
                }
            } else {
                msg.className = 'text-danger'; msg.textContent = d.message;
            }
        }).catch(err => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(msg);
            else if (window.SASkeleton) window.SASkeleton.hide(msg);
            btn.disabled = false;
            btn.innerText = 'Find & Collect';
            msg.className = 'text-danger mt-3 text-center small fw-bold';
            msg.textContent = 'Unable to search right now. Please try again.';
            console.error(err);
        });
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

    window.openBulkVoucherReissue = function() {
        const checkboxes = Array.from(document.querySelectorAll('.invoice-check:checked'));
        if (checkboxes.length === 0) return;
        if (checkboxes.length > MAX_BULK_INVOICE_ACTIONS) return showToast(`Select no more than ${MAX_BULK_INVOICE_ACTIONS} invoices at a time.`, 'warning');

        let minimum = new Date();
        minimum.setHours(0, 0, 0, 0);
        checkboxes.forEach(checkbox => {
            if (!checkbox.dataset.dueDate) return;
            const next = new Date(`${checkbox.dataset.dueDate}T00:00:00`);
            next.setDate(next.getDate() + 1);
            if (next > minimum) minimum = next;
        });
        const minDate = `${minimum.getFullYear()}-${String(minimum.getMonth() + 1).padStart(2, '0')}-${String(minimum.getDate()).padStart(2, '0')}`;
        document.getElementById('bulkVoucherReissueCount').textContent = String(checkboxes.length);
        document.getElementById('bulkVoucherReissueIds').innerHTML = checkboxes.map(checkbox => `<input type="hidden" name="ids[]" value="${Number(checkbox.value)}">`).join('');
        const dueInput = document.getElementById('bulkVoucherReissueDueDate');
        dueInput.min = minDate;
        dueInput.value = minDate;
        document.getElementById('bulkVoucherReissueReason').value = '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkVoucherReissueModal')).show();
    };

    window.submitBulkVoucherReissue = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const form = e.target;
        if (!form.reportValidity()) return;
        const button = form.querySelector('button[type="submit"]');
        const originalText = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Issuing...';
        }
        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: formData })
            .then(parseFeeResponse)
            .then(data => {
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                if (data.status !== 'success') throw new Error(data.message || 'Unable to reissue selected vouchers.');
                bootstrap.Modal.getInstance(document.getElementById('bulkVoucherReissueModal'))?.hide();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to reissue selected vouchers.', 'danger');
                if (button) {
                    button.disabled = false;
                    button.innerHTML = originalText;
                }
            });
    };

    window.deleteSelectedInvoices = function() {
        const checkboxes = document.querySelectorAll('.invoice-check:checked');
        if (checkboxes.length === 0) return;
        if (checkboxes.length > MAX_BULK_INVOICE_ACTIONS) return showToast(`Select no more than ${MAX_BULK_INVOICE_ACTIONS} invoices at a time.`, 'warning');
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
        if (checkboxes.length > MAX_BULK_INVOICE_ACTIONS) return showToast(`Select no more than ${MAX_BULK_INVOICE_ACTIONS} invoices at a time.`, 'warning');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkPaymentModal')).show();
    };

    document.getElementById('bulkPaymentForm')?.addEventListener('submit', function(event) {
        event.preventDefault();
        const ids = Array.from(document.querySelectorAll('.invoice-check:checked')).map(cb => cb.value);
        if (!ids.length) return showToast('Select at least one voucher.', 'warning');
        const fd = new FormData(this);
        fd.append('action', 'bulk_mark_paid');
        ids.forEach(id => fd.append('ids[]', id));
        fd.append('csrf_token', window.currentCsrfToken);
        const button = this.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(d => {
                if (d.new_csrf) window.updateCsrfState(d.new_csrf);
                if (d.status !== 'success') throw new Error(d.message || 'Bulk collection failed.');
                bootstrap.Modal.getInstance(document.getElementById('bulkPaymentModal'))?.hide();
                showToast(d.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            })
            .catch(error => showToast(error.message || 'Bulk collection failed.', 'danger'))
            .finally(() => { if (button) button.disabled = false; });
    });

    window.bulkPrintSelected = function() {
        const checkboxes = document.querySelectorAll('.invoice-check:checked');
        if (checkboxes.length === 0) return;
        if (checkboxes.length > MAX_BULK_INVOICE_ACTIONS) return showToast(`Select no more than ${MAX_BULK_INVOICE_ACTIONS} invoices at a time.`, 'warning');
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
    window.filterInvoiceStudents = function(input) {
        if (!input) return;
        const q = input.value;
        const list = document.getElementById('stdMatchList');
        const dropdown = document.getElementById('stdDropdown');
        if (stdSearchTimer) clearTimeout(stdSearchTimer);
        if (q.length < 1) { dropdown.classList.add('d-none'); return; }
        stdSearchTimer = setTimeout(() => {
            const requestId = ++stdSearchRequestId;
            if (list && dropdown) {
                dropdown.classList.remove('d-none');
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.showInvoiceStudentSearch(dropdown);
                else if (window.SASkeleton) window.SASkeleton.show(dropdown, 'lookup', 'Searching students');
            }
            const fd = new FormData();
            fd.append('action', 'search_students');
            fd.append('q', q);
            fd.append('csrf_token', window.currentCsrfToken);
            fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (requestId !== stdSearchRequestId || !list || !dropdown) return;
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(dropdown);
                else if (window.SASkeleton) window.SASkeleton.hide(dropdown);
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
                        li.addEventListener('click', () => window.selectInvoiceStudent(s.id, s.name, s.class_name, s.roll_number, s.fee_plan_id));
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
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(dropdown);
                else if (window.SASkeleton) window.SASkeleton.hide(dropdown);
                console.error('Student search failed:', err);
                dropdown.classList.add('d-none');
                if (typeof showToast === 'function') showToast('Unable to search students. Please try again.', 'danger');
            });
        }, 300);
    };

    window.selectInvoiceStudent = function(id, name, cls, roll, planId) {
        document.getElementById('stdSearchInput').value = name + ' (Roll: ' + roll + ')';
        document.getElementById('hiddenStudentId').value = id;
        document.getElementById('stdDropdown').classList.add('d-none');
        window.loadSingleInvoiceArrangements(id);
    };

    window.setSingleInvoiceScope = function(value) {
        const isPackage = value === 'package';
        const packageSection = document.getElementById('singlePackageSection');
        const standaloneSection = document.getElementById('singleStandaloneSection');
        packageSection?.classList.toggle('d-none', !isPackage);
        standaloneSection?.classList.toggle('d-none', isPackage);
        packageSection?.querySelectorAll('input, select').forEach(control => { control.disabled = !isPackage; });
        standaloneSection?.querySelectorAll('input, select').forEach(control => {
            control.disabled = isPackage || control.id === 'feePlanSelect';
        });
        if (isPackage) {
            const studentId = document.getElementById('hiddenStudentId')?.value;
            if (studentId) window.loadSingleInvoiceArrangements(studentId);
        }
    };

    window.loadSingleInvoiceArrangements = function(studentId) {
        const select = document.getElementById('singleAssignmentSelect');
        if (!select || !studentId) return;
        const section = document.getElementById('singlePackageSection');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showAssignedPackages(section);
        else if (window.SASkeleton) window.SASkeleton.show(section, 'form', 'Loading assigned fee packages');
        select.innerHTML = '<option value="">Loading assigned packages...</option>';
        const fd = new FormData();
        fd.append('action', 'get_student_ledger');
        fd.append('student_id', studentId);
        fd.append('session_id', document.getElementById('filterSession')?.value || '');
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                const rows = Array.isArray(data.package_arrangements) ? data.package_arrangements : [];
                const eligible = rows.filter(row => Number(row.unbilled_balance || 0) > 0 && Number(row.next_installment_no || 0) > 0);
                select.innerHTML = eligible.length
                    ? '<option value="">-- Select assigned package --</option>'
                    : '<option value="">No package balance is ready to invoice</option>';
                eligible.forEach(row => {
                    const option = document.createElement('option');
                    option.value = row.assignment_id;
                    option.textContent = `${row.plan_name} — unbilled ${window.INST_CURRENCY_SYMBOL} ${Number(row.unbilled_balance).toLocaleString()}`;
                    option.dataset.arrangement = JSON.stringify(row);
                    select.appendChild(option);
                });
                window.updateSingleAssignmentSummary();
            })
            .catch(() => {
                select.innerHTML = '<option value="">Unable to load package arrangements</option>';
            })
            .finally(() => {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(section);
                else if (window.SASkeleton) window.SASkeleton.hide(section);
            });
    };

    window.updateSingleAssignmentSummary = function() {
        const select = document.getElementById('singleAssignmentSelect');
        const summary = document.getElementById('singleAssignmentSummary');
        const due = document.getElementById('singlePackageDueDate');
        if (!select || !summary) return;
        const raw = select.selectedOptions[0]?.dataset.arrangement;
        if (!raw) {
            summary.textContent = '';
            return;
        }
        const row = JSON.parse(raw);
        summary.textContent = `Contract ${window.INST_CURRENCY_SYMBOL} ${Number(row.contract_net_amount).toLocaleString()} • Paid ${window.INST_CURRENCY_SYMBOL} ${Number(row.paid_total).toLocaleString()} • Next ${window.INST_CURRENCY_SYMBOL} ${Number(row.next_charge_amount).toLocaleString()}`;
        if (due && row.next_due_date) due.value = row.next_due_date;
    };

    window.updateSinglePackageAmountMode = function(value) {
        const wrap = document.getElementById('singlePackageFixedWrap');
        const input = document.getElementById('singlePackageFixedAmount');
        const isFixed = value === 'fixed';
        wrap?.classList.toggle('d-none', !isFixed);
        if (input) {
            input.disabled = !isFixed;
            input.required = isFixed;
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
        const standalone = val === 'fixed';
        const packageFixed = val === 'package_fixed';
        document.getElementById('bulkPackageFixedSection')?.classList.toggle('d-none', !packageFixed);
        document.getElementById('bulkFixedSection')?.classList.toggle('d-none', !standalone);
        const amount = document.getElementById('bulkCustomAmount');
        if (amount) { amount.required = packageFixed; amount.disabled = !packageFixed; }
        const structure = document.getElementById('bulkStructureSelect');
        if (structure) { structure.required = standalone; structure.disabled = !standalone; }
        document.getElementById('bulkPreviewBtn')?.classList.toggle('d-none', standalone);
        document.getElementById('bulkStandaloneBtn')?.classList.toggle('d-none', !standalone);
        const label = document.getElementById('bulkCountLabel');
        if (label) label.textContent = standalone ? 'Students to invoice (live)' : 'Eligible assigned packages';
        resetPackageBalancePreview();
        window.updateBulkCount();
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
        const reference = document.getElementById('paymentTransactionRef');
        const required = val !== 'cash';
        if (reference) reference.required = required;
        if (!required) {
            const documented = document.getElementById('documentedMultiInvoice');
            if (documented) documented.checked = false;
        }
        document.getElementById('paymentReferenceRequired')?.classList.toggle('d-none', !required);
        window.updateBankClaimMode(val);
        window.updatePaymentOverridePanel();
    };

    window.updateBankClaimMode = function(method) {
        const bank = method !== 'cash';
        document.getElementById('bankClaimNotice')?.classList.toggle('d-none', !bank);
        const button = document.getElementById('paymentSubmitButton');
        if (button) {
            button.innerHTML = bank && window.BANK_RECONCILIATION_REQUIRED
                ? '<i class="fas fa-file-shield me-2"></i>SAVE VERIFICATION-PENDING CLAIM'
                : '<i class="fas fa-check-circle me-2"></i>CONFIRM &amp; RECORD PAYMENT';
        }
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
    var invoiceListRequest = null;
    window.invoiceNavInflight = false;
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
        const params = new URLSearchParams({
            q_inv: q,
            filter_dt: dt,
            f_sess: fs,
            f_status: st,
            f_type: ft,
            page: String(page),
            limit: String(window.currentLimit || 25)
        });
        const url = `fee_invoices.php?${params.toString()}`;

        const executeNav = async () => {
            const currentFragment = document.getElementById('invoice-list-fragment');
            if (!currentFragment || (input && !input.isConnected)) return;
            if (typeof window.fetch !== 'function') {
                if (typeof loadModule === 'function') loadModule(url);
                else window.location.href = url;
                return;
            }

            if (invoiceListRequest) invoiceListRequest.abort();
            const controller = new AbortController();
            invoiceListRequest = controller;
            window.invoiceNavInflight = true;
            currentFragment.classList.add('is-loading');
            document.getElementById('top-loader')?.classList.remove('finished');
            document.getElementById('top-loader')?.classList.add('loading');

            try {
                const response = await fetch(`${url}&ajax=1&fragment=invoice-list`, {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal
                });
                if (!response.ok) throw new Error(`Invoice refresh failed (${response.status}).`);

                const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
                const nextFragment = documentFragment.getElementById('invoice-list-fragment');
                if (!nextFragment) throw new Error('Invoice refresh returned an invalid response.');

                if (!currentFragment.isConnected || controller.signal.aborted) return;
                currentFragment.replaceWith(nextFragment);
                window.currentPage = Number(nextFragment.dataset.currentPage || page);
                window.currentLimit = Number(nextFragment.dataset.currentLimit || window.currentLimit || 25);
                const displayUrl = `${window.location.pathname}?${params.toString()}`;
                window.history.pushState({ module: url }, '', displayUrl);
                if (typeof window.enhanceSearchBoxes === 'function') window.enhanceSearchBoxes(nextFragment);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    if (typeof showToast === 'function') showToast(error.message || 'Could not refresh invoices.', 'error');
                    else console.error(error);
                }
            } finally {
                if (invoiceListRequest === controller) {
                    invoiceListRequest = null;
                    window.invoiceNavInflight = false;
                    document.getElementById('invoice-list-fragment')?.classList.remove('is-loading');
                    document.getElementById('top-loader')?.classList.remove('loading');
                    document.getElementById('top-loader')?.classList.add('finished');
                }
            }
        };

        if (e && (e.key === 'Enter' || e.type === 'change')) {
            executeNav();
        } else if (!e) {
            executeNav();
        } else {
            searchTimer = setTimeout(executeNav, 400);
        }
    };

    function updateInvoiceExportCount() {
        const form = document.getElementById('invoiceExportForm');
        const count = form ? form.querySelectorAll('.invoice-export-column:checked').length : 0;
        const countEl = document.getElementById('invoiceExportSelectedCount');
        if (countEl) countEl.textContent = String(count);
    }

    window.openInvoiceExportModal = function() {
        const modalEl = document.getElementById('invoiceExportModal');
        if (!modalEl || typeof bootstrap === 'undefined') return;
        updateInvoiceExportCount();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    window.setInvoiceExportColumns = function(checked) {
        document.querySelectorAll('#invoiceExportForm .invoice-export-column').forEach(input => {
            input.checked = checked;
        });
        updateInvoiceExportCount();
    };

    // --- Invoice Export (Opens in Preview) ---
    window.submitInvoiceExport = function(e) {
        e.preventDefault();
        const exportForm = e.target;
        const selectedColumns = Array.from(exportForm.querySelectorAll('.invoice-export-column:checked'))
            .map(input => input.value);
        if (!selectedColumns.length) {
            if (typeof window.showToast === 'function') {
                window.showToast('Select at least one column to export.', 'warning');
            }
            return;
        }

        const input = document.getElementById('invoiceSearch');
        const sessFilter = document.getElementById('filterSession');
        const dtFilter = document.getElementById('filterDeptTech');
        const statusFilter = document.getElementById('filterStatus');

        const q = input ? input.value.trim() : "";
        const fs = sessFilter ? sessFilter.value : "all";
        const dt = dtFilter ? dtFilter.value : "";
        const stat = statusFilter ? statusFilter.value : "all";
        const docType = exportForm.querySelector('input[name="doc_type"]:checked')?.value === 'csv' ? 'csv' : 'pdf';

        const fields = {
            csrf_token: window.currentCsrfToken || exportForm.querySelector('input[name="csrf_token"]')?.value || '',
            q_inv: q,
            f_sess: fs,
            filter_dt: dt,
            f_status: stat
        };

        for (const [key, val] of Object.entries(fields)) {
            const inputEl = exportForm.querySelector(`input[name="${key}"]`);
            if (inputEl) inputEl.value = val;
        }

        exportForm.submit();
        bootstrap.Modal.getInstance(document.getElementById('invoiceExportModal'))?.hide();

        if (typeof window.showToast === 'function') {
            window.showToast(`Opening ${docType.toUpperCase()} preview in new tab...`, 'success');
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

    // --- Future payment arrangement editor ---
    window.toggleFutureArrangementMode = function() {
        const mode = document.getElementById('futureArrangementMode')?.value || 'installments';
        const isInstallments = mode === 'installments';
        document.querySelectorAll('.future-arrangement-installment-field').forEach(field => field.classList.toggle('d-none', !isInstallments));
        document.querySelectorAll('.future-arrangement-promise-field').forEach(field => field.classList.toggle('d-none', isInstallments));
        ['futureArrangementCount', 'futureArrangementAmount', 'futureArrangementInterval', 'futureArrangementNextDate'].forEach(id => {
            const control = document.getElementById(id);
            if (control) control.disabled = !isInstallments;
        });
        const promiseDate = document.getElementById('futureArrangementPromiseDate');
        if (promiseDate) promiseDate.disabled = isInstallments;
    };

    window.populateFutureArrangement = function() {
        const select = document.getElementById('futureArrangementAssignment');
        const raw = select?.selectedOptions[0]?.dataset.arrangement;
        if (!raw) return;
        let row;
        try { row = JSON.parse(raw); } catch (_) { return; }
        const mode = ['installments', 'deferred'].includes(row.billing_mode) ? row.billing_mode : 'installments';
        document.getElementById('futureArrangementMode').value = mode;
        document.getElementById('futureArrangementCount').value = Number(row.installment_count || 2);
        document.getElementById('futureArrangementAmount').value = Number(row.recurring_amount || row.next_charge_amount || 0).toFixed(2);
        document.getElementById('futureArrangementInterval').value = Number(row.interval_months || 1);
        document.getElementById('futureArrangementNextDate').value = row.next_due_date || '';
        document.getElementById('futureArrangementPromiseDate').value = row.promise_due_date || row.next_due_date || '';
        document.getElementById('futureArrangementReason').value = '';
        document.getElementById('futureArrangementBalance').textContent = `Contract ${window.INST_CURRENCY_SYMBOL} ${Number(row.contract_net_amount || 0).toLocaleString()} · Paid ${window.INST_CURRENCY_SYMBOL} ${Number(row.paid_total || 0).toLocaleString()} · Unbilled ${window.INST_CURRENCY_SYMBOL} ${Number(row.unbilled_balance || 0).toLocaleString()}`;
        window.toggleFutureArrangementMode();
    };

    window.openFutureArrangementEditor = function(trigger) {
        const studentId = Number(trigger.dataset.studentId || 0);
        if (!studentId) return;
        const modalElement = document.getElementById('futureArrangementModal');
        const select = document.getElementById('futureArrangementAssignment');
        document.getElementById('futureArrangementStudentId').value = studentId;
        document.getElementById('futureArrangementStudent').textContent = trigger.dataset.studentLabel || 'Student payment arrangement';
        document.getElementById('futureArrangementBalance').textContent = '';
        select.innerHTML = '<option value="">Loading arrangements...</option>';
        const today = new Date();
        const localToday = new Date(today.getTime() - (today.getTimezoneOffset() * 60000)).toISOString().slice(0, 10);
        document.getElementById('futureArrangementNextDate').min = localToday;
        document.getElementById('futureArrangementPromiseDate').min = localToday;
        if (modalElement && modalElement.parentNode !== document.body) document.body.appendChild(modalElement);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
        const modalBody = modalElement.querySelector('.modal-body');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showFutureArrangement(modalBody);
        else if (window.SASkeleton) window.SASkeleton.show(modalBody, 'form', 'Loading future payment arrangement');
        const historyRequest = window.loadFutureArrangementHistory(studentId);

        const fd = new FormData();
        fd.append('action', 'get_student_ledger');
        fd.append('student_id', studentId);
        fd.append('session_id', document.getElementById('filterSession')?.value || '');
        fd.append('csrf_token', window.currentCsrfToken);
        const arrangementRequest = fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                if (data.status !== 'success') throw new Error(data.message || 'Unable to load payment arrangements.');
                const arrangements = (Array.isArray(data.package_arrangements) ? data.package_arrangements : [])
                    .filter(row => Number(row.unbilled_balance || 0) > 0);
                select.innerHTML = arrangements.length
                    ? ''
                    : '<option value="">No arrangement with an unbilled balance</option>';
                arrangements.forEach(row => {
                    const option = document.createElement('option');
                    option.value = Number(row.assignment_id);
                    option.textContent = `${row.plan_name || 'Fee package'} — unbilled ${window.INST_CURRENCY_SYMBOL} ${Number(row.unbilled_balance || 0).toLocaleString()}`;
                    option.dataset.arrangement = JSON.stringify(row);
                    select.appendChild(option);
                });
                if (arrangements.length) window.populateFutureArrangement();
            })
            .catch(error => {
                select.innerHTML = '<option value="">Unable to load arrangements</option>';
                if (typeof showToast === 'function') showToast(error.message || 'Unable to load payment arrangements.', 'danger');
            });
        Promise.allSettled([arrangementRequest, historyRequest]).then(() => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
            else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
        });
    };

    window.loadFutureArrangementHistory = function(studentId) {
        const body = document.getElementById('futureArrangementHistory');
        if (!body) return Promise.resolve();
        body.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">Loading history...</td></tr>';
        const fd = new FormData();
        fd.append('action', 'get_fee_arrangement_history');
        fd.append('student_id', studentId);
        fd.append('csrf_token', window.currentCsrfToken);
        return fetch(window.ACTION_HUB, { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(data => {
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                if (data.status !== 'success') throw new Error(data.message || 'Unable to load arrangement history.');
                const history = Array.isArray(data.history) ? data.history : [];
                if (!history.length) {
                    body.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">No arrangement changes recorded.</td></tr>';
                    return;
                }
                const labels = {
                    billing_mode: 'Mode', installment_count: 'Installments', recurring_amount: 'Amount',
                    interval_months: 'Interval', promise_due_date: 'Promise date', next_due_date: 'Next date',
                    arrangement_notes: 'Reason'
                };
                body.innerHTML = history.map(entry => {
                    const summaries = (Array.isArray(entry.changes) ? entry.changes : []).map(change => {
                        const oldTerms = change.old || {};
                        const newTerms = change.new || {};
                        const fields = Object.keys(labels).filter(key => String(oldTerms[key] ?? '') !== String(newTerms[key] ?? ''));
                        const detail = fields.map(key => `${labels[key]}: ${escapeHtml(String(oldTerms[key] ?? '—'))} → ${escapeHtml(String(newTerms[key] ?? '—'))}`).join(' · ');
                        return `Package assignment #${Number(change.assignment_id || 0)}${detail ? ` — ${detail}` : ''}`;
                    }).join('<br>');
                    return `<tr><td class="text-nowrap small">${escapeHtml(entry.created_at || '')}</td><td class="small">${escapeHtml(entry.actor || '')}</td><td class="small">${summaries || 'Future terms updated'}</td></tr>`;
                }).join('');
            })
            .catch(error => {
                body.innerHTML = `<tr><td colspan="3" class="text-center text-danger py-3">${escapeHtml(error.message || 'Unable to load history.')}</td></tr>`;
            });
    };

    window.submitFutureArrangement = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const form = e.target;
        if (!form.reportValidity()) return;
        const button = form.querySelector('button[type="submit"]');
        const originalText = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }
        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: formData })
            .then(parseFeeResponse)
            .then(data => {
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                if (data.status !== 'success') throw new Error(data.message || 'Unable to update future payment terms.');
                bootstrap.Modal.getInstance(document.getElementById('futureArrangementModal'))?.hide();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to update future payment terms.', 'danger');
                if (button) {
                    button.disabled = false;
                    button.innerHTML = originalText;
                }
            });
    };

    // --- Individual voucher reissue ---
    window.openVoucherReissue = function(trigger) {
        const currentDueDate = trigger.dataset.dueDate || '';
        const minimum = new Date(`${currentDueDate || new Date().toISOString().slice(0, 10)}T00:00:00`);
        minimum.setDate(minimum.getDate() + 1);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        if (minimum < today) minimum.setTime(today.getTime());
        const minDate = `${minimum.getFullYear()}-${String(minimum.getMonth() + 1).padStart(2, '0')}-${String(minimum.getDate()).padStart(2, '0')}`;

        document.getElementById('voucherReissueInvoiceId').value = trigger.dataset.id || '';
        document.getElementById('voucherReissueSummary').textContent = `${trigger.dataset.student || 'Student'} · ${trigger.dataset.voucher || `Invoice #${trigger.dataset.id || ''}`}`;
        const dueInput = document.getElementById('voucherReissueDueDate');
        dueInput.min = minDate;
        dueInput.value = minDate;
        document.getElementById('voucherReissueReason').value = '';
        const modalElement = document.getElementById('voucherReissueModal');
        if (modalElement && modalElement.parentNode !== document.body) document.body.appendChild(modalElement);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    };

    window.submitVoucherReissue = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const form = e.target;
        if (!form.reportValidity()) return;
        const button = form.querySelector('button[type="submit"]');
        const originalText = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Issuing...';
        }
        const formData = new FormData(form);
        formData.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: formData })
            .then(parseFeeResponse)
            .then(data => {
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                if (data.status !== 'success') throw new Error(data.message || 'Unable to reissue the voucher.');
                bootstrap.Modal.getInstance(document.getElementById('voucherReissueModal'))?.hide();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to reissue the voucher.', 'danger');
                if (button) {
                    button.disabled = false;
                    button.innerHTML = originalText;
                }
            });
    };

    // --- Package due-date rescheduling ---
    window.openPackageReschedule = function(trigger) {
        let schedule = [];
        try {
            schedule = JSON.parse(trigger.dataset.schedule || '[]');
        } catch (error) {
            console.error(error);
        }
        if (!Array.isArray(schedule) || schedule.length === 0) {
            if (typeof showToast === 'function') showToast('No unpaid future package invoices can be rescheduled.', 'warning');
            return;
        }

        document.getElementById('packageRescheduleStudentId').value = trigger.dataset.studentId || '';
        document.getElementById('packageRescheduleStudent').textContent = trigger.dataset.studentName || 'Student package schedule';
        document.getElementById('packageRescheduleReason').value = '';
        const rows = document.getElementById('packageRescheduleRows');
        rows.innerHTML = schedule.map((invoice, index) => `
            <div class="border rounded-3 p-3 d-flex flex-column flex-md-row align-items-md-center gap-2 gap-md-3">
                <input type="hidden" name="invoice_ids[]" value="${Number(invoice.id)}">
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-bold text-dark text-truncate">${escapeHtml(invoice.title || `Package invoice #${invoice.id}`)}</div>
                    <div class="small text-muted">${escapeHtml(invoice.consumer_number || `Invoice #${invoice.id}`)}</div>
                </div>
                <div class="package-reschedule-date">
                    <label class="visually-hidden" for="packageDueDate${index}">New due date</label>
                    <input type="date" class="form-control fw-bold" id="packageDueDate${index}" name="due_dates[]" value="${escapeHtml(invoice.due_date || '')}" required>
                </div>
            </div>
        `).join('');

        const modalElement = document.getElementById('packageRescheduleModal');
        if (modalElement && modalElement.parentNode !== document.body) document.body.appendChild(modalElement);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    };

    window.submitPackageReschedule = function(e) {
        e.preventDefault();
        e.stopPropagation();
        const button = e.target.querySelector('button[type="submit"]');
        const originalText = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }
        const formData = new FormData(e.target);
        formData.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: formData })
            .then(parseFeeResponse)
            .then(data => {
                if (data.new_csrf) window.updateCsrfState(data.new_csrf);
                if (data.status !== 'success') throw new Error(data.message || 'Unable to reschedule package invoices.');
                bootstrap.Modal.getInstance(document.getElementById('packageRescheduleModal'))?.hide();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to reschedule package invoices.', 'danger');
                if (button) {
                    button.disabled = false;
                    button.innerHTML = originalText;
                }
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
        const modalElement = document.getElementById('ledgerModal');
        modalElement.dataset.studentId = String(studentId);
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
        modal.show();
        const body = document.getElementById('ledgerTableBody');
        const modalBody = modalElement.querySelector('.modal-body');
        if (window.SAInvoiceLedgerLoader) window.SAInvoiceLedgerLoader.show(modalBody);
        else if (window.SASkeleton) window.SASkeleton.show(modalBody, 'ledger', 'Loading student financial ledger');
        else body.innerHTML = '<tr><td colspan="10" class="text-center py-5"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';
        const fd = new FormData();
        fd.append('action', 'get_student_ledger');
        fd.append('student_id', studentId);
        // A financial ledger is a complete student statement. Keep the invoice list
        // session-filtered, but show every recorded invoice and receipt in the ledger.
        fd.append('session_id', 'all');
        fd.append('csrf_token', window.currentCsrfToken);
        return fetch(window.ACTION_HUB, { method: 'POST', body: fd })
        .then(parseFeeResponse)
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (isCsrfError(d) && !retried) {
                return window.openLedger(studentId, true);
            }
            if (d.status === 'success') {
                document.getElementById('ledgerStudentName').innerText = d.student.name;
                document.getElementById('ledgerStudentMeta').innerText = `${d.student.class_name} Class | Roll No: ${d.student.roll_no} | Session: ${d.session_scope?.label || 'Current'}`;
                document.getElementById('lgTotalBilled').innerText = window.INST_CURRENCY_CODE + ' ' + parseFloat(d.summary.total_billed).toLocaleString();
                document.getElementById('lgTotalPaid').innerText = window.INST_CURRENCY_CODE + ' ' + parseFloat(d.summary.total_paid).toLocaleString();
                document.getElementById('lgBalance').innerText = window.INST_CURRENCY_CODE + ' ' + parseFloat(d.summary.balance).toLocaleString();
                const arrangementBody = document.getElementById('ledgerArrangementBody');
                if (arrangementBody) {
                    arrangementBody.replaceChildren();
                    const arrangements = Array.isArray(d.package_arrangements) ? d.package_arrangements : [];
                    arrangements.forEach(row => {
                        const modeLabels = { installments: 'Monthly installments', deferred: 'Promised balance', annual: 'Annual', one_time: 'One-time' };
                        const terms = row.billing_mode === 'installments'
                            ? `${row.installment_count || 0} payments · ${window.INST_CURRENCY_SYMBOL} ${Number(row.recurring_amount || 0).toLocaleString()} every ${Number(row.interval_months || 1)} month(s)`
                            : (modeLabels[row.billing_mode] || row.billing_mode || 'Not configured');
                        const nextDate = formatDisplayDate(row.next_due_date || row.promise_due_date || '', 'Not scheduled');
                        const note = row.arrangement_notes ? `<div class="small text-muted mt-1">${escapeHtml(row.arrangement_notes)}</div>` : '';
                        const tr = document.createElement('tr');
                        tr.innerHTML = `<td><div class="fw-bold">${escapeHtml(row.plan_name || 'Fee package')}</div><div class="small text-muted">${escapeHtml(terms)}</div>${note}</td>`
                            + `<td class="text-end fw-bold">${window.INST_CURRENCY_SYMBOL} ${Number(row.contract_net_amount || 0).toLocaleString()}</td>`
                            + `<td class="text-end text-success fw-bold">${window.INST_CURRENCY_SYMBOL} ${Number(row.paid_total || 0).toLocaleString()}</td>`
                            + `<td class="text-end">${window.INST_CURRENCY_SYMBOL} ${Number(row.issued_total || 0).toLocaleString()}</td>`
                            + `<td class="text-end text-danger fw-bold">${window.INST_CURRENCY_SYMBOL} ${Number(row.unbilled_balance || 0).toLocaleString()}</td>`
                            + `<td><div>${escapeHtml(nextDate)}</div><div class="small text-muted">${window.INST_CURRENCY_SYMBOL} ${Number(row.next_charge_amount || 0).toLocaleString()}</div></td>`;
                        arrangementBody.appendChild(tr);
                    });
                    if (arrangements.length === 0) {
                        const tr = document.createElement('tr');
                        tr.innerHTML = '<td colspan="6" class="text-center py-4 text-muted small">No active package arrangement found.</td>';
                        arrangementBody.appendChild(tr);
                    }
                }
                body.innerHTML = '';
                if (!d.history || d.history.length === 0) { body.innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted small">No history found.</td></tr>'; }
                else {
                    d.history.forEach(row => {
                        const yearNo = Number(row.academic_year_no || 0);
                        const yearLabel = ({1: '1st Year', 2: '2nd Year', 3: '3rd Year'})[yearNo] || 'Other';
                        const yearSession = row.academic_session_name ? `<div class="small text-muted">${escapeHtml(row.academic_session_name)}</div>` : '';
                        const issueDate = formatDisplayDate(row.issue_date || row.created_at, 'N/A');
                        const dueDate = formatDisplayDate(row.due_date, 'N/A');
                        const receivedDate = formatDisplayDate(row.received_date, '—');
                        const safeTitle = escapeHtml(formatDisplayPeriodText(row.title || ''));
                        const statusStyles = {
                            paid: ['bg-success', 'text-success', 'Paid'],
                            partial: ['bg-warning', 'text-warning', 'Partial'],
                            overdue: ['bg-danger', 'text-danger', 'Overdue'],
                            cancelled: ['bg-secondary', 'text-secondary', 'Cancelled'],
                            exempted: ['bg-primary', 'text-primary', 'Exempted'],
                            unpaid: ['bg-danger', 'text-danger', 'Unpaid']
                        };
                        const statusStyle = statusStyles[String(row.status || '').toLowerCase()] || statusStyles.unpaid;
                        const statusBadge = `<span class="badge rounded-pill ${statusStyle[0]} bg-opacity-10 ${statusStyle[1]} px-3 fees-status-small">${statusStyle[2]}</span>`;
                        const rowBalance = Math.max(0, parseFloat(row.balance_amount ?? (parseFloat(row.total_amount) - parseFloat(row.paid_amount))));
                        const tr = document.createElement('tr');
                        tr.innerHTML = `<td class="small py-3 ps-3"><strong>${yearLabel}</strong>${yearSession}</td><td class="small py-3 text-muted">${issueDate}</td><td class="small py-3 text-muted">${dueDate}</td><td class="small py-3 text-muted">${receivedDate}</td><td><div class="fw-bold text-dark small">${safeTitle}</div></td><td class="small fw-bold text-end">${window.INST_CURRENCY_CODE} ${parseFloat(row.total_amount).toLocaleString()}</td><td class="small text-muted text-end">${window.INST_CURRENCY_CODE} ${parseFloat(row.discount_amount || 0).toLocaleString()}</td><td class="small text-success fw-bold text-end">${window.INST_CURRENCY_CODE} ${parseFloat(row.paid_amount).toLocaleString()}</td><td class="small fw-bold text-end ${rowBalance > 0 ? 'text-danger' : 'text-success'}">${window.INST_CURRENCY_CODE} ${rowBalance.toLocaleString()}</td><td class="text-center">${statusBadge}</td>`;
                        body.appendChild(tr);
                    });
                }
                const payBody = document.getElementById('ledgerPaymentBody');
                payBody.innerHTML = '';
                const sourceToolbar = document.getElementById('ledgerCollectionSourceToolbar');
                const sourceCount = document.getElementById('ledgerCollectionSourceCount');
                window.ledgerCollectionTargets = [];
                if (sourceToolbar) {
                    sourceToolbar.classList.add('d-none');
                    sourceToolbar.classList.remove('d-flex');
                }
                if (d.payments && d.payments.length > 0) {
                    if (sourceToolbar) {
                        const targets = new Map();
                        d.payments.forEach(pay => {
                            if (pay.is_snapshot || pay.is_collection_correction || !pay.id) return;
                            const isEmergency = pay.payment_method === 'student_credit' && pay.student_credit_id && pay.student_credit_source_type === 'emergency_receipt';
                            if (pay.payment_method === 'student_credit' && !isEmergency) return;
                            const requestKey = String(pay.request_key || '').replace(/#\d+$/, '');
                            const key = isEmergency ? `credit:${pay.student_credit_id}` : `payment:${requestKey || pay.id}`;
                            if (!targets.has(key)) {
                                targets.set(key, {
                                    kind: isEmergency ? 'emergency' : 'local',
                                    paymentId: pay.id,
                                    creditId: pay.student_credit_id || '',
                                    receipt: pay.emergency_receipt_code || '',
                                    date: pay.emergency_received_date || pay.payment_date || '',
                                    amount: isEmergency ? Number(pay.emergency_original_amount || 0) : 0,
                                    allocated: 0,
                                    payments: 0,
                                    titles: []
                                });
                            }
                            const target = targets.get(key);
                            if (!isEmergency) target.amount += Number(pay.amount || 0);
                            else target.allocated += Number(pay.amount || 0);
                            target.payments += 1;
                            const title = formatDisplayPeriodText(pay.invoice_title || 'Invoice');
                            if (!target.titles.includes(title)) target.titles.push(title);
                        });
                        window.ledgerCollectionTargets = Array.from(targets.values()).filter(target => target.kind !== 'emergency' || Math.abs(target.allocated - target.amount) <= 0.009);
                        if (sourceCount) sourceCount.textContent = `${window.ledgerCollectionTargets.length} collection${window.ledgerCollectionTargets.length === 1 ? '' : 's'} awaiting correction`;
                        sourceToolbar.classList.toggle('d-none', window.ledgerCollectionTargets.length === 0);
                        sourceToolbar.classList.toggle('d-flex', window.ledgerCollectionTargets.length > 0);
                    }
                    d.payments.forEach(pay => {
                        const yearNo = Number(pay.academic_year_no || 0);
                        const yearLabel = ({1: '1st Year', 2: '2nd Year', 3: '3rd Year'})[yearNo] || 'Other';
                        const yearSession = pay.academic_session_name ? `<div class="small text-muted">${escapeHtml(pay.academic_session_name)}</div>` : '';
                        const issueDate = formatDisplayDate(pay.invoice_issue_date, 'N/A');
                        const dueDate = formatDisplayDate(pay.invoice_due_date, 'N/A');
                        const payDate = formatDisplayDate(pay.payment_date, 'N/A');
                        const safePayTitle = escapeHtml(formatDisplayPeriodText(pay.invoice_title || ''));
                        const safeMethod = escapeHtml(pay.payment_method || '');
                        const safeSource = escapeHtml(pay.payment_source || 'Other invoice');
                        const safeNotes = escapeHtml(pay.notes || 'No remarks');
                        const isSnapshot = Boolean(pay.is_snapshot);
                        const isCollectionCorrection = Boolean(pay.is_collection_correction);
                        const tr = document.createElement('tr');
                        const voidButton = window.CAN_REVERSE_FEE_PAYMENTS && !isSnapshot
                            ? `<button type="button" class="btn btn-link text-danger p-0 text-decoration-none small" data-fee-action="void-payment" data-id="${pay.id}" data-amount="${parseFloat(pay.amount)}" title="Void Payment"><i class="fas fa-undo-alt"></i></button>`
                            : '';
                        const correctDateButton = window.CAN_ADJUST_FEE_PAYMENT_DATES && !isSnapshot
                            ? `<button type="button" class="btn btn-link text-primary p-0 text-decoration-none small" data-fee-action="open-payment-date-correction" data-id="${pay.id}" data-date="${escapeHtml(pay.payment_date || '')}" title="Correct Received Date"><i class="fas fa-calendar-alt"></i></button>`
                            : '';
                        const correctIssueDateButton = window.CAN_ADJUST_FEE_INVOICE_DATES && !isSnapshot
                            ? `<button type="button" class="btn btn-link text-primary p-0 text-decoration-none small" data-fee-action="open-invoice-issue-date-correction" data-id="${pay.invoice_id}" data-date="${escapeHtml(pay.invoice_issue_date || '')}" title="Correct Issue Date"><i class="fas fa-calendar-alt"></i></button>`
                            : '';
                        const receiptLink = isCollectionCorrection
                            ? `<div class="small fw-normal text-success"><i class="fas fa-file-shield me-1"></i>Voucher ${escapeHtml(pay.transaction_ref || '')}</div>${window.CAN_CORRECT_COLLECTION_SOURCES && pay.reconciliation_id ? `<button type="button" class="btn btn-link text-warning p-0 small text-decoration-none" data-fee-action="open-collection-source-amendment" data-id="${Number(pay.reconciliation_id)}"><i class="fas fa-file-pen me-1"></i>Amend audited sources</button>` : ''}`
                            : isSnapshot
                            ? '<div class="small fw-normal text-muted">No individual receipt record</div>'
                            : `<div><a href="${window.FEE_PAYMENT_RECEIPT_URL || 'print-fee-payment-receipt'}?payment_id=${encodeURIComponent(pay.id)}" target="_blank" rel="noopener" class="small fw-normal"><i class="fas fa-print me-1"></i>Receipt #${pay.id}</a></div>`;
                        const invoiceSuffix = pay.invoice_id ? ` <span class="text-muted">#${pay.invoice_id}</span>` : '';
                        tr.innerHTML = `<td data-label="Academic year" class="py-3 ps-3"><strong>${yearLabel}</strong>${yearSession}</td><td data-label="Issue date" class="py-3 text-muted ledger-date-cell"><div>${issueDate}</div>${correctIssueDateButton}</td><td data-label="Due date" class="py-3 text-muted ledger-date-cell">${dueDate}</td><td data-label="Received date" class="py-3 text-muted ledger-date-cell"><div>${payDate}</div>${correctDateButton}</td><td data-label="Invoice reference" class="py-3 fw-bold text-dark">${safePayTitle}${invoiceSuffix}${receiptLink}</td><td data-label="Source / remarks"><span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle">${safeSource}</span><div class="small text-muted mt-1">${safeNotes}</div></td><td data-label="Method"><span class="badge bg-light text-dark border">${safeMethod.toUpperCase()}</span></td><td data-label="Amount" class="py-3 text-end fw-bold text-success pe-3"><div class="d-flex align-items-center justify-content-end gap-3"><span>${window.INST_CURRENCY_SYMBOL} ${parseFloat(pay.amount).toLocaleString()}</span>${voidButton}</div></td>`;
                        payBody.appendChild(tr);
                    });
                } else { payBody.innerHTML = '<tr><td colspan="8" class="text-center py-5 text-muted small">No payment records found.</td></tr>'; }
            } else { if (typeof showToast === 'function') showToast(d.message, 'danger'); }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Network error while loading student ledger.', 'danger');
        })
        .finally(() => {
            if (window.SAInvoiceLedgerLoader) window.SAInvoiceLedgerLoader.hide(modalBody);
            else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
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

    window.openCollectionSourceWorkspace = function() {
        const targets = Array.isArray(window.ledgerCollectionTargets) ? window.ledgerCollectionTargets : [];
        const correctionModalEl = document.getElementById('batchCollectionSourceModal');
        const ledgerModalEl = document.getElementById('ledgerModal');
        const form = correctionModalEl?.querySelector('form');
        const rows = document.getElementById('batchCollectionSourceRows');
        if (!form || !rows || targets.length === 0) return;
        form.reset();
        rows.innerHTML = targets.map((target, index) => {
            const title = escapeHtml(target.titles.join(' / ') || 'Invoice payment');
            const meta = `${window.INST_CURRENCY_SYMBOL} ${Number(target.amount).toLocaleString()} · ${formatDisplayDate(target.date, 'N/A')} · ${target.payments} invoice payment${target.payments === 1 ? '' : 's'}`;
            if (target.kind === 'emergency') {
                return `<article class="collection-source-card is-emergency" data-kind="emergency" data-credit-id="${Number(target.creditId)}"><div class="collection-source-card-head"><div class="collection-source-card-title"><span class="collection-source-number">${index + 1}</span><div><strong>${title}</strong><span>${escapeHtml(meta)}</span></div></div><div class="collection-source-card-actions"><span class="collection-source-kind"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i>Emergency ${escapeHtml(target.receipt)}</span><label class="collection-source-toggle"><input type="checkbox" class="collection-source-checkbox"><span>Adjust</span></label></div></div><div class="collection-source-section-label">Controlled voucher source</div><div class="row g-3"><div class="col-md-4"><label class="form-label">Emergency voucher</label><input class="form-control" data-field="source_1_reference" value="${escapeHtml(target.receipt)}" readonly required></div><div class="col-md-4"><label class="form-label">Emergency amount</label><input class="form-control" type="number" data-field="source_1_amount" min="0.01" step="0.01" placeholder="0.00" required></div><div class="col-md-4"><label class="form-label">Received date</label><input class="form-control" type="date" data-field="source_1_date" value="${escapeHtml(target.date)}" required></div></div><div class="collection-source-divider"><span>Old local voucher source</span></div><div class="row g-3"><div class="col-md-4"><label class="form-label">Voucher number</label><input class="form-control" data-field="source_2_reference" maxlength="100" placeholder="Enter paper voucher number" required></div><div class="col-md-4"><label class="form-label">Amount</label><input class="form-control" type="number" data-field="source_2_amount" min="0.01" step="0.01" placeholder="0.00" required></div><div class="col-md-4"><label class="form-label">Received date</label><input class="form-control" type="date" data-field="source_2_date" required></div></div></article>`;
            }
            return `<article class="collection-source-card is-local" data-kind="local" data-payment-id="${Number(target.paymentId)}" data-amount="${Number(target.amount).toFixed(2)}" data-received-date="${escapeHtml(target.date)}"><div class="collection-source-card-head"><div class="collection-source-card-title"><span class="collection-source-number">${index + 1}</span><div><strong>${title}</strong><span>${escapeHtml(meta)}</span></div></div><div class="collection-source-card-actions"><span class="collection-source-kind"><i class="fas fa-layer-group" aria-hidden="true"></i>System allocation</span><label class="collection-source-toggle"><input type="checkbox" class="collection-source-checkbox"><span>Include</span></label></div></div><div class="collection-source-allocation-note"><i class="fas fa-arrow-down" aria-hidden="true"></i>Select this allocation if it belongs to the physical voucher entered below.</div></article>`;
        }).join('');
        const summary = document.getElementById('batchCollectionSourceSummary');
        const submitButton = form.querySelector('button[type="submit"]');
        const physicalVoucher = document.getElementById('batchPhysicalVoucherSource');
        const physicalNumber = document.getElementById('batchPhysicalVoucherNumber');
        const physicalAmount = document.getElementById('batchPhysicalVoucherAmount');
        const physicalDate = document.getElementById('batchPhysicalVoucherDate');
        const updateSelection = () => {
            const cards = Array.from(rows.querySelectorAll('.collection-source-card'));
            cards.forEach(card => {
                const selected = card.querySelector('.collection-source-checkbox')?.checked === true;
                card.classList.toggle('is-selected', selected);
                card.querySelectorAll('.form-control').forEach(input => { input.disabled = !selected; input.required = selected; });
            });
            const selectedCards = cards.filter(card => card.classList.contains('is-selected'));
            const selectedLocal = selectedCards.filter(card => card.dataset.kind === 'local');
            const localTotal = selectedLocal.reduce((sum, card) => sum + Number(card.dataset.amount || 0), 0);
            const localDates = [...new Set(selectedLocal.map(card => card.dataset.receivedDate).filter(Boolean))];
            const hasLocal = selectedLocal.length > 0;
            physicalVoucher?.classList.toggle('d-none', !hasLocal);
            [physicalNumber, physicalDate].forEach(input => { if (input) { input.disabled = !hasLocal; input.required = hasLocal; } });
            if (physicalAmount) { physicalAmount.disabled = !hasLocal; physicalAmount.value = hasLocal ? localTotal.toFixed(2) : ''; }
            if (physicalDate) physicalDate.value = hasLocal && localDates.length === 1 ? localDates[0] : '';
            const selectedCount = selectedCards.length;
            if (summary) summary.textContent = selectedCount > 0
                ? (hasLocal ? `${selectedLocal.length} system allocation group${selectedLocal.length === 1 ? '' : 's'} selected for one ${window.INST_CURRENCY_SYMBOL} ${localTotal.toLocaleString()} physical voucher.` : `${selectedCount} emergency collection${selectedCount === 1 ? '' : 's'} selected for audited correction.`)
                : `Select the system allocations covered by one paper voucher.`;
            if (submitButton) submitButton.disabled = selectedCount === 0;
        };
        rows.querySelectorAll('.collection-source-checkbox').forEach(checkbox => checkbox.addEventListener('change', updateSelection));
        updateSelection();
        const correctionModal = bootstrap.Modal.getOrCreateInstance(correctionModalEl);
        const ledgerModal = ledgerModalEl ? bootstrap.Modal.getInstance(ledgerModalEl) : null;
        form.dataset.returnToLedger = ledgerModalEl?.classList.contains('show') ? '1' : '0';
        form.dataset.skipLedgerReturn = '0';
        correctionModalEl.addEventListener('hidden.bs.modal', () => {
            if (form.dataset.returnToLedger === '1' && form.dataset.skipLedgerReturn !== '1') bootstrap.Modal.getOrCreateInstance(ledgerModalEl).show();
        }, { once: true });
        if (form.dataset.returnToLedger === '1' && ledgerModal) {
            ledgerModalEl.addEventListener('hidden.bs.modal', () => correctionModal.show(), { once: true });
            ledgerModal.hide();
        } else correctionModal.show();
    };

    window.submitCollectionSourceBatch = async function(event) {
        event.preventDefault();
        const form = event.target.closest('form');
        const button = form.querySelector('button[type="submit"]');
        const selectedCards = Array.from(form.querySelectorAll('.collection-source-card.is-selected'));
        if (selectedCards.length === 0) {
            if (typeof showToast === 'function') showToast('Select at least one collection to correct.', 'warning');
            return;
        }
        const physicalVoucherNumber = document.getElementById('batchPhysicalVoucherNumber')?.value || '';
        const physicalVoucherDate = document.getElementById('batchPhysicalVoucherDate')?.value || '';
        const corrections = selectedCards.map(card => {
            const value = field => card.querySelector(`[data-field="${field}"]`)?.value || '';
            return card.dataset.kind === 'emergency'
                ? { kind:'emergency', student_credit_id:Number(card.dataset.creditId), source_1_reference:value('source_1_reference'), source_1_amount:value('source_1_amount'), source_1_date:value('source_1_date'), source_2_reference:value('source_2_reference'), source_2_amount:value('source_2_amount'), source_2_date:value('source_2_date') }
                : { kind:'local', payment_id:Number(card.dataset.paymentId), voucher_no:physicalVoucherNumber, amount:Number(card.dataset.amount || 0), received_date:physicalVoucherDate };
        });
        const data = new FormData(form);
        data.set('corrections', JSON.stringify(corrections));
        if (button) button.disabled = true;
        try {
            const result = await parseFeeResponse(await fetch(window.ACTION_HUB, { method:'POST', body:data }));
            if (result.new_csrf) window.updateCsrfState(result.new_csrf);
            if (!['success', 'partial'].includes(result.status)) throw new Error(result.message || 'Unable to save collection sources.');
            form.dataset.skipLedgerReturn = '1';
            bootstrap.Modal.getInstance(form.closest('.modal'))?.hide();
            bootstrap.Modal.getInstance(document.getElementById('ledgerModal'))?.hide();
            if (typeof showToast === 'function') showToast(result.message, result.status === 'partial' ? 'warning' : 'success');
            if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
        } catch (error) {
            if (typeof showToast === 'function') showToast(error.message || 'Unable to save collection sources.', 'danger');
        } finally {
            if (button) button.disabled = false;
        }
    };

    window.openCollectionSourceAmendment = async function(reconciliationId) {
        const modalEl = document.getElementById('collectionSourceAmendmentModal');
        const ledgerEl = document.getElementById('ledgerModal');
        const form = modalEl?.querySelector('form');
        const rows = document.getElementById('collectionSourceAmendmentRows');
        if (!form || !rows || !reconciliationId) return;
        form.reset();
        form.elements.reconciliation_id.value = reconciliationId;
        form.dataset.returnToLedger = ledgerEl?.classList.contains('show') ? '1' : '0';
        form.dataset.skipLedgerReturn = '0';
        rows.innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading audited sources…</div>';
        const amendmentModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const ledgerModal = ledgerEl ? bootstrap.Modal.getInstance(ledgerEl) : null;
        modalEl.addEventListener('hidden.bs.modal', () => {
            if (form.dataset.returnToLedger === '1' && form.dataset.skipLedgerReturn !== '1') bootstrap.Modal.getOrCreateInstance(ledgerEl).show();
        }, { once:true });
        if (ledgerEl?.classList.contains('show') && ledgerModal) {
            ledgerEl.addEventListener('hidden.bs.modal', () => amendmentModal.show(), { once:true });
            ledgerModal.hide();
        } else amendmentModal.show();
        try {
            const data = new FormData();
            data.set('action', 'get_collection_amendment_options');
            data.set('reconciliation_id', reconciliationId);
            data.set('csrf_token', window.currentCsrfToken);
            const result = await parseFeeResponse(await fetch(window.ACTION_HUB, { method:'POST', body:data }));
            if (result.new_csrf) window.updateCsrfState(result.new_csrf);
            if (result.status !== 'success') throw new Error(result.message || 'Unable to load the audited correction.');
            document.getElementById('collectionSourceAmendmentSummary').textContent = `${result.student_name}: ${window.INST_CURRENCY_SYMBOL} ${Number(result.amount || 0).toLocaleString()} across ${result.sources.length} physical voucher source${result.sources.length === 1 ? '' : 's'}.`;
            rows.innerHTML = result.sources.map((source, index) => {
                const emergency = source.source_kind === 'emergency_voucher';
                return `<article class="collection-source-card is-selected" data-source-kind="${escapeHtml(source.source_kind)}"><div class="collection-source-card-head"><div class="collection-source-card-title"><span class="collection-source-number">${index + 1}</span><div><strong>${emergency ? 'Controlled emergency voucher' : 'Old/local voucher'}</strong><span>Currently ${escapeHtml(source.reference_no)} · ${window.INST_CURRENCY_SYMBOL} ${Number(source.amount).toLocaleString()}</span></div></div><span class="collection-source-kind"><i class="fas ${emergency ? 'fa-triangle-exclamation' : 'fa-receipt'}" aria-hidden="true"></i>${emergency ? 'Emergency voucher' : 'Old/local voucher'}</span></div><div class="row g-3"><div class="col-md-5"><label class="form-label">Voucher number</label><input class="form-control" data-field="reference_no" maxlength="100" value="${escapeHtml(source.reference_no)}" ${emergency ? 'readonly' : ''} required></div><div class="col-md-3"><label class="form-label">Amount</label><input class="form-control" data-field="amount" type="number" min="0.01" step="0.01" value="${Number(source.amount).toFixed(2)}" required></div><div class="col-md-4"><label class="form-label">Received date</label><input class="form-control" data-field="received_date" type="date" value="${escapeHtml(source.received_date)}" required></div></div></article>`;
            }).join('');
        } catch (error) {
            rows.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(error.message || 'Unable to load the audited correction.')}</div>`;
        }
    };

    window.submitCollectionSourceAmendment = async function(event) {
        event.preventDefault();
        const form = event.target.closest('form');
        const button = form.querySelector('button[type="submit"]');
        const sources = Array.from(form.querySelectorAll('.collection-source-card')).map(card => ({
            source_kind: card.dataset.sourceKind,
            reference_no: card.querySelector('[data-field="reference_no"]')?.value || '',
            amount: card.querySelector('[data-field="amount"]')?.value || '',
            received_date: card.querySelector('[data-field="received_date"]')?.value || ''
        }));
        const data = new FormData(form);
        data.set('sources', JSON.stringify(sources));
        if (button) button.disabled = true;
        try {
            const result = await parseFeeResponse(await fetch(window.ACTION_HUB, { method:'POST', body:data }));
            if (result.new_csrf) window.updateCsrfState(result.new_csrf);
            if (result.status !== 'success') throw new Error(result.message || 'Unable to amend collection sources.');
            form.dataset.skipLedgerReturn = '1';
            bootstrap.Modal.getInstance(form.closest('.modal'))?.hide();
            if (typeof showToast === 'function') showToast(result.message, 'success');
            if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
        } catch (error) {
            if (typeof showToast === 'function') showToast(error.message || 'Unable to amend collection sources.', 'danger');
        } finally {
            if (button) button.disabled = false;
        }
    };

    window.openEmergencyCollectionSource = function(source) {
        const correctionModalEl = document.getElementById('emergencyCollectionSourceModal');
        const ledgerModalEl = document.getElementById('ledgerModal');
        const form = correctionModalEl?.querySelector('form');
        if (!form) return;
        form.reset();
        form.elements.student_credit_id.value = source.creditId || '';
        form.elements.source_1_reference.value = source.receipt || '';
        form.elements.source_1_date.value = source.date || '';
        document.getElementById('emergencyCollectionSourceSummary').textContent = `${source.receipt}: the two voucher sources must total ${window.INST_CURRENCY_SYMBOL} ${Number(source.amount || 0).toLocaleString()}.`;
        const correctionModal = bootstrap.Modal.getOrCreateInstance(correctionModalEl);
        const ledgerModal = ledgerModalEl ? bootstrap.Modal.getInstance(ledgerModalEl) : null;
        const returnToLedger = Boolean(ledgerModalEl?.classList.contains('show'));
        form.dataset.returnToLedger = returnToLedger ? '1' : '0';
        form.dataset.skipLedgerReturn = '0';
        correctionModalEl.addEventListener('hidden.bs.modal', () => {
            if (form.dataset.returnToLedger === '1' && form.dataset.skipLedgerReturn !== '1') {
                bootstrap.Modal.getOrCreateInstance(ledgerModalEl).show();
            }
        }, { once: true });
        if (returnToLedger && ledgerModal) {
            ledgerModalEl.addEventListener('hidden.bs.modal', () => correctionModal.show(), { once: true });
            ledgerModal.hide();
        } else {
            correctionModal.show();
        }
    };

    window.openLegacyCollectionSource = async function(paymentId) {
        const correctionModalEl = document.getElementById('legacyCollectionSourceModal');
        const ledgerModalEl = document.getElementById('ledgerModal');
        const form = correctionModalEl?.querySelector('form');
        if (!form) return;
        form.reset();
        form.elements.payment_id.value = paymentId;
        document.getElementById('legacyCollectionSourceSummary').textContent = 'Loading original collection…';
        const correctionModal = bootstrap.Modal.getOrCreateInstance(correctionModalEl);
        const ledgerModal = ledgerModalEl ? bootstrap.Modal.getInstance(ledgerModalEl) : null;
        const returnToLedger = Boolean(ledgerModalEl?.classList.contains('show'));
        form.dataset.returnToLedger = returnToLedger ? '1' : '0';
        form.dataset.skipLedgerReturn = '0';
        correctionModalEl.addEventListener('hidden.bs.modal', () => {
            if (form.dataset.returnToLedger === '1' && form.dataset.skipLedgerReturn !== '1') {
                bootstrap.Modal.getOrCreateInstance(ledgerModalEl).show();
            }
        }, { once: true });
        if (returnToLedger && ledgerModal) {
            ledgerModalEl.addEventListener('hidden.bs.modal', () => correctionModal.show(), { once: true });
            ledgerModal.hide();
        } else {
            correctionModal.show();
        }
        const fd = new FormData();
        fd.append('action', 'get_collection_correction_options');
        fd.append('payment_id', paymentId);
        fd.append('csrf_token', window.currentCsrfToken);
        try {
            const data = await parseFeeResponse(await fetch(window.ACTION_HUB, { method: 'POST', body: fd }));
            if (data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status !== 'success') throw new Error(data.message || 'Unable to load this collection.');
            form.elements.amount.value = Number(data.amount).toFixed(2);
            form.elements.received_date.value = data.received_date || '';
            document.getElementById('legacyCollectionSourceSummary').textContent = `${data.student_name}: ${window.INST_CURRENCY_SYMBOL} ${Number(data.amount).toLocaleString()} allocated across ${data.invoice_count} invoice payment${Number(data.invoice_count) === 1 ? '' : 's'}.`;
        } catch (error) {
            if (correctionModalEl.classList.contains('show')) correctionModal.hide();
            else if (returnToLedger && ledgerModalEl) bootstrap.Modal.getOrCreateInstance(ledgerModalEl).show();
            if (typeof showToast === 'function') showToast(error.message || 'Unable to load this collection.', 'danger');
        }
    };

    window.submitCollectionSource = async function(event) {
        event.preventDefault();
        const form = event.target.closest('form');
        const button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        try {
            const data = await parseFeeResponse(await fetch(window.ACTION_HUB, { method: 'POST', body: new FormData(form) }));
            if (data.new_csrf) window.updateCsrfState(data.new_csrf);
            if (data.status !== 'success') throw new Error(data.message || 'Unable to save the collection source.');
            form.dataset.skipLedgerReturn = '1';
            bootstrap.Modal.getInstance(form.closest('.modal'))?.hide();
            bootstrap.Modal.getInstance(document.getElementById('ledgerModal'))?.hide();
            if (typeof showToast === 'function') showToast(data.message, 'success');
            if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
        } catch (error) {
            if (typeof showToast === 'function') showToast(error.message || 'Unable to save the collection source.', 'danger');
        } finally {
            if (button) button.disabled = false;
        }
    };

    window.openPaymentDateCorrection = function(paymentId, currentDate) {
        const form = document.getElementById('paymentDateCorrectionForm');
        if (form) form.reset();
        const idInput = document.getElementById('paymentDateCorrectionId');
        const dateInput = document.getElementById('correctedPaymentDate');
        if (idInput) idInput.value = paymentId;
        if (dateInput) {
            dateInput.value = String(currentDate || '').slice(0, 10);
            dateInput.max = window.INSTITUTION_TODAY || dateInput.max;
        }
        const modal = getModal('paymentDateCorrectionModal');
        if (modal) modal.show();
    };

    window.submitPaymentDateCorrection = function(e) {
        e.preventDefault();
        const form = e.target;
        const button = form.querySelector('button[type="submit"]');
        const original = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }
        const data = new FormData(form);
        data.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: data })
            .then(parseFeeResponse)
            .then(result => {
                if (result.new_csrf) window.updateCsrfState(result.new_csrf);
                if (result.status !== 'success') throw new Error(result.message || 'Unable to correct the received date.');
                if (typeof showToast === 'function') showToast(result.message, 'success');
                const correctionElement = document.getElementById('paymentDateCorrectionModal');
                const ledgerElement = document.getElementById('ledgerModal');
                const refreshLedger = () => {
                    const studentId = Number(ledgerElement?.dataset.studentId || 0);
                    if (studentId > 0) window.openLedger(studentId);
                    else if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                };
                const correctionModal = bootstrap.Modal.getInstance(correctionElement);
                if (correctionModal) {
                    correctionElement.addEventListener('hidden.bs.modal', refreshLedger, { once: true });
                    correctionModal.hide();
                } else {
                    refreshLedger();
                }
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to correct the received date.', 'danger');
            })
            .finally(() => {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = original;
                }
            });
    };

    window.openInvoiceIssueDateCorrection = function(invoiceId, currentDate) {
        const form = document.getElementById('invoiceIssueDateCorrectionForm');
        if (!form) return;
        form.reset();
        document.getElementById('invoiceIssueDateCorrectionId').value = invoiceId;
        const dateInput = document.getElementById('correctedInvoiceIssueDate');
        dateInput.value = String(currentDate || '').slice(0, 10);
        dateInput.max = window.INSTITUTION_TODAY || dateInput.max;
        getModal('invoiceIssueDateCorrectionModal')?.show();
    };

    window.submitInvoiceIssueDateCorrection = function(e) {
        e.preventDefault();
        const form = e.target;
        if (!form.reportValidity()) return;
        const button = form.querySelector('button[type="submit"]');
        const original = button?.innerHTML || '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }
        const data = new FormData(form);
        data.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: data })
            .then(parseFeeResponse)
            .then(result => {
                if (result.new_csrf) window.updateCsrfState(result.new_csrf);
                if (result.status !== 'success') throw new Error(result.message || 'Unable to correct the issue date.');
                if (typeof showToast === 'function') showToast(result.message, 'success');
                const correctionElement = document.getElementById('invoiceIssueDateCorrectionModal');
                const ledgerElement = document.getElementById('ledgerModal');
                const refreshLedger = () => {
                    const studentId = Number(ledgerElement?.dataset.studentId || 0);
                    if (studentId > 0) window.openLedger(studentId);
                    else if (typeof loadModule === 'function') loadModule(window.MODULE_SELF);
                };
                const correctionModal = bootstrap.Modal.getInstance(correctionElement);
                if (correctionModal) {
                    correctionElement.addEventListener('hidden.bs.modal', refreshLedger, { once: true });
                    correctionModal.hide();
                } else refreshLedger();
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to correct the issue date.', 'danger');
            })
            .finally(() => {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = original;
                }
            });
    };

    window.openAdmissionFormPaymentDateCorrection = function(voucherId, currentDate, voucherNo) {
        const form = document.getElementById('admissionFormPaymentDateCorrectionForm');
        if (!form) return;
        form.reset();
        document.getElementById('admissionFormPaymentDateCorrectionId').value = voucherId;
        document.getElementById('admissionFormPaymentDateCorrectionVoucher').textContent = voucherNo || `#${voucherId}`;
        const dateInput = document.getElementById('correctedAdmissionFormPaymentDate');
        dateInput.value = String(currentDate || '').slice(0, 10);
        dateInput.max = window.INSTITUTION_TODAY || dateInput.max;
        getModal('admissionFormPaymentDateCorrectionModal')?.show();
    };

    window.submitAdmissionFormPaymentDateCorrection = function(e) {
        e.preventDefault();
        const form = e.target;
        if (!form.reportValidity()) return;
        const button = form.querySelector('button[type="submit"]');
        const original = button?.innerHTML || '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        }
        const data = new FormData(form);
        data.set('csrf_token', window.currentCsrfToken);
        fetch(window.ACTION_HUB, { method: 'POST', body: data })
            .then(parseFeeResponse)
            .then(result => {
                if (result.new_csrf) window.updateCsrfState(result.new_csrf);
                if (result.status !== 'success') throw new Error(result.message || 'Unable to correct the admission form received date.');
                if (typeof showToast === 'function') showToast(result.message, 'success');
                bootstrap.Modal.getInstance(document.getElementById('admissionFormPaymentDateCorrectionModal'))?.hide();
                if (typeof window.searchInvoices === 'function') window.searchInvoices(null, window.currentPage || 1);
            })
            .catch(error => {
                if (typeof showToast === 'function') showToast(error.message || 'Unable to correct the admission form received date.', 'danger');
            })
            .finally(() => {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = original;
                }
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
                <p class="doc-subtitle">Issued ${formatDisplayDate(new Date())}</p>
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
            <span><strong>ScholarAIMS Finance</strong><br>Generated ${formatDisplayDate(new Date())}</span>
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

    function postFinalSettlementStatements(runKey) {
        const cleanKey = String(runKey || '').trim();
        if (!/^[a-f0-9]{32}$/i.test(cleanKey)) {
            if (typeof showToast === 'function') showToast('The settlement statement reference is invalid.', 'warning');
            return;
        }
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (window.SAUrls && typeof window.SAUrls.appPath === 'function')
            ? window.SAUrls.appPath('print-final-settlements')
            : 'print-final-settlements';
        form.target = '_blank';

        const run = document.createElement('input');
        run.type = 'hidden';
        run.name = 'billing_run_key';
        run.value = cleanKey;
        form.appendChild(run);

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

    window.FinanceInvoiceDoubleClickHandler = function(e) {
        const row = e.target.closest('.invoice-installment-summary');
        if (!row?.closest('.finance-container')) return;
        if (e.target.closest('button, a, input, select, textarea, label, [role="button"], .dropdown-menu')) return;
        const toggle = row.querySelector('[data-fee-action="toggle-installment-group"]');
        if (toggle) window.toggleInstallmentGroup(toggle.dataset.groupId, toggle);
    };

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
        if (!trigger) return;
        if (!trigger.closest('.finance-container, .modal, #invoiceToolbar')) return;

        const action = trigger.dataset.feeAction;
        if (action !== 'recalculate-plan-total') e.preventDefault();

        switch (action) {
            case 'open-export-modal': return window.openInvoiceExportModal();
            case 'select-all-export-columns': return window.setInvoiceExportColumns(true);
            case 'clear-export-columns': return window.setInvoiceExportColumns(false);
            case 'open-voucher-ref': return window.openVoucherRefModal();
            case 'collect-admission-voucher': return window.collectAdmissionVoucher(trigger);
            case 'find-emergency-student': return window.findEmergencyVoucherStudent(trigger);
            case 'collect-emergency-voucher': return window.collectEmergencyVoucher(trigger);
            case 'show-bulk-modal': return window.showBulkModal();
            case 'preview-bulk-one-off': return window.previewBulkOneOffRun(trigger);
            case 'export-bulk-one-off-preview': return window.exportBulkOneOffPreview(trigger);
            case 'preview-package-balance': return window.previewPackageBalanceRun(trigger);
            case 'issue-package-balance': return window.issuePackageBalanceRun(trigger);
            case 'show-scheduled-billing-modal': return window.showScheduledBillingModal(
                Number(trigger.dataset.studentId || 0),
                trigger.dataset.runType || 'monthly_installments',
                trigger.dataset.studentLabel || ''
            );
            case 'preview-scheduled-billing': return window.previewScheduledBillingRun(trigger);
            case 'export-scheduled-billing-preview': return window.exportScheduledBillingPreview(trigger);
            case 'issue-scheduled-billing': return window.issueScheduledBillingRun(trigger);
            case 'load-promise-candidates': return window.loadPromiseDateCandidates(trigger);
            case 'close-promise-manager': return window.closePromiseDateManager();
            case 'assign-promise-dates': return window.assignPromiseDates(trigger);
            case 'show-create-invoice-modal': return window.showCreateInvoiceModal();
            case 'open-scanner-modal': return window.openScannerModal();
            case 'start-scanner-scan': return window.startScannerScan();
            case 'retry-invoice-content': return window.loadInitialInvoices();
            case 'refresh-module': return window.searchInvoices(null, window.currentPage || 1);
            case 'reset-invoice-filters':
                document.querySelectorAll('[data-invoice-filter-default]').forEach((field) => {
                    field.value = field.dataset.invoiceFilterDefault || '';
                });
                return window.searchInvoices(null, 1);
            case 'sort-table': return window.sortFeeInvoicesTable(Number(trigger.dataset.column), trigger);
            case 'open-payment-modal':
                return window.openPaymentModal(JSON.parse(trigger.dataset.invoice || '{}'));
            case 'request-payment-override-otp': return window.requestPaymentOverrideOtp();
            case 'split-invoice':
                return window.splitInvoice(Number(trigger.dataset.id), Number(trigger.dataset.total), trigger.dataset.dueDate);
            case 'open-voucher-reissue': return window.openVoucherReissue(trigger);
            case 'open-package-reschedule': return window.openPackageReschedule(trigger);
            case 'open-future-arrangement': return window.openFutureArrangementEditor(trigger);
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
            case 'open-bulk-voucher-reissue': return window.openBulkVoucherReissue();
            case 'bulk-mark-paid': return window.bulkMarkAsPaid();
            case 'bulk-delete': return window.deleteSelectedInvoices();
            case 'select-method': return window.selectMethod(trigger.dataset.method, trigger);
            case 'toggle-manual-fields':
                return document.getElementById('manualFields')?.classList.toggle('d-none');
            case 'recalculate-plan-total':
                return setTimeout(() => window.recalculatePlanTotal(trigger.dataset.context || 'single'), 0);
            case 'print-ledger': return window.printLedger();
            case 'void-payment': return window.voidPayment(Number(trigger.dataset.id), Number(trigger.dataset.amount));
            case 'open-payment-date-correction': return window.openPaymentDateCorrection(Number(trigger.dataset.id), trigger.dataset.date || '');
            case 'open-legacy-collection-source': return window.openLegacyCollectionSource(Number(trigger.dataset.id));
            case 'open-collection-source-workspace': return window.openCollectionSourceWorkspace();
            case 'open-collection-source-amendment': return window.openCollectionSourceAmendment(Number(trigger.dataset.id));
            case 'open-invoice-issue-date-correction': return window.openInvoiceIssueDateCorrection(Number(trigger.dataset.id), trigger.dataset.date || '');
            case 'open-admission-form-payment-date-correction': return window.openAdmissionFormPaymentDateCorrection(Number(trigger.dataset.id), trigger.dataset.date || '', trigger.dataset.voucher || '');
        }
    };

    window.FinanceInvoiceSubmitHandler = function(e) {
        const form = e.target.closest('form[data-fee-submit]');
        if (!form) return;

        switch (form.dataset.feeSubmit) {
            case 'submit-invoice-export': return window.submitInvoiceExport(e);
            case 'submit-payment': return window.submitPayment(e);
            case 'submit-payment-date-correction': return window.submitPaymentDateCorrection(e);
            case 'submit-legacy-collection-source': return window.submitCollectionSource(e);
            case 'submit-emergency-collection-source': return window.submitCollectionSource(e);
            case 'submit-collection-sources-batch': return window.submitCollectionSourceBatch(e);
            case 'submit-collection-source-amendment': return window.submitCollectionSourceAmendment(e);
            case 'submit-invoice-issue-date-correction': return window.submitInvoiceIssueDateCorrection(e);
            case 'submit-admission-form-payment-date-correction': return window.submitAdmissionFormPaymentDateCorrection(e);
            case 'find-invoice-by-ref': return window.findInvoiceByRef(e);
            case 'submit-bulk-gen': return window.submitBulkGen(e);
            case 'submit-create-invoice': return window.submitCreateInvoice(e);
            case 'submit-split': return window.submitSplit(e);
            case 'submit-voucher-reissue': return window.submitVoucherReissue(e);
            case 'submit-bulk-voucher-reissue': return window.submitBulkVoucherReissue(e);
            case 'submit-package-reschedule': return window.submitPackageReschedule(e);
            case 'submit-future-arrangement': return window.submitFutureArrangement(e);
            case 'submit-discount': return window.submitDiscount(e);
            case 'submit-late-fee': return window.submitLateFee(e);
        }
    };

    window.FinanceInvoiceChangeHandler = function(e) {
        const el = e.target;
        if (el.id === 'invoiceLimitFilter') {
            window.currentLimit = Number(el.value || 25);
            return window.searchInvoices(null, 1);
        }
        if (el.matches('select[data-invoice-filter-default]')) return window.searchInvoices(e);
        if (el.id === 'selectAllInvoices') return window.toggleAllInvoices(el);
        if (el.id === 'selectAllPromiseCandidates') {
            document.querySelectorAll('.promise-candidate-check:not(:disabled)').forEach(input => { input.checked = el.checked; });
            return updatePromiseSelectionState();
        }
        if (el.classList.contains('promise-candidate-check')) return updatePromiseSelectionState();
        if (el.id === 'bulkPromiseOverride') return syncPromiseOverrideSelection();
        if (el.classList.contains('invoice-export-column')) return updateInvoiceExportCount();
        if (el.classList.contains('invoice-check')) return window.updateToolbar();
        if (el.id === 'selectAllBulkOneOff' || el.classList.contains('bulk-one-off-student-check')) return updateBulkOneOffSelectionState();
        if (el.id === 'selectAllScheduledBilling' || el.classList.contains('scheduled-billing-check')) return updateScheduledBillingSelectionState();
        if (el.id === 'bulkBillingMode') return window.toggleBulkBilling(el);
        if (el.closest('#bulkForm')) {
            resetPackageBalancePreview();
            if (document.getElementById('bulkBillingMode')?.value === 'fixed') return window.updateBulkCount();
        }
        if (el.closest('#scheduledBillingForm')) {
            if (el.name === 'run_type') {
                clearPromiseCandidates();
                syncScheduledBillingMonthControl();
            } else if (['target_class', 'target_dept_tech', 'student_id'].includes(el.name)) {
                clearPromiseCandidates();
            }
            return resetScheduledBillingPreview();
        }
        if (el.id === 'singleInvoiceScope') return window.setSingleInvoiceScope(el.value);
        if (el.id === 'singleAssignmentSelect') return window.updateSingleAssignmentSummary();
        if (el.id === 'singlePackageAmountMode') return window.updateSinglePackageAmountMode(el.value);
        if (el.id === 'futureArrangementAssignment') return window.populateFutureArrangement();
        if (el.id === 'futureArrangementMode') return window.toggleFutureArrangementMode();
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
        if (e.target.matches('#createInvoiceForm #stdSearchInput')) {
            e.preventDefault();
            return window.filterInvoiceStudents(e.target);
        }
    };

    window.FinanceInvoiceInputHandler = function(e) {
        if (e.target && e.target.closest('#scheduledBillingForm')) {
            resetScheduledBillingPreview();
            return;
        }
        if (e.target && e.target.id === 'invoiceSearch') {
            e.target.closest('.search-input-clearable')?.classList.toggle('has-value', !!e.target.value);
            e.target.parentElement?.querySelector('.btn-search-clear')?.classList.toggle('is-visible', !!e.target.value);
            return;
        }
        if (e.target && e.target.matches('#createInvoiceForm #stdSearchInput')) {
            return window.filterInvoiceStudents(e.target);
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
        document.addEventListener('dblclick', function(e) {
            if (typeof window.FinanceInvoiceDoubleClickHandler === 'function') {
                window.FinanceInvoiceDoubleClickHandler(e);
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
    }

    // Restore focus if search is populated
    if (document.getElementById('invoiceSearch')) {
        const searchVal = document.getElementById('invoiceSearch').value;
        if (searchVal) {
            document.getElementById('invoiceSearch').focus();
            document.getElementById('invoiceSearch').setSelectionRange(searchVal.length, searchVal.length);
        }
    }

    window.openDeferredInvoicePayment();
    window.loadInitialInvoices();
})(window.FinanceModule);
