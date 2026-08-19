/**
 * fee_reports.js
 * Fee Reports & Analytics module JavaScript controller.
 * Extracted verbatim from fee_reports.php inline <script> blocks (Step 24).
 * Preserves all public window.* contracts exactly.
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
            const button = event.target.closest('[data-fee-reports-filter]');
            if (!button) return;
            event.preventDefault();
            window.setFilter(button.dataset.feeReportsFilter);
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

    window.initFeeReportsTable = function() {
        if (typeof $ !== 'undefined' && $.fn.DataTable && !$.fn.DataTable.isDataTable('#reportsTable')) {
            $('#reportsTable').DataTable({
                "pageLength": 50,
                "ordering": false,
                "dom": '<"d-flex justify-content-between align-items-center mb-3"<"d-flex gap-2"B><"d-flex gap-2"f>rt<"d-flex justify-content-between align-items-center mt-3"ip>',
                "buttons": [
                    {
                        extend: 'excelHtml5',
                        text: '<i class="fas fa-file-excel"></i> Excel',
                        className: 'btn btn-success shadow-sm border-0',
                        title: 'Fee Collection Report'
                    },
                    {
                        extend: 'pdfHtml5',
                        text: '<i class="fas fa-file-pdf"></i> PDF',
                        className: 'btn btn-danger shadow-sm border-0',
                        title: 'Fee Collection Report',
                        orientation: 'landscape',
                        pageSize: 'A4',
                        exportOptions: {
                            columns: ':visible'
                        },
                        customize: function (doc) {
                            doc.styles.title = {
                                alignment: 'center',
                                fontSize: 16,
                                bold: true,
                                color: '#0f172a',
                                margin: [0, 10, 0, 15]
                            };

                            for (var i = 0; i < doc.content.length; i++) {
                                if (doc.content[i].table) {
                                    var tbl = doc.content[i].table;
                                    var colCount = (tbl.body && tbl.body[0]) ? tbl.body[0].length : 8;
                                    var widths = [];
                                    for (var w = 0; w < colCount; w++) {
                                        widths.push('*');
                                    }
                                    tbl.widths = widths;

                                    if (tbl.body && tbl.body.length > 0) {
                                        for (var r = 0; r < tbl.body.length; r++) {
                                            for (var c = 0; c < tbl.body[r].length; c++) {
                                                tbl.body[r][c].alignment = 'center';
                                            }
                                        }
                                    }
                                    doc.content[i].alignment = 'center';
                                    break;
                                }
                            }

                            if (doc.styles.tableHeader) {
                                doc.styles.tableHeader.alignment = 'center';
                                doc.styles.tableHeader.bold = true;
                                doc.styles.tableHeader.fontSize = 10;
                            }
                        }
                    },
                    {
                        extend: 'print',
                        text: '<i class="fas fa-print"></i> Print',
                        className: 'btn btn-dark shadow-sm border-0',
                        title: 'Fee Collection Report'
                    }
                ],
                "language": {
                    "search": "",
                    "searchPlaceholder": "Search records..."
                }
            });
            $('.dataTables_filter input').addClass('form-control rounded-pill border-0 shadow-sm fee-report-search-input');
        } else if (typeof $ !== 'undefined' && (!$.fn.DataTable || !$.fn.dataTable || !$.fn.dataTable.ext || !$.fn.dataTable.ext.buttons || !$.fn.dataTable.ext.buttons.excelHtml5)) {
            if (!window._dtReportsLoading) {
                window._dtReportsLoading = true;
                $.getScript('https://cdn.jsdelivr.net/npm/datatables.net@1.13.6/js/jquery.dataTables.min.js', function() {
                    $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/js/dataTables.bootstrap5.min.js', function() {
                        $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/dataTables.buttons.min.js', function() {
                            $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/js/buttons.bootstrap5.min.js', function() {
                                $.getScript('https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js', function() {
                                    $.getScript('https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/pdfmake.min.js', function() {
                                        $.getScript('https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/vfs_fonts.js', function() {
                                            $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.html5.min.js', function() {
                                                $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.print.min.js', function() {
                                                    window.initFeeReportsTable();
                                                });
                                            });
                                        });
                                    });
                                });
                            });
                        });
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
