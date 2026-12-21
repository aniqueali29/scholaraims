/**
 * ScholarAIMS - Global Physical Gate Scanner Records Client Controller
 */

(function () {
    'use strict';

    window.GlobalAttendanceRecordsState = {
        globalAttData: [],
        filteredGlobalData: [],
        currentPage: 1,
        pageSize: 50,
        totalRecords: 0
    };

    const state = window.GlobalAttendanceRecordsState;

    let historyVersion = 0, detailVersion = 0, searchTimer;
    const searchField = document.getElementById('g-table-search');
    const sortKeys = ['date', 'class', 'mix', 'rate'];
    const historyOptions = () => ({
        search: searchField?.value.trim() || '',
        sort: state.sort || 'date', direction: state.direction || 'desc'
    });
    searchField?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { if (searchField.isConnected) loadGlobalHistory(1); }, 250);
    });
    document.querySelectorAll('[data-global-records-action="sort"]').forEach(header => {
        header.addEventListener('click', () => {
            const key = sortKeys[Number(header.dataset.column)];
            state.direction = historyOptions().sort === key && historyOptions().direction === 'asc' ? 'desc' : 'asc';
            state.sort = key;
            header.parentElement.querySelectorAll('.sort-icon').forEach(icon => icon.className = 'fas fa-sort sort-icon ms-1');
            header.querySelector('.sort-icon').className = 'fas sort-icon ms-1 fa-sort-' + (state.direction === 'asc' ? 'up' : 'down');
            loadGlobalHistory(1);
        });
    });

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

    function renderGlobalStats(stats) {
        if (!stats) return;
        const avgEl = document.getElementById('stat-avg-attendance');
        const sessEl = document.getElementById('stat-total-sessions');
        const lateEl = document.getElementById('stat-avg-late');
        const riskEl = document.getElementById('stat-at-risk');

        if (avgEl) avgEl.innerText = stats.avg_attendance == null ? '—' : stats.avg_attendance + '%';
        if (sessEl) sessEl.innerText = stats.total_sessions || 0;
        if (lateEl) lateEl.innerText = stats.punctuality == null ? '—' : stats.punctuality + '%';
        if (riskEl) riskEl.innerText = stats.at_risk || 0;

        const elAvgSub = document.getElementById('stat-avg-attendance-sub');
        const elSessSub = document.getElementById('stat-total-sessions-sub');
        const elLateSub = document.getElementById('stat-avg-late-sub');
        const elRiskSub = document.getElementById('stat-at-risk-sub');

        const totalSess = stats.total_sessions || 0;
        const atRisk = stats.at_risk || 0;

        if (elAvgSub) {
            elAvgSub.innerHTML = totalSess > 0
                ? `<i class="fas fa-users text-muted"></i> Overall turnout`
                : `<i class="fas fa-circle-info text-muted"></i> No recorded scans`;
        }
        if (elSessSub) {
            elSessSub.innerHTML = totalSess > 0
                ? `<i class="fas fa-calendar-day text-muted"></i> Recorded periods`
                : `<i class="fas fa-calendar-xmark text-muted"></i> No sessions`;
        }
        if (elLateSub) {
            elLateSub.innerHTML = totalSess > 0 && stats.punctuality != null
                ? `<i class="fas fa-check-double text-muted"></i> ${stats.punctuality >= 80 ? 'On track' : 'Below par'}`
                : `<i class="fas fa-clock text-muted"></i> On-time rate`;
        }
        if (elAvgSub && stats.unknown_count) elAvgSub.textContent = stats.unknown_count + ' registers excluded · enrollment unknown';
        if (elAvgSub && stats.individual) elAvgSub.textContent = 'Selected student · recorded marks only';
        if (elRiskSub) {
            elRiskSub.title = 'Below 75% of recorded Present, Late and Absent marks. Approved absences are excluded.';
            elRiskSub.className = 'perf-kpi-context';
            if (!totalSess || stats.incomplete || stats.individual) {
                elRiskSub.textContent = stats.individual ? 'Based on recorded marks only' : 'Insufficient data for a final assessment';
            } else if (atRisk > 0) {
                elRiskSub.innerHTML = `<i class="fas fa-shield-halved"></i> Intervention needed`;
                elRiskSub.className = 'perf-kpi-context text-danger';
            } else {
                elRiskSub.innerHTML = `<i class="fas fa-shield text-muted"></i> No recorded rate below 75%`;
                elRiskSub.className = 'perf-kpi-context';
            }
        }
    }

    function renderGlobalTable() {
        const body = document.getElementById('global-history-body');
        const showingStart = document.getElementById('gPageShowingStart');
        const showingEnd = document.getElementById('gPageShowingEnd');
        const totalEl = document.getElementById('gPageTotalRecords');
        const navEl = document.getElementById('gPaginationNav');

        if (!body) return;

        const localTotal = state.filteredGlobalData.length;
        const total = state.totalRecords;
        const size = parseInt(state.pageSize, 10) || 50;
        const totalPages = Math.max(1, Math.ceil(total / (size || 1)));

        if (state.currentPage > totalPages) state.currentPage = totalPages;
        if (state.currentPage < 1) state.currentPage = 1;

        const startIndex = 0;
        const endIndex = localTotal;
        const displayStart = total === 0 ? 0 : (((state.currentPage - 1) * size) + 1);
        const displayEnd = Math.min((state.currentPage - 1) * size + localTotal, total);

        if (showingStart) showingStart.innerText = displayStart;
        if (showingEnd) showingEnd.innerText = displayEnd;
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
            const eligible = parseInt(row.eligible_count || 0, 10);
            const unmarked = parseInt(row.unmarked_count || 0, 10);
            const isComplete = row.is_complete !== undefined ? Boolean(row.is_complete) : (unmarked === 0 && eligible > 0);

            const denom = eligible;
            const rate = row.rate == null ? null : Number(row.rate);

            const pPct = denom > 0 ? (present / denom) * 100 : 0;
            const aPct = denom > 0 ? (absent / denom) * 100 : 0;
            const lPct = denom > 0 ? (late / denom) * 100 : 0;

            html += `
                <tr class="row-hover">
                    <td class="ps-3 ps-md-4 history-date-col">
                        <div class="fw-bold text-dark date-title">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted date-creator">Recorded by ${escapeHtml(row.creator || 'Kiosk System')}</div>
                        <div class="small text-muted date-time">${escapeHtml(row.time || '')}</div>
                    </td>
                    <td class="history-class-col">
                        <div class="fw-bold text-dark class-title">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted history-subject">${escapeHtml(row.tech_name)}</div>
                    </td>
                    <td class="d-none d-lg-table-cell history-mix-col">
                        <div class="attendance-mix-cell">
                            <div class="attendance-bar">
                                <div class="bar-present" style="width: ${pPct}%" title="Present: ${present}"></div>
                                <div class="bar-late" style="width: ${lPct}%" title="Late: ${late}"></div>
                                <div class="bar-absent" style="width: ${aPct}%" title="Absent: ${absent}"></div>
                            </div>
                            <div class="mix-stats">
                                <span>${present}P <span class="text-muted opacity-50">/</span> ${late}L <span class="text-muted opacity-50">/</span> ${absent}A · ${row.leave_count || 0} Leave</span>
                                ${!isComplete && unmarked > 0 ? `<span class="unmarked-pill" title="${unmarked} unmarked students out of ${eligible} eligible strength">${unmarked} unrec</span>` : ''}
                            </div>
                        </div>
                    </td>
                    <td class="text-center align-middle history-rate-col">
                        <div class="rate-cell-wrap">
                            <span class="rate-badge ${rate == null ? 'bg-secondary text-white' : rate >= 75 ? 'bg-success text-white' : (rate >= 50 ? 'bg-warning text-dark' : 'bg-danger text-white')}">${row.rate == null ? '—' : rate + '%'}</span>
                            ${!isComplete ? `
                                <span class="status-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle" title="${parseInt(row.marked_count || 0, 10)} of ${row.eligible_count ?? 'unknown'} recorded">
                                    ${row.rate == null ? 'Unknown enrollment' : 'Incomplete'}
                                </span>` : `
                                <span class="status-pill bg-success-subtle text-success border border-success-subtle">
                                    Complete
                                </span>`}
                        </div>
                    </td>
                    <td class="text-end pe-3 pe-md-4 history-action-col">
                        <button class="btn btn-sm btn-light border rounded-pill" data-global-records-action="view-details" data-index="${i}">
                            View
                        </button>
                    </td>
                </tr>
            `;
        }
        body.innerHTML = html;

        // Render Pagination Nav
        if (navEl) {
            if (totalPages <= 1) {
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

    function loadGlobalHistory(page = 1) {
        const startInput = document.getElementById('g-filter-start');
        const endInput = document.getElementById('g-filter-end');
        const body = document.getElementById('global-history-body');

        if (startInput && endInput && startInput.value > endInput.value) {
            if (typeof showToast === 'function') showToast('Start date cannot be after end date.', 'danger');
            return;
        }

        if (body && window.SAOperationalLoaders) window.SAOperationalLoaders.showGlobalScanRecordRows(body);
        else if (body && window.SASkeleton) window.SASkeleton.showRows(body, 5, 'Loading scanner attendance records', 6);

        const version = ++historyVersion;
        state.currentPage = Math.max(1, parseInt(page, 10) || 1);
        const fd = new FormData();
        fd.append('action', 'get_global_attendance_history');
        fd.append('start_date', startInput?.value || '');
        fd.append('end_date', endInput?.value || '');
        fd.append('technology_id', document.getElementById('g-filter-tech')?.value || '');
        fd.append('class_name', document.getElementById('g-filter-class')?.value || '');
        fd.append('section', document.getElementById('g-filter-section')?.value || '');
        fd.append('student_id', document.getElementById('g-filter-student')?.value || '');
        fd.append('status', document.getElementById('g-filter-status')?.value || '');
        Object.entries(historyOptions()).forEach(([key,value]) => fd.set(key,value));
        fd.append('page', String(state.currentPage));
        fd.append('limit', String(parseInt(state.pageSize, 10) || 50));
        fd.append('csrf_token', getCsrfToken());

        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (version !== historyVersion || !body?.isConnected) return;
                if (body && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(body);
                else if (body && window.SASkeleton) window.SASkeleton.hideRows(body);
                const offcanvasEl = document.getElementById('globalFilterSidebar');
                if (offcanvasEl && typeof bootstrap !== 'undefined') {
                    const oc = bootstrap.Offcanvas.getInstance(offcanvasEl);
                    oc?.hide();
                }

                if (res.success) {
                    state.globalAttData = res.history || [];
                    state.totalRecords = parseInt(res.pagination?.total || 0, 10);
                    state.currentPage = parseInt(res.pagination?.page || state.currentPage, 10);
                    renderGlobalStats(res.stats);
                    state.filteredGlobalData = state.globalAttData;
                    renderGlobalTable();
                } else {
                    if (body) body.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-danger">${escapeHtml(res.message || 'Error loading data')}</td></tr>`;
                    if (typeof showToast === 'function') showToast(res.message || 'Error loading history', 'danger');
                }
            })
            .catch(err => {
                if (version !== historyVersion || !body?.isConnected) return;
                console.error('Fetch error:', err);
                if (body && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(body);
                else if (body && window.SASkeleton) window.SASkeleton.hideRows(body);
                if (body) body.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-danger">Connection error. Please try again.</td></tr>';
            });
    }

    function viewDetails(index) {
        const row = state.filteredGlobalData[index];
        if (!row) return;

        const version = ++detailVersion;
        state.currentSessionRow = row;
        state.globalModalStudents = null;
        state.programStudents = null;
        state.selectProgram = null;
        state.summary = null;
        state.visibleRows = null;

        const modalEl = document.getElementById('globalRecordDetailsModal');
        if (!modalEl) return;
        const controls = modalEl.querySelectorAll('.btn-inspector-action');
        controls.forEach(el => el.disabled = true);
        const scopeSelect = modalEl.querySelector('[data-report-scope]');
        scopeSelect.value = 'all';
        modalEl.querySelector('[data-roster-note]').textContent = '';
        modalEl.querySelector('[data-other-count]').textContent = row.leave_count || 0;

        let detailsModal = null;
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            detailsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        const titleEl = document.getElementById('global-detail-title');
        const subTitleEl = document.getElementById('global-detail-subtitle');
        const badgeEl = document.getElementById('global-detail-completion-badge');

        const formattedDate = formatDate(row.date);
        const formattedTime = [row.tech_name, row.subject_name, row.lecture_start || row.time].filter(Boolean).join(' · ');
        if (titleEl) titleEl.innerText = `Class ${row.class_name} ${row.section || ''}`;
        if (subTitleEl) subTitleEl.innerText = `${formattedDate} · ${formattedTime}`;

        // Reset filter inputs
        const searchInput = document.getElementById('global-modal-search');
        const oldFilter = document.getElementById('global-detail-filter-label');
        if (oldFilter) oldFilter.style.display = 'none';
        if (searchInput) {
            searchInput.value = '';
            searchInput.oninput = filterGlobalModalTable;
        }
        const statusSelect = document.getElementById('global-modal-filter-status');
        if (statusSelect) statusSelect.value = '';
        const techSelect = document.getElementById('global-modal-filter-technology');
        if (techSelect) { techSelect.value = ''; techSelect.disabled = true; }

        // Reset KPI active state
        modalEl.querySelectorAll('.js-global-modal-kpi-filter').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.filterStatus === '');
        });

        // Initial KPI counters
        const initialEligible = row.eligible_count ?? '—';
        const initialPresent = parseInt(row.present || 0, 10);
        const initialLate = parseInt(row.late || 0, 10);
        const initialAbsent = parseInt(row.absent || 0, 10);
        const initialUnmarked = row.unmarked_count ?? '—';
        const initialRate = row.rate == null ? '—' : row.rate + '%';

        const totalEl = document.getElementById('global-detail-total');
        const presEl = document.getElementById('global-detail-present');
        const lateEl = document.getElementById('global-detail-late');
        const absEl = document.getElementById('global-detail-absent');
        const unmarkEl = document.getElementById('global-detail-unmarked');
        const rateEl = document.getElementById('global-detail-rate');

        if (totalEl) totalEl.innerText = initialEligible;
        if (presEl) presEl.innerText = initialPresent;
        if (lateEl) lateEl.innerText = initialLate;
        if (absEl) absEl.innerText = initialAbsent;
        if (unmarkEl) unmarkEl.innerText = initialUnmarked;
        if (rateEl) rateEl.innerText = initialRate;

        updateCompletionBadge(badgeEl, row.is_complete);

        const body = document.getElementById('global-detail-body');
        if (body) body.replaceChildren();

        if (detailsModal) {
            detailsModal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }
        const modalBody = modalEl.querySelector('.modal-body');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showGlobalAttendanceRoster(modalBody);
        else if (window.SASkeleton) window.SASkeleton.show(modalBody, 'ledger', 'Loading global attendance roster');

        const fd = new FormData();
        fd.append('action', 'get_global_attendance_details');
        fd.append('technology_id', row.technology_id || 0);
        fd.append('student_id', row.student_id || 0);
        fd.append('date', row.date);
        fd.append('class_name', row.class_name);
        fd.append('section', row.section || '');
        fd.append('csrf_token', getCsrfToken());

        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (version !== detailVersion || !modalEl.isConnected) return;
                if (res.success) {
                    state.globalModalStudents = res.students || [];
                    const fullSummary = res.summary;
                    controls.forEach(el => el.disabled = false);
                    state.selectProgram = tech => {
                        state.programStudents = tech
                            ? state.globalModalStudents.filter(s => String(s.technology_id || 0) === tech)
                            : state.globalModalStudents;
                        const summary = state.summary = tech ? fullSummary.programs[tech] : fullSummary;
                        scopeSelect.options[0].textContent = tech ? 'Selected technology' : 'Full register';
                        if (subTitleEl) subTitleEl.innerText = tech
                            ? [formattedDate, techSelect.selectedOptions[0].text, row.subject_name].join(' · ')
                            : [formattedDate, formattedTime].join(' · ');
                        const notice = modalEl.querySelector('[data-roster-note]');
                        notice.textContent = summary.eligible_total == null ? 'Original enrollment unavailable. Showing saved marks only.'
                            : summary.unknown_students ? summary.unknown_students + ' unmarked students cannot be identified from saved records.' : '';
                        modalEl.querySelector('[data-other-count]').textContent = summary.leave || 0;

                        if (summary.eligible_total !== undefined) {
                            if (totalEl) totalEl.innerText = summary.eligible_total ?? '—';
                            if (presEl) presEl.innerText = summary.present ?? 0;
                            if (lateEl) lateEl.innerText = summary.late ?? 0;
                            if (absEl) absEl.innerText = summary.absent ?? 0;
                            if (unmarkEl) unmarkEl.innerText = summary.unmarked ?? '—';
                            if (rateEl) rateEl.innerText = summary.attendance_rate == null ? '—' : summary.attendance_rate + '%';
                            updateCompletionBadge(badgeEl, summary.is_complete);
                        }
                    };

                    if (techSelect) {
                        const programs = new Map(state.globalModalStudents.map(student =>
                            [String(student.technology_id || 0), student.tech_name || 'General']));
                        techSelect.replaceChildren(new Option(programs.size === 1 ? programs.values().next().value : 'All Technologies', ''));
                        for (const [id, name] of [...programs].sort((a, b) => a[1].localeCompare(b[1]))) {
                            if (programs.size > 1) techSelect.add(new Option(name, id));
                        }
                        techSelect.disabled = programs.size < 2;
                    }
                    filterGlobalModalTable();
                    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                    else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
                } else {
                    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                    else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
                    if (body) body.innerHTML = `<tr><td colspan="5" class="text-center text-danger py-4">${escapeHtml(res.message || 'Error loading details')}</td></tr>`;
                }
            })
            .catch(err => {
                if (version !== detailVersion || !modalEl.isConnected) return;
                console.error(err);
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
                if (body) body.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">Connection Error. Please try again.</td></tr>';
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

    function renderGlobalModalStudents(students) {
        state.visibleRows = students;
        const body = document.getElementById('global-detail-body');
        if (!body) return;

        const totalEligible = state.summary?.eligible_total ?? (state.programStudents || []).length;
        const showingCount = (students || []).length;

        const countShowingEl = document.getElementById('global-detail-showing-count');
        const countTotalEl = document.getElementById('global-detail-total-count');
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
                </tr>`;
            return;
        }

        let html = '';
        students.forEach(st => {
            const rawStatus = String(st.status || 'unmarked').toLowerCase();
            let statusBadge = '';
            let rowClass = '';

            if (rawStatus === 'present') {
                statusBadge = '<span class="status-indicator status-present"><i class="fas fa-circle status-dot"></i> Present</span>';
            } else if (rawStatus === 'late') {
                statusBadge = '<span class="status-indicator status-late"><i class="fas fa-circle status-dot"></i> Late</span>';
            } else if (rawStatus === 'absent') {
                statusBadge = '<span class="status-indicator status-absent"><i class="fas fa-circle status-dot"></i> Absent</span>';
            } else if (rawStatus === 'leave' || rawStatus === 'excused') {
                statusBadge = '<span class="status-indicator status-leave"><i class="fas fa-circle status-dot"></i> Leave</span>';
            } else {
                statusBadge = '<span class="status-indicator status-unmarked"><i class="fas fa-circle status-dot"></i> Unmarked</span>';
                rowClass = 'unmarked-row';
            }

            const checkIn = st.checkin_time ? formatTime(st.checkin_time) : (st.time ? formatTime(st.time) : '');
            const checkOut = st.checkout_time ? ` / ${formatTime(st.checkout_time)}${Number(st.checkout_is_administrative) === 1 ? ' (Admin)' : ''}` : '';
            const fullTime = checkIn ? `${checkIn}${checkOut}` : '—';
            const studentName = escapeHtml(st.name || st.student_name || 'Unknown');
            const rollNo = escapeHtml(st.roll_no || '--');
            const techName = escapeHtml(st.tech_name || 'General');

            html += `
                <tr class="${rowClass}">
                    <td class="ps-3 ps-md-4 modal-student-name-col">
                        <div class="fw-bold text-dark student-name-title">${studentName}</div>
                    </td>
                    <td class="modal-student-roll-col fw-semibold text-secondary font-monospace" style="font-size:0.82rem;">${rollNo}</td>
                    <td class="modal-student-subject-col">
                        <div class="fw-medium text-dark">${techName}</div>
                    </td>
                    <td class="modal-student-time-col">
                        <span class="${fullTime !== '—' ? 'fw-semibold text-dark font-monospace' : 'text-muted'}" style="font-size:0.82rem;">${fullTime}</span>
                    </td>
                    <td class="text-end pe-3 pe-md-4 modal-student-status-col">${statusBadge}</td>
                </tr>`;
        });
        body.innerHTML = html;
    }

    function filterGlobalModalTable() {
        const search = (document.getElementById('global-modal-search')?.value || '').toLowerCase().trim();
        const status = (document.getElementById('global-modal-filter-status')?.value || '').toLowerCase().trim();
        const tech = document.getElementById('global-modal-filter-technology')?.value;

        // Synchronize active KPI segment
        const modalEl = document.getElementById('globalRecordDetailsModal');
        if (modalEl) {
            modalEl.querySelectorAll('.js-global-modal-kpi-filter').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.filterStatus === status);
            });
        }

        const filterLabelEl = document.getElementById('global-detail-filter-label');
        if (filterLabelEl) {
            if (search) {
                filterLabelEl.style.display = 'inline-block';
                filterLabelEl.innerText = `"${search}"`;
            } else if (status) {
                filterLabelEl.innerText = status.toUpperCase();
                filterLabelEl.style.display = 'inline-block';
            } else {
                filterLabelEl.style.display = 'none';
            }
        }

        if (!state.globalModalStudents) return;

        if (state.selectedTechnology !== tech || !state.programStudents) {
            state.selectProgram(tech);
            state.selectedTechnology = tech;
        }
        const roll = student => String(student.roll_no || '').trim().toLowerCase();
        const exactRoll = search && state.programStudents.some(s => roll(s) === search);
        const filtered = state.programStudents.filter(s => {
            const mName = (s.name || s.student_name || '').toLowerCase().includes(search);
            const mRoll = roll(s).includes(search);
            const mTechName = (s.tech_name || '').toLowerCase().includes(search);
            const mStatus = !status || String(s.status || 'unmarked').toLowerCase() === status;

            return (exactRoll ? roll(s) === search : mName || mRoll || mTechName) && mStatus;
        });

        renderGlobalModalStudents(filtered);
    }

    function printGlobalSessionDetails() {
        if (!state.globalModalStudents || !state.currentSessionRow) return;
        const row = state.currentSessionRow;
        const filtered = document.querySelector('#globalRecordDetailsModal [data-report-scope]').value === 'shown';
        const students = filtered ? state.visibleRows : state.programStudents;
        if (!students?.length) return window.showToast('No matching students to export.', 'info');

        const printWindow = window.open('', '_blank');
        if (!printWindow) {
            if (typeof showToast === 'function') showToast('Please allow popups to print attendance sheet.', 'warning');
            return;
        }

        const dateStr = formatDate(row.date);
        const programCount = new Set(students.map(s => s.technology_id)).size;
        const programLabel = programCount > 1 ? `${programCount} programs` : students[0].tech_name;
        const scopeLabel = filtered ? 'Filtered rows' : state.selectedTechnology ? 'Selected technology' : 'Full register';
        const registerTime = filtered || state.selectedTechnology ? '' : row.lecture_start || row.time;
        const timeStr = escapeHtml([programLabel, row.subject_name, registerTime, scopeLabel].filter(Boolean).join(' · '));
        const total = filtered ? students.length : state.summary.eligible_total;
        const present = students.filter(s => s.status === 'present').length;
        const late = students.filter(s => s.status === 'late').length;
        const absent = students.filter(s => s.status === 'absent').length;
        const unmarked = filtered ? students.filter(s => s.status === 'unmarked').length : state.summary.unmarked;
        const rate = total ? (((present + late) / total) * 100).toFixed(1) + '%' : '—';

        let rowsHtml = '';
        students.forEach((s, idx) => {
            const st = s.status || 'unmarked';
            const checkIn = s.checkin_time ? formatTime(s.checkin_time) : (s.time ? formatTime(s.time) : '—');
            const checkOut = s.checkout_time ? ` / ${formatTime(s.checkout_time)}${Number(s.checkout_is_administrative) === 1 ? ' (Admin)' : ''}` : '';
            const time = `${checkIn}${checkOut}`;
            rowsHtml += `
                <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; text-align:center;">${idx + 1}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd; font-weight:bold;">${escapeHtml(s.name || s.student_name)}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">${escapeHtml(s.roll_no)}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">${escapeHtml(s.tech_name || 'General')}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd; text-align:center;">${time}</td>
                    <td style="padding:6px 10px; border:1px solid #ddd; text-align:center; font-weight:bold; text-transform:uppercase;">${st}</td>
                </tr>
            `;
        });

        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Daily Gate Scan Register - Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</title>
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
                        <h1 class="title">ScholarAIMS Gate Scanner Attendance Register</h1>
                        <div class="meta">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')} · Date: ${dateStr} · ${timeStr}</div>
                    </div>
                </div>
                <div class="kpi-box">
                    <div><strong>Total Strength:</strong> ${total ?? 'Unknown'}</div>
                    <div><strong>Present:</strong> ${present}</div>
                    <div><strong>Late:</strong> ${late}</div>
                    <div><strong>Absent:</strong> ${absent}</div>
                    <div><strong>Unmarked:</strong> ${unmarked ?? '—'}</div><div>Leave ${students.filter(s => s.status === 'leave').length}</div>
                    <div><strong>Turnout Rate:</strong> ${rate}</div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width:40px; text-align:center;">#</th>
                            <th>Student Name</th>
                            <th>Roll Number</th>
                            <th>Program</th>
                            <th style="text-align:center;">Check-in / Check-out</th>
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

    function exportGlobalSessionRecords(format) {
        if (!state.globalModalStudents || !state.currentSessionRow) return;
        const row = state.currentSessionRow;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_global_attendance_preview';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };

        addInput('source', 'global_session_details');
        addInput('doc_type', format);
        addInput('csrf_token', getCsrfToken());
        addInput('technology_id', state.selectedTechnology || row.technology_id || 0);
        if (state.selectedTechnology === '0') addInput('general_only', '1');
        addInput('student_id', row.student_id || 0);
        if (document.querySelector('#globalRecordDetailsModal [data-report-scope]').value === 'shown') {
            if (!state.visibleRows?.length) return window.showToast('No matching students to export.', 'info');
            addInput('visible_students', JSON.stringify(state.visibleRows.map(st => st.student_id)));
        }
        addInput('date', row.date || '');
        addInput('class_name', row.class_name || '');
        addInput('section', row.section || '');

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        if (typeof showToast === 'function') {
            const msg = format === 'pdf'
                ? 'Opening PDF document preview in new tab...'
                : 'Opening CSV preview in new tab...';
            showToast(msg, 'success');
        }
    }

    function exportGlobalRecords(format) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_global_attendance_preview';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };

        addInput('source', 'global_attendance');
        addInput('doc_type', format);
        addInput('csrf_token', getCsrfToken());
        Object.entries(historyOptions()).forEach(([key,value]) => addInput(key,value));
        addInput('start_date', document.getElementById('g-filter-start')?.value || '');
        addInput('end_date', document.getElementById('g-filter-end')?.value || '');
        addInput('technology_id', document.getElementById('g-filter-tech')?.value || '');
        addInput('class_name', document.getElementById('g-filter-class')?.value || '');
        addInput('section', document.getElementById('g-filter-section')?.value || '');
        addInput('student_id', document.getElementById('g-filter-student')?.value || '');
        addInput('status', document.getElementById('g-filter-status')?.value || '');

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        if (typeof showToast === 'function') {
            const msg = format === 'pdf'
                ? 'Opening PDF document preview in new tab...'
                : 'Opening CSV preview in new tab...';
            showToast(msg, 'success');
        }
    }

    function initGlobalRecords() {
        // Form Controls - Filter submission
        $(document).off('click.globalAttFilter').on('click.globalAttFilter', '.js-load-global-history, [data-global-records-action="refresh"]', function (e) {
            e.preventDefault();
            loadGlobalHistory();
        });

        $(document).off('click.globalAttReset').on('click.globalAttReset', '[data-global-records-action="reset-filters"]', function (e) {
            e.preventDefault();
            if (searchField) searchField.value = '';
            document.querySelectorAll('[data-global-attendance-filter-default]').forEach((field) => {
                field.value = field.dataset.globalAttendanceFilterDefault || '';
                if (field.classList.contains('select2-student-filter')) $(field).trigger('change.select2');
            });
            loadGlobalHistory(1);
        });

        const searchInput = document.getElementById('g-table-search');
        if (searchInput) {
            searchInput.onkeydown = function (e) {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                clearTimeout(searchTimer);
            loadGlobalHistory(1);
            };
        }

        // Global Table View Details & Page Navigation Delegation
        $(document).off('click.globalAttDetails').on('click.globalAttDetails', '[data-global-records-action="view-details"]', function (e) {
            e.preventDefault();
            const idx = parseInt(this.dataset.index, 10);
            viewDetails(idx);
        });

        // Modal Interactive KPI filter click delegation
        $(document).off('click.globalKpiFilter').on('click.globalKpiFilter', '.js-global-modal-kpi-filter', function (e) {
            e.preventDefault();
            const status = this.dataset.filterStatus || '';
            const statusSelect = document.getElementById('global-modal-filter-status');
            if (statusSelect) statusSelect.value = status;
            filterGlobalModalTable();
        });

        // Modal Print & Export actions
        $(document).off('click.globalPrintSession').on('click.globalPrintSession', '.js-print-global-modal-session', function (e) {
            e.preventDefault();
            printGlobalSessionDetails();
        });

        $(document).off('click.globalExportCsv').on('click.globalExportCsv', '.js-export-global-modal-session-csv, .js-export-global-modal-session-pdf', function (e) {
            e.preventDefault();
            exportGlobalSessionRecords(this.dataset.format || 'csv');
        });

        $(document).off('click.globalAttExport').on('click.globalAttExport', '[data-global-records-action="export"]', function (e) {
            e.preventDefault();
            exportGlobalRecords(this.dataset.format || 'csv');
        });

        $(document).off('click.globalAttPage').on('click.globalAttPage', '.js-g-page-btn', function (e) {
            if ($(this).closest('.disabled').length) return;
            e.preventDefault();
            const newPage = parseInt(this.dataset.page, 10);
            if (!isNaN(newPage) && newPage >= 1) {
                loadGlobalHistory(newPage);
                const tbl = document.getElementById('globalAttendanceTable');
                if (tbl) tbl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        });

        const pageSizeSelect = document.getElementById('gPageSizeSelect');
        if (pageSizeSelect) {
            pageSizeSelect.onchange = function () {
                state.pageSize = this.value;
                loadGlobalHistory(1);
            };
        }

        // Modal Search & Filter Inputs
        $(document).off('keydown.globalModalFilter', '#global-modal-search').on('keydown.globalModalFilter', '#global-modal-search', function(e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            filterGlobalModalTable();
        });
        $(document).off('change.globalModalFilter', '.js-filter-global-modal-table').on('change.globalModalFilter', '.js-filter-global-modal-table:not(#global-modal-search)', filterGlobalModalTable);

        // Initial Load
        loadGlobalHistory();
    }

    // Bind on DOM ready and SPA navigation
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGlobalRecords);
    } else {
        initGlobalRecords();
    }
})();


