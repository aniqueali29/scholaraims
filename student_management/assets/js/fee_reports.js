/**
 * fee_reports.js
 * Fee Reports & Analytics module JavaScript controller.
 * Preserves the public window.* contracts used by the SPA loader.
 *
 * Public API (must not be renamed):
 *   window.setFilter(type)
 *   window.applyReportFilter(e)
 *   window.initFeeReportsTable()
 *   window.feeReportsDelegatedEventsBound  (deduplication guard)
 *   window._dtReportsLoading               (lazy-CDN lock)
 */

(function() {
    'use strict';

    const feeReportFilters = ['this_week', 'this_month', 'this_year', 'custom'];

    window.setFilter = function(type) {
        type = feeReportFilters.includes(type) ? type : 'this_month';
        const filterInput = document.getElementById('filterType');
        if (filterInput) filterInput.value = type;
        
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        // Find the clicked button safely
        const clickedBtn = document.querySelector('[data-fee-reports-filter="' + type.replace(/"/g, '') + '"]');
        if (clickedBtn) clickedBtn.classList.add('active');

        const customRange = document.getElementById('customDateRange');
        if (type === 'custom') {
            if (customRange) customRange.classList.remove('d-none');
        } else {
            if (customRange) customRange.classList.add('d-none');
            window.applyReportFilter(new Event('submit'));
        }
    };

    function addChallanMonth(form) {
        const picker = form.querySelector('#challanMonthPicker');
        if (!picker || !picker.value) return true;
        const selected = form.querySelector('[data-challan-selected-months]');
        const month = picker.value;
        if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(month)) return false;
        if (selected.querySelector('[data-challan-month="' + month + '"]')) return true;
        if (selected.querySelectorAll('[data-challan-month]').length >= 3) {
            if (typeof window.showToast === 'function') window.showToast('Choose up to three months.', 'warning');
            picker.value = selected.lastElementChild?.dataset.challanMonth || '';
            return false;
        }
        const chip = document.createElement('span');
        chip.className = 'badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center';
        chip.dataset.challanMonth = month;
        chip.append(document.createTextNode(new Date(month + '-01T12:00:00').toLocaleString(undefined, { month: 'long', year: 'numeric' })));
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'challan_months[]';
        hidden.value = month;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn p-0 ms-2 text-primary border-0';
        remove.dataset.removeChallanMonth = '';
        remove.setAttribute('aria-label', 'Remove ' + month);
        remove.textContent = '×';
        chip.append(hidden, remove);
        selected.append(chip);
        return true;
    }

    if (!window.feeReportsDelegatedEventsBound) {
        window.feeReportsDelegatedEventsBound = true;
        document.addEventListener('click', function(event) {
            const removeMonthButton = event.target.closest('[data-remove-challan-month]');
            if (removeMonthButton) {
                const chip = removeMonthButton.closest('[data-challan-month]');
                const picker = chip.closest('form').querySelector('#challanMonthPicker');
                const wasDisplayed = picker.value === chip.dataset.challanMonth;
                const selected = chip.parentElement;
                chip.remove();
                if (wasDisplayed) picker.value = selected.lastElementChild?.dataset.challanMonth || '';
                return;
            }

            const filterButton = event.target.closest('[data-fee-reports-filter]');
            if (filterButton) {
                event.preventDefault();
                window.setFilter(filterButton.dataset.feeReportsFilter);
                return;
            }

            const emptyFilterButton = event.target.closest('[data-empty-filter]');
            if (emptyFilterButton) {
                event.preventDefault();
                window.setFilter(emptyFilterButton.dataset.emptyFilter);
                return;
            }

            const actionButton = event.target.closest('[data-fee-reports-action]');
            if (actionButton) {
                event.preventDefault();
                if (actionButton.dataset.feeReportsAction === 'export-pdf') {
                    window.openFeeReportPreview('pdf', 'fee_reports');
                } else if (actionButton.dataset.feeReportsAction === 'export-csv') {
                    window.openFeeReportPreview('csv', 'fee_reports');
                }
                return;
            }

            const feeHeadsExportBtn = event.target.closest('[data-fee-heads-export]');
            if (feeHeadsExportBtn) {
                event.preventDefault();
                const docType = feeHeadsExportBtn.dataset.feeHeadsExport;
                window.openFeeReportPreview(docType, 'fee_heads');
                return;
            }

            const ledgerExportBtn = event.target.closest('[data-ledger-export]');
            if (ledgerExportBtn) {
                event.preventDefault();
                const source = ledgerExportBtn.dataset.ledgerExport;
                const docType = ledgerExportBtn.dataset.docType || 'csv';
                window.openFeeReportPreview(docType, source);
                return;
            }

            const rollupExportBtn = event.target.closest('[data-rollup-export]');
            if (rollupExportBtn) {
                event.preventDefault();
                const docType = rollupExportBtn.dataset.rollupExport || 'csv';
                window.openFeeReportPreview(docType, 'finance_rollup');
                return;
            }

            // Legacy tab navigation remains supported for old bookmarked markup.
            const lazyReportTab = event.target.closest('#tab-daily-cash-btn, #tab-challans-btn, #tab-installments-btn, #tab-clearance-btn, #tab-other-fees-btn, #tab-concessions-btn');
            if (lazyReportTab && lazyReportTab.getAttribute('data-loaded') === 'false') {
                event.preventDefault();
                event.stopPropagation();
                const targetUrl = lazyReportTab.getAttribute('href');
                if (targetUrl) {
                    if (typeof loadModule === 'function') {
                        loadModule(targetUrl);
                    } else {
                        window.location.href = targetUrl;
                    }
                }
                return;
            }

            const reportResetBtn = event.target.closest('[data-fee-report-reset], #dailyCashResetBtn, #challanRegisterResetBtn, #installmentBalanceResetBtn, #admitCardClearanceResetBtn, #otherFeeResetBtn, #concessionResetBtn');
            if (reportResetBtn) {
                event.preventDefault();
                const targetUrl = reportResetBtn.getAttribute('href');
                if (typeof loadModule === 'function') {
                    loadModule(targetUrl);
                } else {
                    window.location.href = targetUrl;
                }
                return;
            }
        });

        function filterFeeHeads(filterType, filterLabel) {
            filterType = filterType || 'all';
            var buttons = document.querySelectorAll('.fee-head-filter-btn');
            buttons.forEach(function(b) {
                var bType = b.dataset.filterType || b.dataset.filter || 'all';
                if (bType === filterType) {
                    b.classList.add('active', 'btn-primary', 'text-white');
                    b.classList.remove('btn-white', 'text-dark');
                } else {
                    b.classList.remove('active', 'btn-primary', 'text-white');
                    b.classList.add('btn-white', 'text-dark');
                }
            });

            var rows = document.querySelectorAll('#feeHeadsTable tbody tr[data-category-type]');
            var visibleCount = 0;
            rows.forEach(function(row) {
                if (filterType === 'all' || row.dataset.categoryType === filterType) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            var emptyCard = document.getElementById('feeHeadsFilterEmptyCard');
            var tableEl = document.getElementById('feeHeadsTable');
            var tableWrap = tableEl ? tableEl.closest('.table-responsive') : null;
            if (emptyCard) {
                if (visibleCount === 0 && rows.length > 0) {
                    var catNameEl = document.getElementById('feeHeadsEmptyCategoryName');
                    if (catNameEl) catNameEl.textContent = filterLabel || filterType;
                    emptyCard.style.display = '';
                    if (tableWrap) tableWrap.style.display = 'none';
                } else {
                    emptyCard.style.display = 'none';
                    if (tableWrap) tableWrap.style.display = '';
                }
            }

            var countEl = document.getElementById('feeHeadsShowingText');
            if (countEl) {
                countEl.textContent = 'Showing ' + visibleCount + ' fee head' + (visibleCount === 1 ? '' : 's');
            }
        }
        window.filterFeeHeads = filterFeeHeads;

        // Classification filter pill handling for Fee Heads & Categories
        document.addEventListener('click', function(event) {
            const headFilterBtn = event.target.closest('.fee-head-filter-btn');
            if (headFilterBtn) {
                event.preventDefault();
                const filterType = headFilterBtn.dataset.filterType || headFilterBtn.dataset.filter || 'all';
                const filterLabel = headFilterBtn.innerText.replace(/[0-9]/g, '').trim();
                filterFeeHeads(filterType, filterLabel);
                return;
            }

            const resetFilterBtn = event.target.closest('#feeHeadsResetFilterBtn');
            if (resetFilterBtn) {
                event.preventDefault();
                filterFeeHeads('all', 'All Categories');
                return;
            }
        });

        document.addEventListener('change', function(event) {
            if (event.target.id === 'challanMonthPicker') {
                addChallanMonth(event.target.closest('form'));
                return;
            }
            const sessionSelect = event.target.closest('#feeReportsSessionSelect');
            if (sessionSelect) {
                const val = sessionSelect.value;
                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('session_id', val);
                const reportPage = document.querySelector('.fee-reports-page-wrap');
                const activeReport = reportPage ? reportPage.dataset.activeReport : '';
                if (activeReport && !currentUrl.searchParams.has('report')) {
                    currentUrl.searchParams.set('report', activeReport);
                }
                const targetUrl = 'fee_reports.php?' + currentUrl.searchParams.toString();
                if (typeof loadModule === 'function') {
                    loadModule(targetUrl);
                } else {
                    window.location.href = targetUrl;
                }
                return;
            }

            if (event.target && (event.target.id === 'reportFilterSession' || event.target.name === 'session_id')) {
                if (event.target.id === 'reportFilterSession') {
                    window.applyReportFilter(new Event('submit'));
                    return;
                }
                const parentForm = event.target.closest('form');
                if (parentForm) {
                    if (typeof parentForm.requestSubmit === 'function') {
                        parentForm.requestSubmit();
                    } else {
                        parentForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                    }
                }
                return;
            }
        });

        document.addEventListener('submit', function(event) {
            const remoteReportForm = event.target.closest('.fee-report-filter-form[data-ajax-self="1"]');
            if (remoteReportForm) {
                event.preventDefault();
                event.stopPropagation();
                if (typeof event.stopImmediatePropagation === 'function') {
                    event.stopImmediatePropagation();
                }
                if (!addChallanMonth(remoteReportForm)) return;
                const formData = new FormData(remoteReportForm);
                const params = new URLSearchParams();
                for (const [key, value] of formData.entries()) {
                    if (value !== '') {
                        if (key.endsWith('[]')) params.append(key, value);
                        else params.set(key, value);
                    }
                }
                const url = 'fee_reports.php?' + params.toString();
                if (typeof loadModule === 'function') {
                    loadModule(url);
                } else {
                    window.location.href = url;
                }
                return;
            }

            if (!event.target.closest('[data-fee-reports-submit="filter"]')) return;
            window.applyReportFilter(event);
        });
    }

    // Kept separate from the legacy report guard so SPA-loaded report markup
    // receives the follow-up behavior even when older report handlers already exist.
    if (!window.financeFollowUpEventsBound) {
        window.financeFollowUpEventsBound = true;
        document.addEventListener('click', function(event) {
            const button = event.target.closest('[data-finance-case-open]');
            if (!button) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            openFinanceFollowUp(button);
        }, true);
        document.addEventListener('submit', function(event) {
            const form = event.target.closest('#financeFollowUpForm');
            if (!form) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            saveFinanceFollowUp(form);
        }, true);
    }

    function updateStudentPositionExportCount() {
        const count = document.querySelectorAll('#studentPositionExportForm input[name="export_columns[]"]:checked').length;
        const countElement = document.getElementById('studentPositionExportCount');
        if (countElement) countElement.textContent = String(count);
        return count;
    }

    function updateStudentReceivablesExportCount() {
        const count = document.querySelectorAll('#studentReceivablesMasterExportForm input[name="master_columns[]"]:checked').length;
        const countElement = document.getElementById('studentReceivablesExportCount');
        if (countElement) countElement.textContent = String(count);
        return count;
    }

    async function downloadExcelExport(form) {
        const submitButton = form.querySelector('[data-excel-download]');
        if (!submitButton || submitButton.disabled || form.dataset.downloading === '1') return;
        const originalHtml = submitButton.innerHTML;
        form.dataset.downloading = '1';
        submitButton.disabled = true;
        submitButton.setAttribute('aria-busy', 'true');
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Preparing Excel...';
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                credentials: 'same-origin',
                headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }
            });
            if (!response.ok) throw new Error('The Excel workbook could not be prepared.');
            const contentType = response.headers.get('Content-Type') || '';
            if (!contentType.includes('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')) {
                throw new Error('The server returned an invalid Excel response. Refresh the page and try again.');
            }
            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const downloadUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = downloadUrl;
            link.download = filenameMatch ? filenameMatch[1] : 'fee-report.xlsx';
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(function() { URL.revokeObjectURL(downloadUrl); }, 1000);
            const modal = form.closest('.modal');
            if (modal && typeof bootstrap !== 'undefined') bootstrap.Modal.getOrCreateInstance(modal).hide();
            if (typeof window.showToast === 'function') window.showToast('Excel workbook downloaded.', 'success');
        } catch (error) {
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Unable to download the Excel workbook.', 'error');
        } finally {
            delete form.dataset.downloading;
            submitButton.disabled = false;
            submitButton.removeAttribute('aria-busy');
            submitButton.innerHTML = originalHtml;
        }
    }

    window.loadStudentFeePositionContent = async function() {
        const root = document.getElementById('studentFeePositionLazyRoot');
        if (!root || root.dataset.loading === '1' || root.dataset.loaded === '1') return;
        root.dataset.loading = '1';
        try {
            const response = await fetch(root.dataset.url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }
            });
            if (!response.ok) throw new Error('Unable to load the fee register.');
            const html = await response.text();
            if (!root.isConnected) return;
            root.innerHTML = html;
            root.dataset.loaded = '1';
            document.querySelectorAll('[data-student-fee-report-export]').forEach(function(button) {
                button.disabled = false;
            });
            updateStudentPositionExportCount();
            updateStudentReceivablesExportCount();
            window.initFeeReportsTable();
        } catch (error) {
            if (!root.isConnected) return;
            root.innerHTML = '<div class="alert alert-danger d-flex align-items-center justify-content-between gap-3"><span>Unable to load the fee register.</span><button type="button" class="btn btn-sm btn-outline-danger" data-fee-position-retry>Retry</button></div>';
        } finally {
            if (root.isConnected) root.dataset.loading = '0';
        }
    };

    if (!window.studentPositionExportEventsBound) {
        window.studentPositionExportEventsBound = true;
        document.addEventListener('click', function(event) {
            const retry = event.target.closest('[data-fee-position-retry]');
            if (retry) {
                event.preventDefault();
                window.loadStudentFeePositionContent();
                return;
            }
            const shortcut = event.target.closest('[data-fee-position-export]');
            if (shortcut) {
                const mode = shortcut.dataset.feePositionExport;
                document.querySelectorAll('#studentPositionExportForm input[name="export_columns[]"]').forEach(function(input) {
                    input.checked = mode === 'select-all' || (mode === 'recommended' && input.dataset.default === '1');
                });
                updateStudentPositionExportCount();
                return;
            }
            const receivablesShortcut = event.target.closest('[data-receivables-export]');
            if (!receivablesShortcut) return;
            const mode = receivablesShortcut.dataset.receivablesExport;
            document.querySelectorAll('#studentReceivablesMasterExportForm input[name="master_columns[]"]').forEach(function(input) {
                input.checked = mode === 'select-all' || (mode === 'recommended' && input.dataset.default === '1');
            });
            updateStudentReceivablesExportCount();
        });
        document.addEventListener('change', function(event) {
            if (event.target.matches('#studentPositionExportForm input[name="export_columns[]"]')) {
                updateStudentPositionExportCount();
            }
            if (event.target.matches('#studentReceivablesMasterExportForm input[name="master_columns[]"]')) {
                updateStudentReceivablesExportCount();
            }
        });
        document.addEventListener('shown.bs.modal', function(event) {
            if (event.target && event.target.id === 'studentPositionExportModal') updateStudentPositionExportCount();
            if (event.target && event.target.id === 'studentReceivablesMasterExportModal') updateStudentReceivablesExportCount();
        });
        document.addEventListener('submit', async function(event) {
            const form = event.target.closest('.student-fee-excel-export-form');
            if (!form) return;
            const selectedCount = form.id === 'studentPositionExportForm'
                ? updateStudentPositionExportCount()
                : (form.id === 'studentReceivablesMasterExportForm' ? updateStudentReceivablesExportCount() : null);
            if (selectedCount !== null && selectedCount === 0) {
                event.preventDefault();
                if (typeof window.showToast === 'function') window.showToast('Select at least one column to export.', 'warning');
                return;
            }
            if (event.submitter && event.submitter.matches('[data-report-preview]')) return;
            event.preventDefault();
            await downloadExcelExport(form);
        });
    }

    window.applyReportFilter = function(e) {
        if (e && e.preventDefault) e.preventDefault();
        const filterInput = document.getElementById('filterType');
        const rawType = filterInput ? filterInput.value : 'this_month';
        const type = feeReportFilters.includes(rawType) ? rawType : 'this_month';
        const params = new URLSearchParams({ filter: type });
        if (type === 'custom') {
            const startInput = document.getElementById('startDate');
            const endInput = document.getElementById('endDate');
            params.set('start_date', startInput ? startInput.value : '');
            params.set('end_date', endInput ? endInput.value : '');
        }
        const sessionInput = document.getElementById('reportFilterSession') || document.getElementById('feeReportsSessionSelect');
        if (sessionInput && sessionInput.value) {
            params.set('session_id', sessionInput.value);
        } else {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('session_id')) {
                params.set('session_id', urlParams.get('session_id'));
            }
        }
        const reportPage = document.querySelector('.fee-reports-page-wrap');
        const activeReport = reportPage ? reportPage.dataset.activeReport : '';
        if (activeReport) params.set('report', activeReport);
        const url = 'fee_reports.php?' + params.toString();

        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    };

    function getCsrfToken() {
        const csrfInput = document.querySelector('#reportFilterForm input[name="csrf_token"]');
        return window.currentCsrfToken || (csrfInput ? csrfInput.value : '');
    }

    function getCurrentFilters() {
        const filterInput = document.getElementById('filterType');
        const rawType = filterInput ? filterInput.value : 'this_month';
        const type = feeReportFilters.includes(rawType) ? rawType : 'this_month';
        const filters = { filter: type };

        if (type === 'custom') {
            const startInput = document.getElementById('startDate');
            const endInput = document.getElementById('endDate');
            filters.start_date = startInput ? startInput.value : '';
            filters.end_date = endInput ? endInput.value : '';
        }

        const sessionInput = document.getElementById('feeReportsSessionSelect') || document.getElementById('reportFilterSession') || document.getElementById('dailyFilterSession');
        if (sessionInput && sessionInput.value) {
            filters.session_id = sessionInput.value;
        } else {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('session_id')) {
                filters.session_id = urlParams.get('session_id');
            }
        }

        return filters;
    }

    function financeFollowUpUrl(params) {
        const base = typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '';
        return base + '/student_management/fee_reports.php?' + params.toString();
    }

    function notifyFinanceCase(message, type) {
        if (typeof window.showToast === 'function') window.showToast(message, type || 'info');
    }

    function setFinanceCaseForm(activeCase) {
        const values = activeCase || {};
        const setValue = function(id, value) {
            const element = document.getElementById(id);
            if (element) element.value = value == null ? '' : String(value);
        };
        setValue('financeCaseId', values.id || '');
        setValue('financeCaseIssueType', values.issue_type || 'payment_not_received');
        setValue('financeCaseStatus', values.status || 'open');
        setValue('financeCaseAssignee', values.assigned_to_user_id || '');
        setValue('financeCaseFollowUpDate', values.follow_up_date || '');
        setValue('financeCaseNote', values.note || '');
    }

    function renderFinanceCaseHistory(events) {
        const container = document.getElementById('financeCaseHistory');
        if (!container) return;
        container.replaceChildren();
        if (!Array.isArray(events) || !events.length) {
            const empty = document.createElement('div');
            empty.className = 'text-muted small p-3';
            empty.textContent = 'No follow-up history yet.';
            container.appendChild(empty);
            return;
        }
        events.forEach(function(event) {
            const item = document.createElement('div');
            item.className = 'finance-case-history-item';
            const meta = document.createElement('div');
            meta.className = 'finance-case-history-meta';
            const parts = [event.created_at, event.actor_name || 'System', (event.to_status || '').replaceAll('_', ' ')];
            if (event.assigned_name) parts.push('Assigned to ' + event.assigned_name);
            if (event.follow_up_date) parts.push('Follow-up ' + event.follow_up_date);
            parts.forEach(function(text) {
                const span = document.createElement('span');
                span.textContent = text;
                meta.appendChild(span);
            });
            const note = document.createElement('div');
            note.className = 'finance-case-history-note';
            note.textContent = event.note || '';
            item.append(meta, note);
            container.appendChild(item);
        });
    }

    async function loadFinanceFollowUp(studentId, sessionId) {
        const params = new URLSearchParams({ action: 'get_finance_follow_up', ajax: '1', student_id: studentId });
        if (sessionId) params.set('session_id', sessionId);
        const response = await fetch(financeFollowUpUrl(params), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const result = await response.json();
        if (!response.ok || result.status !== 'success') throw new Error(result.message || 'Unable to load finance follow-up.');
        setFinanceCaseForm(result.data.active_case);
        renderFinanceCaseHistory(result.data.events);
        return result.data;
    }

    async function openFinanceFollowUp(button) {
        const modalElement = document.getElementById('financeFollowUpModal');
        if (!modalElement || typeof bootstrap === 'undefined') return;
        const studentId = button.dataset.studentId || '';
        const sessionId = button.dataset.sessionId || '';
        const studentName = button.dataset.studentName || 'Student';
        document.getElementById('financeCaseStudentId').value = studentId;
        document.getElementById('financeCaseSessionId').value = sessionId;
        document.getElementById('financeFollowUpStudent').textContent = studentName;
        setFinanceCaseForm(null);
        renderFinanceCaseHistory([]);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
        try {
            await loadFinanceFollowUp(studentId, sessionId);
        } catch (error) {
            notifyFinanceCase(error.message, 'error');
        }
    }

    async function saveFinanceFollowUp(form) {
        const saveButton = document.getElementById('financeCaseSaveButton');
        if (saveButton) saveButton.disabled = true;
        try {
            const params = new URLSearchParams({ ajax: '1' });
            const response = await fetch(financeFollowUpUrl(params), { method: 'POST', credentials: 'same-origin', body: new FormData(form), headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') throw new Error(result.message || 'Unable to save finance follow-up.');
            notifyFinanceCase(result.message, 'success');
            const studentId = document.getElementById('financeCaseStudentId').value;
            const sessionId = document.getElementById('financeCaseSessionId').value;
            const resolved = result.data.status === 'resolved';
            document.querySelectorAll('[data-finance-case-open][data-student-id="' + CSS.escape(studentId) + '"]').forEach(function(button) {
                button.classList.toggle('has-case', !resolved);
                const label = button.querySelector('span');
                if (label) label.textContent = resolved ? 'Open case' : result.data.status_label;
            });
            await loadFinanceFollowUp(studentId, sessionId);
        } catch (error) {
            notifyFinanceCase(error.message, 'error');
        } finally {
            if (saveButton) saveButton.disabled = false;
        }
    }

    window.openFeeReportPreview = function(docType, reportSource) {
        const form = document.createElement('form');
        const fields = Object.assign({
            source: reportSource || 'fee_reports',
            doc_type: docType === 'csv' ? 'csv' : 'pdf',
            csrf_token: getCsrfToken()
        }, getCurrentFilters());

        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_fee_reports_preview';
        form.style.display = 'none';

        Object.keys(fields).forEach(function(key) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key] || '';
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();

        if (typeof window.showToast === 'function') {
            window.showToast('Opening fee report preview...', 'info');
        }
    };

    function loadExternalScript(src) {
        return new Promise(function(resolve) {
            const existing = document.querySelector('script[src="' + src + '"]');
            if (existing) {
                if (existing.dataset.loaded === 'true') {
                    resolve();
                } else {
                    existing.addEventListener('load', resolve, { once: true });
                    existing.addEventListener('error', resolve, { once: true });
                }
                return;
            }
            const script = document.createElement('script');
            const nonceEl = document.querySelector('script[nonce]');
            const nonce = nonceEl ? (nonceEl.nonce || nonceEl.getAttribute('nonce')) : '';
            if (nonce) {
                script.setAttribute('nonce', nonce);
            }
            script.src = src;
            script.onload = function() {
                script.dataset.loaded = 'true';
                resolve();
            };
            script.onerror = function() {
                script.dataset.loaded = 'error';
                resolve();
            };
            document.head.appendChild(script);
        });
    }

    window.initFeeReportsTable = function() {
        if (typeof $ !== 'undefined' && $.fn.DataTable) {
            // ScholarAIMS Rule 3: Zero native browser dialogs (suppress DataTables alert)
            if ($.fn.dataTable && $.fn.dataTable.ext) {
                $.fn.dataTable.ext.errMode = 'none';
            }

            // Only initialize DataTables if actual data rows exist (avoids TN/18 colspan error on empty state)
            if (!$.fn.DataTable.isDataTable('#reportsTable') && $('#reportsTable tbody tr.report-row').length > 0) {
                $('#reportsTable').DataTable({
                    "paging": false,
                    "ordering": false,
                    "info": false,
                    "dom": 'rt',
                    "language": {
                        "search": "",
                        "searchPlaceholder": "Search records..."
                    }
                });
            }
            if (!$.fn.DataTable.isDataTable('#defaultersTable') && $('#defaultersTable tbody tr.defaulter-row').length > 0) {
                $('#defaultersTable').DataTable({
                    "paging": false,
                    "ordering": false,
                    "info": false,
                    "dom": 'rt',
                    "language": {
                        "search": "",
                        "searchPlaceholder": "Search defaulters..."
                    }
                });
            }
            if (!$.fn.DataTable.isDataTable('#bankScrollTable') && $('#bankScrollTable tbody tr.bank-scroll-row').length > 0) {
                $('#bankScrollTable').DataTable({
                    "paging": false,
                    "ordering": false,
                    "info": false,
                    "dom": 'rt',
                    "language": {
                        "search": "",
                        "searchPlaceholder": "Search bank scroll records..."
                    }
                });
            }
            if (!$.fn.DataTable.isDataTable('#feeHeadsTable') && $('#feeHeadsTable tbody tr[data-category-type]').length > 0) {
                $('#feeHeadsTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[5, "desc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt',
                    "language": {
                        "search": "",
                        "searchPlaceholder": "Search fee heads..."
                    }
                });
            }
            if (!$.fn.DataTable.isDataTable('#dailyCashTable') && $('#dailyCashTable tbody tr.daily-cash-row').length > 0) {
                $('#dailyCashTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[1, "desc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt',
                    "language": {
                        "search": "",
                        "searchPlaceholder": "Search daily cash..."
                    }
                });
            }
            if (!$.fn.DataTable.isDataTable('#challanRegisterTable') && $('#challanRegisterTable tbody tr.challan-register-row').length > 0) {
                $('#challanRegisterTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[2, "desc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt'
                });
            }
            if (!$.fn.DataTable.isDataTable('#installmentBalanceTable') && $('#installmentBalanceTable tbody tr.installment-balance-row').length > 0) {
                $('#installmentBalanceTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[0, "asc"], [3, "asc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt'
                });
            }
            if (!$.fn.DataTable.isDataTable('#admitCardClearanceTable') && $('#admitCardClearanceTable tbody tr.admit-card-clearance-row').length > 0) {
                $('#admitCardClearanceTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[0, "asc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt'
                });
            }
            if (!$.fn.DataTable.isDataTable('#otherFeeRegisterTable') && $('#otherFeeRegisterTable tbody tr.other-fee-register-row').length > 0) {
                $('#otherFeeRegisterTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[0, "desc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt'
                });
            }
            if (!$.fn.DataTable.isDataTable('#concessionRegisterTable') && $('#concessionRegisterTable tbody tr.concession-register-row').length > 0) {
                $('#concessionRegisterTable').DataTable({
                    "paging": false,
                    "ordering": true,
                    "order": [[0, "asc"]],
                    "info": false,
                    "autoWidth": false,
                    "dom": 'rt'
                });
            }
            // Ensure columns adjust when switching between tabs & sync active tab in URL
            $('button[data-bs-toggle="pill"]').off('shown.bs.tab.feeReports').on('shown.bs.tab.feeReports', function (e) {
                if ($.fn.dataTable) {
                    $($.fn.dataTable.tables(true)).DataTable().columns.adjust();
                }
                var target = $(e.target).attr('data-bs-target');
                var tabKey = target ? target.replace('#tab-', '') : '';
                if (tabKey === 'daily-cash') tabKey = 'daily_cash';
                if (tabKey === 'other-fees') tabKey = 'other_fees';
                if (tabKey && window.history && window.history.replaceState) {
                    var currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('tab', tabKey);
                    window.history.replaceState({}, '', currentUrl.toString());
                }
            });

            // Fee Heads category classification filter button handler
            $(document).off('click.feeHeadsFilter', '.fee-head-filter-btn').on('click.feeHeadsFilter', '.fee-head-filter-btn', function(e) {
                e.preventDefault();
                var filterType = $(this).data('filter') || $(this).data('filter-type') || 'all';
                var filterLabel = $(this).text().replace(/[0-9]/g, '').trim();
                filterFeeHeads(filterType, filterLabel);
            });
        } else if (typeof $ !== 'undefined' && !$.fn.DataTable) {
            if (!window._dtReportsLoading) {
                window._dtReportsLoading = true;
                loadExternalScript('assets/vendors/datatables/jquery.dataTables.min.js')
                    .then(function() {
                        return loadExternalScript('assets/vendors/datatables/dataTables.bootstrap5.min.js');
                    })
                    .then(function() {
                        window.initFeeReportsTable();
                    });
            }
        }
    };

    if (typeof $ !== 'undefined') {
        if (document.readyState === 'loading') {
            $(document).ready(function() {
                window.initFeeReportsTable();
                window.loadStudentFeePositionContent();
            });
        } else {
            window.initFeeReportsTable();
            window.loadStudentFeePositionContent();
        }
    }
})();


