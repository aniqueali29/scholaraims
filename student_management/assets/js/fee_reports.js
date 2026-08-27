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

    if (!window.feeReportsDelegatedEventsBound) {
        window.feeReportsDelegatedEventsBound = true;
        document.addEventListener('click', function(event) {
            const filterButton = event.target.closest('[data-fee-reports-filter]');
            if (filterButton) {
                event.preventDefault();
                window.setFilter(filterButton.dataset.feeReportsFilter);
                return;
            }

            const actionButton = event.target.closest('[data-fee-reports-action]');
            if (!actionButton) return;
            event.preventDefault();
            if (actionButton.dataset.feeReportsAction === 'export-pdf') {
                window.openFeeReportPreview('pdf');
            } else if (actionButton.dataset.feeReportsAction === 'export-csv') {
                window.openFeeReportPreview('csv');
            }
        });
        document.addEventListener('submit', function(event) {
            if (!event.target.closest('[data-fee-reports-submit="filter"]')) return;
            window.applyReportFilter(event);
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

        return filters;
    }

    window.openFeeReportPreview = function(docType) {
        const form = document.createElement('form');
        const fields = Object.assign({
            source: 'fee_reports',
            doc_type: docType === 'csv' ? 'csv' : 'pdf',
            csrf_token: getCsrfToken()
        }, getCurrentFilters());

        form.method = 'POST';
        form.action = 'preview.php';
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

    window.initFeeReportsTable = function() {
        if (typeof $ !== 'undefined' && $.fn.DataTable && !$.fn.DataTable.isDataTable('#reportsTable')) {
            $('#reportsTable').DataTable({
                "pageLength": 50,
                "ordering": false,
                "dom": '<"d-flex justify-content-end align-items-center mb-3"f>rt<"d-flex justify-content-between align-items-center mt-3"ip>',
                "language": {
                    "search": "",
                    "searchPlaceholder": "Search records..."
                }
            });
            $('.dataTables_filter input').addClass('form-control rounded-pill border-0 shadow-sm fee-report-search-input');
        } else if (typeof $ !== 'undefined' && !$.fn.DataTable) {
            if (!window._dtReportsLoading) {
                window._dtReportsLoading = true;
                $.getScript('assets/vendors/datatables/jquery.dataTables.min.js', function() {
                    $.getScript('assets/vendors/datatables/dataTables.bootstrap5.min.js', function() {
                        window.initFeeReportsTable();
                    });
                });
            }
        }
    };

    if (typeof $ !== 'undefined') {
        if (document.readyState === 'loading') {
            $(document).ready(function() {
                window.initFeeReportsTable();
            });
        } else {
            window.initFeeReportsTable();
        }
    }
})();
