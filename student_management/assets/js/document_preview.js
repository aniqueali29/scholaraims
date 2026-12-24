/**
 * ScholarAIMS - Unified Document & Data Preview Script
 * Interactive preview controls for PDF zooming/printing and CSV spreadsheet operations.
 */

(function () {
    'use strict';

    let currentScale = 1.0;
    const MIN_SCALE = 0.5;
    const MAX_SCALE = 2.0;
    const SCALE_STEP = 0.1;

    const scaleWrapper = document.getElementById('docScaleWrapper');
    const zoomText = document.getElementById('zoomLevelText');

    function updateZoom(newScale) {
        currentScale = Math.min(MAX_SCALE, Math.max(MIN_SCALE, parseFloat(newScale.toFixed(1))));
        if (scaleWrapper) {
            scaleWrapper.style.transform = `scale(${currentScale})`;
            // Adjust margin to keep document aligned
            if (currentScale > 1) {
                const extraHeight = (scaleWrapper.scrollHeight * (currentScale - 1));
                scaleWrapper.style.marginBottom = `${extraHeight}px`;
            } else {
                scaleWrapper.style.marginBottom = '0px';
            }
        }
        if (zoomText) {
            zoomText.textContent = `${Math.round(currentScale * 100)}%`;
        }
    }

    // Zoom Controls
    const btnZoomIn = document.getElementById('btnZoomIn');
    if (btnZoomIn) {
        btnZoomIn.addEventListener('click', () => updateZoom(currentScale + SCALE_STEP));
    }

    const btnZoomOut = document.getElementById('btnZoomOut');
    if (btnZoomOut) {
        btnZoomOut.addEventListener('click', () => updateZoom(currentScale - SCALE_STEP));
    }

    const btnZoomReset = document.getElementById('btnZoomReset');
    if (btnZoomReset) {
        btnZoomReset.addEventListener('click', () => updateZoom(1.0));
    }

    function fitDocumentToWidth() {
        if (!scaleWrapper) return;
        const containerWidth = scaleWrapper.parentElement?.clientWidth || window.innerWidth;
        const sheetWidth = scaleWrapper.scrollWidth || 1100;
        const fitScale = (containerWidth - 60) / sheetWidth;
        updateZoom(Math.min(1.2, Math.max(0.6, fitScale)));
    }

    const btnFitWidth = document.getElementById('btnFitWidth');
    if (btnFitWidth) btnFitWidth.addEventListener('click', fitDocumentToWidth);

    if (document.body.matches('.preview-source-students_directory.preview-columns-ultra-wide')) {
        requestAnimationFrame(fitDocumentToWidth);
    }

    // Print Action
    const btnPrintDoc = document.getElementById('btnPrintDoc');
    if (btnPrintDoc) {
        btnPrintDoc.addEventListener('click', () => {
            window.print();
            window.reportStaffTransfer?.('preview_pdf');
        });
    }

    // Close Window Action
    const btnClosePreview = document.getElementById('btnClosePreview');
    if (btnClosePreview) {
        btnClosePreview.addEventListener('click', () => {
            window.close();
        });
    }

    // Fullscreen Toggle
    const btnFullscreen = document.getElementById('btnFullscreen');
    if (btnFullscreen) {
        btnFullscreen.addEventListener('click', () => {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(() => {});
            } else {
                if (document.exitFullscreen) document.exitFullscreen().catch(() => {});
            }
        });
    }

    // ── CSV Grid Client-Side Operations ────────────────────────────
    const csvSearchInput = document.getElementById('csvSearchInput');
    const csvTable = document.getElementById('csvPreviewTable');
    const csvRowCount = document.getElementById('csvVisibleRowCount');

    if (csvSearchInput && csvTable) {
        function filterCsvRows() {
            const query = csvSearchInput.value.toLowerCase().trim();
            const rows = csvTable.querySelectorAll('tbody tr');
            let visibleCount = 0;

            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                const match = (!query || text.includes(query));
                row.style.display = match ? '' : 'none';
                if (match) visibleCount++;
            });

            if (csvRowCount) {
                const recordLabel = csvRowCount.dataset.recordLabel || 'records';
                csvRowCount.textContent = `${visibleCount} ${recordLabel} visible`;
            }
        }

        let searchDebounceTimer = null;
        csvSearchInput.addEventListener('input', function () {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(filterCsvRows, 150);
        });

        csvSearchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                clearTimeout(searchDebounceTimer);
                filterCsvRows();
            }
        });
    }

    // Export CSV from Data Grid
    function generateCsvString() {
        if (!csvTable) return '';
        const rows = Array.from(csvTable.querySelectorAll('tr'));
        return rows.map(row => {
            const cells = Array.from(row.querySelectorAll('th, td'));
            return cells.map(cell => {
                let val = cell.innerText.trim().replace(/"/g, '""');
                // Sanitize formula injection
                if (/^[=\+\-\@\t\r]/.test(val)) {
                    val = "'" + val;
                }
                return `"${val}"`;
            }).join(',');
        }).join('\r\n');
    }

    const btnDownloadCsv = document.getElementById('btnDownloadCsv');
    if (btnDownloadCsv) {
        btnDownloadCsv.addEventListener('click', function () {
            const filename = this.dataset.filename || 'export.csv';
            let csvContent = generateCsvString();
            if (!csvContent) return;

            const notice = (this.dataset.csvNotice || '').trim();
            if (notice) {
                csvContent = `"${notice.replace(/"/g, '""')}"\r\n${csvContent}`;
            }

            const blob = new Blob(['\uFEFF' + csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename.endsWith('.csv') ? filename : `${filename}.csv`;
            document.body.appendChild(a);
            a.click();
            window.reportStaffTransfer?.('preview_csv');
            document.body.removeChild(a);
            URL.revokeObjectURL(url);

            if (typeof window.showToast === 'function') {
                window.showToast('CSV downloaded successfully', 'success');
            }
        });
    }

    const btnCopyCsv = document.getElementById('btnCopyCsv');
    if (btnCopyCsv) {
        btnCopyCsv.addEventListener('click', function () {
            const csvContent = generateCsvString();
            if (!csvContent) return;

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(csvContent).then(showCopiedNotice);
            } else {
                const ta = document.createElement('textarea');
                ta.value = csvContent;
                ta.style.position = 'fixed';
                ta.style.left = '-9999px';
                document.body.appendChild(ta);
                ta.select();
                try {
                    document.execCommand('copy');
                    showCopiedNotice();
                } catch (e) {}
                document.body.removeChild(ta);
            }
        });
    }

    function showCopiedNotice() {
        if (btnCopyCsv) {
            const orig = btnCopyCsv.innerHTML;
            btnCopyCsv.innerHTML = '<i class="fas fa-check text-success"></i> Copied!';
            setTimeout(() => { btnCopyCsv.innerHTML = orig; }, 2000);
        }
        if (typeof window.showToast === 'function') {
            window.showToast('Table data copied to clipboard', 'success');
        }
    }

    // ── Multi-sheet workbook preview ────────────────────────────────
    const workbookTabs = document.querySelectorAll('[data-workbook-tab]');
    const workbookSheets = document.querySelectorAll('[data-workbook-sheet]');
    const workbookSearch = document.getElementById('workbookSearchInput');
    const workbookCount = document.getElementById('workbookVisibleRowCount');
    const workbookCopy = document.getElementById('btnCopyWorkbookSheet');
    const workbookQuickFilters = document.getElementById('workbookQuickFilters');
    const workbookFilterButtons = document.querySelectorAll('[data-workbook-filter]');
    const expandedInstallmentGroups = new Set();
    const deferredWorkbookData = new WeakMap();
    let activeFinanceFilter = 'all';
    let workbookSearchTimer = null;

    function activeWorkbookSheet() {
        return document.querySelector('[data-workbook-sheet].active');
    }

    function appendDeferredWorkbookRows(sheet, loadAll = false) {
        const payloadElement = sheet?.querySelector('[data-workbook-deferred]');
        if (!payloadElement) return 0;
        let payload = deferredWorkbookData.get(sheet);
        if (!payload) {
            try {
                payload = { ...JSON.parse(payloadElement.textContent || '{}'), offset: 0 };
                deferredWorkbookData.set(sheet, payload);
            } catch (error) {
                return 0;
            }
        }
        const rows = payload.rows || [];
        if (payload.offset >= rows.length) return 0;
        const end = loadAll ? rows.length : Math.min(rows.length, payload.offset + 100);
        const moneyColumns = new Set(payload.moneyColumns || []);
        const headers = Array.from(sheet.querySelectorAll('thead th'));
        const fragment = document.createDocumentFragment();
        for (let rowIndex = payload.offset; rowIndex < end; rowIndex++) {
            const row = rows[rowIndex] || [];
            const group = (payload.groups || [])[rowIndex];
            const tr = document.createElement('tr');
            tr.dataset.workbookState = (payload.states || [])[rowIndex] || '';
            if (group) tr.dataset.installmentGroup = group.id;
            row.forEach((value, index) => {
                const td = document.createElement('td');
                const header = headers[index];
                header?.classList.forEach(className => {
                    if (className === 'workbook-sticky-identity' || className.startsWith('workbook-sticky-order-')) td.classList.add(className);
                });
                if (moneyColumns.has(index)) td.classList.add('text-end', 'font-monospace');
                if (group && index === 0) {
                    const toggle = document.createElement('button');
                    toggle.type = 'button';
                    toggle.className = 'workbook-group-toggle';
                    toggle.dataset.installmentToggle = group.id;
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.title = 'Show all installment lines';
                    const icon = document.createElement('i');
                    icon.className = 'fas fa-chevron-right';
                    const label = document.createElement('span');
                    label.textContent = value == null ? '' : String(value);
                    toggle.append(icon, label);
                    const count = document.createElement('small');
                    count.className = 'workbook-group-count';
                    count.textContent = `${group.size} lines`;
                    td.append(toggle, count);
                } else if (moneyColumns.has(index) && value !== '' && !Number.isNaN(Number(value))) {
                    td.textContent = Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                } else {
                    td.textContent = value == null ? '' : String(value);
                }
                tr.appendChild(td);
            });
            fragment.appendChild(tr);
        }
        const tbody = sheet.querySelector('tbody');
        tbody?.insertBefore(fragment, tbody.querySelector('.workbook-total-row'));
        const appended = end - payload.offset;
        payload.offset = end;
        const button = sheet.querySelector('[data-workbook-load-more]');
        if (button) {
            const loaded = sheet.querySelectorAll('tbody tr:not(.workbook-total-row):not(.workbook-empty-row)').length;
            if (end >= rows.length) button.remove();
            else button.querySelector('span').textContent = `${loaded} / ${sheet.dataset.rowCount}`;
        }
        return appended;
    }

    function filterWorkbookRows() {
        const sheet = activeWorkbookSheet();
        if (!sheet) return;
        const query = (workbookSearch?.value || '').toLowerCase().trim();
        if (query || activeFinanceFilter !== 'all') appendDeferredWorkbookRows(sheet, true);
        let visible = 0;
        sheet.querySelectorAll('tbody tr:not(.workbook-total-row):not(.workbook-empty-row)').forEach(row => {
            const groupId = row.dataset.installmentGroup;
            const isFirst = !groupId || row.querySelector('[data-installment-toggle]');
            const groupOpen = groupId && expandedInstallmentGroups.has(`${sheet.dataset.workbookSheet}:${groupId}`);
            const stateMatch = activeFinanceFilter === 'all' || (row.dataset.workbookState || '').split(' ').includes(activeFinanceFilter);
            if (query && !row.dataset.workbookSearch) row.dataset.workbookSearch = row.textContent.toLowerCase();
            const textMatch = !query || row.dataset.workbookSearch.includes(query);
            const compactMatch = query || isFirst || groupOpen;
            const show = stateMatch && textMatch && compactMatch;
            if (row.hidden === show) row.hidden = !show;
            if (show) visible++;
        });
        if (workbookCount) {
            const total = Number(sheet.dataset.rowCount || visible);
            const hasMore = Boolean(sheet.querySelector('[data-workbook-load-more]'));
            workbookCount.textContent = hasMore && !query && activeFinanceFilter === 'all'
                ? `${visible} shown · ${total} total`
                : `${visible} rows visible`;
        }
    }

    function refreshWorkbookControls() {
        const sheet = activeWorkbookSheet();
        const filterable = Boolean(sheet?.querySelector('tbody tr[data-workbook-state]:not([data-workbook-state=""])'));
        if (workbookQuickFilters) workbookQuickFilters.hidden = !filterable;
    }

    function refreshStickyColumns(sheet = activeWorkbookSheet()) {
        const table = sheet?.querySelector('.workbook-table');
        if (!table) return;
        let left = 0;
        let stickyOrder = 0;
        table.querySelectorAll('thead th').forEach(header => {
            if (!header.classList.contains('workbook-sticky-identity')) return;
            table.style.setProperty(`--workbook-sticky-left-${stickyOrder}`, `${left}px`);
            left += Math.ceil(header.getBoundingClientRect().width);
            stickyOrder++;
        });
    }

    workbookTabs.forEach(tab => tab.addEventListener('click', function () {
        workbookTabs.forEach(item => {
            const active = item === this;
            item.classList.toggle('active', active);
            item.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        workbookSheets.forEach(sheet => {
            const active = sheet.dataset.workbookSheet === this.dataset.workbookTab;
            sheet.classList.toggle('active', active);
            sheet.hidden = !active;
        });
        if (workbookSearch) workbookSearch.value = '';
        activeFinanceFilter = 'all';
        workbookFilterButtons.forEach(button => button.classList.toggle('active', button.dataset.workbookFilter === 'all'));
        filterWorkbookRows();
        refreshWorkbookControls();
        requestAnimationFrame(() => refreshStickyColumns());
    }));
    if (workbookSearch) workbookSearch.addEventListener('input', () => {
        clearTimeout(workbookSearchTimer);
        workbookSearchTimer = setTimeout(filterWorkbookRows, 150);
    });
    workbookFilterButtons.forEach(button => button.addEventListener('click', function () {
        activeFinanceFilter = this.dataset.workbookFilter || 'all';
        workbookFilterButtons.forEach(item => item.classList.toggle('active', item === this));
        filterWorkbookRows();
    }));
    if (workbookTabs.length) {
        filterWorkbookRows();
        refreshWorkbookControls();
        requestAnimationFrame(() => refreshStickyColumns());
    }

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-workbook-load-more]');
        if (!button) return;
        const sheet = button.closest('[data-workbook-sheet]');
        appendDeferredWorkbookRows(sheet);
        filterWorkbookRows();
    });

    document.querySelectorAll('.workbook-table-wrapper').forEach(wrapper => wrapper.addEventListener('scroll', function () {
        if (this.scrollTop + this.clientHeight < this.scrollHeight - 120) return;
        const sheet = this.closest('[data-workbook-sheet]');
        if (!sheet?.querySelector('[data-workbook-load-more]')) return;
        appendDeferredWorkbookRows(sheet);
        filterWorkbookRows();
    }, { passive: true }));

    document.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-installment-toggle]');
        if (!toggle) return;
        const sheet = toggle.closest('[data-workbook-sheet]');
        const groupId = toggle.dataset.installmentToggle;
        const key = `${sheet.dataset.workbookSheet}:${groupId}`;
        const opening = !expandedInstallmentGroups.has(key);
        if (opening) {
            expandedInstallmentGroups.add(key);
            const payloadElement = sheet.querySelector(`[data-installment-data="${groupId}"]`);
            const anchor = sheet.querySelector(`tr[data-installment-group="${groupId}"]`);
            if (payloadElement && anchor && !sheet.querySelector(`[data-installment-generated="${groupId}"]`)) {
                try {
                    const payload = JSON.parse(payloadElement.textContent || '{}');
                    const moneyColumns = new Set(payload.moneyColumns || []);
                    const fragment = document.createDocumentFragment();
                    (payload.rows || []).forEach((row, rowIndex) => {
                        const tr = document.createElement('tr');
                        tr.dataset.installmentGroup = groupId;
                        tr.dataset.installmentGenerated = groupId;
                        tr.dataset.workbookState = (payload.states || [])[rowIndex] || '';
                        row.forEach((value, index) => {
                            const td = document.createElement('td');
                            const header = sheet.querySelector(`thead th:nth-child(${index + 1})`);
                            header?.classList.forEach(className => {
                                if (className === 'workbook-sticky-identity' || className.startsWith('workbook-sticky-order-')) td.classList.add(className);
                            });
                            if (moneyColumns.has(index) && value !== '' && !Number.isNaN(Number(value))) {
                                td.className = 'text-end font-monospace';
                                td.textContent = Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            } else {
                                td.textContent = value == null ? '' : String(value);
                            }
                            tr.appendChild(td);
                        });
                        fragment.appendChild(tr);
                    });
                    anchor.after(fragment);
                } catch (error) {
                    expandedInstallmentGroups.delete(key);
                    return;
                }
            }
        } else {
            expandedInstallmentGroups.delete(key);
            sheet.querySelectorAll(`[data-installment-generated="${groupId}"]`).forEach(row => row.remove());
        }
        toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
        toggle.querySelector('i')?.classList.toggle('fa-chevron-right', !opening);
        toggle.querySelector('i')?.classList.toggle('fa-chevron-down', opening);
        filterWorkbookRows();
        refreshStickyColumns(sheet);
    });

    if (workbookCopy) workbookCopy.addEventListener('click', function () {
        const sheet = activeWorkbookSheet();
        appendDeferredWorkbookRows(sheet, true);
        filterWorkbookRows();
        const table = sheet?.querySelector('table');
        if (!table) return;
        const text = Array.from(table.querySelectorAll('tr')).map(row =>
            Array.from(row.querySelectorAll('th, td')).map(cell => cell.innerText.trim()).join('\t')
        ).join('\n');
        navigator.clipboard?.writeText(text).then(() => {
            const original = workbookCopy.innerHTML;
            workbookCopy.innerHTML = '<i class="fas fa-check text-success me-1"></i> Copied';
            setTimeout(() => { workbookCopy.innerHTML = original; }, 1600);
        }).catch(() => {});
    });

})();
