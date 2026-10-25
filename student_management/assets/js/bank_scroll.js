/**
 * ScholarAIMS - Bank Scroll Reconciliation Module
 * Handles bulk bank statement scroll uploads, matching analysis, exceptions download,
 * and automated posting to student ledger & Daybook.
 */
(function() {
    'use strict';

    let activeBatchId = null;
    let currentBatchRows = [];
    let currentFilter = '';

    const escapeHtml = window.escapeHtml || function(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    function parseFeeResponse(response) {
        return response.json().then(data => {
            if (!response.ok && !data.message) {
                data.message = 'Server returned error ' + response.status;
            }
            return data;
        });
    }

    function safeConfirm(title, msg, onConfirm) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(title, msg, onConfirm);
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Refresh the page and try again.', 'warning');
        }
    }

    function actionUrl() {
        return window.BANK_RECONCILIATION_ENDPOINT || window.ACTION_HUB || 'bank_reconciliation.php?ajax=1';
    }

    function permissions() {
        return window.BANK_RECONCILIATION_PERMISSIONS || {};
    }

    let isScrollBatchesLoading = false;
    function revealBankReconciliationPage() {
        const content = document.getElementById('bankReconciliationPageContent');
        const skeleton = document.getElementById('bankReconciliationPageSkeleton');
        if (content) content.hidden = false;
        if (skeleton) skeleton.remove();
    }

    window.loadScrollBatches = function() {
        const tbody = document.getElementById('bankScrollBatchesTbody');
        if (!tbody) {
            revealBankReconciliationPage();
            return;
        }
        if (isScrollBatchesLoading) return;
        isScrollBatchesLoading = true;
        if (window.SASkeleton) window.SASkeleton.showRows(tbody, 11, 'Loading bank statement batches', 6);

        const fd = new FormData();
        fd.append('action', 'get_bank_scroll_batches');
        fd.append('csrf_token', window.currentCsrfToken || '');

        fetch(actionUrl(), { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (window.SASkeleton) window.SASkeleton.hideRows(tbody);
                if (res.new_csrf && typeof window.updateCsrfState === 'function') {
                    window.updateCsrfState(res.new_csrf);
                } else if (res.new_csrf) {
                    window.currentCsrfToken = res.new_csrf;
                }
                if (res.status !== 'success') {
                    tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Failed to load batches')}</td></tr>`;
                    return;
                }

                const batches = res.batches || res.data?.batches || [];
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
                                <p class="text-muted small mb-0">Use the upload widget to add a bank statement CSV and reconcile challan payments against student records.</p>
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
                                    <span class="text-muted font-monospace small" style="font-size:0.75rem;">Batch Ref #${b.id}</span>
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
                                ${permissions().export ? `<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1.5 btn-export-exceptions" data-batch-id="${b.id}" title="Download Exceptions CSV">
                                    <i class="fas fa-download"></i>
                                </button>` : ''}
                            </div>
                        </td>
                    </tr>`;
                });
                tbody.innerHTML = html;
            })
            .catch(err => {
                if (window.SASkeleton) window.SASkeleton.hideRows(tbody);
                tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            })
            .finally(() => {
                isScrollBatchesLoading = false;
                revealBankReconciliationPage();
            });
    };

    window.openBatchReview = function(batchId) {
        activeBatchId = batchId;
        const container = document.getElementById('batchReviewContainer');
        const rowsTbody = document.getElementById('scrollRowsTbody');
        if (!container || !rowsTbody) return;

        if (window.SASkeleton) window.SASkeleton.showRows(rowsTbody, 9, 'Loading bank batch transactions', 6);

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const m = bootstrap.Modal.getOrCreateInstance(container);
            m.show();
        }

        const fd = new FormData();
        fd.append('action', 'get_bank_scroll_batch_rows');
        fd.append('batch_id', batchId);
        fd.append('csrf_token', window.currentCsrfToken || '');

        fetch(actionUrl(), { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (window.SASkeleton) window.SASkeleton.hideRows(rowsTbody);
                if (res.new_csrf && typeof window.updateCsrfState === 'function') {
                    window.updateCsrfState(res.new_csrf);
                } else if (res.new_csrf) {
                    window.currentCsrfToken = res.new_csrf;
                }
                if (res.status !== 'success') {
                    rowsTbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Error loading batch')}</td></tr>`;
                    return;
                }

                const batch = res.batch || {};
                const badgeEl = document.getElementById('reviewBatchIdBadge');
                const titleEl = document.getElementById('reviewBatchFilename');
                const metaEl = document.getElementById('reviewBatchMeta');

                if (badgeEl) badgeEl.textContent = `Batch #${batch.id}`;
                if (titleEl) titleEl.textContent = batch.original_filename || 'Statement Batch';
                if (metaEl) {
                    metaEl.innerHTML = `
                        <span class="bank-scroll-meta-item"><i class="fas fa-university text-primary opacity-75 me-1"></i><strong>Bank:</strong>&nbsp;${escapeHtml(batch.bank_name || 'N/A')}</span>
                        <span class="bank-scroll-meta-dot">•</span>
                        <span class="bank-scroll-meta-item"><i class="far fa-calendar-alt text-primary opacity-75 me-1"></i><strong>Date:</strong>&nbsp;${escapeHtml(batch.statement_date || 'N/A')}</span>
                        <span class="bank-scroll-meta-dot">•</span>
                        <span class="bank-scroll-meta-item"><i class="far fa-user text-primary opacity-75 me-1"></i><strong>Uploaded by:</strong>&nbsp;${escapeHtml(batch.uploader_name || 'Admin')}</span>
                    `;
                }

                currentBatchRows = res.rows || [];
                updateFilterPillCounts(currentBatchRows);
                renderBatchRows(currentFilter);
            })
            .catch(err => {
                if (window.SASkeleton) window.SASkeleton.hideRows(rowsTbody);
                rowsTbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            });
    };

    function updateFilterPillCounts(rows) {
        const counts = { all: rows.length, matched: 0, partial: 0, duplicate: 0, unmatched: 0, invalid: 0, posted: 0 };
        rows.forEach(r => {
            if (counts.hasOwnProperty(r.match_status)) counts[r.match_status]++;
        });
        const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        setTxt('countFilterAll', counts.all);
        setTxt('countFilterMatched', counts.matched);
        setTxt('countFilterPartial', counts.partial);
        setTxt('countFilterDuplicate', counts.duplicate);
        setTxt('countFilterUnmatched', counts.unmatched);
        setTxt('countFilterInvalid', counts.invalid);
        setTxt('countFilterPosted', counts.posted);
    }

    function renderBatchRows(statusFilter) {
        const tbody = document.getElementById('scrollRowsTbody');
        if (!tbody) return;

        let filtered = currentBatchRows;
        if (statusFilter) {
            filtered = currentBatchRows.filter(r => r.match_status === statusFilter);
        }

        const footerInfo = document.getElementById('scrollRowsFooterInfo');
        if (footerInfo) {
            footerInfo.textContent = `Showing ${filtered.length} of ${currentBatchRows.length} transactions`;
        }

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">No transactions found for this filter.</td></tr>';
            return;
        }

        const getBadgeHtml = status => {
            switch(status) {
                case 'matched': return '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-check me-1"></i>Matched</span>';
                case 'partial': return '<span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-adjust me-1"></i>Partial</span>';
                case 'duplicate': return '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-copy me-1"></i>Duplicate</span>';
                case 'unmatched': return '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-question me-1"></i>Unmatched</span>';
                case 'invalid': return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Invalid</span>';
                case 'posted': return '<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-check-double me-1"></i>Posted</span>';
                default: return `<span class="badge bg-light text-dark rounded-pill">${escapeHtml(status)}</span>`;
            }
        };

        let html = '';
        filtered.forEach(r => {
            const curSym = window.INST_CURRENCY_SYMBOL || 'PKR ';
            const amtStr = curSym + parseFloat(r.paid_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const invText = r.matched_invoice_id ? `<span class="fw-semibold text-primary">#${escapeHtml(r.matched_invoice_id)}</span> <small class="text-muted d-block">${escapeHtml(r.invoice_title || '')}</small>` : '<span class="text-muted small">None</span>';
            const stdText = r.student_name ? `<span class="fw-medium">${escapeHtml(r.student_name)}</span> <small class="text-muted d-block">${escapeHtml(r.student_roll_no || '')}</small>` : '<span class="text-muted small">--</span>';
            const detailText = r.exception_reason ? `<span class="small text-danger">${escapeHtml(r.exception_reason)}</span>` : '<span class="small text-muted">Ready for posting</span>';

            const actionBtn = permissions().post && !r.posted_payment_id && (r.match_status === 'matched' || r.match_status === 'partial')
                ? `<button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2.5 py-0.5 btn-post-single-row" data-row-id="${r.id}"><i class="fas fa-check me-1"></i>Post</button>`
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

    function splitPastedLine(line, delimiter) {
        const cells = [];
        let value = '';
        let quoted = false;
        for (let i = 0; i < line.length; i += 1) {
            const char = line[i];
            if (char === '"' && line[i + 1] === '"' && quoted) {
                value += '"';
                i += 1;
            } else if (char === '"') {
                quoted = !quoted;
            } else if (char === delimiter && !quoted) {
                cells.push(value.trim());
                value = '';
            } else {
                value += char;
            }
        }
        cells.push(value.trim());
        return cells;
    }

    function getPastedRows(text) {
        const lines = String(text || '').trim().split(/\r?\n/).filter(line => line.trim());
        if (!lines.length) return [];
        const delimiter = lines[0].includes('\t') ? '\t' : (lines[0].includes(';') ? ';' : ',');
        const rows = lines.map(line => splitPastedLine(line, delimiter));
        const headers = rows[0].map(value => value.toLowerCase().replace(/[^a-z0-9]/g, ''));
        const isHeader = headers.some(value => ['reference', 'referenceno', 'ref', 'refno', 'challan', 'challanno', 'voucherno', 'invoiceid'].includes(value))
            && headers.some(value => ['amount', 'paidamount', 'paymentamount', 'depositamount', 'paid'].includes(value));
        return isHeader ? rows.slice(1) : rows;
    }

    function renderPastePreview() {
        const input = document.getElementById('bankStatementRows');
        const preview = document.getElementById('bankPastePreview');
        const form = document.getElementById('pasteBankTransactionsForm');
        const submit = form?.querySelector('.bank-stage-submit');
        if (!input || !preview || !submit) return;
        const rows = getPastedRows(input.value);
        if (!rows.length) {
            preview.hidden = true;
            preview.innerHTML = '';
            submit.disabled = true;
            return;
        }
        const checked = rows.map(row => {
            const amount = String(row[1] || '').replace(/(?:PKR|Rs\.?|[,\s$])/gi, '');
            return { row, valid: Boolean(String(row[0] || '').trim()) && Number.isFinite(Number(amount)) && Number(amount) > 0 };
        });
        const invalid = checked.filter(item => !item.valid).length;
        preview.hidden = false;
        preview.innerHTML = `
            <div class="bank-paste-preview-summary">
                <strong>${checked.length} row${checked.length === 1 ? '' : 's'} detected</strong>
                <span class="${invalid ? 'text-danger' : 'text-success'}"><i class="fas ${invalid ? 'fa-circle-exclamation' : 'fa-circle-check'} me-1"></i>${invalid ? `${invalid} need attention` : 'Ready to continue'}</span>
            </div>
            <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Reference</th><th>Amount</th><th>Date</th><th>Status</th></tr></thead><tbody>
                ${checked.slice(0, 5).map(item => `<tr><td>${escapeHtml(item.row[0] || '—')}</td><td>${escapeHtml(item.row[1] || '—')}</td><td>${escapeHtml(item.row[2] || 'Default date')}</td><td class="${item.valid ? 'text-success' : 'text-danger'}">${item.valid ? 'Ready' : 'Check row'}</td></tr>`).join('')}
            </tbody></table></div>${checked.length > 5 ? `<div class="small text-muted px-3 py-2">And ${checked.length - 5} more row${checked.length - 5 === 1 ? '' : 's'}.</div>` : ''}`;
        submit.disabled = invalid > 0;
    }

    function submitStagedTransactions(form) {
        const btn = form.querySelector('.bank-stage-submit');
        const original = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Matching...';
        }
        const fd = new FormData(form);
        fd.set('csrf_token', window.currentCsrfToken || '');
        fetch(actionUrl(), { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (res.new_csrf && typeof window.updateCsrfState === 'function') window.updateCsrfState(res.new_csrf);
                else if (res.new_csrf) window.currentCsrfToken = res.new_csrf;
                if (res.status !== 'success') throw new Error(res.message || 'Transactions could not be staged.');
                if (typeof window.showToast === 'function') window.showToast(res.message || 'Transactions staged for review.', 'success');
                const modalEl = form.closest('.modal');
                if (modalEl && typeof bootstrap !== 'undefined') bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                form.reset();
                if (form.id === 'pasteBankTransactionsForm') renderPastePreview();
                if (res.batch_id) window.openBatchReview(res.batch_id);
                else window.loadScrollBatches();
            })
            .catch(err => {
                if (typeof window.showToast === 'function') window.showToast(err.message || 'Transactions could not be staged.', 'danger');
            })
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = original;
                }
            });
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
        fd.set('csrf_token', window.currentCsrfToken || '');

        fetch(actionUrl(), { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origBtnText;
                }
                if (res.new_csrf && typeof window.updateCsrfState === 'function') {
                    window.updateCsrfState(res.new_csrf);
                } else if (res.new_csrf) {
                    window.currentCsrfToken = res.new_csrf;
                }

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
            fd.append('csrf_token', window.currentCsrfToken || '');

            fetch(actionUrl(), { method: 'POST', body: fd })
                .then(parseFeeResponse)
                .then(res => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Post All Matched Rows';
                    }
                    if (res.new_csrf && typeof window.updateCsrfState === 'function') {
                        window.updateCsrfState(res.new_csrf);
                    } else if (res.new_csrf) {
                        window.currentCsrfToken = res.new_csrf;
                    }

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

    window.downloadBatchExceptions = function() {
        if (!activeBatchId || !permissions().export) return;
        const fd = new FormData();
        fd.append('action', 'export_bank_scroll_exceptions');
        fd.append('batch_id', activeBatchId);
        fd.append('csrf_token', window.currentCsrfToken || '');
        fetch(actionUrl(), { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (res.status !== 'success') throw new Error(res.message || 'Export failed.');
                const blob = new Blob([res.csv || ''], { type: 'text/csv;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = res.filename || `bank-reconciliation-exceptions-${activeBatchId}.csv`;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            })
            .catch(err => {
                if (typeof window.showToast === 'function') window.showToast(err.message || 'Export failed.', 'danger');
            });
    };

    // Event delegation
    let currentBatchStatusFilter = '';
    function applyBatchesFilter() {
        const searchInput = document.getElementById('searchBankBatches');
        const q = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const rows = document.querySelectorAll('#bankScrollBatchesTbody tr.bank-batch-row');
        let visibleCount = 0;
        rows.forEach(tr => {
            const text = (tr.getAttribute('data-search-text') || '').toLowerCase();
            const statusMatch = !currentBatchStatusFilter || (tr.getAttribute('data-batch-status') === currentBatchStatusFilter);
            const searchMatch = !q || text.includes(q);
            if (statusMatch && searchMatch) {
                tr.style.display = '';
                visibleCount++;
            } else {
                tr.style.display = 'none';
            }
        });
    }

    document.addEventListener('input', function(e) {
        if (e.target && e.target.id === 'searchBankBatches') {
            applyBatchesFilter();
        }
    });

    document.addEventListener('click', function(e) {
        const quickBtn = e.target.closest('.bank-quick-filter-btn');
        if (quickBtn) {
            document.querySelectorAll('.bank-quick-filter-btn').forEach(b => b.classList.remove('active'));
            quickBtn.classList.add('active');
            currentBatchStatusFilter = quickBtn.getAttribute('data-filter') || '';
            applyBatchesFilter();
            return;
        }

        if (e.target.closest('.btn-review-batch')) {
            const btn = e.target.closest('.btn-review-batch');
            const batchId = btn.getAttribute('data-batch-id');
            if (batchId) window.openBatchReview(batchId);
            return;
        }

        const exportBtn = e.target.closest('.btn-export-exceptions');
        if (exportBtn) {
            const bId = exportBtn.getAttribute('data-batch-id');
            if (bId) {
                activeBatchId = bId;
                window.downloadBatchExceptions();
            }
            return;
        }

        const singlePostBtn = e.target.closest('.btn-post-single-row');
        if (singlePostBtn) {
            const rowId = singlePostBtn.getAttribute('data-row-id');
            if (rowId) window.postBatchMatchedRows([rowId]);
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

    document.addEventListener('submit', function(e) {
        const stagedForm = e.target.closest('.bank-stage-form');
        if (stagedForm) {
            e.preventDefault();
            submitStagedTransactions(stagedForm);
            return;
        }
        const form = e.target.closest('#bankScrollUploadForm');
        if (form) {
            e.preventDefault();
            window.submitBankScrollUpload(e);
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target.matches('#bankStatementRows')) renderPastePreview();
    });

    // Auto-load if tab is shown or currently active
    const bankScrollTabBtn = document.querySelector('button[data-bs-target="#bank_scroll"]');
    if (bankScrollTabBtn && !bankScrollTabBtn.dataset.listenerBound) {
        bankScrollTabBtn.dataset.listenerBound = 'true';
        bankScrollTabBtn.addEventListener('shown.bs.tab', function() {
            window.loadScrollBatches();
        });
    }

    if (document.querySelector('#bank_scroll.active, #bank_scroll.show')) {
        window.loadScrollBatches();
    }
})();
