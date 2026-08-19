/**
 * ScholarAIMS - Global Physical Gate Scanner Records Client Controller
 */

(function () {
    'use strict';

    window.GlobalAttendanceRecordsState = window.GlobalAttendanceRecordsState || {
        globalAttData: [],
        filteredGlobalData: [],
        currentPage: 1,
        pageSize: 50
    };

    const state = window.GlobalAttendanceRecordsState;

    function getCsrfToken() {
        return document.getElementById('global_att_csrf')?.value ||
               document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function escapeHtml(text) {
        if (text == null) return '';
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function formatDate(d) {
        if (!d) return '--';
        const parts = d.split('-');
        if (parts.length < 3) return d;
        const dt = new Date(parts[0], parts[1] - 1, parts[2]);
        return dt.toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' });
    }

    function formatTime(t) {
        if (!t) return '--';
        const parts = t.split(':');
        const hour = parseInt(parts[0], 10);
        const ampm = hour >= 12 ? 'PM' : 'AM';
        const h12 = hour % 12 || 12;
        return `${h12}:${parts[1]} ${ampm}`;
    }

    function renderGlobalStats(stats) {
        if (!stats) return;
        const avgEl = document.getElementById('stat-avg-attendance');
        const sessEl = document.getElementById('stat-total-sessions');
        const lateEl = document.getElementById('stat-avg-late');
        const riskEl = document.getElementById('stat-at-risk');

        if (avgEl) avgEl.innerText = `${stats.avg_attendance || 0}%`;
        if (sessEl) sessEl.innerText = stats.total_sessions || 0;
        if (lateEl) lateEl.innerText = `${stats.punctuality || 0}%`;
        if (riskEl) riskEl.innerText = stats.at_risk || 0;
    }

    function filterGTable(resetPage = true) {
        const query = (document.getElementById('g-table-search')?.value || '').toLowerCase().trim();

        state.filteredGlobalData = state.globalAttData.filter(r => {
            const combined = `${r.class_name || ''} ${r.section || ''} ${r.date || ''}`.toLowerCase();
            return !query || combined.includes(query);
        });

        if (resetPage) state.currentPage = 1;
        renderGlobalTable();
    }

    function renderGlobalTable() {
        const body = document.getElementById('global-history-body');
        const showingStart = document.getElementById('gPageShowingStart');
        const showingEnd = document.getElementById('gPageShowingEnd');
        const totalEl = document.getElementById('gPageTotalRecords');
        const navEl = document.getElementById('gPaginationNav');

        if (!body) return;

        const total = state.filteredGlobalData.length;
        const size = (state.pageSize === 'all') ? total : parseInt(state.pageSize, 10);
        const totalPages = Math.max(1, Math.ceil(total / (size || 1)));

        if (state.currentPage > totalPages) state.currentPage = totalPages;
        if (state.currentPage < 1) state.currentPage = 1;

        const startIndex = (state.pageSize === 'all') ? 0 : (state.currentPage - 1) * size;
        const endIndex = (state.pageSize === 'all') ? total : Math.min(startIndex + size, total);

        if (showingStart) showingStart.innerText = total === 0 ? 0 : startIndex + 1;
        if (showingEnd) showingEnd.innerText = endIndex;
        if (totalEl) totalEl.innerText = total;

        if (total === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="empty-records-icon rounded-circle d-inline-flex align-items-center justify-content-center mb-3">
                                <i class="fas fa-folder-open"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">No Records Found</h6>
                            <p class="text-muted small mb-0">Try adjusting your filters to find what you're looking for.</p>
                        </div>
                    </td>
                </tr>`;
            if (navEl) navEl.innerHTML = '';
            return;
        }

        let html = '';
        for (let i = startIndex; i < endIndex; i++) {
            const row = state.filteredGlobalData[i];
            if (!row) continue;

            const present = parseInt(row.present || 0, 10);
            const absent = parseInt(row.absent || 0, 10);
            const late = parseInt(row.late || 0, 10);
            const totalStudents = present + absent + late;
            const rate = totalStudents > 0 ? Math.round((present / totalStudents) * 100) : 0;

            const pPct = totalStudents > 0 ? (present / totalStudents) * 100 : 0;
            const aPct = totalStudents > 0 ? (absent / totalStudents) * 100 : 0;
            const lPct = totalStudents > 0 ? (late / totalStudents) * 100 : 0;

            html += `
                <tr class="row-hover">
                    <td class="ps-3 ps-md-4" style="min-width: 120px;">
                        <div class="fw-bold text-dark">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted">Created by ${escapeHtml(row.creator || 'Kiosk System')}</div>
                        <div class="small text-muted">${escapeHtml(row.time || '')}</div>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted">Scanning Logs</div>
                    </td>
                    <td class="d-none d-lg-table-cell">
                        <div class="attendance-bar">
                            <div class="bar-present" style="width: ${pPct}%" title="Present: ${present}"></div>
                            <div class="bar-absent" style="width: ${aPct}%" title="Absent: ${absent}"></div>
                            <div class="bar-late" style="width: ${lPct}%" title="Late: ${late}"></div>
                        </div>
                        <div class="small text-muted">${present}P / ${absent}A / ${late}L</div>
                    </td>
                    <td class="text-center">
                        <span class="badge ${rate > 80 ? 'bg-success' : rate > 50 ? 'bg-warning' : 'bg-danger'} px-2 px-md-3 rounded-pill">${rate}%</span>
                    </td>
                    <td class="text-end pe-3 pe-md-4">
                        <button class="btn btn-sm btn-light border rounded-pill" data-global-records-action="view-details" data-index="${i}">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        }
        body.innerHTML = html;

        // Render Pagination Nav
        if (navEl) {
            if (totalPages <= 1 || size === 'all') {
                navEl.innerHTML = '';
                return;
            }

            let navHtml = '';
            const prevDisabled = state.currentPage <= 1 ? 'disabled' : '';
            navHtml += `
                <li class="page-item ${prevDisabled}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-g-page-btn" data-page="${state.currentPage - 1}">
                        <i class="fas fa-chevron-left small"></i>
                    </button>
                </li>`;

            const startP = Math.max(1, state.currentPage - 2);
            const endP = Math.min(totalPages, state.currentPage + 2);

            if (startP > 1) {
                navHtml += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-g-page-btn" data-page="1">1</button></li>`;
                if (startP > 2) navHtml += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
            }

            for (let p = startP; p <= endP; p++) {
                const isActive = p === state.currentPage;
                const activeClass = isActive ? 'text-white page-link-active-blue' : 'bg-white text-dark';
                navHtml += `
                    <li class="page-item ${isActive ? 'active' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none js-g-page-btn ${activeClass}" data-page="${p}">${p}</button>
                    </li>`;
            }

            if (endP < totalPages) {
                if (endP < totalPages - 1) navHtml += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
                navHtml += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-g-page-btn" data-page="${totalPages}">${totalPages}</button></li>`;
            }

            const nextDisabled = state.currentPage >= totalPages ? 'disabled' : '';
            navHtml += `
                <li class="page-item ${nextDisabled}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-g-page-btn" data-page="${state.currentPage + 1}">
                        <i class="fas fa-chevron-right small"></i>
                    </button>
                </li>`;

            navEl.innerHTML = navHtml;
        }
    }

    function loadGlobalHistory() {
        const startInput = document.getElementById('g-filter-start');
        const endInput = document.getElementById('g-filter-end');
        const body = document.getElementById('global-history-body');

        if (startInput && endInput && startInput.value > endInput.value) {
            if (typeof showToast === 'function') showToast('Start date cannot be after end date.', 'danger');
            return;
        }

        if (body) {
            body.innerHTML = '<tr><td colspan="5" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-2 text-muted small">Loading scanner records...</p></td></tr>';
        }

        const fd = new FormData();
        fd.append('action', 'get_global_attendance_history');
        fd.append('start_date', startInput?.value || '');
        fd.append('end_date', endInput?.value || '');
        fd.append('technology_id', document.getElementById('g-filter-tech')?.value || '');
        fd.append('class_name', document.getElementById('g-filter-class')?.value || '');
        fd.append('section', document.getElementById('g-filter-section')?.value || '');
        fd.append('student_id', document.getElementById('g-filter-student')?.value || '');
        fd.append('status', document.getElementById('g-filter-status')?.value || '');
        fd.append('csrf_token', getCsrfToken());

        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                const offcanvasEl = document.getElementById('globalFilterSidebar');
                if (offcanvasEl && typeof bootstrap !== 'undefined') {
                    const oc = bootstrap.Offcanvas.getInstance(offcanvasEl);
                    oc?.hide();
                }

                if (res.success) {
                    state.globalAttData = res.history || [];
                    renderGlobalStats(res.stats);
                    filterGTable(true);
                } else {
                    if (body) body.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-danger">${escapeHtml(res.message || 'Error loading data')}</td></tr>`;
                    if (typeof showToast === 'function') showToast(res.message || 'Error loading history', 'danger');
                }
            })
            .catch(err => {
                console.error('Fetch error:', err);
                if (body) body.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-danger">Connection error. Please try again.</td></tr>';
            });
    }

    function viewDetails(index) {
        const row = state.filteredGlobalData[index];
        if (!row) return;

        const modalEl = document.getElementById('globalRecordDetailsModal');
        if (!modalEl) return;

        let detailsModal = null;
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            detailsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        document.getElementById('detail-title').innerText = `Class ${row.class_name} ${row.section || ''}`;
        document.getElementById('detail-subtitle').innerText = `${formatDate(row.date)} at ${row.time}`;
        document.getElementById('detail-present').innerText = row.present;
        document.getElementById('detail-absent').innerText = row.absent;
        document.getElementById('detail-late').innerText = row.late;

        const body = document.getElementById('detail-body');
        body.innerHTML = '<tr><td colspan="4" class="text-center py-4"><div class="spinner-border text-primary spinner-border-sm"></div></td></tr>';

        if (detailsModal) {
            detailsModal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }

        const fd = new FormData();
        fd.append('action', 'get_global_attendance_details');
        fd.append('date', row.date);
        fd.append('class_name', row.class_name);
        fd.append('section', row.section || '');
        fd.append('csrf_token', getCsrfToken());

        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (!res.students || res.students.length === 0) {
                        body.innerHTML = `
                            <tr>
                                <td colspan="4" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center py-4">
                                        <div class="empty-records-icon-sm rounded-circle d-inline-flex align-items-center justify-content-center mb-3">
                                            <i class="fas fa-folder-open"></i>
                                        </div>
                                        <h6 class="fw-bold text-secondary mb-1">No scan logs found.</h6>
                                        <p class="text-muted small mb-0">No records available for this session.</p>
                                    </div>
                                </td>
                            </tr>`;
                        return;
                    }

                    let html = '';
                    res.students.forEach(st => {
                        const rawStatus = String(st.status || 'present').toLowerCase();
                        const statusClass = 'status-' + (['present', 'absent', 'late', 'excused'].includes(rawStatus) ? rawStatus : 'present');
                        html += `
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark">${escapeHtml(st.name)}</div>
                                </td>
                                <td>${escapeHtml(st.roll_no)}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="scan-time-badge" title="Check-in"><i class="fas fa-sign-in-alt text-success me-1"></i> ${formatTime(st.checkin_time)}</span>
                                        <span class="scan-time-badge" title="Check-out"><i class="fas fa-sign-out-alt text-primary me-1"></i> ${formatTime(st.checkout_time)}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-pill ${statusClass}">${escapeHtml(st.status)}</span>
                                </td>
                            </tr>
                        `;
                    });
                    body.innerHTML = html;
                } else {
                    body.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">Error loading details.</td></tr>';
                }
            })
            .catch(err => {
                console.error(err);
                body.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">Connection Error. Please try again.</td></tr>';
            });
    }

    function exportGlobalAttendance(format, event) {
        const btn = event?.currentTarget;
        const originalHtml = btn ? btn.innerHTML : '';

        if (btn) {
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Generating...';
            btn.disabled = true;
        }

        const start = document.getElementById('g-filter-start')?.value || '';
        const end = document.getElementById('g-filter-end')?.value || '';
        const tech = document.getElementById('g-filter-tech')?.value || '';
        const cls = document.getElementById('g-filter-class')?.value || '';
        const sec = document.getElementById('g-filter-section')?.value || '';
        const status = document.getElementById('g-filter-status')?.value || '';
        const csrf = getCsrfToken();

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'global_attendance.php';
        form.target = '_blank';

        const fields = {
            action: 'export_attendance',
            format: format,
            start_date: start,
            end_date: end,
            tech_id: tech,
            class_name: cls,
            section: sec,
            status: status,
            csrf_token: csrf
        };

        for (const key in fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key];
            form.appendChild(input);
        }

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        if (btn) {
            setTimeout(() => {
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            }, 3000);
        }
    }

    function sortTable(n, headerEl) {
        const table = headerEl.closest('table');
        const tbody = table.querySelector('tbody');
        const dir = headerEl.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
        headerEl.setAttribute('data-sort-dir', dir);

        const icons = table.querySelectorAll('th .sort-icon');
        icons.forEach(ico => {
            ico.className = 'fas fa-sort sort-icon ms-1';
            ico.style.color = '#cbd5e1';
        });

        const activeIcon = headerEl.querySelector('.sort-icon');
        const rows = Array.from(tbody.querySelectorAll('tr'));

        const sortableRows = [];
        const nonSortableRows = [];

        rows.forEach(r => {
            if (r.querySelector('.spinner-border') || r.cells.length <= 1) {
                nonSortableRows.push(r);
            } else {
                sortableRows.push(r);
            }
        });

        sortableRows.sort((a, b) => {
            const x = a.getElementsByTagName('TD')[n];
            const y = b.getElementsByTagName('TD')[n];
            if (!x || !y) return 0;

            let xContent = x.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            let yContent = y.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');

            if (!isNaN(parseFloat(xContent)) && !isNaN(parseFloat(yContent))) {
                xContent = parseFloat(xContent);
                yContent = parseFloat(yContent);
            }

            if (xContent < yContent) return dir === 'asc' ? -1 : 1;
            if (xContent > yContent) return dir === 'asc' ? 1 : -1;
            return 0;
        });

        sortableRows.forEach(r => tbody.appendChild(r));
        nonSortableRows.forEach(r => tbody.appendChild(r));

        if (activeIcon) {
            activeIcon.className = dir === 'asc' ? 'fas fa-sort-up sort-icon ms-1 text-primary' : 'fas fa-sort-down sort-icon ms-1 text-primary';
        }
    }

    // Bind Event Listeners
    if (!window.globalAttendanceRecordsHandlersBound) {
        window.globalAttendanceRecordsHandlersBound = true;

        document.addEventListener('click', function (e) {
            const el = e.target.closest('[data-global-records-action]');
            if (el) {
                const action = el.dataset.globalRecordsAction;
                if (action === 'export') {
                    e.preventDefault();
                    exportGlobalAttendance(el.dataset.format || 'csv', e);
                } else if (action === 'refresh') {
                    e.preventDefault();
                    loadGlobalHistory();
                } else if (action === 'view-details') {
                    e.preventDefault();
                    viewDetails(Number(el.dataset.index || 0));
                } else if (action === 'sort') {
                    e.preventDefault();
                    sortTable(Number(el.dataset.column || 0), el);
                }
                return;
            }

            const pageBtn = e.target.closest('.js-g-page-btn');
            if (pageBtn && !pageBtn.closest('.disabled')) {
                const targetPage = parseInt(pageBtn.getAttribute('data-page'), 10);
                if (!isNaN(targetPage) && targetPage !== state.currentPage) {
                    state.currentPage = targetPage;
                    renderGlobalTable();
                    const card = document.querySelector('.attendance-history-table-wrap');
                    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        });

        document.addEventListener('keyup', function (e) {
            if (e.target.closest('[data-global-records-input="filter"]')) {
                filterGTable(true);
            }
        });

        document.addEventListener('change', function (e) {
            if (e.target.id === 'gPageSizeSelect') {
                state.pageSize = e.target.value;
                filterGTable(true);
            }
        });
    }

    function initStudentSelect2() {
        if (typeof jQuery !== 'undefined' && typeof jQuery.fn.select2 === 'function') {
            $('.select2-student-filter').each(function () {
                const $el = $(this);
                if ($el.data('select2')) {
                    $el.select2('destroy');
                }
                const $parentOffcanvas = $el.closest('.offcanvas, .offcanvas-lg');
                $el.select2({
                    placeholder: 'Search student name or roll #...',
                    allowClear: true,
                    width: '100%',
                    dropdownParent: $parentOffcanvas.length ? $parentOffcanvas : $(document.body)
                }).off('change.attAutoSearch').on('change.attAutoSearch', function () {
                    loadGlobalHistory();
                });
            });
        }
    }

    initStudentSelect2();
    loadGlobalHistory();

})();

