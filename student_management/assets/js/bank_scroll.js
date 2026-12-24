/**
 * ScholarAIMS - Bank Scroll Reconciliation Module
 * Handles bulk bank statement scroll uploads, matching analysis, exceptions download,
 * and automated posting to student ledger & Daybook.
 */
(function() {
    'use strict';

    if (window.__scholarAimsBankScrollBound) {
        queueMicrotask(() => {
            if (document.querySelector('#bank_scroll.active, #bank_scroll.show')) {
                window.loadScrollBatches?.();
                window.loadBankSuspenseRegister?.();
                window.loadBankClaimsRegister?.();
            }
        });
        return;
    }
    window.__scholarAimsBankScrollBound = true;

    let activeBatchId = null;
    let currentBatchRows = [];
    let mayPostBatch = false;
    let mayReverseBatch = false;
    function reviewControls(batch) {
        const actor = Number(permissions().actor);
        const manual = batch?.batch_kind === 'manual_daily';
        const approved = Boolean(Number(batch?.approved_by));
        const independent = actor > 0 && actor !== Number(batch?.uploaded_by) && actor !== Number(batch?.approved_by);
        const pending = batch && Number(batch.total_rows) > Number(batch.posted_rows) + Number(batch.resolved_rows);
        mayPostBatch = Boolean(batch && permissions().post && (manual || (approved && independent)));
        mayReverseBatch = Boolean(permissions().reverse && !manual && approved && independent);
        const approve = document.getElementById('approveStatement');
        const post = document.getElementById('btnPostBatchMatched');
        if (approve) approve.hidden = !pending || manual || approved || !independent;
        if (post) post.disabled = !mayPostBatch || !Number(batch?.matched_rows);
        const status = document.getElementById('statementApprovalStatus');
        if (status) status.textContent = !batch || manual ? '' : approved
            ? 'Approved by staff #' + batch.approved_by + (pending ? ' · A third staff member must post.' : '')
            : pending ? 'Awaiting independent approval' : 'Completed before approval tracking';
    }

    async function statementAction(batchId, action, fields = {}) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('batch_id', batchId);
        fd.append('csrf_token', window.currentCsrfToken || '');
        Object.entries(fields).forEach(([key, value]) => fd.append(key, value));
        try {
            const res = await parseFeeResponse(await fetch(actionUrl(), { method: 'POST', body: fd }));
            if (res.new_csrf) {
                window.currentCsrfToken = res.new_csrf;
                window.updateCsrfState?.(res.new_csrf);
            }
            if (res.status !== 'success') throw new Error(res.message || 'Unable to update this statement.');
            window.showToast?.(res.message, 'success');
            if (activeBatchId === batchId) window.openBatchReview(batchId);
            window.loadScrollBatches();
        } catch (error) {
            window.showToast?.(error.message, 'danger');
        }
    }

    let currentFilter = '';
    let currentBatchStatusFilter = '';
    let batchOffset = 0;
    let batchLimit = 12;
    let suspenseOffset = 0;
    let suspenseLimit = 12;
    let suspenseRequestId = 0;
    let claimOffset = 0;
    let claimLimit = 12;
    let claimRequestId = 0;
    let resumeBatchAfterResolve = false;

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

    let batchRequestId = 0;
    function revealBankReconciliationPage() {
        const content = document.getElementById('bankReconciliationPageContent');
        const skeleton = document.getElementById('bankReconciliationPageSkeleton');
        if (content) content.hidden = false;
        if (skeleton) skeleton.remove();
    }

    function renderBankPagination(containerId, pagesId, total, limit, offset, type) {
        const container = document.getElementById(containerId);
        const pagesList = document.getElementById(pagesId);
        if (!container || !pagesList) return;
        const totalPages = Math.ceil(total / limit);
        container.classList.toggle('d-none', totalPages <= 1);
        if (totalPages <= 1) {
            pagesList.innerHTML = '';
            return;
        }
        const currentPage = Math.floor(offset / limit) + 1;
        const visible = [...new Set([1, currentPage - 1, currentPage, currentPage + 1, totalPages])]
            .filter(page => page >= 1 && page <= totalPages)
            .sort((a, b) => a - b);
        let pageItems = '';
        let previousPage = 0;
        visible.forEach(page => {
            if (previousPage && page > previousPage + 1) {
                pageItems += '<li class="page-item disabled bank-pagination-gap"><span class="page-link">&hellip;</span></li>';
            }
            pageItems += `<li class="page-item ${page === currentPage ? 'active' : ''}"><button type="button" class="page-link" data-bank-page="${type}" data-page="${page}">${page}</button></li>`;
            previousPage = page;
        });
        pagesList.innerHTML = `<li class="page-item ${currentPage <= 1 ? 'disabled' : ''}"><button type="button" class="page-link" data-bank-page="${type}" data-page="${Math.max(1, currentPage - 1)}" aria-label="Previous page" ${currentPage <= 1 ? 'disabled' : ''}><i class="fas fa-chevron-left"></i></button></li>${pageItems}<li class="page-item ${currentPage >= totalPages ? 'disabled' : ''}"><button type="button" class="page-link" data-bank-page="${type}" data-page="${Math.min(totalPages, currentPage + 1)}" aria-label="Next page" ${currentPage >= totalPages ? 'disabled' : ''}><i class="fas fa-chevron-right"></i></button></li>`;
    }

    function setRegisterEmpty(tbody, empty, colspan = 1, icon = 'fa-inbox', title = 'Nothing here yet', message = '') {
        tbody.closest('.card')?.classList.toggle('bank-register-empty', empty);
        if (!empty) return;
        tbody.innerHTML = `<tr><td colspan="${colspan}" class="bank-empty-cell"><div class="bank-empty-state" role="status"><span class="bank-empty-icon"><i class="fas ${icon}" aria-hidden="true"></i></span><h5>${escapeHtml(title)}</h5><p>${escapeHtml(message)}</p></div></td></tr>`;
    }

    function setBankRegisterView(view) {
        const showSuspense = view === 'suspense';
        const showClaims = view === 'claims';
        const batches = document.getElementById('batchListCard');
        const suspense = document.getElementById('bankSuspenseRegisterCard');
        const claims = document.getElementById('bankClaimsRegisterCard');
        if (!batches || !suspense || !claims) return;
        batches.hidden = showSuspense || showClaims;
        suspense.hidden = !showSuspense;
        claims.hidden = !showClaims;
        document.querySelectorAll('[role="tab"][data-bank-register-view]').forEach(tab => {
            const active = tab.dataset.bankRegisterView === view;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    window.loadScrollBatches = function(offset = batchOffset) {
        const tbody = document.getElementById('bankScrollBatchesTbody');
        if (!tbody) {
            revealBankReconciliationPage();
            return;
        }
        batchOffset = Math.max(0, Number(offset) || 0);
        const requestId = ++batchRequestId;
        if (window.SASkeleton) window.SASkeleton.showRows(tbody, 11, 'Loading bank statement batches', 6);

        const fd = new FormData();
        fd.append('action', 'get_bank_scroll_batches');
        fd.append('limit', String(batchLimit));
        fd.append('offset', String(batchOffset));
        fd.append('search', document.getElementById('searchBankBatches')?.value.trim() || '');
        fd.append('status_filter', currentBatchStatusFilter);
        fd.append('csrf_token', window.currentCsrfToken || '');

        fetch(actionUrl(), { method: 'POST', body: fd })
            .then(parseFeeResponse)
            .then(res => {
                if (requestId !== batchRequestId) return;
                if (window.SASkeleton) window.SASkeleton.hideRows(tbody);
                if (res.new_csrf && typeof window.updateCsrfState === 'function') {
                    window.updateCsrfState(res.new_csrf);
                } else if (res.new_csrf) {
                    window.currentCsrfToken = res.new_csrf;
                }
                if (res.status !== 'success') {
                    setRegisterEmpty(tbody, false);
                    tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Failed to load batches')}</td></tr>`;
                    return;
                }

                const batches = res.batches || res.data?.batches || [];
                const total = Number(res.total ?? batches.length);
                const summary = res.summary || {};
                const totalBatches = Number(summary.total_batches ?? total);
                const totalScanned = Number(summary.total_rows || 0);
                const totalPosted = Number(summary.posted_rows || 0);
                const totalExceptions = Number(summary.exception_rows || 0);

                const statBatchesEl = document.getElementById('scrollStatBatches');
                const statTotalRowsEl = document.getElementById('scrollStatTotalRows');
                const statPostedEl = document.getElementById('scrollStatPosted');
                const statExceptionsEl = document.getElementById('scrollStatExceptions');

                if (statBatchesEl) statBatchesEl.textContent = totalBatches.toLocaleString();
                if (statTotalRowsEl) statTotalRowsEl.textContent = totalScanned.toLocaleString();
                if (statPostedEl) statPostedEl.textContent = totalPosted.toLocaleString();
                if (statExceptionsEl) statExceptionsEl.textContent = totalExceptions.toLocaleString();

                const countBadge = document.getElementById('batchCountBadge');
                if (countBadge) countBadge.textContent = `${total} batch${total === 1 ? '' : 'es'}`;
                renderBankPagination('bankBatchPagination', 'bankBatchPaginationPages', total, batchLimit, batchOffset, 'batches');

                if (batches.length === 0) {
                    setRegisterEmpty(tbody, true, 11, 'fa-layer-group', 'No reconciliation batches found', 'Add a manual transaction, paste rows, or upload a bank CSV to begin reconciliation.');
                    return;
                }

                setRegisterEmpty(tbody, false);
                let html = '';
                batches.forEach(b => {
                    const totalRows = parseInt(b.total_rows || 0, 10);
                    const matchedRows = parseInt(b.matched_rows || 0, 10);
                    const excRows = parseInt(b.exception_rows || 0, 10);
                    const postedRows = parseInt(b.posted_rows || 0, 10);
                    const resolvedRows = parseInt(b.resolved_rows || 0, 10);

                    let statusBadge = '';
                    if (b.status === 'posted') {
                        statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-check-double me-1"></i>Posted</span>';
                    } else if (b.status === 'reviewed') {
                        statusBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-tasks me-1"></i>Reviewed</span>';
                    } else {
                        statusBadge = '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-clock me-1"></i>Uploaded</span>';
                    }
                    if (resolvedRows > 0) statusBadge += `<span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2.5 py-1 fw-semibold ms-1">${resolvedRows} resolved</span>`;
                    if (b.batch_kind === 'manual_daily') {
                        statusBadge = b.closed_at
                            ? '<span class="badge bg-secondary-subtle text-secondary border rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-lock me-1"></i>Day closed</span>'
                            : '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-lock-open me-1"></i>Open day</span>';
                        if (resolvedRows > 0) statusBadge += `<span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2.5 py-1 fw-semibold ms-1">${resolvedRows} resolved</span>`;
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
                            <div class="d-flex align-items-center gap-2">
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
                            <span class="text-secondary small fw-semibold d-inline-flex align-items-center gap-2">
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
                            <div class="d-inline-flex align-items-center justify-content-end gap-2">
                                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 shadow-2xs d-inline-flex align-items-center gap-2 btn-review-batch" data-batch-id="${b.id}">
                                    <i class="fas fa-tasks"></i><span>Reconcile</span>
                                </button>
                                ${permissions().post && b.batch_kind === 'manual_daily' && !b.closed_at ? `<button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1 d-inline-flex align-items-center gap-2 btn-close-daily-batch" data-batch-id="${b.id}" title="Close this bank day after verified rows are posted"><i class="fas fa-lock"></i><span>Close Day</span></button>` : ''}
                                ${permissions().export ? `<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1 btn-export-exceptions" data-batch-id="${b.id}" title="Download Exceptions CSV">
                                    <i class="fas fa-download"></i>
                                </button>` : ''}
                            </div>
                        </td>
                    </tr>`;
                });
                tbody.innerHTML = html;
            })
            .catch(err => {
                if (requestId !== batchRequestId) return;
                if (window.SASkeleton) window.SASkeleton.hideRows(tbody);
                setRegisterEmpty(tbody, false);
                tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            })
            .finally(() => {
                revealBankReconciliationPage();
            });
    };

    window.loadBankSuspenseRegister = function(offset = suspenseOffset) {
        const tbody = document.getElementById('bankSuspenseRegisterBody');
        if (!tbody) return;
        suspenseOffset = Math.max(0, Number(offset) || 0);
        const requestId = ++suspenseRequestId;
        const fd = new FormData();
        fd.append('action', 'get_bank_suspense');
        fd.append('status_filter', document.getElementById('bankSuspenseStatusFilter')?.value || '');
        fd.append('limit', String(suspenseLimit));
        fd.append('offset', String(suspenseOffset));
        fd.append('search', document.getElementById('searchBankSuspense')?.value.trim() || '');
        fd.append('csrf_token', window.currentCsrfToken || '');
        fetch(actionUrl(), { method: 'POST', body: fd }).then(parseFeeResponse).then(res => {
            if (requestId !== suspenseRequestId) return;
            if (res.status !== 'success') throw new Error(res.message || 'Unable to load suspense register.');
            const rows = res.rows || [];
            const total = Number(res.total || 0);
            const tabCount = document.getElementById('bankSuspenseTabCount');
            if (tabCount) tabCount.textContent = total.toLocaleString();
            if (suspenseOffset >= total && total > 0) {
                suspenseOffset = Math.max(0, Math.floor((total - 1) / suspenseLimit) * suspenseLimit);
                window.loadBankSuspenseRegister(suspenseOffset);
                return;
            }
            renderBankPagination('bankSuspensePagination', 'bankSuspensePaginationPages', total, suspenseLimit, suspenseOffset, 'suspense');
            if (!rows.length) {
                setRegisterEmpty(tbody, true, 7, 'fa-scale-balanced', 'No exceptions or suspense found', 'Bank credits requiring review or resolution will appear here.');
                return;
            }
            setRegisterEmpty(tbody, false);
            tbody.innerHTML = rows.map(row => {
                const creditAction = permissions().post && row.status === 'credited' && row.student_credit_id && Number(row.credit_available_amount || 0) > 0
                    ? `<button type="button" class="btn btn-sm btn-outline-primary rounded-pill mt-1 btn-apply-bank-credit" data-credit-id="${escapeHtml(row.student_credit_id)}"><i class="fas fa-link me-1"></i>Apply credit</button>`
                    : '';
                const evidence = row.resolution_reference
                    ? `${escapeHtml(row.resolution_method || '')}<div class="small text-muted">${escapeHtml(row.resolution_reference)}</div>`
                    : (row.student_credit_id ? `Student credit #${escapeHtml(row.student_credit_id)}<div class="small text-muted">Available ${escapeHtml(window.INST_CURRENCY_SYMBOL || 'PKR')} ${Number(row.credit_available_amount || 0).toLocaleString(undefined,{minimumFractionDigits:2})}</div>${creditAction}` : (row.resolution_type === 'existing_payment' ? `Linked payment #${escapeHtml(row.posted_payment_id || '')}<div class="small text-muted">No duplicate payment created</div>` : (row.ledger_posting_date ? `Ledger date ${escapeHtml(row.ledger_posting_date)}` : escapeHtml(row.resolution_reason || 'Awaiting review'))));
                const child = row.target_student_name ? `${escapeHtml(row.target_student_name)}<div class="small text-muted">${escapeHtml(row.target_student_roll_no || '')}</div>` : '—';
                const statusClass = row.status === 'pending' ? 'warning' : (row.status === 'rejected' ? 'secondary' : 'success');
                return `<tr><td class="ps-4"><strong>#${escapeHtml(row.id)}</strong><div class="small font-monospace">${escapeHtml(row.external_reference)}</div>${row.bank_transaction_id ? `<div class="small text-muted">Txn: ${escapeHtml(row.bank_transaction_id)}</div>` : ''}</td><td>${escapeHtml(row.original_paid_date)}</td><td class="text-end fw-semibold">${escapeHtml(window.INST_CURRENCY_SYMBOL || 'PKR')} ${Number(row.amount || 0).toLocaleString(undefined,{minimumFractionDigits:2})}</td><td>${child}</td><td><span class="badge bg-${statusClass}-subtle text-${statusClass}">${escapeHtml(row.status)}</span></td><td>${evidence}</td><td class="pe-4">#${escapeHtml(row.batch_id)}<div class="small text-muted">${escapeHtml(row.bank_name || row.original_filename || '')}</div></td></tr>`;
            }).join('');
        }).catch(err => {
            if (requestId !== suspenseRequestId) return;
            setRegisterEmpty(tbody, false);
            tbody.innerHTML = `<tr><td colspan="7" class="text-center text-danger py-4">${escapeHtml(err.message)}</td></tr>`;
        });
    };

    window.loadBankClaimsRegister = function(offset = claimOffset) {
        const tbody = document.getElementById('bankClaimsRegisterBody');
        if (!tbody) return;
        claimOffset = Math.max(0, Number(offset) || 0);
        const requestId = ++claimRequestId;
        const fd = new FormData();
        fd.append('action', 'get_bank_deposit_claims');
        fd.append('status_filter', document.getElementById('bankClaimsStatusFilter')?.value || '');
        fd.append('limit', String(claimLimit));
        fd.append('offset', String(claimOffset));
        fd.append('search', document.getElementById('searchBankClaims')?.value.trim() || '');
        fd.append('csrf_token', window.currentCsrfToken || '');
        fetch(actionUrl(), {method:'POST',body:fd}).then(parseFeeResponse).then(res => {
            if (requestId !== claimRequestId) return;
            if (res.status !== 'success') throw new Error(res.message || 'Unable to load deposit claims.');
            const rows=res.rows||[]; const total=Number(res.total||0);
            const unfiltered=!(document.getElementById('bankClaimsStatusFilter')?.value||'');
            const legacyTotal=unfiltered?Number(res.legacy_total||0):0;
            const legacy=unfiltered?(res.legacy_rows||[]):[];
            const count=document.getElementById('bankClaimsTabCount'); if (count) count.textContent=(total+legacyTotal).toLocaleString();
            renderBankPagination('bankClaimsPagination','bankClaimsPaginationPages',unfiltered?Number(res.combined_total||total+legacyTotal):total,claimLimit,claimOffset,'claims');
            if (!rows.length && !legacy.length) { setRegisterEmpty(tbody, true, 8, 'fa-file-shield', 'No deposit claims found', 'Verification-pending voucher and bank deposit claims will appear here.'); return; }
            setRegisterEmpty(tbody, false);
            const money=value=>`${escapeHtml(window.INST_CURRENCY_SYMBOL||'PKR')} ${Number(value||0).toLocaleString(undefined,{minimumFractionDigits:2})}`;
            const actionMenu=(items,label)=>items ? `<div class="dropdown d-inline-block"><button type="button" class="btn btn-sm btn-light text-secondary border rounded-circle shadow-sm btn-action-sm" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" aria-label="${escapeHtml(label)}" title="Actions"><i class="fas fa-ellipsis-vertical" aria-hidden="true"></i></button><ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-3 py-2 bank-row-action-menu">${items}</ul></div>` : '<span class="text-muted">—</span>';
            const claimRows=rows.map(row=>{
                const tone={pending:'warning',verified:'success',short:'danger',excess:'info',rejected:'secondary'}[row.status]||'secondary';
                const action=permissions().reject && row.status==='pending' ? actionMenu(`<li><button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 text-danger btn-reject-bank-claim" data-claim-id="${Number(row.id)}" data-reference="${escapeHtml(row.deposit_reference)}"><i class="fas fa-ban" aria-hidden="true"></i><span>Reject claim</span></button></li>`,`Actions for deposit claim ${Number(row.id)}`) : '<span class="text-muted">—</span>';
                return `<tr><td class="ps-4"><strong>#${Number(row.id)}</strong><div class="small font-monospace">${escapeHtml(row.deposit_reference)}</div></td><td>${escapeHtml(row.student_name)}<div class="small text-muted">${escapeHtml(row.roll_no||'')}</div></td><td>${escapeHtml(row.consumer_number||('#'+row.invoice_id))}<div class="small text-muted">${escapeHtml(row.invoice_title||'')}</div></td><td>${escapeHtml(row.claim_date)}</td><td class="text-end fw-semibold">${money(row.claimed_amount)}</td><td class="text-end">${row.verified_amount===null?'—':money(row.verified_amount)}</td><td><span class="badge bg-${tone}-subtle text-${tone}">${escapeHtml(row.status)}</span>${row.difference_amount!==null&&Math.abs(Number(row.difference_amount))>=0.005?`<div class="small text-muted">Difference ${money(row.difference_amount)}</div>`:''}</td><td class="pe-4 text-end">${action}</td></tr>`;
            }).join('');
            const legacyRows=legacy.map(row=>{ const reference=escapeHtml(row.transaction_ref||row.external_reference||'No reference'); const action=permissions().reverse?actionMenu(`<li><button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 text-danger btn-reverse-unverified-payment" data-payment-id="${Number(row.payment_id)}" data-reference="${reference}"><i class="fas fa-rotate-left" aria-hidden="true"></i><span>Reverse false payment</span></button></li>`,`Actions for payment ${Number(row.payment_id)}`):'<span class="text-muted">—</span>'; return `<tr class="table-warning"><td class="ps-4"><strong>Payment #${Number(row.payment_id)}</strong><div class="small font-monospace">${reference}</div></td><td>${escapeHtml(row.student_name)}<div class="small text-muted">${escapeHtml(row.roll_no||'')}</div></td><td>${escapeHtml(row.consumer_number||('#'+row.invoice_id))}<div class="small text-muted">${escapeHtml(row.invoice_title||'')}</div></td><td>${escapeHtml(row.payment_date)}</td><td class="text-end fw-semibold">${money(row.amount)}</td><td class="text-end">—</td><td><span class="badge bg-danger-subtle text-danger">legacy unverified</span><div class="small text-muted">Captured before verification workflow; no linked bank row.</div></td><td class="pe-4 text-end">${action}</td></tr>`; }).join('');
            tbody.innerHTML=legacyRows+claimRows;
        }).catch(err=>{ if(requestId===claimRequestId) { setRegisterEmpty(tbody, false); tbody.innerHTML=`<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml(err.message)}</td></tr>`; } });
    };

    window.openBatchReview = function(batchId) {
        activeBatchId = batchId;
        reviewControls(null);
        currentBatchRows = [];
        const container = document.getElementById('batchReviewContainer');
        const rowsTbody = document.getElementById('scrollRowsTbody');
        if (!container || !rowsTbody) return;
        const tableWrapper = container.querySelector('.bank-scroll-table-wrapper');
        if (tableWrapper) tableWrapper.scrollLeft = 0;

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
                if (activeBatchId !== batchId) return;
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
                reviewControls(batch);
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
        const counts = { all: rows.length, matched: 0, partial: 0, duplicate: 0, unmatched: 0, invalid: 0, posted: 0, resolved: 0 };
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
        setTxt('countFilterResolved', counts.resolved);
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
                case 'resolved': return '<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-semibold"><i class="fas fa-scale-balanced me-1"></i>Resolved</span>';
                default: return `<span class="badge bg-light text-dark rounded-pill">${escapeHtml(status)}</span>`;
            }
        };

        let html = '';
        filtered.forEach(r => {
            const curSym = window.INST_CURRENCY_SYMBOL || 'PKR ';
            const amtStr = curSym + parseFloat(r.paid_amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const invoiceOutstanding = Math.max(0, Number(r.invoice_total || 0) - Number(r.invoice_paid || 0));
            const recommendedResolution = r.matched_invoice_id && (r.invoice_status === 'paid' || invoiceOutstanding <= 0.009)
                ? 'existing_payment'
                : (r.matched_invoice_id && Number(r.paid_amount || 0) > invoiceOutstanding + 0.009 ? 'student_credit' : 'invoice');
            const invText = r.matched_invoice_id ? `<span class="fw-semibold text-primary">#${escapeHtml(r.matched_invoice_id)}</span> <small class="text-muted bank-invoice-title">${escapeHtml(r.invoice_title || '')}</small>` : '<span class="text-muted small">None</span>';
            const stdText = r.student_name ? `<span class="fw-medium">${escapeHtml(r.student_name)}</span> <small class="text-muted d-block">${escapeHtml(r.student_roll_no || '')}</small>` : '<span class="text-muted small">--</span>';
            const detailText = r.exception_reason ? `<span class="small text-danger">${escapeHtml(r.exception_reason)}</span>` : r.match_status === 'posted' ? 'Posted' : r.match_status === 'resolved' ? 'Resolved' : '<span class="small text-muted">Matched</span>';

            const actionBtn = permissions().resolve && r.suspense_id && r.suspense_status === 'pending'
                ? `<button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-2.5 py-0.5 btn-resolve-suspense" data-suspense-id="${r.suspense_id}" data-reference="${escapeHtml(r.reference_no)}" data-amount="${escapeHtml(r.paid_amount)}" data-date="${escapeHtml(r.paid_date || '')}" data-recommended-resolution="${recommendedResolution}"><i class="fas fa-scale-balanced me-1"></i>Resolve</button>`
                : mayPostBatch && !r.posted_payment_id && (r.match_status === 'matched' || r.match_status === 'partial')
                ? `<button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2.5 py-0.5 btn-post-single-row" data-row-id="${r.id}"><i class="fas fa-check me-1"></i>Post</button>`
                : mayReverseBatch && Number(r.direct_payment) && !r.suspense_id && r.match_status === 'posted' && Number(r.recorded_by) !== Number(permissions().actor)
                ? `<details><summary class="text-danger">Reverse</summary>
                    <label>Bank return reference and reason<textarea class="form-control" minlength="10" maxlength="500" required></textarea></label>
                    <button type="button" class="btn btn-sm btn-outline-danger btn-return-statement" data-row-id="${r.id}">Reverse payment</button></details>`
                : (r.match_status === 'posted' || r.match_status === 'resolved' ? '<i class="fas fa-check text-success"></i>' : '--');

            html += `<tr>
                <td class="ps-4 text-muted">${r.row_number}</td>
                <td class="fw-bold font-monospace">${r.reference_no ? escapeHtml(r.reference_no) : '<span class="text-warning">Unidentified</span>'}${r.bank_transaction_id ? `<div class="small text-muted fw-normal">Txn: ${escapeHtml(r.bank_transaction_id)}</div>` : ''}</td>
                <td class="text-end fw-bold">${amtStr}</td>
                <td>${escapeHtml(r.paid_date || 'N/A')}</td>
                <td>${invText}</td>
                <td>${stdText}</td>
                <td class="text-center">${getBadgeHtml(r.match_status)}</td>
                <td>${detailText}</td>
                <td class="text-center">${actionBtn}</td>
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
        if (!activeBatchId || !mayPostBatch) return;
        const batchId = activeBatchId;
        const rowList = Array.isArray(rowIds) ? rowIds : [];
        const promptMsg = rowList.length > 0
            ? 'Post this payment record to the student ledger and Daybook?'
            : 'Post all eligible matched and partial payment rows in this batch to student invoices and Daybook?';

        safeConfirm('Confirm Bank Payment Posting', promptMsg, function() {
            if (activeBatchId !== batchId || !mayPostBatch) return;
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
            } else {
                fd.append('post_all', '1');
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
                window.reportStaffTransfer?.('bank');
                link.remove();
                URL.revokeObjectURL(url);
            })
            .catch(err => {
                if (typeof window.showToast === 'function') window.showToast(err.message || 'Export failed.', 'danger');
            });
    };

    // Event delegation
    let batchSearchTimer = null;
    let suspenseSearchTimer = null;
    let claimSearchTimer = null;
    document.addEventListener('input', function(e) {
        if (e.target?.id === 'searchBankBatches') {
            clearTimeout(batchSearchTimer);
            batchSearchTimer = setTimeout(() => window.loadScrollBatches(0), 250);
        }
        if (e.target?.id === 'searchBankSuspense') {
            clearTimeout(suspenseSearchTimer);
            suspenseSearchTimer = setTimeout(() => window.loadBankSuspenseRegister(0), 250);
        }
        if (e.target?.id === 'searchBankClaims') {
            clearTimeout(claimSearchTimer);
            claimSearchTimer = setTimeout(() => window.loadBankClaimsRegister(0), 250);
        }
    });

    document.addEventListener('click', function(e) {
        const pageButton = e.target.closest('[data-bank-page]');
        if (pageButton && !pageButton.disabled) {
            const page = Math.max(1, Number(pageButton.dataset.page) || 1);
            if (pageButton.dataset.bankPage === 'batches') window.loadScrollBatches((page - 1) * batchLimit);
            if (pageButton.dataset.bankPage === 'suspense') window.loadBankSuspenseRegister((page - 1) * suspenseLimit);
            if (pageButton.dataset.bankPage === 'claims') window.loadBankClaimsRegister((page - 1) * claimLimit);
            return;
        }

        const registerView = e.target.closest('[data-bank-register-view]');
        if (registerView) {
            setBankRegisterView(registerView.dataset.bankRegisterView || 'batches');
            return;
        }

        const rejectClaim = e.target.closest('.btn-reject-bank-claim');
        if (rejectClaim) {
            document.getElementById('rejectBankClaimId').value=rejectClaim.dataset.claimId||'';
            document.getElementById('rejectBankClaimSummary').textContent=`Claim ${rejectClaim.dataset.reference||'—'} will be rejected; no invoice payment will be created.`;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectBankClaimModal')).show();
            return;
        }
        const reversePayment = e.target.closest('.btn-reverse-unverified-payment');
        if (reversePayment) {
            document.getElementById('reverseUnverifiedPaymentId').value=reversePayment.dataset.paymentId||'';
            document.getElementById('reverseUnverifiedPaymentSummary').textContent=`Payment #${reversePayment.dataset.paymentId||'—'} (${reversePayment.dataset.reference||'no reference'}) will be voided and its invoice reopened.`;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('reverseUnverifiedPaymentModal')).show();
            return;
        }
        const quickBtn = e.target.closest('.bank-quick-filter-btn');
        if (quickBtn) {
            document.querySelectorAll('.bank-quick-filter-btn').forEach(b => b.classList.remove('active'));
            quickBtn.classList.add('active');
            currentBatchStatusFilter = quickBtn.getAttribute('data-filter') || '';
            window.loadScrollBatches(0);
            return;
        }

        if (e.target.closest('.btn-review-batch')) {
            const btn = e.target.closest('.btn-review-batch');
            const batchId = btn.getAttribute('data-batch-id');
            if (batchId) window.openBatchReview(batchId);
            return;
        }

        const closeDailyBatch = e.target.closest('.btn-close-daily-batch');
        if (closeDailyBatch) {
            const batchId = closeDailyBatch.dataset.batchId || '';
            safeConfirm('Close daily batch?', 'Verified rows must be posted first. Exceptions can remain in Suspense and be resolved later.', () => {
                closeDailyBatch.disabled = true;
                const fd = new FormData();
                fd.append('action', 'close_manual_daily_batch');
                fd.append('batch_id', batchId);
                fd.append('csrf_token', window.currentCsrfToken || '');
                fetch(actionUrl(), { method: 'POST', body: fd }).then(parseFeeResponse).then(res => {
                    if (res.status !== 'success') throw new Error(res.message || 'Unable to close the daily batch.');
                    window.showToast?.(res.message, 'success');
                    window.loadScrollBatches();
                }).catch(err => window.showToast?.(err.message, 'danger')).finally(() => { closeDailyBatch.disabled = false; });
            });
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

        if (e.target.closest('#approveStatement')) {
            const batchId = activeBatchId;
            safeConfirm('Approve statement #' + batchId, 'Confirm you reviewed the matches and exceptions. A different staff member must post payments.',
                () => statementAction(batchId, 'approve_bank_statement'));
            return;
        }
        const returnBtn = e.target.closest('.btn-return-statement');
        if (returnBtn) {
            const batchId = activeBatchId;
            const row_id = returnBtn.dataset.rowId;
            const input = returnBtn.closest('details').querySelector('textarea');
            const reason = input.value.trim();
            if (!input.reportValidity()) return;
            safeConfirm('Reverse payment', 'Confirm the bank returned the funds. This will reverse the payment and adjust the invoice balance.',
                () => statementAction(batchId, 'reverse_bank_statement_row', {row_id, reason}));
            return;
        }
        const singlePostBtn = e.target.closest('.btn-post-single-row');
        if (singlePostBtn) {
            const rowId = singlePostBtn.getAttribute('data-row-id');
            if (rowId) window.postBatchMatchedRows([rowId]);
            return;
        }

        const suspenseBtn = e.target.closest('.btn-resolve-suspense');
        if (suspenseBtn) {
            const modal = document.getElementById('resolveBankSuspenseModal');
            if (!modal || typeof bootstrap === 'undefined') return;
            document.getElementById('resolveBankSuspenseId').value = suspenseBtn.dataset.suspenseId || '';
            document.getElementById('resolveBankSuspenseTarget').value = suspenseBtn.dataset.reference || '';
            const resolutionType = document.getElementById('resolveBankSuspenseType');
            const recommendedOption = resolutionType.querySelector(`option[value="${suspenseBtn.dataset.recommendedResolution || ''}"]`);
            resolutionType.value = recommendedOption?.value || resolutionType.querySelector('option')?.value || '';
            updateSuspenseResolutionFields();
            document.getElementById('resolveBankSuspenseSummary').textContent = `Bank reference ${suspenseBtn.dataset.reference || '—'} · Amount ${window.INST_CURRENCY_SYMBOL || 'PKR'} ${Number(suspenseBtn.dataset.amount || 0).toLocaleString()} · Original date ${suspenseBtn.dataset.date || '—'}`;
            const resolveModal = bootstrap.Modal.getOrCreateInstance(modal);
            const batchModal = document.getElementById('batchReviewContainer');
            resumeBatchAfterResolve = Boolean(batchModal?.classList.contains('show'));
            if (resumeBatchAfterResolve) {
                batchModal.addEventListener('hidden.bs.modal', () => resolveModal.show(), { once: true });
                bootstrap.Modal.getOrCreateInstance(batchModal).hide();
            } else {
                resolveModal.show();
            }
            return;
        }

        const applyCreditBtn = e.target.closest('.btn-apply-bank-credit');
        if (applyCreditBtn) {
            const creditId = applyCreditBtn.dataset.creditId || '';
            const modal = document.getElementById('applyBankCreditModal');
            const invoiceSelect = document.getElementById('applyBankCreditInvoice');
            const amountInput = document.getElementById('applyBankCreditAmount');
            if (!creditId || !modal || !invoiceSelect || !amountInput || typeof bootstrap === 'undefined') return;
            document.getElementById('applyBankCreditId').value = creditId;
            document.getElementById('applyBankCreditSummary').textContent = 'Loading credit and outstanding invoices…';
            invoiceSelect.innerHTML = '<option value="">Loading…</option>';
            amountInput.value = '';
            bootstrap.Modal.getOrCreateInstance(modal).show();
            const fd = new FormData();
            fd.append('action', 'get_bank_credit_options');
            fd.append('student_credit_id', creditId);
            fd.append('csrf_token', window.currentCsrfToken || '');
            fetch(actionUrl(), { method: 'POST', body: fd }).then(parseFeeResponse).then(res => {
                if (res.status !== 'success') throw new Error(res.message || 'Unable to load student credit.');
                const credit = res.credit || {};
                const invoices = res.invoices || [];
                document.getElementById('applyBankCreditSummary').textContent = `${credit.student_name || 'Student'} · ${credit.roll_no || ''} · Available ${window.INST_CURRENCY_SYMBOL || 'PKR'} ${Number(credit.available_amount || 0).toLocaleString(undefined,{minimumFractionDigits:2})}`;
                invoiceSelect.innerHTML = invoices.length
                    ? '<option value="">Select an invoice</option>' + invoices.map(invoice => `<option value="${escapeHtml(invoice.id)}" data-outstanding="${escapeHtml(invoice.outstanding)}">${escapeHtml(invoice.consumer_number || ('#' + invoice.id))} — ${escapeHtml(invoice.title || 'Fee invoice')} — ${escapeHtml(window.INST_CURRENCY_SYMBOL || 'PKR')} ${Number(invoice.outstanding || 0).toLocaleString(undefined,{minimumFractionDigits:2})}</option>`).join('')
                    : '<option value="">No outstanding invoice is available</option>';
                amountInput.max = String(Number(credit.available_amount || 0));
                amountInput.dataset.creditAvailable = amountInput.max;
            }).catch(err => {
                document.getElementById('applyBankCreditSummary').textContent = err.message;
                invoiceSelect.innerHTML = '<option value="">Unavailable</option>';
            });
            return;
        }

        if (e.target.closest('#btnRefreshScrollBatches')) {
            window.loadScrollBatches();
            window.loadBankSuspenseRegister();
            window.loadBankClaimsRegister();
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

    function updateSuspenseResolutionFields() {
        const type = document.getElementById('resolveBankSuspenseType')?.value || '';
        const targetFields = document.getElementById('resolveBankSuspenseTargetFields');
        const externalFields = document.getElementById('resolveBankSuspenseExternalFields');
        const externalNotice = document.getElementById('resolveBankSuspenseExternalNotice');
        const target = document.getElementById('resolveBankSuspenseTarget');
        const ledger = document.querySelector('#resolveBankSuspenseLedgerField input');
        const existingField = document.getElementById('resolveBankSuspenseExistingPaymentField');
        const existingSelect = document.getElementById('resolveBankSuspenseExistingPayment');
        const isExternal = type === 'refund' || type === 'rejected';
        const isExisting = type === 'existing_payment';
        if (targetFields) targetFields.hidden = isExternal || isExisting;
        if (existingField) existingField.hidden = !isExisting;
        if (externalFields) externalFields.hidden = !isExternal;
        if (externalNotice) externalNotice.hidden = type !== 'refund';
        if (target) target.required = !isExternal && !isExisting;
        if (existingSelect) existingSelect.required = isExisting;
        if (ledger) {
            ledger.required = type === 'invoice' || type === 'split';
            document.getElementById('resolveBankSuspenseLedgerField').hidden = type !== 'invoice' && type !== 'split';
        }
        if (externalFields) externalFields.querySelectorAll('input').forEach(input => { input.required = isExternal; });
        if (isExisting) loadExistingPaymentOptions();
    }

    function loadExistingPaymentOptions() {
        const suspenseId = document.getElementById('resolveBankSuspenseId')?.value || '';
        const select = document.getElementById('resolveBankSuspenseExistingPayment');
        if (!suspenseId || !select) return;
        select.innerHTML = '<option value="">Loading matching payments…</option>';
        const fd = new FormData();
        fd.append('action', 'get_bank_suspense_payment_options');
        fd.append('suspense_id', suspenseId);
        fd.append('csrf_token', window.currentCsrfToken || '');
        fetch(actionUrl(), { method: 'POST', body: fd }).then(parseFeeResponse).then(res => {
            if (res.status !== 'success') throw new Error(res.message || 'Unable to load existing payments.');
            const payments = res.payments || [];
            select.innerHTML = payments.length
                ? '<option value="">Select an existing payment</option>' + payments.map(payment => `<option value="${escapeHtml(payment.id)}">Payment #${escapeHtml(payment.id)} · ${escapeHtml(payment.payment_date)} · ${escapeHtml(window.INST_CURRENCY_SYMBOL || 'PKR')} ${Number(payment.amount || 0).toLocaleString(undefined,{minimumFractionDigits:2})} · ${escapeHtml(payment.transaction_ref || payment.external_reference || payment.payment_method || '')}</option>`).join('')
                : '<option value="">No exact unlinked payment found</option>';
        }).catch(err => {
            select.innerHTML = `<option value="">${escapeHtml(err.message)}</option>`;
        });
    }

    document.addEventListener('change', function(e) {
        if (e.target.matches('#resolveBankSuspenseType')) updateSuspenseResolutionFields();
        if (e.target.matches('#bankSuspenseStatusFilter')) window.loadBankSuspenseRegister(0);
        if (e.target.matches('#bankBatchPageSize')) {
            batchLimit = Math.max(1, Number(e.target.value) || 12);
            window.loadScrollBatches(0);
        }
        if (e.target.matches('#bankSuspensePageSize')) {
            suspenseLimit = Math.max(1, Number(e.target.value) || 12);
            window.loadBankSuspenseRegister(0);
        }
        if (e.target.matches('#applyBankCreditInvoice')) {
            const option = e.target.selectedOptions[0];
            const amount = document.getElementById('applyBankCreditAmount');
            if (amount && option?.dataset.outstanding) {
                amount.max = String(Math.min(Number(amount.dataset.creditAvailable || 0), Number(option.dataset.outstanding || 0)));
                amount.value = amount.max;
            }
        }
    });

    document.addEventListener('hidden.bs.modal', function(e) {
        if (e.target?.id !== 'resolveBankSuspenseModal' || !resumeBatchAfterResolve) return;
        resumeBatchAfterResolve = false;
        if (activeBatchId) window.openBatchReview(activeBatchId);
    });

    document.addEventListener('submit', function(e) {
        const stagedForm = e.target.closest('.bank-stage-form');
        if (stagedForm) {
            e.preventDefault();
            submitStagedTransactions(stagedForm);
            return;
        }
        const suspenseForm = e.target.closest('#resolveBankSuspenseForm');
        if (suspenseForm) {
            e.preventDefault();
            const btn = suspenseForm.querySelector('button[type="submit"]');
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Applying...';
            const fd = new FormData(suspenseForm);
            fd.set('csrf_token', window.currentCsrfToken || '');
            fetch(actionUrl(), { method: 'POST', body: fd }).then(parseFeeResponse).then(res => {
                if (res.status !== 'success') throw new Error(res.message || 'Suspense could not be resolved.');
                if (typeof window.showToast === 'function') window.showToast(res.message, 'success');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('resolveBankSuspenseModal')).hide();
                window.loadScrollBatches();
                window.loadBankSuspenseRegister();
            }).catch(err => {
                if (typeof window.showToast === 'function') window.showToast(err.message, 'danger');
            }).finally(() => { btn.disabled = false; btn.innerHTML = original; });
            return;
        }
        const creditForm = e.target.closest('#applyBankCreditForm');
        if (creditForm) {
            e.preventDefault();
            const btn = creditForm.querySelector('button[type="submit"]');
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Applying…';
            const fd = new FormData(creditForm);
            fd.set('csrf_token', window.currentCsrfToken || '');
            fetch(actionUrl(), { method: 'POST', body: fd }).then(parseFeeResponse).then(res => {
                if (res.status !== 'success') throw new Error(res.message || 'Credit could not be applied.');
                window.showToast?.(res.message, 'success');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('applyBankCreditModal')).hide();
                window.loadBankSuspenseRegister();
                window.loadScrollBatches();
            }).catch(err => window.showToast?.(err.message, 'danger'))
                .finally(() => { btn.disabled = false; btn.innerHTML = original; });
            return;
        }
        const claimForm = e.target.closest('#rejectBankClaimForm');
        if (claimForm) {
            e.preventDefault();
            if (!claimForm.reportValidity()) return;
            const btn=claimForm.querySelector('button[type="submit"]'); if(btn) btn.disabled=true;
            const fd=new FormData(claimForm); fd.set('csrf_token',window.currentCsrfToken||'');
            fetch(actionUrl(),{method:'POST',body:fd}).then(parseFeeResponse).then(res=>{ if(res.status!=='success') throw new Error(res.message||'Claim could not be rejected.'); bootstrap.Modal.getInstance(document.getElementById('rejectBankClaimModal'))?.hide(); window.loadBankClaimsRegister(); window.showToast?.(res.message,'success'); }).catch(err=>window.showToast?.(err.message,'danger')).finally(()=>{if(btn)btn.disabled=false;});
            return;
        }
        const reversalForm = e.target.closest('#reverseUnverifiedPaymentForm');
        if (reversalForm) {
            e.preventDefault(); if(!reversalForm.reportValidity()) return;
            const btn=reversalForm.querySelector('button[type="submit"]'); if(btn)btn.disabled=true;
            const fd=new FormData(reversalForm);fd.set('csrf_token',window.currentCsrfToken||'');
            fetch(actionUrl(),{method:'POST',body:fd}).then(parseFeeResponse).then(res=>{if(res.status!=='success')throw new Error(res.message||'Payment could not be reversed.');bootstrap.Modal.getInstance(document.getElementById('reverseUnverifiedPaymentModal'))?.hide();window.loadBankClaimsRegister();window.loadScrollBatches();window.showToast?.(res.message,'success');}).catch(err=>window.showToast?.(err.message,'danger')).finally(()=>{if(btn)btn.disabled=false;});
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

    document.addEventListener('change', function(e) {
        if (e.target.matches('#bankClaimsStatusFilter')) window.loadBankClaimsRegister(0);
        if (e.target.matches('#bankClaimsPageSize')) { claimLimit=Number(e.target.value)||12; window.loadBankClaimsRegister(0); }
    });

    // Auto-load if tab is shown or currently active
    document.addEventListener('shown.bs.tab', function(e) {
        if (e.target?.matches('button[data-bs-target="#bank_scroll"]')) {
            window.loadScrollBatches();
            window.loadBankSuspenseRegister();
            window.loadBankClaimsRegister();
        }
    });

    if (document.querySelector('#bank_scroll.active, #bank_scroll.show')) {
        window.loadScrollBatches();
        window.loadBankSuspenseRegister();
        window.loadBankClaimsRegister();
    }
})();
