/**
 * ScholarAIMS Library Physical Stock Audit Client Handler (Milestone 5)
 */

(function() {
    function getEndpoint(file) {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl(file);
        }
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl(file);
        }
        return file;
    }

    function notify(message, type = 'danger') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function getAuditCsrf() {
        return $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';
    }

    // 1. Create Audit Session Form
    $(document).off('submit', '#newAuditSessionForm').on('submit', '#newAuditSessionForm', function(e) {
        e.preventDefault();
        const btn = $('#btnCreateSessionSubmit');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Initializing...');

        $.post(getEndpoint('library_audit.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success && resp.session_id) {
                const modalEl = document.getElementById('newAuditSessionModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                const targetUrl = `library_audit.php?session_id=${resp.session_id}`;
                if (typeof loadModule === 'function') loadModule(targetUrl);
                else window.location.href = targetUrl;
            } else {
                notify(resp.message || 'Failed to create session.', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 2. Scan Input Stream in Workbench
    function submitAuditScan() {
        const input = $('#auditScanBarcodeInput');
        const code = input.val().trim();
        const sessionId = $('#auditWorkbenchContainer').data('session-id');
        const condition = $('#auditScanConditionSelect').val() || 'good';

        if (!code || !sessionId) return;

        input.prop('disabled', true);
        $.post(getEndpoint('library_audit.php'), {
            action: 'scan_item',
            session_id: sessionId,
            code: code,
            condition: condition,
            csrf_token: getAuditCsrf()
        }, function(resp) {
            input.prop('disabled', false).focus();
            if (resp && resp.success) {
                input.val('');
                $('#auditLastScanFeedbackText').text(resp.message);
                $('#auditLastScanFeedback').removeClass('d-none').css('display', 'flex');
                notify(resp.message, 'success');
                refreshAuditWorkbench(sessionId);
                setTimeout(function() {
                    $('#auditLastScanFeedback').fadeOut(300, function() {
                        $(this).addClass('d-none').css('display', '');
                    });
                }, 4000);
            } else {
                input.select();
                notify((resp && resp.message) ? resp.message : 'Scan rejected.', 'danger');
            }
        }, 'json').fail(function(xhr) {
            input.prop('disabled', false).select();
            const errMsg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Server connection failed during scan.';
            notify(errMsg, 'danger');
        });
    }

    $(document).off('keydown', '#auditScanBarcodeInput').on('keydown', '#auditScanBarcodeInput', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            submitAuditScan();
        }
    });

    $(document).off('click', '#btnSubmitAuditScan').on('click', '#btnSubmitAuditScan', function(e) {
        e.preventDefault();
        submitAuditScan();
    });

    // 3. Tab Filter Switching
    $(document).off('click', '#auditFilterPills [data-filter]').on('click', '#auditFilterPills [data-filter]', function(e) {
        e.preventDefault();
        const workbench = document.getElementById('auditWorkbenchContainer');
        if (workbench.dataset.initialFilter !== 'all') {
            const target = 'library_audit.php?session_id=' + workbench.dataset.sessionId + '&filter=' + $(this).data('filter');
            if (typeof loadModule === 'function') loadModule(target);
            else window.location.href = target;
            return;
        }
        $('#auditFilterPills [data-filter]').removeClass('active');
        $(this).addClass('active');
        const filter = $(this).data('filter');
        applyClientRowFilters(filter);
    });

    function applyClientRowFilters(filter) {
        const rows = $('#auditItemsTableBody .audit-item-row');
        const matches = rows.filter(function() {
            return filter === 'all' || this.dataset.status === filter;
        });
        rows.hide();
        matches.show();
        $('#auditNoMatches').toggleClass('d-none', matches.length > 0);
    }

    let refreshId = 0;
    // 4. Workbench Dynamic Refresh
    function refreshAuditWorkbench(sessionId) {
        const workbench = document.getElementById('auditWorkbenchContainer');
        if (!workbench || Number(workbench.dataset.sessionId) !== Number(sessionId)) return;
        const requestId = ++refreshId;
        $.post(getEndpoint('library_audit.php'), {
            action: 'get_session_details',
            session_id: sessionId,
            filter: 'all',
            csrf_token: getAuditCsrf()
        }, function(resp) {
            if (!workbench.isConnected || requestId !== refreshId) return;
            if (resp.success && resp.session) {
                const s = resp.session;
                $('#kpiExpTitles').text(s.total_expected_books);
                $('#kpiScannedCopies').text(s.total_scanned_copies);
                $('#kpiMatchedTitles').text(s.total_matched_titles);
                $('#kpiMissingTitles').text(s.total_missing_titles);
                $('#kpiDiscrepancies').text(s.total_discrepancies);
                $('#tabMatchedCount').text(s.total_matched_titles);
                $('#tabMissingCount').text(s.total_missing_titles);

                const pct = resp.progress_pct || 0;
                $('#auditProgressBar').css('width', `${pct}%`);
                $('#auditProgressText').text(`${pct}% Verified (${s.total_matched_titles} / ${s.total_expected_books} Titles Matched)`);

                // Re-render items table
                if (Array.isArray(resp.items)) {
                    const choices = new Map(Array.from(workbench.querySelectorAll('.js-recon-action-select'),
                        select => [select.dataset.itemId, select.value]));
                    let rowsHtml = '';
                    let rowNum = 1;
                    resp.items.forEach(it => {
                        let statusBadge = 'bg-light text-dark';
                        if (it.item_status === 'matched') statusBadge = 'bg-success-subtle text-success border border-success-subtle';
                        else if (it.item_status === 'missing') statusBadge = 'bg-danger-subtle text-danger border border-danger-subtle';
                        else if (it.item_status === 'surplus') statusBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                        else if (it.item_status === 'unexpected') statusBadge = 'bg-info-subtle text-info border border-info-subtle';
                        else if (it.item_status === 'damaged') statusBadge = 'bg-dark-subtle text-dark border';

                        const diff = parseInt(it.discrepancy_qty, 10) || 0;
                        const diffText = (diff > 0) ? `+${diff}` : `${diff}`;
                        const diffClass = (diff > 0) ? 'text-warning-emphasis fw-bold' : (diff < 0 ? 'text-danger fw-bold' : 'text-success fw-bold');

                        rowsHtml += `
                            <tr class="audit-item-row" data-item-id="${it.id}" data-status="${escapeHtml(it.item_status)}">
                                <td data-label="No." class="text-muted small">${rowNum++}</td>
                                <td data-label=""><strong class="text-dark d-block">${escapeHtml(it.scanned_title || 'Unknown Title')}</strong></td>
                                <td data-label="ISBN"><span class="badge-rack font-monospace">${escapeHtml(it.scanned_isbn)}</span></td>
                                <td data-label="Expected" class="text-center fw-bold text-dark">${it.expected_qty}</td>
                                <td data-label="Scanned" class="text-center fw-bold text-primary">${it.scanned_qty}</td>
                                <td data-label="Difference" class="text-center ${diffClass}">${diffText}</td>
                                <td data-label="Status"><span class="badge ${statusBadge} px-2 py-1 text-uppercase">${escapeHtml(it.item_status)}</span></td>
                                <td data-label="Reconciliation">
                                    <select class="form-select form-select-sm js-recon-action-select" data-item-id="${it.id}" style="min-width: 170px;">
                                        <option value="accept_scan" ${it.reconciliation_status === 'reconciled' || it.reconciliation_status === 'pending' ? 'selected' : ''}>
                                            ${(it.expected_qty == 0 && resp.is_scoped_audit) ? 'Acknowledge Exception (' + it.scanned_qty + ')' : 'Accept Scanned (' + it.scanned_qty + ')'}
                                        </option>
                                        <option value="ignore" ${it.reconciliation_status === 'ignored' ? 'selected' : ''}>
                                            ${(it.expected_qty == 0 && resp.is_scoped_audit) ? 'Ignore Exception' : 'Keep Catalog Expected (' + it.expected_qty + ')'}
                                        </option>
                                    </select>
                                </td>
                            </tr>
                        `;
                    });
                    const body = $('#auditItemsTableBody');
                    body.find('.audit-item-row').remove();
                    body.append(rowsHtml);
                    workbench.querySelectorAll('.js-recon-action-select').forEach(select => {
                        if (choices.has(select.dataset.itemId)) select.value = choices.get(select.dataset.itemId);
                    });
                    workbench.dataset.initialFilter = 'all';
                    const activeFilter = $('#auditFilterPills [data-filter].active').data('filter') || 'all';
                    applyClientRowFilters(activeFilter);
                }
            }
        }, 'json');
    }

    // 5. Reconcile Session Form Submit
    $(document).off('submit', '#reconcileAuditForm').on('submit', '#reconcileAuditForm', function(e) {
        e.preventDefault();
        const sessionId = $('#auditWorkbenchContainer').data('session-id');
        const reason = $('#reconcileReasonInput').val().trim();
        const btn = $('#btnConfirmReconcile');
        const orig = btn.html();

        const actions = {};
        $('.js-recon-action-select').each(function() {
            const id = $(this).data('item-id');
            const action = $(this).val();
            if (id) actions[id] = action;
        });

        function doReconcile() {
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1.5"></i> Reconciling...');

            $.post(getEndpoint('library_audit.php'), {
                action: 'reconcile_session',
                session_id: sessionId,
                reason: reason,
                actions_json: JSON.stringify(actions),
                csrf_token: getAuditCsrf()
            }, function(resp) {
                btn.prop('disabled', false).html(orig);
                if (resp.success) {
                    const modalEl = document.getElementById('reconcileModal');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    notify(resp.message, 'success');
                    const targetUrl = 'library_audit.php';
                    if (typeof loadModule === 'function') loadModule(targetUrl);
                    else window.location.href = targetUrl;
                } else {
                    notify(resp.message || 'Reconciliation failed.', 'danger');
                }
            }, 'json').fail(function() {
                btn.prop('disabled', false).html(orig);
                notify('Server connection failed during reconciliation.', 'danger');
            });
        }

        if (typeof smartConfirm === 'function') {
            smartConfirm('Finalize stock audit?', 'Apply all inventory adjustments to the catalog?', doReconcile);
        } else {
            doReconcile();
        }
    });

    $(document).off('submit', '#cancelAuditForm').on('submit', '#cancelAuditForm', function(e) {
        e.preventDefault();
        const sessionId = $('#auditWorkbenchContainer').data('session-id');
        const reason = $('#cancelAuditReason').val().trim();
        if (!reason) {
            notify('A cancellation reason is required.', 'danger');
            return;
        }
        const btn = $('#btnConfirmCancelAudit');
        const original = btn.html();
        const submitCancellation = function() {
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Cancelling...');
            $.post(getEndpoint('library_audit.php'), {
                action: 'cancel_session',
                session_id: sessionId,
                reason: reason,
                csrf_token: getAuditCsrf()
            }, function(resp) {
                btn.prop('disabled', false).html(original);
                if (!resp.success) {
                    notify(resp.message || 'Audit cancellation failed.', 'danger');
                    return;
                }
                const modal = bootstrap.Modal.getInstance(document.getElementById('cancelAuditModal'));
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_audit.php');
                else window.location.href = 'library_audit.php';
            }, 'json').fail(function(xhr) {
                btn.prop('disabled', false).html(original);
                notify((xhr.responseJSON && xhr.responseJSON.message) || 'Server connection failed during cancellation.', 'danger');
            });
        };
        if (typeof smartConfirm === 'function') {
            smartConfirm('Cancel stock audit?', 'Cancel this stock audit without changing inventory?', submitCancellation);
        } else {
            submitCancellation();
        }
    });

    // 6. SPA Pagination and Navigation for Audit Sessions
    $(document).off('click', '.audit-sessions-card .admissions-pagination-prev, .audit-sessions-card .admissions-pagination-next').on('click', '.audit-sessions-card .admissions-pagination-prev, .audit-sessions-card .admissions-pagination-next', function(e) {
        const href = $(this).attr('href');
        if (href && typeof loadModule === 'function') {
            e.preventDefault();
            loadModule(href);
        }
    });

    // Auto-focus barcode input on workbench load
    if ($('#auditScanBarcodeInput').length) {
        $('#auditScanBarcodeInput').focus();
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
})();
