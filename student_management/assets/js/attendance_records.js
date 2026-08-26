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

    function formatTime(t) {
        if (!t || t === '--') return '--';
        if (t.includes('AM') || t.includes('PM') || t.includes('am') || t.includes('pm')) return t;
        const parts = t.split(':');
        if (parts.length < 2) return t;
        const hour = parseInt(parts[0], 10);
        const ampm = hour >= 12 ? 'PM' : 'AM';
        const h12 = hour % 12 || 12;
        const padHour = String(h12).padStart(2, '0');
        return `${padHour}:${parts[1]} ${ampm}`;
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

        const elAvgSub = document.getElementById('stat-avg-attendance-sub');
        const elSessSub = document.getElementById('stat-total-sessions-sub');
        const elLateSub = document.getElementById('stat-avg-late-sub');
        const elRiskSub = document.getElementById('stat-at-risk-sub');

        const totalSess = stats.total_sessions || 0;
        const atRisk = stats.at_risk || 0;

        if (elAvgSub) {
            elAvgSub.innerHTML = totalSess > 0
                ? `<i class="fas fa-users text-muted"></i> Overall turnout`
                : `<i class="fas fa-circle-info text-muted"></i> No recorded periods`;
        }
        if (elSessSub) {
            elSessSub.innerHTML = totalSess > 0
                ? `<i class="fas fa-calendar-day text-muted"></i> Recorded periods`
                : `<i class="fas fa-calendar-xmark text-muted"></i> No sessions`;
        }
        if (elLateSub) {
            elLateSub.innerHTML = totalSess > 0
                ? `<i class="fas fa-check-double text-muted"></i> ${stats.punctuality >= 80 ? 'On track' : 'Below par'}`
                : `<i class="fas fa-clock text-muted"></i> On-time arrivals`;
        }
        if (elRiskSub) {
            if (atRisk > 0) {
                elRiskSub.innerHTML = `<i class="fas fa-shield-halved"></i> Intervention needed`;
                elRiskSub.className = 'perf-kpi-context text-danger';
            } else {
                elRiskSub.innerHTML = `<i class="fas fa-shield text-muted"></i> Good standing`;
                elRiskSub.className = 'perf-kpi-context';
            }
        }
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

            const present = parseInt(row.present || 0, 10);
            const absent = parseInt(row.absent || 0, 10);
            const late = parseInt(row.late || 0, 10);
            const eligible = parseInt(row.eligible_count || 0, 10);
            const unmarked = parseInt(row.unmarked_count || 0, 10);
            const isComplete = row.is_complete !== undefined ? Boolean(row.is_complete) : (unmarked === 0 && eligible > 0);

            const denom = eligible > 0 ? eligible : (present + absent + late);
            const rate = row.rate !== undefined ? parseFloat(row.rate) : (denom > 0 ? Math.round(((present + late) / denom) * 100) : 0);

            const pPct = percentClass(denom > 0 ? (present / denom) * 100 : 0);
            const lPct = percentClass(denom > 0 ? (late / denom) * 100 : 0);
            const aPct = percentClass(denom > 0 ? (absent / denom) * 100 : 0);

            html += `
                <tr class="row-hover">
                    <td class="ps-3 ps-md-4 history-date-col">
                        <div class="fw-bold text-dark date-title">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted date-creator">Created by ${escapeHtml(row.creator || 'System')}</div>
                        <div class="small text-muted date-time">${escapeHtml(row.time || '--')}</div>
                    </td>
                    <td class="history-class-col">
                        <div class="fw-bold text-dark class-title">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted text-wrap history-subject">${escapeHtml(row.subject_name)}</div>
                    </td>
                    <td class="d-none d-lg-table-cell history-mix-col">
                        <div class="attendance-mix-cell">
                            <div class="attendance-bar">
                                <div class="bar-present" style="width:${denom > 0 ? (present/denom)*100 : 0}%" title="Present: ${present}"></div>
                                <div class="bar-late" style="width:${denom > 0 ? (late/denom)*100 : 0}%" title="Late: ${late}"></div>
                                <div class="bar-absent" style="width:${denom > 0 ? (absent/denom)*100 : 0}%" title="Absent: ${absent}"></div>
                            </div>
                            <div class="mix-stats">
                                <span>${present}P <span class="text-muted opacity-50">/</span> ${late}L <span class="text-muted opacity-50">/</span> ${absent}A</span>
                                ${!isComplete && unmarked > 0 ? `<span class="unmarked-pill" title="${unmarked} unmarked students out of ${eligible} eligible strength">${unmarked} unrec</span>` : ''}
                            </div>
                        </div>
                    </td>
                    <td class="text-center align-middle history-rate-col">
                        <div class="rate-cell-wrap">
                            <span class="rate-badge ${rate >= 75 ? 'bg-success text-white' : (rate >= 50 ? 'bg-warning text-dark' : 'bg-danger text-white')}">${rate}%</span>
                            ${!isComplete && unmarked > 0 ? `
                                <span class="status-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle" title="${parseInt(row.marked_count || 0, 10)} of ${eligible} recorded (${unmarked} unmarked)">
                                    Incomplete
                                </span>` : `
                                <span class="status-pill bg-success-subtle text-success border border-success-subtle">
                                    Complete
                                </span>`}
                        </div>
                    </td>
                    <td class="text-end pe-3 pe-md-4 history-action-col">
                        <button class="btn btn-sm btn-light border rounded-pill js-view-details" data-index="${index}">
                            View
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

        state.currentSessionRow = row;

        const modalEl = document.getElementById('recordDetailsModal');
        if (!modalEl) return;

        let historyModal = null;
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            historyModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        const formattedDate = formatDate(row.date);
        const formattedTime = row.time ? formatTime(row.time) : '--';
        document.getElementById('detail-title').innerText = `Class ${row.class_name} ${row.section || ''}`;
        document.getElementById('detail-subtitle').innerText = `${formattedDate} · ${formattedTime}`;

        // Reset filter inputs
        const searchInput = document.getElementById('modal-search');
        if (searchInput) searchInput.value = '';
        const statusSelect = document.getElementById('modal-filter-status');
        if (statusSelect) statusSelect.value = '';
        const techSelect = document.getElementById('modal-filter-technology');
        if (techSelect) techSelect.value = '0';
        const subSelect = document.getElementById('modal-filter-subject');
        if (subSelect) subSelect.value = '';

        // Prepopulate subjects from row
        const rowSubjects = row.subject_name ? row.subject_name.split(',').map(s => s.trim()).filter(Boolean) : [];
        populateModalSubjects([], rowSubjects);

        // Reset KPI active state
        modalEl.querySelectorAll('.js-modal-kpi-filter').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.filterStatus === '');
        });

        // Set initial KPI values from row while loading
        const initialEligible = parseInt(row.eligible_strength || row.eligible_total || 0, 10);
        const initialPresent = parseInt(row.present || 0, 10);
        const initialLate = parseInt(row.late || 0, 10);
        const initialAbsent = parseInt(row.absent || 0, 10);
        const initialUnmarked = parseInt(row.unmarked_count ?? Math.max(0, initialEligible - (initialPresent + initialLate + initialAbsent)), 10);
        const initialRate = row.attendance_rate !== undefined ? parseFloat(row.attendance_rate).toFixed(1) : '0.0';

        document.getElementById('detail-total').innerText = initialEligible;
        document.getElementById('detail-present').innerText = initialPresent;
        document.getElementById('detail-late').innerText = initialLate;
        document.getElementById('detail-absent').innerText = initialAbsent;
        document.getElementById('detail-unmarked').innerText = initialUnmarked;
        document.getElementById('detail-rate').innerText = `${initialRate}%`;

        updateCompletionBadge(document.getElementById('detail-completion-badge'), row.is_complete || initialUnmarked === 0);

        const body = document.getElementById('detail-body');
        body.innerHTML = '<tr><td colspan="5" class="text-center py-5"><div class="spinner-border text-primary spinner-border-sm me-2"></div><span class="text-muted small">Loading enrolled session roster...</span></td></tr>';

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
                    const summary = res.summary || {};

                    // Update with exact backend summary
                    if (summary.eligible_total !== undefined) {
                        document.getElementById('detail-total').innerText = summary.eligible_total;
                        document.getElementById('detail-present').innerText = summary.present ?? 0;
                        document.getElementById('detail-late').innerText = summary.late ?? 0;
                        document.getElementById('detail-absent').innerText = summary.absent ?? 0;
                        document.getElementById('detail-unmarked').innerText = summary.unmarked ?? 0;
                        document.getElementById('detail-rate').innerText = `${summary.attendance_rate ?? 0}%`;
                        updateCompletionBadge(document.getElementById('detail-completion-badge'), summary.is_complete);
                    }

                    populateModalSubjects(state.modalStudentsData, summary.subjects || rowSubjects);
                    renderModalStudents(state.modalStudentsData);
                } else {
                    body.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Error loading details.')}</td></tr>`;
                }
            })
            .catch(err => {
                console.error(err);
                body.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Connection Error. Please try again.</td></tr>';
            });
    }

    function updateCompletionBadge(badgeEl, isComplete) {
        if (!badgeEl) return;
        if (isComplete) {
            badgeEl.className = 'session-status-badge status-complete';
            badgeEl.innerText = 'Complete';
        } else {
            badgeEl.className = 'session-status-badge status-incomplete';
            badgeEl.innerText = 'Incomplete';
        }
    }

    function populateModalSubjects(students = [], extraSubjects = []) {
        const subSelect = document.getElementById('modal-filter-subject');
        if (!subSelect) return;
        const currentVal = subSelect.value;
        subSelect.innerHTML = '<option value="">All Subjects</option>';
        
        const subjectSet = new Set();
        (extraSubjects || []).forEach(sub => {
            if (sub && sub.trim()) subjectSet.add(sub.trim());
        });
        (students || []).forEach(s => {
            if (s.subject_name) {
                s.subject_name.split(',').forEach(part => {
                    const clean = part.trim();
                    if (clean) subjectSet.add(clean);
                });
            }
        });

        subjectSet.forEach(sub => {
            const opt = document.createElement('option');
            opt.value = sub;
            opt.textContent = sub;
            if (sub === currentVal) opt.selected = true;
            subSelect.appendChild(opt);
        });
    }

    function renderModalStudents(students) {
        const body = document.getElementById('detail-body');
        if (!body) return;

        const totalEligible = (state.modalStudentsData || []).length;
        const showingCount = (students || []).length;

        const countShowingEl = document.getElementById('detail-showing-count');
        const countTotalEl = document.getElementById('detail-total-count');
        if (countShowingEl) countShowingEl.innerText = showingCount;
        if (countTotalEl) countTotalEl.innerText = totalEligible;

        if (!students || students.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="empty-records-icon-sm rounded-circle d-inline-flex align-items-center justify-content-center mb-3">
                                <i class="fas fa-search text-muted"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">No Matching Students</h6>
                            <p class="text-muted small mb-0">No records found matching current search/filter criteria.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        students.forEach(s => {
            const status = String(s.status || 'unmarked').toLowerCase();
            let statusBadge = '';
            let rowClass = '';

            if (status === 'present') {
                statusBadge = '<span class="status-indicator status-present"><i class="fas fa-circle status-dot"></i> Present</span>';
            } else if (status === 'late') {
                statusBadge = '<span class="status-indicator status-late"><i class="fas fa-circle status-dot"></i> Late</span>';
            } else if (status === 'absent') {
                statusBadge = '<span class="status-indicator status-absent"><i class="fas fa-circle status-dot"></i> Absent</span>';
            } else if (status === 'excused' || status === 'leave') {
                statusBadge = '<span class="status-indicator status-excused"><i class="fas fa-circle status-dot"></i> Excused</span>';
            } else {
                statusBadge = '<span class="status-indicator status-unmarked"><i class="fas fa-circle status-dot"></i> Unmarked</span>';
                rowClass = 'unmarked-row';
            }

            const checkInFormatted = s.checkin_time ? formatTime(s.checkin_time) : (s.check_in_time ? formatTime(s.check_in_time) : '—');
            const studentName = escapeHtml(s.name || s.student_name || 'Unknown');
            const rollNo = escapeHtml(s.roll_no || '--');
            const subjectName = escapeHtml(s.subject_name || 'General Attendance');
            const techName = escapeHtml(s.tech_name || '');

            html += `
                <tr class="${rowClass}">
                    <td class="ps-3 ps-md-4 modal-student-name-col">
                        <div class="fw-bold text-dark student-name-title">${studentName}</div>
                    </td>
                    <td class="modal-student-roll-col fw-semibold text-secondary font-monospace" style="font-size:0.82rem;">${rollNo}</td>
                    <td class="modal-student-subject-col">
                        <span class="fw-medium text-dark student-subject-title">${subjectName}</span>
                        ${techName ? `<span class="program-subtext text-muted">(${techName})</span>` : ''}
                    </td>
                    <td class="modal-student-time-col">
                        <span class="${checkInFormatted !== '—' ? 'fw-semibold text-dark font-monospace' : 'text-muted'}" style="font-size:0.82rem;">${checkInFormatted}</span>
                    </td>
                    <td class="text-end pe-3 pe-md-4 modal-student-status-col">${statusBadge}</td>
                </tr>
            `;
        });
        body.innerHTML = html;
    }

    function filterModalTable() {
        const search = (document.getElementById('modal-search')?.value || '').toLowerCase().trim();
        const status = (document.getElementById('modal-filter-status')?.value || '').toLowerCase().trim();
        const tech = document.getElementById('modal-filter-technology')?.value;
        const subject = (document.getElementById('modal-filter-subject')?.value || '').toLowerCase().trim();

        // Synchronize active KPI segment
        const modalEl = document.getElementById('recordDetailsModal');
        if (modalEl) {
            modalEl.querySelectorAll('.js-modal-kpi-filter').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.filterStatus === status);
            });
        }

        const filterLabel = document.getElementById('detail-filter-label');
        if (filterLabel) {
            if (search) {
                filterLabel.style.display = 'inline-block';
                filterLabel.innerText = `"${search}"`;
            } else if (status) {
                filterLabel.style.display = 'inline-block';
                filterLabel.innerText = status.toUpperCase();
            } else {
                filterLabel.style.display = 'none';
            }
        }

        if (!state.modalStudentsData) return;

        const filtered = state.modalStudentsData.filter(s => {
            const mName = (s.name || s.student_name || '').toLowerCase().includes(search);
            const mRoll = (s.roll_no || '').toLowerCase().includes(search);
            const mTechName = (s.tech_name || '').toLowerCase().includes(search);
            const mStatus = !status || String(s.status || 'unmarked').toLowerCase() === status;
            const mTech = tech === '0' || tech === '' || !tech || String(s.technology_id) === tech;
            const mSub = !subject || (s.subject_name || '').toLowerCase().includes(subject);

            return (mName || mRoll || mTechName) && mStatus && mTech && mSub;
        });

        renderModalStudents(filtered);
    }

    function printSessionDetails() {
        if (!state.modalStudentsData || !state.currentSessionRow) return;
        const row = state.currentSessionRow;
        const students = state.modalStudentsData;

        const printWindow = window.open('', '_blank');
        if (!printWindow) {
            if (typeof showToast === 'function') showToast('Please allow popups to print attendance sheet.', 'warning');
            return;
        }

        const dateStr = formatDate(row.date);
        const timeStr = row.time ? formatTime(row.time) : '--';
        const total = students.length;
        const present = students.filter(s => s.status === 'present').length;
        const late = students.filter(s => s.status === 'late').length;
        const absent = students.filter(s => s.status === 'absent').length;
        const unmarked = students.filter(s => !s.status || s.status === 'unmarked').length;
        const rate = total > 0 ? (((present + late) / total) * 100).toFixed(1) : '0.0';

        let rowsHtml = '';
        students.forEach((s, idx) => {
            const st = s.status || 'unmarked';
            const time = s.checkin_time || s.check_in_time || '—';
            rowsHtml += `
                <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; text-align:center;">${idx + 1}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd; font-weight:bold;">${escapeHtml(s.name || s.student_name)}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">${escapeHtml(s.roll_no)}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">${escapeHtml(s.subject_name || 'General')}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd; text-align:center;">${time}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd; text-align:center; font-weight:bold; text-transform:uppercase;">${st}</td>
                </tr>
            `;
        });

        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Attendance Session Sheet - Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</title>
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; padding: 20px; color: #1e293b; }
                    .header { border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; display:flex; justify-content:space-between; align-items:center; }
                    .title { font-size: 20px; font-weight: bold; margin: 0; }
                    .meta { font-size: 13px; color: #64748b; margin-top: 4px; }
                    .kpi-box { display: flex; gap: 12px; margin-bottom: 16px; background: #f8fafc; padding: 10px 14px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 13px; }
                    .kpi-box div { margin-right: 12px; }
                    table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 10px; }
                    th { background: #f1f5f9; padding: 8px 10px; border: 1px solid #cbd5e1; text-align: left; text-transform: uppercase; font-size: 11px; }
                    @media print { body { padding: 0; } @page { margin: 15mm; } }
                </style>
            </head>
            <body>
                <div class="header">
                    <div>
                        <h1 class="title">ScholarAIMS Attendance Register</h1>
                        <div class="meta">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')} · Date: ${dateStr} · Session Time: ${timeStr}</div>
                    </div>
                </div>
                <div class="kpi-box">
                    <div><strong>Total Strength:</strong> ${total}</div>
                    <div><strong>Present:</strong> ${present}</div>
                    <div><strong>Late:</strong> ${late}</div>
                    <div><strong>Absent:</strong> ${absent}</div>
                    <div><strong>Unmarked:</strong> ${unmarked}</div>
                    <div><strong>Turnout Rate:</strong> ${rate}%</div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width:40px; text-align:center;">#</th>
                            <th>Student Name</th>
                            <th>Roll Number</th>
                            <th>Subject</th>
                            <th style="text-align:center;">Check-in</th>
                            <th style="text-align:center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
                <script>
                    window.onload = function() { window.print(); window.close(); }
                </script>
            </body>
            </html>
        `);
        printWindow.document.close();
    }

    function exportSessionCSV() {
        if (!state.modalStudentsData || !state.currentSessionRow) return;
        const row = state.currentSessionRow;
        const students = state.modalStudentsData;

        let csv = 'Student Name,Roll Number,Class,Section,Program,Subject,Check-in Time,Status\n';
        students.forEach(s => {
            const name = `"${(s.name || s.student_name || '').replace(/"/g, '""')}"`;
            const roll = `"${(s.roll_no || '').replace(/"/g, '""')}"`;
            const cls = `"${(s.class_name || row.class_name || '').replace(/"/g, '""')}"`;
            const sec = `"${(s.section || row.section || '').replace(/"/g, '""')}"`;
            const prog = `"${(s.tech_name || '').replace(/"/g, '""')}"`;
            const sub = `"${(s.subject_name || 'General Attendance').replace(/"/g, '""')}"`;
            const time = `"${(s.checkin_time || s.check_in_time || '—').replace(/"/g, '""')}"`;
            const status = `"${(s.status || 'unmarked').toUpperCase()}"`;

            csv += `${name},${roll},${cls},${sec},${prog},${sub},${time},${status}\n`;
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `attendance_session_${row.class_name}_${row.section || 'all'}_${row.date}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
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
            const kpiFilterBtn = e.target.closest('.js-modal-kpi-filter');
            if (kpiFilterBtn) {
                const status = kpiFilterBtn.dataset.filterStatus || '';
                const statusSelect = document.getElementById('modal-filter-status');
                if (statusSelect) statusSelect.value = status;
                filterModalTable();
                return;
            }

            const printModalBtn = e.target.closest('.js-print-modal-session');
            if (printModalBtn) {
                printSessionDetails();
                return;
            }

            const exportCsvBtn = e.target.closest('.js-export-modal-session-csv');
            if (exportCsvBtn) {
                exportSessionCSV();
                return;
            }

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
