/**
 * ScholarAIMS - Subject Attendance Records Client Controller
 */

(function () {
    'use strict';

    window.AttendanceRecordsState = window.AttendanceRecordsState || {
        rawHistoryData: [],
        filteredHistoryData: [],
        modalStudentsData: [],
        currentPage: 1,
        pageSize: 50
    };

    const state = window.AttendanceRecordsState;

    function getCsrfToken() {
        return document.getElementById('att_records_csrf')?.value ||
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

    function percentClass(value) {
        const pct = Math.max(0, Math.min(100, Math.round(Number(value || 0) / 5) * 5));
        return `pct-${pct}`;
    }

    function formatDate(dateStr) {
        if (!dateStr) return '--';
        const parts = dateStr.split('-');
        if (parts.length < 3) return dateStr;
        const dt = new Date(parts[0], parts[1] - 1, parts[2]);
        return dt.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
    }

    function animateNumber(id, val, suffix = '') {
        const el = document.getElementById(id);
        if (!el) return;

        const endVal = parseFloat(val);
        const startVal = 0;
        const duration = 800;
        const startTime = performance.now();

        if (isNaN(endVal)) {
            el.innerText = val + suffix;
            return;
        }

        function update(currentTime) {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const ease = 1 - Math.pow(1 - progress, 4);
            const current = startVal + (endVal - startVal) * ease;

            let formatted = suffix === '%' ? current.toFixed(1) : Math.round(current);
            if (suffix === '%' && formatted.endsWith('.0')) formatted = parseInt(formatted, 10);

            el.innerText = formatted + suffix;

            if (progress < 1) {
                requestAnimationFrame(update);
            }
        }

        requestAnimationFrame(update);
    }

    function renderStats(stats) {
        if (!stats) return;
        animateNumber('stat-avg-attendance', stats.avg_attendance || 0, '%');
        animateNumber('stat-total-sessions', stats.total_sessions || 0);
        animateNumber('stat-avg-late', stats.punctuality || 0, '%');
        animateNumber('stat-at-risk', stats.at_risk || 0);
    }

    function applyHistoryFilters(resetPage = true) {
        const query = (document.getElementById('record-search')?.value || '').toLowerCase().trim();

        state.filteredHistoryData = state.rawHistoryData.filter(item => {
            const combined = `${item.class_name || ''} ${item.section || ''} ${item.subject_name || ''} ${item.date || ''}`.toLowerCase();
            return !query || combined.includes(query);
        });

        if (resetPage) state.currentPage = 1;
        renderHistory();
    }

    function renderHistory() {
        const body = document.getElementById('history-body');
        const showingStart = document.getElementById('attPageShowingStart');
        const showingEnd = document.getElementById('attPageShowingEnd');
        const totalEl = document.getElementById('attPageTotalRecords');
        const navEl = document.getElementById('attPaginationNav');

        if (!body) return;

        const total = state.filteredHistoryData.length;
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
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 empty-records-icon">
                                <i class="fas fa-folder-open"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">No Records Found</h6>
                            <p class="text-muted small mb-0">Try adjusting your filters to find what you're looking for.</p>
                        </div>
                    </td>
                </tr>
            `;
            if (navEl) navEl.innerHTML = '';
            return;
        }

        let html = '';
        for (let index = startIndex; index < endIndex; index++) {
            const row = state.filteredHistoryData[index];
            if (!row) continue;

            const totalStudents = parseInt(row.present || 0, 10) + parseInt(row.absent || 0, 10) + parseInt(row.late || 0, 10);
            const rate = totalStudents > 0 ? Math.round((parseInt(row.present || 0, 10) / totalStudents) * 100) : 0;
            const pPct = percentClass(totalStudents > 0 ? (row.present / totalStudents) * 100 : 0);
            const aPct = percentClass(totalStudents > 0 ? (row.absent / totalStudents) * 100 : 0);
            const lPct = percentClass(totalStudents > 0 ? (row.late / totalStudents) * 100 : 0);

            html += `
                <tr class="row-hover">
                    <td class="ps-3 ps-md-4 history-date-col">
                        <div class="fw-bold text-dark">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted">Created by ${escapeHtml(row.creator || 'System')}</div>
                        <div class="small text-muted">${escapeHtml(row.time || '--')}</div>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted text-wrap history-subject">${escapeHtml(row.subject_name)}</div>
                    </td>
                    <td class="d-none d-lg-table-cell">
                        <div class="attendance-bar">
                            <div class="bar-present ${pPct}" title="Present: ${row.present}"></div>
                            <div class="bar-absent ${aPct}" title="Absent: ${row.absent}"></div>
                            <div class="bar-late ${lPct}" title="Late: ${row.late}"></div>
                        </div>
                        <div class="small text-muted">${row.present}P / ${row.absent}A / ${row.late}L</div>
                    </td>
                    <td class="text-center">
                        <span class="badge ${rate > 80 ? 'bg-success' : rate > 50 ? 'bg-warning' : 'bg-danger'} px-2 px-md-3 rounded-pill">${rate}%</span>
                    </td>
                    <td class="text-end pe-3 pe-md-4">
                        <button class="btn btn-sm btn-light border rounded-pill js-view-details" data-index="${index}">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        }
        body.innerHTML = html;

        // Render Pagination
        if (navEl) {
            if (totalPages <= 1 || size === 'all') {
                navEl.innerHTML = '';
                return;
            }

            let navHtml = '';
            const prevDisabled = state.currentPage <= 1 ? 'disabled' : '';
            navHtml += `
                <li class="page-item ${prevDisabled}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-att-page-btn" data-page="${state.currentPage - 1}">
                        <i class="fas fa-chevron-left small"></i>
                    </button>
                </li>`;

            const startP = Math.max(1, state.currentPage - 2);
            const endP = Math.min(totalPages, state.currentPage + 2);

            if (startP > 1) {
                navHtml += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-att-page-btn" data-page="1">1</button></li>`;
                if (startP > 2) navHtml += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
            }

            for (let p = startP; p <= endP; p++) {
                const isActive = p === state.currentPage;
                const activeClass = isActive ? 'text-white page-link-active-blue' : 'bg-white text-dark';
                navHtml += `
                    <li class="page-item ${isActive ? 'active' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none js-att-page-btn ${activeClass}" data-page="${p}">${p}</button>
                    </li>`;
            }

            if (endP < totalPages) {
                if (endP < totalPages - 1) navHtml += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
                navHtml += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-att-page-btn" data-page="${totalPages}">${totalPages}</button></li>`;
            }

            const nextDisabled = state.currentPage >= totalPages ? 'disabled' : '';
            navHtml += `
                <li class="page-item ${nextDisabled}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-att-page-btn" data-page="${state.currentPage + 1}">
                        <i class="fas fa-chevron-right small"></i>
                    </button>
                </li>`;

            navEl.innerHTML = navHtml;
        }
    }

    function loadHistory() {
        const startInput = document.getElementById('filter-date-start');
        const endInput = document.getElementById('filter-date-end');

        if (startInput && endInput && startInput.value > endInput.value) {
            if (typeof showToast === 'function') showToast('Start date cannot be after end date.', 'danger');
            return;
        }

        const body = document.getElementById('history-body');
        if (body) {
            body.innerHTML = '<tr><td colspan="5" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-2 text-muted">Fetching records...</p></td></tr>';
        }

        const fd = new FormData();
        fd.append('action', 'get_attendance_history');
        fd.append('start_date', document.getElementById('filter-date-start')?.value || '');
        fd.append('end_date', document.getElementById('filter-date-end')?.value || '');
        fd.append('subject_id', document.getElementById('filter-subject')?.value || '');
        fd.append('technology_id', document.getElementById('filter-technology')?.value || '');
        fd.append('class_name', document.getElementById('filter-class')?.value || '');
        fd.append('section', document.getElementById('filter-section')?.value || '');
        fd.append('student_id', document.getElementById('filter-student')?.value || '');
        fd.append('csrf_token', getCsrfToken());

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                const offcanvasEl = document.getElementById('filterSidebar');
                if (offcanvasEl && typeof bootstrap !== 'undefined') {
                    const oc = bootstrap.Offcanvas.getInstance(offcanvasEl);
                    oc?.hide();
                }

                if (res.success) {
                    state.rawHistoryData = res.history || [];
                    renderStats(res.stats);
                    applyHistoryFilters(true);
                } else {
                    if (res.message === 'Unauthorized') {
                        window.location.reload();
                        return;
                    }
                    if (body) body.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-danger">${escapeHtml(res.message || 'Error loading data')}</td></tr>`;
                    if (typeof showToast === 'function') showToast(res.message || 'Error loading history', 'danger');
                }
            })
            .catch(err => {
                console.error('Fetch error:', err);
                if (body) body.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-danger">Server Error or Invalid Response</td></tr>';
                if (typeof showToast === 'function') showToast('Connection error. Please try again.', 'danger');
            });
    }

    function viewDetails(index) {
        const row = state.filteredHistoryData[index];
        if (!row) return;

        const modalEl = document.getElementById('recordDetailsModal');
        if (!modalEl) return;

        let historyModal = null;
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            historyModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        document.getElementById('detail-title').innerText = `Class ${row.class_name} ${row.section || ''}`;
        document.getElementById('detail-subtitle').innerText = `${formatDate(row.date)} at ${row.time || '--'}`;
        document.getElementById('detail-present').innerText = row.present;
        document.getElementById('detail-absent').innerText = row.absent;
        document.getElementById('detail-late').innerText = row.late;

        const body = document.getElementById('detail-body');
        body.innerHTML = '<tr><td colspan="5" class="text-center py-4"><div class="spinner-border text-primary spinner-border-sm"></div></td></tr>';

        if (historyModal) {
            historyModal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }

        const fd = new FormData();
        fd.append('action', 'get_session_details');
        fd.append('date', row.date);
        fd.append('class_name', row.class_name);
        fd.append('section', row.section || '');
        fd.append('csrf_token', getCsrfToken());

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    state.modalStudentsData = res.students || [];
                    populateModalSubjects(state.modalStudentsData);
                    renderModalStudents(state.modalStudentsData);
                } else {
                    body.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Error loading details.</td></tr>';
                }
            })
            .catch(err => {
                console.error(err);
                body.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Connection Error. Please try again.</td></tr>';
            });
    }

    function populateModalSubjects(students) {
        const subSelect = document.getElementById('modal-filter-subject');
        if (!subSelect) return;
        subSelect.innerHTML = '<option value="">All Subjects</option>';
        const subjects = [...new Set(students.map(s => s.subject_name).filter(Boolean))];
        subjects.forEach(sub => {
            const opt = document.createElement('option');
            opt.value = sub;
            opt.textContent = sub;
            subSelect.appendChild(opt);
        });
    }

    function renderModalStudents(students) {
        const body = document.getElementById('detail-body');
        if (!body) return;

        if (!students || students.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="empty-records-icon-sm rounded-circle d-inline-flex align-items-center justify-content-center mb-3">
                                <i class="fas fa-folder-open"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">No Students Found</h6>
                            <p class="text-muted small mb-0">No records match the current filter.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        students.forEach(s => {
            const statusClass = s.status === 'present' ? 'text-success' : s.status === 'absent' ? 'text-danger' : s.status === 'late' ? 'text-warning' : 'text-primary';
            html += `
                <tr>
                    <td class="ps-4 fw-bold">${escapeHtml(s.name || s.student_name)}</td>
                    <td>${escapeHtml(s.roll_no)}</td>
                    <td><span class="badge bg-light text-dark border">${escapeHtml(s.subject_name || '--')}</span></td>
                    <td><span class="${statusClass} text-capitalize"><i class="fas fa-circle x-small me-1"></i>${escapeHtml(s.status)}</span></td>
                    <td><small class="text-muted">${escapeHtml(s.check_in_time || s.checkin_time || '--')}</small></td>
                </tr>
            `;
        });
        body.innerHTML = html;
    }

    function filterModalTable() {
        const search = (document.getElementById('modal-search')?.value || '').toLowerCase();
        const status = document.getElementById('modal-filter-status')?.value;
        const tech = document.getElementById('modal-filter-technology')?.value;
        const sub = document.getElementById('modal-filter-subject')?.value;

        if (!state.modalStudentsData) return;

        const filtered = state.modalStudentsData.filter(s => {
            const mName = (s.name || s.student_name || '').toLowerCase().includes(search);
            const mRoll = (s.roll_no || '').toLowerCase().includes(search);
            const mStatus = !status || s.status === status;
            const mTech = tech === '0' || tech === '' || String(s.technology_id) === tech;
            const mSub = !sub || s.subject_name === sub;

            return (mName || mRoll) && mStatus && mTech && mSub;
        });

        renderModalStudents(filtered);
    }

    async function exportAttendance(format) {
        const start = document.getElementById('filter-date-start')?.value || '';
        const end = document.getElementById('filter-date-end')?.value || '';
        const subject = document.getElementById('filter-subject')?.value || '';
        const className = document.getElementById('filter-class')?.value || '';
        const section = document.getElementById('filter-section')?.value || '';
        const studentId = document.getElementById('filter-student')?.value || '';
        const technology = document.getElementById('filter-technology')?.value || '';

        const fd = new FormData();
        fd.append('format', format);
        fd.append('start_date', start);
        fd.append('end_date', end);
        fd.append('subject_id', subject);
        fd.append('class_name', className);
        fd.append('section', section);
        fd.append('student_id', studentId);
        if (technology > 0) fd.append('technology_id', technology);
        fd.append('csrf_token', getCsrfToken());

        try {
            const exportUrl = typeof getAjaxTargetUrl === 'function'
                ? getAjaxTargetUrl('attendance_export.php')
                : 'student_management/attendance_export.php';
            const response = await fetch(exportUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            });

            if (!response.ok) {
                if (typeof showToast === 'function') showToast('Attendance export failed.', 'danger');
                return;
            }

            const blob = await response.blob();
            const url = URL.createObjectURL(blob);

            if (format === 'pdf') {
                const preview = window.open(url, '_blank', 'noopener');
                if (!preview && typeof showToast === 'function') {
                    showToast('Popup blocked. Please allow popups to view the report.', 'warning');
                }
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            } else {
                const link = document.createElement('a');
                link.href = url;
                link.download = `attendance_raw_${new Date().toISOString().slice(0, 10)}.csv`;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            }

            if (typeof showToast === 'function') {
                showToast(format === 'pdf' ? 'Opening print report...' : 'Exported to CSV.', 'success');
            }
        } catch (err) {
            console.error('Export failed:', err);
            if (typeof showToast === 'function') showToast('Export failed. Please try again.', 'danger');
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
    if (!window.attendanceRecordsHandlersBound) {
        window.attendanceRecordsHandlersBound = true;

        document.addEventListener('click', function (e) {
            const loadButton = e.target.closest('.js-load-history');
            if (loadButton) {
                loadHistory();
                return;
            }

            const exportLink = e.target.closest('.js-export-attendance');
            if (exportLink) {
                e.preventDefault();
                exportAttendance(exportLink.dataset.format);
                return;
            }

            const viewButton = e.target.closest('.js-view-details');
            if (viewButton) {
                viewDetails(parseInt(viewButton.dataset.index, 10));
                return;
            }

            const sortHeader = e.target.closest('.js-sort-table');
            if (sortHeader) {
                sortTable(parseInt(sortHeader.dataset.column, 10), sortHeader);
                return;
            }

            const pageBtn = e.target.closest('.js-att-page-btn');
            if (pageBtn && !pageBtn.closest('.disabled')) {
                const targetPage = parseInt(pageBtn.getAttribute('data-page'), 10);
                if (!isNaN(targetPage) && targetPage !== state.currentPage) {
                    state.currentPage = targetPage;
                    renderHistory();
                    const card = document.querySelector('.attendance-history-table-wrap');
                    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        });

        document.addEventListener('input', function (e) {
            if (e.target.closest('.js-filter-modal-table')) filterModalTable();
            if (e.target.id === 'record-search') {
                applyHistoryFilters(true);
            }
        });

        document.addEventListener('change', function (e) {
            if (e.target.closest('.js-filter-modal-table')) filterModalTable();
            if (e.target.id === 'attPageSizeSelect') {
                state.pageSize = e.target.value;
                applyHistoryFilters(true);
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
                    if (typeof applyHistoryFilters === 'function') applyHistoryFilters(true);
                });
            });
        }
    }

    initStudentSelect2();
    loadHistory();

})();
