/**
 * ScholarAIMS - Subject Attendance Records Client Controller
 */

(function () {
    'use strict';

    window.AttendanceRecordsState = {
        rawHistoryData: [],
        filteredHistoryData: [],
        modalStudentsData: [],
        currentPage: 1,
        pageSize: 50,
        totalRecords: 0
    };

    const state = window.AttendanceRecordsState;

    let historyVersion = 0, detailVersion = 0, searchTimer;
    const searchField = document.getElementById('record-search');
    const sortKeys = ['date', 'class', 'mix', 'rate'];
    const historyOptions = () => ({
        search: searchField?.value.trim() || '',
        sort: state.sort || 'date', direction: state.direction || 'desc'
    });
    searchField?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { if (searchField.isConnected) loadHistory(1); }, 250);
    });
    document.querySelectorAll('.js-sort-table').forEach(header => {
        header.addEventListener('click', () => {
            const key = sortKeys[Number(header.dataset.column)];
            state.direction = historyOptions().sort === key && historyOptions().direction === 'asc' ? 'desc' : 'asc';
            state.sort = key;
            header.parentElement.querySelectorAll('.sort-icon').forEach(icon => icon.className = 'fas fa-sort sort-icon ms-1');
            header.querySelector('.sort-icon').className = 'fas sort-icon ms-1 fa-sort-' + (state.direction === 'asc' ? 'up' : 'down');
            loadHistory(1);
        });
    });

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
        document.getElementById('stat-avg-attendance').innerText = stats.avg_attendance == null ? '—' : stats.avg_attendance + '%';
        animateNumber('stat-total-sessions', stats.total_sessions || 0);
        document.getElementById('stat-avg-late').innerText = stats.punctuality == null ? '—' : stats.punctuality + '%';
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
            elLateSub.innerHTML = totalSess > 0 && stats.punctuality != null
                ? `<i class="fas fa-check-double text-muted"></i> ${stats.punctuality >= 80 ? 'On track' : 'Below par'}`
                : `<i class="fas fa-clock text-muted"></i> On-time arrivals`;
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

    function renderHistory() {
        const body = document.getElementById('history-body');
        const showingStart = document.getElementById('attPageShowingStart');
        const showingEnd = document.getElementById('attPageShowingEnd');
        const totalEl = document.getElementById('attPageTotalRecords');
        const navEl = document.getElementById('attPaginationNav');

        if (!body) return;

        const localTotal = state.filteredHistoryData.length;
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

            const denom = eligible;
            const rate = row.rate == null ? null : Number(row.rate);

            const pPct = percentClass(denom > 0 ? (present / denom) * 100 : 0);
            const lPct = percentClass(denom > 0 ? (late / denom) * 100 : 0);
            const aPct = percentClass(denom > 0 ? (absent / denom) * 100 : 0);

            html += `
                <tr class="row-hover">
                    <td class="ps-3 ps-md-4 history-date-col">
                        <div class="fw-bold text-dark date-title">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted date-creator">Marked by ${escapeHtml(row.creator || 'System')}</div>
                        <div class="small text-muted date-time">${escapeHtml(row.time || '--')}</div>
                    </td>
                    <td class="history-class-col">
                        <div class="fw-bold text-dark class-title">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted text-wrap history-subject">${escapeHtml([row.tech_name, row.subject_name, row.lecture_start || 'Daily'].join(' · '))}</div>
                    </td>
                    <td class="d-none d-lg-table-cell history-mix-col">
                        <div class="attendance-mix-cell">
                            <div class="attendance-bar">
                                <div class="bar-present" style="width:${denom > 0 ? (present/denom)*100 : 0}%" title="Present: ${present}"></div>
                                <div class="bar-late" style="width:${denom > 0 ? (late/denom)*100 : 0}%" title="Late: ${late}"></div>
                                <div class="bar-absent" style="width:${denom > 0 ? (absent/denom)*100 : 0}%" title="Absent: ${absent}"></div>
                            </div>
                            <div class="mix-stats">
                                <span>${present}P <span class="text-muted opacity-50">/</span> ${late}L <span class="text-muted opacity-50">/</span> ${absent}A · ${row.excused || 0} Excused</span>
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
            if (totalPages <= 1) {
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

    function loadHistory(page = 1) {
        const startInput = document.getElementById('filter-date-start');
        const endInput = document.getElementById('filter-date-end');

        if (startInput && endInput && startInput.value > endInput.value) {
            if (typeof showToast === 'function') showToast('Start date cannot be after end date.', 'danger');
            return;
        }

        const body = document.getElementById('history-body');
        if (body && window.SAOperationalLoaders) window.SAOperationalLoaders.showAttendanceRefreshRows(body);
        else if (body && window.SASkeleton) window.SASkeleton.showRows(body, 5, 'Loading attendance records', 6);

        const version = ++historyVersion;
        state.currentPage = Math.max(1, parseInt(page, 10) || 1);
        const fd = new FormData();
        fd.append('action', 'get_attendance_history');
        fd.append('start_date', document.getElementById('filter-date-start')?.value || '');
        fd.append('end_date', document.getElementById('filter-date-end')?.value || '');
        fd.append('subject_id', document.getElementById('filter-subject')?.value || '');
        fd.append('technology_id', document.getElementById('filter-technology')?.value || '');
        fd.append('class_name', document.getElementById('filter-class')?.value || '');
        fd.append('section', document.getElementById('filter-section')?.value || '');
        fd.append('student_id', document.getElementById('filter-student')?.value || '');
        Object.entries(historyOptions()).forEach(([key,value]) => fd.set(key,value));
        fd.append('page', String(state.currentPage));
        fd.append('limit', String(parseInt(state.pageSize, 10) || 50));
        fd.append('csrf_token', getCsrfToken());

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (version !== historyVersion || !body?.isConnected) return;
                if (body && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(body);
                else if (body && window.SASkeleton) window.SASkeleton.hideRows(body);
                const offcanvasEl = document.getElementById('filterSidebar');
                if (offcanvasEl && typeof bootstrap !== 'undefined') {
                    const oc = bootstrap.Offcanvas.getInstance(offcanvasEl);
                    oc?.hide();
                }

                if (res.success) {
                    state.rawHistoryData = res.history || [];
                    state.totalRecords = parseInt(res.pagination?.total || 0, 10);
                    state.currentPage = parseInt(res.pagination?.page || state.currentPage, 10);
                    renderStats(res.stats);
                    state.filteredHistoryData = state.rawHistoryData;
                    renderHistory();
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
                if (version !== historyVersion || !body?.isConnected) return;
                if (body && window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(body);
                else if (body && window.SASkeleton) window.SASkeleton.hideRows(body);
                console.error('Fetch error:', err);
                if (body) body.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-danger">Server Error or Invalid Response</td></tr>';
                if (typeof showToast === 'function') showToast('Connection error. Please try again.', 'danger');
            });
    }

    function viewDetails(index) {
        const row = state.filteredHistoryData[index];
        if (!row) return;

        const version = ++detailVersion;
        state.currentSessionRow = row;
        state.modalStudentsData = null;
        state.summary = null;
        state.visibleRows = null;

        const modalEl = document.getElementById('recordDetailsModal');
        if (!modalEl) return;
        const controls = modalEl.querySelectorAll('.btn-inspector-action');
        controls.forEach(el => el.disabled = true);
        const scopeSelect = modalEl.querySelector('[data-report-scope]');
        scopeSelect.value = 'all';
        modalEl.querySelector('[data-roster-note]').textContent = '';
        modalEl.querySelector('[data-other-count]').textContent = row.excused || 0;

        let historyModal = null;
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            historyModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        const formattedDate = formatDate(row.date);
        const formattedTime = [row.tech_name, row.subject_name, row.lecture_start || row.time].filter(Boolean).join(' · ');
        document.getElementById('detail-title').innerText = `Class ${row.class_name} ${row.section || ''}`;
        document.getElementById('detail-subtitle').innerText = `${formattedDate} · ${formattedTime}`;

        // Reset filter inputs
        const searchInput = document.getElementById('modal-search');
        if (searchInput) {
            searchInput.value = '';
            searchInput.oninput = filterModalTable;
        }
        const statusSelect = document.getElementById('modal-filter-status');
        if (statusSelect) statusSelect.value = '';
        const techSelect = document.getElementById('modal-filter-technology');
        if (techSelect) techSelect.value = '0';
        const subSelect = document.getElementById('modal-filter-subject');
        if (subSelect) subSelect.value = '';

        // Prepopulate subjects from row
        const rowSubjects = row.subject_name ? [row.subject_name] : [];
        populateModalSubjects([], rowSubjects);

        // Reset KPI active state
        modalEl.querySelectorAll('.js-modal-kpi-filter').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.filterStatus === '');
        });

        // Set initial KPI values from row while loading
        const initialEligible = row.eligible_count ?? '—';
        const initialPresent = parseInt(row.present || 0, 10);
        const initialLate = parseInt(row.late || 0, 10);
        const initialAbsent = parseInt(row.absent || 0, 10);
        const initialUnmarked = row.unmarked_count ?? '—';
        const initialRate = row.rate == null ? '—' : row.rate + '%';

        document.getElementById('detail-total').innerText = initialEligible;
        document.getElementById('detail-present').innerText = initialPresent;
        document.getElementById('detail-late').innerText = initialLate;
        document.getElementById('detail-absent').innerText = initialAbsent;
        document.getElementById('detail-unmarked').innerText = initialUnmarked;
        document.getElementById('detail-rate').innerText = initialRate;

        updateCompletionBadge(document.getElementById('detail-completion-badge'), row.is_complete);

        const body = document.getElementById('detail-body');
        body.replaceChildren();

        if (historyModal) {
            historyModal.show();
        } else if (typeof jQuery !== 'undefined') {
            jQuery(modalEl).modal('show');
        }
        const modalBody = modalEl.querySelector('.modal-inspector-content');
        if (modalBody && modalEl.dataset.rosterLoaderCleanupBound !== '1') {
            modalEl.dataset.rosterLoaderCleanupBound = '1';
            modalEl.addEventListener('hidden.bs.modal', function () {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
            });
        }
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showAttendanceRoster(modalBody);
        else if (window.SASkeleton) window.SASkeleton.show(modalBody, 'ledger', 'Loading attendance session roster');

        const fd = new FormData();
        fd.append('action', 'get_session_details');
        fd.append('technology_id', row.technology_id || 0);
        fd.append('student_id', row.student_id || 0);
        fd.append('date', row.date);
        fd.append('class_name', row.class_name);
        fd.append('section', row.section || '');
        fd.append('subject_id', row.subject_id || 0);
        fd.append('lecture_start', row.lecture_start || '');
        fd.append('csrf_token', getCsrfToken());

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (version !== detailVersion || !modalEl.isConnected) return;
                if (res.success) {
                    state.modalStudentsData = res.students || [];
                    const summary = state.summary = res.summary || {};
                    controls.forEach(el => el.disabled = false);
                    const notice = modalEl.querySelector('[data-roster-note]');
                    notice.textContent = summary.eligible_total == null ? 'Original enrollment unavailable. Showing saved marks only.'
                        : summary.unknown_students ? summary.unknown_students + ' unmarked students cannot be identified from saved records.' : '';
                    modalEl.querySelector('[data-other-count]').textContent = summary.excused || 0;

                    // Update with exact backend summary
                    if (summary.eligible_total !== undefined) {
                        document.getElementById('detail-total').innerText = summary.eligible_total ?? '—';
                        document.getElementById('detail-present').innerText = summary.present ?? 0;
                        document.getElementById('detail-late').innerText = summary.late ?? 0;
                        document.getElementById('detail-absent').innerText = summary.absent ?? 0;
                        document.getElementById('detail-unmarked').innerText = summary.unmarked ?? '—';
                        document.getElementById('detail-rate').innerText = summary.attendance_rate == null ? '—' : summary.attendance_rate + '%';
                        updateCompletionBadge(document.getElementById('detail-completion-badge'), summary.is_complete);
                    }

                    populateModalSubjects(state.modalStudentsData, summary.subjects || rowSubjects);
                    renderModalStudents(state.modalStudentsData);
                    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                    else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
                } else {
                    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                    else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
                    body.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Error loading details.')}</td></tr>`;
                }
            })
            .catch(err => {
                if (version !== detailVersion || !modalEl.isConnected) return;
                console.error(err);
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(modalBody);
                else if (window.SASkeleton) window.SASkeleton.hide(modalBody);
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
        state.visibleRows = students;
        const body = document.getElementById('detail-body');
        if (!body) return;

        const totalEligible = state.summary?.eligible_total ?? (state.modalStudentsData || []).length;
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
        const filtered = document.querySelector('#recordDetailsModal [data-report-scope]').value === 'shown';
        const students = filtered ? state.visibleRows : state.modalStudentsData;
        if (!students?.length) return window.showToast('No matching students to export.', 'info');

        const printWindow = window.open('', '_blank');
        if (!printWindow) {
            if (typeof showToast === 'function') showToast('Please allow popups to print attendance sheet.', 'warning');
            return;
        }

        const dateStr = formatDate(row.date);
        const timeStr = escapeHtml([row.tech_name,row.subject_name,row.lecture_start || row.time,filtered ? 'Filtered rows' : 'Full register'].filter(Boolean).join(' · '));
        const total = filtered ? students.length : state.summary.eligible_total;
        const present = students.filter(s => s.status === 'present').length;
        const late = students.filter(s => s.status === 'late').length;
        const absent = students.filter(s => s.status === 'absent').length;
        const unmarked = filtered ? students.filter(s => s.status === 'unmarked').length : state.summary.unmarked;
        const rate = total ? (((present + late) / total) * 100).toFixed(1) + '%' : '—';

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
                        <div class="meta">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')} · Date: ${dateStr} · ${timeStr}</div>
                    </div>
                </div>
                <div class="kpi-box">
                    <div><strong>Total Strength:</strong> ${total ?? 'Unknown'}</div>
                    <div><strong>Present:</strong> ${present}</div>
                    <div><strong>Late:</strong> ${late}</div>
                    <div><strong>Absent:</strong> ${absent}</div>
                    <div><strong>Unmarked:</strong> ${unmarked ?? '—'}</div><div>Excused ${students.filter(s => s.status === 'excused').length}</div>
                    <div><strong>Turnout Rate:</strong> ${rate}</div>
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
        const filtered = document.querySelector('#recordDetailsModal [data-report-scope]').value === 'shown';
        const students = filtered ? state.visibleRows : state.modalStudentsData;
        if (!students?.length) return window.showToast('No matching students to export.', 'info');

        let csv = 'Date,Lecture Start,Student Name,Roll Number,Class,Section,Program,Subject,Check-in Time,Status\n';
        students.forEach(s => {
            const fields = [row.date, row.lecture_start || 'Daily', s.name || s.student_name, s.roll_no,
                s.class_name || row.class_name, s.section || row.section, s.tech_name, s.subject_name || 'General Attendance',
                s.checkin_time || s.check_in_time || '—', (s.status || 'unmarked').toUpperCase()];
            csv += fields.map(value => {
                const text = String(value ?? '').replace(/"/g, '""');
                return '"' + (/^\s*[=+@-]/.test(text) ? "'" : '') + text + '"';
            }).join(',') + '\n';
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `attendance_session_${row.class_name}_${row.section || 'all'}_${row.date}_${row.subject_id}_${(row.lecture_start || 'daily').replace(':','')}.csv`;
        document.body.appendChild(a);
        a.click();
        window.reportStaffTransfer?.('attendance');
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    function exportAttendance(format) {
        const start = document.getElementById('filter-date-start')?.value || '';
        const end = document.getElementById('filter-date-end')?.value || '';
        const subject = document.getElementById('filter-subject')?.value || '';
        const className = document.getElementById('filter-class')?.value || '';
        const section = document.getElementById('filter-section')?.value || '';
        const studentId = document.getElementById('filter-student')?.value || '';
        const technology = document.getElementById('filter-technology')?.value || '';

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_attendance_preview';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };

        addInput('source', 'attendance_records');
        addInput('doc_type', format);
        addInput('csrf_token', getCsrfToken());
        Object.entries(historyOptions()).forEach(([key,value]) => addInput(key,value));
        addInput('start_date', start);
        addInput('end_date', end);
        addInput('subject_id', subject);
        addInput('class_name', className);
        addInput('section', section);
        addInput('student_id', studentId);
        if (technology > 0) addInput('technology_id', technology);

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

    // Bind Event Listeners with Proper SPA Lifecycle
    if (typeof $ !== 'undefined') {
        $(document).off('.attendanceRecordsModule');

        $(document).on('click.attendanceRecordsModule', '.js-modal-kpi-filter', function () {
            const status = this.dataset.filterStatus || '';
            const statusSelect = document.getElementById('modal-filter-status');
            if (statusSelect) statusSelect.value = status;
            filterModalTable();
        });

        $(document).on('click.attendanceRecordsModule', '.js-print-modal-session', function () {
            printSessionDetails();
        });

        $(document).on('click.attendanceRecordsModule', '.js-export-modal-session-csv', function () {
            exportSessionCSV();
        });

        $(document).on('click.attendanceRecordsModule', '.js-load-history', function () {
            loadHistory(1);
        });

        $(document).on('click.attendanceRecordsModule', '[data-attendance-action="reset-filters"]', function () {
            if (searchField) searchField.value = '';
            document.querySelectorAll('[data-attendance-filter-default]').forEach((field) => {
                field.value = field.dataset.attendanceFilterDefault || '';
                if (field.classList.contains('select2-student-filter')) $(field).trigger('change.select2');
            });
            loadHistory(1);
        });

        $(document).on('click.attendanceRecordsModule', '.js-export-attendance', function (e) {
            e.preventDefault();
            exportAttendance(this.dataset.format);
        });

        $(document).on('click.attendanceRecordsModule', '.js-view-details', function () {
            viewDetails(parseInt(this.dataset.index, 10));
        });

        $(document).on('click.attendanceRecordsModule', '.js-att-page-btn', function () {
            if ($(this).closest('.disabled').length) return;
            const targetPage = parseInt(this.getAttribute('data-page'), 10);
            if (!isNaN(targetPage) && targetPage !== state.currentPage) {
                loadHistory(targetPage);
                const card = document.querySelector('.attendance-history-table-wrap');
                if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        });

        $(document).on('keydown.attendanceRecordsModule', '#modal-search', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            filterModalTable();
        });

        $(document).on('keydown.attendanceRecordsModule', '#record-search', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            clearTimeout(searchTimer);
            loadHistory(1);
        });

        $(document).on('change.attendanceRecordsModule', '.js-filter-modal-table', function () {
            if (this.id !== 'modal-search') filterModalTable();
        });

        $(document).on('change.attendanceRecordsModule', '#attPageSizeSelect', function () {
            state.pageSize = this.value;
            loadHistory(1);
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
                    loadHistory(1);
                });
            });
        }
    }

    initStudentSelect2();
    loadHistory();

})();


