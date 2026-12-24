/**
 * ScholarAIMS - Academic Performance & Gradebook Module Script
 * Handles live analytics charting (Line Trend), HTML Category Breakdown,
 * cascading filter dropdowns, fast client pagination, search, and secure POST export.
 */

(function() {
    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('[data-csrf-token]')?.getAttribute('data-csrf-token') ||
               window.currentCsrfToken ||
               window.performanceCsrfToken ||
               window.csrfToken ||
               '';
    }

    function resolveAjaxUrl(endpoint) {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl(endpoint);
        }
        return endpoint;
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatDateYMD(d) {
        if (!d || !(d instanceof Date) || isNaN(d.getTime())) return '';
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    var trendChart = null;
    var allStudentsData = [];
    var perfCurrentPage = 1;
    var perfPageSize = 10;
    var activeGradeFilter = null;

    window.updateFiltersDynamic = function() {
        const sessEl = document.getElementById('filter-session');
        const session_id = sessEl ? sessEl.value : -1;
        const tech_el = document.getElementById('filter-technology');
        const tech_id = tech_el ? tech_el.value : 0;
        const class_el = document.getElementById('filter-class');
        const class_name = class_el ? class_el.value : '';
        const sec_el = document.getElementById('filter-section');
        const section = sec_el ? sec_el.value : '';
        const stu_el = document.getElementById('filter-student');
        const student_id = stu_el ? stu_el.value : 0;

        const token = getCsrfToken();
        const fd = new FormData();
        fd.append('action', 'get_session_filters');
        fd.append('session_id', session_id);
        fd.append('technology_id', tech_id);
        fd.append('class_name', class_name);
        fd.append('section', section);
        fd.append('csrf_token', token);

        const ajaxUrl = resolveAjaxUrl('performance_ajax.php');

        fetch(ajaxUrl, { 
            method: 'POST', 
            body: fd,
            headers: {
                'X-CSRF-Token': token,
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                const startEl = document.getElementById('filter-date-start');
                const endEl = document.getElementById('filter-date-end');
                if (startEl && !startEl.value && res.dates) startEl.value = res.dates.start;
                if (endEl && !endEl.value && res.dates) endEl.value = res.dates.end;

                if (res.dates && sessEl && sessEl.options && sessEl.selectedIndex >= 0) {
                    const selOpt = sessEl.options[sessEl.selectedIndex];
                    if (selOpt && (!selOpt.getAttribute('data-start') || !selOpt.getAttribute('data-end'))) {
                        selOpt.setAttribute('data-start', res.dates.start || '');
                        selOpt.setAttribute('data-end', res.dates.end || '');
                    }
                }

                if (class_el && res.classes) {
                    let html = '<option value="">All Classes</option>';
                    res.classes.forEach(c => {
                        const safeClass = escapeHtml(c);
                        html += `<option value="${safeClass}" ${class_name === c ? 'selected' : ''}>${safeClass}</option>`;
                    });
                    class_el.innerHTML = html;
                }

                if (sec_el && res.sections) {
                    let html = '<option value="">All Sections</option>';
                    res.sections.forEach(s => {
                        const safeSection = escapeHtml(s);
                        html += `<option value="${safeSection}" ${section === s ? 'selected' : ''}>${safeSection}</option>`;
                    });
                    sec_el.innerHTML = html;
                }

                const type_el = document.getElementById('filter-exam-type');
                if (type_el && res.exam_types) {
                    const current_type = type_el.value || '';
                    let html = '<option value="">All Categories</option>';
                    res.exam_types.forEach(t => {
                        const safeType = escapeHtml(t);
                        html += `<option value="${safeType}" ${current_type === t ? 'selected' : ''}>${safeType}</option>`;
                    });
                    type_el.innerHTML = html;
                }

                if (stu_el && res.students) {
                    let html = '<option value="0">All Students</option>';
                    res.students.forEach(s => {
                        const safeId = escapeHtml(s.id);
                        html += `<option value="${safeId}" ${student_id == s.id ? 'selected' : ''}>${escapeHtml(s.name)}</option>`;
                    });
                    stu_el.innerHTML = html;
                }
                
                updateFilterSummaryUI();
                loadPerformanceHistory();
            }
        })
        .catch(err => console.error('Fetch error for session filters:', err));
    };

    let historyRequest = null;

    window.loadPerformanceHistory = async function() {
        const body = document.getElementById('performanceTableBody');
        if (!body) return;
        historyRequest?.abort();
        const request = new AbortController();
        historyRequest = request;
        const timer = setTimeout(() => request.abort(), 30000);
        const current = () => historyRequest === request && body.isConnected;
        let failure = '';
        try {
            window.SAOperationalLoaders?.showPerformanceAnalyticsRows(body);
            const token = getCsrfToken();
            const fd = new FormData();
            fd.append('action', 'get_performance_history');
            fd.append('csrf_token', token);

            const sessEl = document.getElementById('filter-session');
            const startEl = document.getElementById('filter-date-start');
            const endEl = document.getElementById('filter-date-end');
            const typeEl = document.getElementById('filter-exam-type');
            const classEl = document.getElementById('filter-class');
            const secEl = document.getElementById('filter-section');
            const techEl = document.getElementById('filter-technology');
            const stuEl = document.getElementById('filter-student');

            if (sessEl) fd.append('session_id', sessEl.value);
            if (startEl) fd.append('start_date', startEl.value);
            if (endEl) fd.append('end_date', endEl.value);
            if (typeEl && typeEl.value) fd.append('exam_type', typeEl.value);
            if (classEl && classEl.value) fd.append('class_name', classEl.value);
            if (secEl && secEl.value) fd.append('section', secEl.value);
            if (techEl && techEl.value > 0) fd.append('technology_id', techEl.value);
            if (stuEl && stuEl.value) fd.append('student_id', stuEl.value);

            const ajaxUrl = resolveAjaxUrl('performance_ajax.php');

            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: fd,
                signal: request.signal,
                headers: { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' }
            });
            const res = await response.json();
            if (!current()) return;
            if (response.ok && res.success) {
                body.querySelector('#retryPerformance')?.remove();
                renderStats(res.stats || {});
                renderCategoryBreakdown(res.stats?.category_breakdown || []);
                renderGradeDistribution(res.stats?.grade_distribution || [], res.stats || {});
                allStudentsData = res.students || [];
                perfCurrentPage = 1;
                activeGradeFilter = null;
                updateGradeFilterUI();
                renderPerformanceView();
                renderCharts(res.stats || {});
            } else {
                failure = res.message || 'Could not load performance data.';
            }
        } catch (err) {
            if (!current()) return;
            failure = request.signal.aborted
                ? 'Performance data took too long to load. Try a smaller class or program.'
                : 'Could not load performance data. Please try again.';
        } finally {
            clearTimeout(timer);
            if (current()) {
                historyRequest = null;
                window.SAOperationalLoaders?.hideTableRows(body);
                document.querySelectorAll('.performance-page-wrap > :is(#perf-stats-container, .perf-chart-row, #gradeDistributionWidget)')
                    .forEach(panel => panel.classList.toggle('d-none', Boolean(failure)));
                if (failure) {
                    document.getElementById('performancePager')?.classList.add('d-none');
                    allStudentsData = [];
                    activeGradeFilter = null;
                    body.innerHTML = `<tr><td colspan="6" class="text-center py-5">
                        <div role="alert" class="text-danger mb-3">${escapeHtml(failure)}</div>
                        <button type="button" class="btn btn-outline-primary rounded-pill" id="retryPerformance">Retry</button>
                    </td></tr>`;
                }
            }
        }
    };

    function fmtPct(val) {
        if (val === null || val === undefined || val === '') return '\u2014';
        return Number(val).toFixed(1) + '%';
    }

    function renderStats(stats) {
        const elAvg = document.getElementById('stat-avg');
        const elPassRate = document.getElementById('stat-pass-rate');
        const elRiskCount = document.getElementById('stat-risk-count');
        const elCoverage = document.getElementById('stat-coverage');
        const elTop = document.getElementById('stat-top');

        const elAvgSub = document.getElementById('stat-avg-sub');
        const elPassSub = document.getElementById('stat-pass-sub');
        const elRiskSub = document.getElementById('stat-risk-sub');
        const elCoverageSub = document.getElementById('stat-coverage-sub');
        const elTopSub = document.getElementById('stat-top-sub');

        if (elAvg) elAvg.innerText = fmtPct(stats.avg);
        if (elPassRate) elPassRate.innerText = fmtPct(stats.pass_rate);
        if (elRiskCount) elRiskCount.innerText = stats.at_risk_count !== undefined ? stats.at_risk_count : '\u2014';
        if (elCoverage) elCoverage.innerText = fmtPct(stats.coverage);
        
        if (elTop) {
            const topName = stats.top_performer || '\u2014';
            elTop.innerText = topName;
            elTop.setAttribute('title', topName !== '\u2014' ? topName : 'Top Performer');
        }

        const assessedCount = stats.assessed_count || 0;
        const totalEnrolled = stats.total_enrolled || 0;
        
        if (elAvgSub) elAvgSub.innerHTML = assessedCount > 0 ? `<i class="fas fa-users text-muted"></i> ${assessedCount} assessed` : `<i class="fas fa-circle-info text-muted"></i> No graded assessments`;
        if (elPassSub) elPassSub.innerHTML = assessedCount > 0 ? `<i class="fas fa-check-double text-muted"></i> ${stats.pass_rate >= 50 ? 'On track' : 'Below par'}` : `<i class="fas fa-users text-muted"></i> No evidence`;
        
        if (elRiskSub) {
            if (stats.at_risk_count > 0) {
                elRiskSub.innerHTML = `<i class="fas fa-shield-halved"></i> Intervention needed`;
                elRiskSub.className = 'perf-kpi-context text-danger';
            } else {
                elRiskSub.innerHTML = `<i class="fas fa-shield text-muted"></i> Good standing`;
                elRiskSub.className = 'perf-kpi-context';
            }
        }
        if (elCoverageSub) elCoverageSub.innerHTML = `<i class="fas fa-tasks text-muted"></i> Overall completion`;
        if (elTopSub) elTopSub.innerHTML = assessedCount > 0 ? `<i class="fas fa-star text-muted"></i> Highest verified score` : `<i class="fas fa-star text-muted"></i> Insufficient evidence`;
    }

    function renderCategoryBreakdown(categories) {
        const container = document.getElementById('categoryBreakdownContainer');
        const emptyState = document.getElementById('categoryEmptyState');
        if (!container) return;
        
        if (!categories || categories.length === 0) {
            if (emptyState) emptyState.classList.remove('d-none');
            // Remove existing items
            container.querySelectorAll('.perf-breakdown-item').forEach(el => el.remove());
            return;
        }

        if (emptyState) emptyState.classList.add('d-none');
        
        // Remove existing items
        container.querySelectorAll('.perf-breakdown-item').forEach(el => el.remove());

        let html = '';
        categories.forEach(cat => {
            const safeName = escapeHtml(cat.name);
            const avg = cat.average || 0;
            const weight = cat.weight || 0;
            html += `
                <div class="perf-breakdown-item">
                    <div class="perf-breakdown-header">
                        <span class="perf-breakdown-name">${safeName} <span class="badge bg-light text-dark ms-2 fw-normal">${weight}% w.</span></span>
                        <span class="perf-breakdown-meta fw-bold">${fmtPct(avg)}</span>
                    </div>
                    <div class="perf-progress-track">
                        <div class="perf-progress-fill" data-progress="${avg}"></div>
                    </div>
                </div>
            `;
        });
        
        container.insertAdjacentHTML('beforeend', html);
        
        // Trigger animations via safe DOM manipulation
        container.querySelectorAll('.perf-progress-fill').forEach(el => {
            const pct = Math.min(100, Math.max(0, parseFloat(el.getAttribute('data-progress')) || 0));
            el.style.width = '0%';
            setTimeout(() => { el.style.width = pct + '%'; }, 50);
        });
    }

    function renderGradeDistribution(gradeDist, stats) {
        const barContainer = document.getElementById('gradeSegmentedBar');
        const emptyState = document.getElementById('gradeDistEmptyState');
        const gridContainer = document.getElementById('gradePillGrid');
        const assessedCountEl = document.getElementById('gradeDistAssessedCount');
        const totalCountEl = document.getElementById('gradeDistTotalCount');

        const assessedCount = (stats && stats.assessed_count !== undefined) ? stats.assessed_count : 0;
        const totalCount = (stats && stats.total_enrolled !== undefined) ? stats.total_enrolled : 0;

        if (assessedCountEl) assessedCountEl.textContent = assessedCount;
        if (totalCountEl) totalCountEl.textContent = totalCount;

        if (!gridContainer) return;

        const defaultBands = [
            { grade: 'A+', label: '90% - 100%', count: 0, percentage: 0 },
            { grade: 'A',  label: '80% - 89.9%', count: 0, percentage: 0 },
            { grade: 'B',  label: '70% - 79.9%', count: 0, percentage: 0 },
            { grade: 'C',  label: '60% - 69.9%', count: 0, percentage: 0 },
            { grade: 'D',  label: '50% - 59.9%', count: 0, percentage: 0 },
            { grade: 'F',  label: '< 50%',       count: 0, percentage: 0 }
        ];

        const bands = (Array.isArray(gradeDist) && gradeDist.length > 0) ? gradeDist : defaultBands;

        // 1. Render Segmented Bar
        if (barContainer) {
            if (assessedCount === 0) {
                barContainer.innerHTML = '';
                barContainer.classList.add('d-none');
                if (emptyState) emptyState.classList.remove('d-none');
            } else {
                if (emptyState) emptyState.classList.add('d-none');
                barContainer.classList.remove('d-none');
                barContainer.innerHTML = '';

                bands.forEach(b => {
                    if (b.count > 0) {
                        const gradeClassKey = String(b.grade).toLowerCase().replace('+', '-plus');
                        const isActive = activeGradeFilter === b.grade;
                        const pct = b.percentage || 0;
                        const safeGrade = String(b.grade);
                        const safeLabel = String(b.label || '');

                        const seg = document.createElement('div');
                        seg.className = `perf-grade-segment perf-grade-seg-${gradeClassKey}${isActive ? ' active' : ''}`;
                        seg.setAttribute('data-grade', safeGrade);
                        seg.setAttribute('title', `${safeGrade} (${safeLabel}): ${b.count} student${b.count === 1 ? '' : 's'} (${pct}%)`);
                        seg.style.width = pct + '%';
                        barContainer.appendChild(seg);
                    }
                });
            }
        }

        // 2. Render Cards Grid
        let gridHtml = '';
        bands.forEach(b => {
            const gradeClassKey = String(b.grade).toLowerCase().replace('+', '-plus');
            const isActive = activeGradeFilter === b.grade;
            const safeGrade = escapeHtml(b.grade);
            const safeLabel = escapeHtml(b.label);
            const pct = b.percentage !== undefined ? b.percentage : 0;
            gridHtml += `
                <div class="perf-grade-card ${isActive ? 'active' : ''}" data-grade="${safeGrade}" role="button" tabindex="0" title="Filter by Grade ${safeGrade}">
                    <span class="perf-grade-badge perf-grade-badge-${gradeClassKey}">${safeGrade}</span>
                    <span class="perf-grade-count">${b.count || 0}</span>
                    <span class="perf-grade-pct">${pct}%</span>
                    <span class="perf-grade-range">${safeLabel}</span>
                </div>
            `;
        });
        gridContainer.innerHTML = gridHtml;

        updateGradeFilterUI();
    }

    function updateGradeFilterUI() {
        const btnClear = document.getElementById('btnClearGradeFilter');
        if (btnClear) {
            btnClear.classList.toggle('d-none', !activeGradeFilter);
        }

        document.querySelectorAll('.perf-grade-card').forEach(el => {
            const g = el.getAttribute('data-grade');
            el.classList.toggle('active', !!activeGradeFilter && g === activeGradeFilter);
        });

        document.querySelectorAll('.perf-grade-segment').forEach(el => {
            const g = el.getAttribute('data-grade');
            el.classList.toggle('active', !!activeGradeFilter && g === activeGradeFilter);
        });
    }

    function ensureChartJsLoaded() {
        if (typeof window.Chart !== 'undefined') {
            return Promise.resolve(window.Chart);
        }
        if (window.__chartJsLoadingPromise) {
            return window.__chartJsLoadingPromise;
        }
        window.__chartJsLoadingPromise = new Promise(function(resolve, reject) {
            const script = document.createElement('script');
            const nonceTag = document.querySelector('script[nonce]');
            if (nonceTag && nonceTag.nonce) {
                script.nonce = nonceTag.nonce;
            }
            script.src = 'assets/vendors/chart.js/chart.umd.js';
            script.onload = function() {
                resolve(window.Chart);
            };
            script.onerror = function(err) {
                console.warn('Failed to dynamically load Chart.js:', err);
                reject(err);
            };
            document.head.appendChild(script);
        });
        return window.__chartJsLoadingPromise;
    }

    function renderCharts(stats) {
        ensureChartJsLoaded().then(function() {
            if (typeof Chart === 'undefined') return;

            const trendCanvas = document.getElementById('performanceTrendChart');
            const emptyState = document.getElementById('trendChartEmptyState');
            if (trendCanvas) {
                const labels = stats.trend_labels || [];
                const data = stats.trend_data || [];
                
                if (labels.length === 0) {
                    if (trendChart instanceof Chart) trendChart.destroy();
                    trendCanvas.classList.add('d-none');
                    if (emptyState) emptyState.classList.remove('d-none');
                    return;
                }
                
                trendCanvas.classList.remove('d-none');
                if (emptyState) emptyState.classList.add('d-none');

                const trendCtx = trendCanvas.getContext('2d');
                if (trendChart instanceof Chart) {
                    trendChart.destroy();
                }
                
                const gradient = trendCtx.createLinearGradient(0, 0, 0, 300);
                gradient.addColorStop(0, 'rgba(79, 70, 229, 0.2)');
                gradient.addColorStop(1, 'rgba(79, 70, 229, 0)');

                trendChart = new Chart(trendCtx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Average Performance',
                            data: data,
                            borderColor: '#4f46e5',
                            backgroundColor: gradient,
                            borderWidth: 3,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#4f46e5',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: 'rgba(15, 23, 42, 0.9)',
                                padding: 12,
                                cornerRadius: 8,
                                callbacks: {
                                    label: function(context) {
                                        return context.parsed.y + '%';
                                    }
                                }
                            }
                        },
                        scales: { 
                            y: { 
                                beginAtZero: true, 
                                max: 100,
                                grid: { color: 'rgba(0,0,0,0.05)', borderDash: [5, 5] },
                                border: { display: false }
                            },
                            x: {
                                grid: { display: false },
                                border: { display: false }
                            }
                        },
                        interaction: {
                            intersect: false,
                            mode: 'index',
                        },
                    }
                });
            }
        }).catch(function(e) {
            console.error('Chart.js render error:', e);
        });
    }

    function getFilteredStudents() {
        const query = (document.getElementById('rosterSearch')?.value || '').toLowerCase().trim();
        let filtered = allStudentsData;
        if (activeGradeFilter) {
            filtered = filtered.filter(s => s.grade === activeGradeFilter);
        }
        if (!query) return filtered;
        return filtered.filter(s => {
            const name = (s.name || '').toLowerCase();
            const roll = (s.roll_no || '').toLowerCase();
            const cls = (s.class_name || '').toLowerCase();
            return name.includes(query) || roll.includes(query) || cls.includes(query);
        });
    }

    function renderPerformanceView() {
        if (document.getElementById('retryPerformance')) return;
        const filtered = getFilteredStudents();
        const totalRecords = filtered.length;
        const totalPages = Math.ceil(totalRecords / perfPageSize) || 1;
        perfCurrentPage = Math.max(1, Math.min(perfCurrentPage, totalPages));

        const offset = (perfCurrentPage - 1) * perfPageSize;
        const pagedData = filtered.slice(offset, offset + perfPageSize);

        renderPerformanceTable(pagedData, totalRecords);
        renderPerformancePager(totalRecords, totalPages);
    }

    function renderPerformancePager(totalRecords, totalPages) {
        const pager = document.getElementById('performancePager');
        const summary = document.getElementById('performancePageSummary');
        const numbers = document.getElementById('performancePageNumbers');
        const prev = document.getElementById('performancePrevPage');
        const next = document.getElementById('performanceNextPage');
        if (!pager || !summary || !numbers || !prev || !next) return;

        if (totalRecords <= perfPageSize) {
            pager.classList.add('d-none');
            return;
        }

        const start = ((perfCurrentPage - 1) * perfPageSize) + 1;
        const end = Math.min(totalRecords, perfCurrentPage * perfPageSize);
        pager.classList.remove('d-none');
        summary.textContent = `Showing ${start}-${end} of ${totalRecords} students`;
        prev.disabled = perfCurrentPage <= 1;
        next.disabled = perfCurrentPage >= totalPages;

        const pages = [];
        const first = Math.max(1, perfCurrentPage - 2);
        const last = Math.min(totalPages, first + 4);
        for (let i = Math.max(1, last - 4); i <= last; i++) pages.push(i);

        numbers.innerHTML = pages.map(page => `
            <button type="button" class="perf-page-number${page === perfCurrentPage ? ' active' : ''}" data-page="${page}" aria-label="Page ${page}">${page}</button>
        `).join('');
    }

    function renderPerformanceTable(data, totalCount) {
        const body = document.getElementById('performanceTableBody');
        if (!body) return;
        if (!data || data.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <i class="fas fa-user-slash text-muted mb-3 fs-1"></i>
                            <h6 class="fw-bold text-secondary mb-1">${totalCount === 0 ? 'No Data Available' : 'No matches found'}</h6>
                            <p class="text-muted small mb-0">${totalCount === 0 ? 'Adjust filters to see results.' : 'Try a different search term or clear the grade filter.'}</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        data.forEach(s => {
            const safeName = escapeHtml(s.name || 'Student');
            const safeRoll = escapeHtml(s.roll_no || 'N/A');
            const safeClass = escapeHtml(s.class_name || '');
            const safeSection = s.section ? escapeHtml(s.section) : '-';

            const avg = s.academic_average !== null ? s.academic_average : null;
            let avgDisplay = fmtPct(avg);
            let avgClass = 'perf-avg-muted';
            if (avg !== null) {
                if (avg >= 80) avgClass = 'perf-avg-high';
                else if (avg >= 50) avgClass = 'perf-avg-mid';
                else avgClass = 'perf-avg-low';
            }

            const gradeBand = s.grade && s.grade !== '-' ? s.grade : '';
            const gradePillHtml = gradeBand ? `<span class="perf-grade-pill perf-grade-badge-${escapeHtml(String(gradeBand).toLowerCase().replace('+', '-plus'))} ms-1" title="Grade ${escapeHtml(gradeBand)}">${escapeHtml(gradeBand)}</span>` : '';

            const riskStatus = s.risk_status || 'Insufficient Data';
            let riskBadgeClass = 'perf-badge-muted';
            if (riskStatus === 'At Risk') riskBadgeClass = 'perf-badge-danger';
            else if (riskStatus === 'Good Standing') riskBadgeClass = 'perf-badge-success';
            
            const covDisplay = fmtPct(s.assessment_coverage);

            html += `
                <tr class="perf-student-row">
                    <td class="perf-student-cell perf-student-clickable" data-student-id="${s.id}" data-student-token="${encodeURIComponent(s.student_token || '')}" data-label="Student" title="Click for Quick Snapshot">
                        <div class="d-flex align-items-center gap-3">
                            <div class="perf-avatar">${safeName.charAt(0)}</div>
                            <div>
                                <div class="fw-bold text-dark perf-student-name">${safeName}</div>
                                <div class="small text-muted">Roll: ${safeRoll}</div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Class">
                        <span class="badge bg-light text-dark border">${safeClass} (${safeSection})</span>
                    </td>
                    <td data-label="Average" class="fw-bold ${avgClass}">
                        <div class="d-inline-flex align-items-center">
                            <span>${avgDisplay}</span>
                            ${gradePillHtml}
                        </div>
                    </td>
                    <td data-label="Coverage" class="text-muted fw-bold">
                        ${covDisplay}
                    </td>
                    <td data-label="Status">
                        <span class="perf-badge ${riskBadgeClass}">
                            ${riskStatus === 'At Risk' ? '<i class="fas fa-triangle-exclamation me-1"></i>' : ''}
                            ${escapeHtml(riskStatus)}
                        </span>
                    </td>
                    <td class="text-end" data-label="Actions">
                        <button type="button" class="btn btn-sm btn-outline-info rounded-circle me-1 btn-quick-preview" data-student-id="${s.id}" data-student-token="${encodeURIComponent(s.student_token || '')}" title="Quick Snapshot">
                            <i class="fas fa-eye"></i>
                        </button>
                        <button type="button" data-module="student_performance_view.php?student_token=${encodeURIComponent(s.student_token || '')}&from=performance.php" class="btn btn-sm btn-outline-primary rounded-circle view-report-btn js-btn-load-module" title="View Student Report">
                            <i class="fas fa-arrow-right"></i>
                        </button>
                    </td>
                </tr>
            `;
        });
        body.innerHTML = html;
    }

    window.exportPerformance = function(format) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_performance_preview';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };

        const getVal = (id) => {
            const el = document.getElementById(id);
            return el ? el.value : '';
        };

        addInput('source', 'performance');
        addInput('doc_type', format);
        addInput('csrf_token', getCsrfToken());
        addInput('session_id', getVal('filter-session') || -1);
        addInput('start_date', getVal('filter-date-start'));
        addInput('end_date', getVal('filter-date-end'));
        addInput('exam_type', getVal('filter-exam-type'));
        addInput('class_name', getVal('filter-class'));
        addInput('section', getVal('filter-section'));
        addInput('student_id', getVal('filter-student') || 0);

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
        
        if (typeof showToast === 'function') {
            const msg = format === 'pdf' 
                ? 'Opening PDF document preview in new tab...'
                : 'Opening CSV preview in new tab...';
            showToast(msg, 'success');
        }
    };

    $(document).off('.performanceModule');
    $(document).on('click.performanceModule', '#retryPerformance', window.loadPerformanceHistory);

    $(document).on('click.performanceModule', '#btnExportPdf', function(e) { e.preventDefault(); exportPerformance('pdf'); });
    $(document).on('click.performanceModule', '#btnExportCsv', function(e) { e.preventDefault(); exportPerformance('csv'); });

    $(document).on('change.performanceModule', '.performance-page-wrap #filter-session, .performance-page-wrap #filter-technology, .performance-page-wrap #filter-class, .performance-page-wrap #filter-section', function() {
        $('.perf-date-preset-btn').removeClass('active');
        updateFiltersDynamic();
        updateFilterSummaryUI();
    });
    
    $(document).on('change.performanceModule', '#filter-exam-type', function() {
        loadPerformanceHistory(); // Exam type doesn't need to cascade other filters
        updateFilterSummaryUI();
    });

    $(document).on('click.performanceModule', '#btnApplyPerfFilters', function() {
        loadPerformanceHistory();
        const offcanvas = document.getElementById('filterSidebar') || document.getElementById('performanceFiltersOffcanvas');
        if (offcanvas && typeof bootstrap !== 'undefined' && bootstrap.Offcanvas) {
            const bsOffcanvas = bootstrap.Offcanvas.getInstance(offcanvas);
            if (bsOffcanvas) bsOffcanvas.hide();
        }
    });

    $(document).on('submit.performanceModule', '#performanceFilterForm', function(e) {
        e.preventDefault();
        loadPerformanceHistory();
    });

    $(document).on('click.performanceModule', '#btnResetPerfFilters', function(e) {
        e.preventDefault();
        const startEl = document.getElementById('filter-date-start');
        const endEl = document.getElementById('filter-date-end');
        if (document.getElementById('filter-session')) document.getElementById('filter-session').value = '-1';
        if (document.getElementById('filter-exam-type')) document.getElementById('filter-exam-type').value = '';
        if (document.getElementById('filter-technology')) document.getElementById('filter-technology').value = '0';
        if (document.getElementById('filter-class')) document.getElementById('filter-class').value = '';
        if (document.getElementById('filter-section')) document.getElementById('filter-section').value = '';
        if (startEl) startEl.value = startEl.defaultValue || '';
        if (endEl) endEl.value = endEl.defaultValue || '';
        if (document.getElementById('rosterSearch')) document.getElementById('rosterSearch').value = '';
        $('.perf-date-preset-btn').removeClass('active');
        activeGradeFilter = null;
        updateGradeFilterUI();
        updateFiltersDynamic();
        initDatePresets();
        updateFilterSummaryUI();
    });

    // ────────────────────────────────────────────────────────────────
    // Date Preset Filters & Active Scope Summary (Chunk C)
    // ────────────────────────────────────────────────────────────────
    function updateFilterSummaryUI() {
        const parts = [];

        // 1. Session
        const sessEl = document.getElementById('filter-session');
        if (sessEl && sessEl.selectedIndex >= 0) {
            const sVal = sessEl.value;
            const sText = sessEl.options[sessEl.selectedIndex].text.trim();
            if (sVal === '-1' || sText.toLowerCase().includes('all session')) {
                parts.push('All Sessions');
            } else {
                parts.push(sText.toLowerCase().startsWith('session') ? sText : `Session ${sText}`);
            }
        }

        // 2. Technology / Program
        const techEl = document.getElementById('filter-technology');
        if (techEl && techEl.selectedIndex >= 0 && techEl.value !== '0' && techEl.value !== '') {
            let tText = techEl.options[techEl.selectedIndex].text.trim();
            if (tText.includes(' - ')) {
                const split = tText.split(' - ');
                tText = split[split.length - 1].trim();
            }
            parts.push(tText);
        }

        // 3. Class & Section
        const classEl = document.getElementById('filter-class');
        const secEl = document.getElementById('filter-section');
        const cVal = classEl ? classEl.value.trim() : '';
        const secVal = secEl ? secEl.value.trim() : '';

        if (cVal && secVal) {
            parts.push(`${cVal} (${secVal})`);
        } else if (cVal) {
            parts.push(`Class ${cVal}`);
        } else if (secVal) {
            parts.push(`Section ${secVal}`);
        }

        // 4. Category
        const typeEl = document.getElementById('filter-exam-type');
        if (typeEl && typeEl.value.trim()) {
            parts.push(typeEl.value.trim());
        }

        // 5. Date Preset or Custom Date Range
        const activePresetBtn = document.querySelector('.perf-date-preset-btn.active');
        if (activePresetBtn) {
            parts.push(activePresetBtn.textContent.trim());
        } else {
            const startVal = document.getElementById('filter-date-start')?.value.trim();
            const endVal = document.getElementById('filter-date-end')?.value.trim();
            if (startVal && endVal) {
                parts.push(`${startVal} to ${endVal}`);
            } else if (startVal) {
                parts.push(`From ${startVal}`);
            } else if (endVal) {
                parts.push(`Up to ${endVal}`);
            }
        }

        const summaryText = parts.join(' • ');
        const textEl = document.getElementById('perfFilterSummaryText');
        const mobileTextEl = document.getElementById('perfMobileFilterSummaryText');
        if (textEl) textEl.textContent = summaryText || 'No active filters';
        if (mobileTextEl) mobileTextEl.textContent = summaryText || 'No active filters';
    }

    function initDatePresets() {
        const startEl = document.getElementById('filter-date-start');
        const endEl = document.getElementById('filter-date-end');
        if (!startEl || !endEl) return;

        const startVal = (startEl.value || '').trim();
        const endVal = (endEl.value || '').trim();
        if (!startVal || !endVal) return;

        const sessSelect = document.getElementById('filter-session');
        const selectedOpt = sessSelect && sessSelect.selectedIndex >= 0 ? sessSelect.options[sessSelect.selectedIndex] : null;
        const sessionStart = (selectedOpt?.getAttribute('data-start') || sessSelect?.getAttribute('data-active-start') || '').trim();
        const sessionEnd = (selectedOpt?.getAttribute('data-end') || sessSelect?.getAttribute('data-active-end') || '').trim();

        $('.perf-date-preset-btn').removeClass('active');

        // 1. Current Session
        if (sessionStart && sessionEnd && startVal === sessionStart && endVal === sessionEnd) {
            $('.perf-date-preset-btn[data-preset="current-session"]').addClass('active');
            return;
        }

        // 2. This Month
        const now = new Date();
        const firstDay = formatDateYMD(new Date(now.getFullYear(), now.getMonth(), 1));
        const lastDay = formatDateYMD(new Date(now.getFullYear(), now.getMonth() + 1, 0));
        if (startVal === firstDay && endVal === lastDay) {
            $('.perf-date-preset-btn[data-preset="this-month"]').addClass('active');
            return;
        }

        // 3. Last 30 Days
        const past30 = formatDateYMD(new Date(now.getFullYear(), now.getMonth(), now.getDate() - 29));
        const todayStr = formatDateYMD(now);
        if (startVal === past30 && endVal === todayStr) {
            $('.perf-date-preset-btn[data-preset="last-30"]').addClass('active');
            return;
        }
    }

    function applyDatePreset(preset) {
        const startEl = document.getElementById('filter-date-start');
        const endEl = document.getElementById('filter-date-end');
        if (!startEl || !endEl) return;

        const now = new Date();
        const sessSelect = document.getElementById('filter-session');
        const selectedOpt = sessSelect && sessSelect.selectedIndex >= 0 ? sessSelect.options[sessSelect.selectedIndex] : null;

        let sessionStart = (selectedOpt && selectedOpt.getAttribute('data-start')) ? selectedOpt.getAttribute('data-start') : '';
        let sessionEnd = (selectedOpt && selectedOpt.getAttribute('data-end')) ? selectedOpt.getAttribute('data-end') : '';

        if (!sessionStart && sessSelect) {
            sessionStart = sessSelect.getAttribute('data-active-start') || '';
        }
        if (!sessionEnd && sessSelect) {
            sessionEnd = sessSelect.getAttribute('data-active-end') || '';
        }

        let newStart = '';
        let newEnd = '';

        switch (preset) {
            case 'current-session':
                if (sessionStart && sessionEnd) {
                    newStart = sessionStart;
                    newEnd = sessionEnd;
                } else {
                    newStart = `${now.getFullYear()}-01-01`;
                    newEnd = `${now.getFullYear()}-12-31`;
                }
                break;

            case 'last-30': {
                const pastDate = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 29);
                newStart = formatDateYMD(pastDate);
                newEnd = formatDateYMD(now);
                break;
            }

            case 'this-month': {
                const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
                const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
                newStart = formatDateYMD(firstDay);
                newEnd = formatDateYMD(lastDay);
                break;
            }

            case 'full-year': {
                if (sessionStart && /^\d{4}-\d{2}-\d{2}$/.test(sessionStart)) {
                    newStart = sessionStart;
                    if (sessionEnd && /^\d{4}-\d{2}-\d{2}$/.test(sessionEnd)) {
                        newEnd = sessionEnd;
                    } else {
                        const parts = sessionStart.split('-');
                        const sYear = parseInt(parts[0], 10);
                        const sMonth = parseInt(parts[1], 10) - 1;
                        const sDay = parseInt(parts[2], 10);
                        const eDate = new Date(sYear + 1, sMonth, sDay - 1);
                        newEnd = formatDateYMD(eDate);
                    }
                } else {
                    newStart = `${now.getFullYear()}-01-01`;
                    newEnd = `${now.getFullYear()}-12-31`;
                }
                break;
            }

            default:
                return;
        }

        if (newStart && newEnd) {
            startEl.value = newStart;
            endEl.value = newEnd;

            $('.perf-date-preset-btn').removeClass('active');
            $(`.perf-date-preset-btn[data-preset="${preset}"]`).addClass('active');

            updateFilterSummaryUI();
            loadPerformanceHistory();
        }
    }

    $(document).on('click.performanceModule', '.perf-date-preset-btn', function(e) {
        e.preventDefault();
        const preset = $(this).data('preset');
        if (preset) {
            applyDatePreset(preset);
        }
    });

    $(document).on('change.performanceModule input.performanceModule', '.performance-page-wrap #filter-date-start, .performance-page-wrap #filter-date-end', function() {
        $('.perf-date-preset-btn').removeClass('active');
        updateFilterSummaryUI();
    });

    // Grade Distribution Widget Event Handlers
    $(document).on('click.performanceModule', '.perf-grade-card, .perf-grade-segment', function(e) {
        e.preventDefault();
        const selectedGrade = $(this).data('grade');
        if (!selectedGrade) return;

        if (activeGradeFilter === selectedGrade) {
            activeGradeFilter = null;
        } else {
            activeGradeFilter = selectedGrade;
        }
        updateGradeFilterUI();
        perfCurrentPage = 1;
        renderPerformanceView();
    });

    $(document).on('keydown.performanceModule', '.perf-grade-card', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    $(document).on('click.performanceModule', '#btnClearGradeFilter', function(e) {
        e.preventDefault();
        activeGradeFilter = null;
        updateGradeFilterUI();
        perfCurrentPage = 1;
        renderPerformanceView();
    });

    $(document).on('click.performanceModule', '#performancePrevPage', function(e) {
        e.preventDefault();
        if (perfCurrentPage > 1) {
            perfCurrentPage--;
            renderPerformanceView();
        }
    });

    $(document).on('click.performanceModule', '#performanceNextPage', function(e) {
        e.preventDefault();
        const totalPages = Math.ceil(getFilteredStudents().length / perfPageSize) || 1;
        if (perfCurrentPage < totalPages) {
            perfCurrentPage++;
            renderPerformanceView();
        }
    });

    $(document).on('click.performanceModule', '.perf-page-number', function(e) {
        e.preventDefault();
        const page = parseInt(this.getAttribute('data-page'), 10);
        if (!Number.isNaN(page)) {
            perfCurrentPage = page;
            renderPerformanceView();
        }
    });

    $(document).on('keydown.performanceModule', '#rosterSearch', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            perfCurrentPage = 1;
            renderPerformanceView();
        }
    });

    $(document).on('click.performanceModule', '#kpiCardRisk, #btnOpenRiskPolicyModal', function(e) {
        e.preventDefault();
        const modal = document.getElementById('academicRiskModal');
        if (modal && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }
    });

    // Toggle rule sub-options state
    $(document).on('change.performanceModule', '.risk-toggle', function() {
        const container = $(this).closest('.tab-pane, .risk-rule-card');
        const subOptions = container.find('.risk-sub-options');
        if (this.checked) {
            subOptions.removeClass('risk-disabled');
        } else {
            subOptions.addClass('risk-disabled');
        }
    });

    // Auto-focus input when custom radio is checked
    $(document).on('change.performanceModule', 'input[name="min_average_source"]', function() {
        if (this.value === 'custom') {
            $('#custom_min_average, #custom_min_average_card').focus();
        }
    });

    $(document).on('change.performanceModule', 'input[name="min_attendance_source"]', function() {
        if (this.value === 'custom') {
            $('#custom_min_attendance, #custom_min_attendance_card').focus();
        }
    });

    // Auto-check custom radio when input is focused
    $(document).on('focus.performanceModule', '#custom_min_average, #custom_min_average_card', function() {
        $('#avg_source_custom, #avg_source_custom_card').prop('checked', true);
    });

    $(document).on('focus.performanceModule', '#custom_min_attendance, #custom_min_attendance_card', function() {
        $('#att_source_custom, #att_source_custom_card').prop('checked', true);
    });

    // Search filter for Academic Risk Policy modal settings
    $(document).on('input.performanceModule keydown.performanceModule', '#cgRiskPolicySearch', function(e) {
        if (e.type === 'keydown' && e.key === 'Escape') {
            $(this).val('').trigger('input');
            return;
        }
        const query = $(this).val().toLowerCase().trim();
        const rows = $('#academicRiskModal .cg-setting-row');
        const tabs = $('#cgRiskPolicyTabs .cg-nav-item');

        if (!query) {
            rows.show();
            tabs.show();
            return;
        }

        let firstMatchingTab = null;

        tabs.each(function() {
            const tabBtn = $(this);
            const targetSelector = tabBtn.data('bs-target');
            const targetPane = $(targetSelector);
            const tabText = tabBtn.text().toLowerCase();

            let tabHasMatch = tabText.includes(query);

            targetPane.find('.cg-setting-row').each(function() {
                const row = $(this);
                const rowText = row.text().toLowerCase();
                if (rowText.includes(query) || tabHasMatch) {
                    row.show();
                    tabHasMatch = true;
                } else {
                    row.hide();
                }
            });

            if (tabHasMatch) {
                tabBtn.show();
                if (!firstMatchingTab) {
                    firstMatchingTab = tabBtn;
                }
            } else {
                tabBtn.hide();
            }
        });

        if (firstMatchingTab && (e.type === 'keydown' ? e.key === 'Enter' : (!tabs.filter('.active:visible').length))) {
            if (typeof bootstrap !== 'undefined') {
                bootstrap.Tab.getOrCreateInstance(firstMatchingTab[0]).show();
            }
        }
    });

    $('#academicRiskModal').on('show.bs.modal', function() {
        $('#cgRiskPolicySearch').val('');
        $('#academicRiskModal .cg-setting-row').show();
        $('#cgRiskPolicyTabs .cg-nav-item').show();
    });

    // Save Academic Risk Policy
    $(document).on('submit.performanceModule', '#academicRiskSettingsForm', function(e) {
        e.preventDefault();
        const form = this;
        const $form = $(form);
        const $btn = $('#btnSaveRiskPolicy');
        const origBtnHtml = $btn.html();

        const formData = new FormData(form);
        formData.append('action', 'save_risk_settings');

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

        const ajaxUrl = resolveAjaxUrl('performance_ajax.php');
        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => {
            $btn.prop('disabled', false).html(origBtnHtml);
            if (data.success) {
                if (typeof window.showToast === 'function') {
                    window.showToast(data.message || 'Academic Risk Policy saved successfully.', 'success');
                }
                const modal = document.getElementById('academicRiskModal');
                if (modal && typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(modal);
                    if (inst) inst.hide();
                }
                loadPerformanceHistory();
            } else {
                if (typeof window.showToast === 'function') {
                    window.showToast(data.message || 'Failed to save Academic Risk Policy.', 'danger');
                }
            }
        })
        .catch(err => {
            $btn.prop('disabled', false).html(origBtnHtml);
            if (typeof window.showToast === 'function') {
                window.showToast('Network error while saving settings.', 'danger');
            }
        });
    });

    // Reset to Defaults
    $(document).on('click.performanceModule', '#btnResetRiskDefaults', function() {
        const doReset = function() {
            const formData = new FormData();
            formData.append('action', 'reset_risk_settings');
            formData.append('csrf_token', $('[data-csrf-token]').data('csrf-token') || '');

            const ajaxUrl = resolveAjaxUrl('performance_ajax.php');
            fetch(ajaxUrl, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast === 'function') {
                        window.showToast('Academic Risk Policy reset to defaults.', 'success');
                    }
                    const modal = document.getElementById('academicRiskModal');
                    if (modal && typeof bootstrap !== 'undefined') {
                        const inst = bootstrap.Modal.getInstance(modal);
                        if (inst) inst.hide();
                    }
                    loadPerformanceHistory();
                } else {
                    if (typeof window.showToast === 'function') {
                        window.showToast(data.message || 'Failed to reset settings.', 'danger');
                    }
                }
            })
            .catch(() => {
                if (typeof window.showToast === 'function') {
                    window.showToast('Network error while resetting policy.', 'danger');
                }
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Reset Policy', 'Are you sure you want to reset all Academic Risk thresholds to system defaults?', doReset);
        } else {
            doReset();
        }
    });

    // Preview Impact
    $(document).on('click.performanceModule', '#btnPreviewRiskImpact', function() {
        const $btn = $(this);
        const origHtml = $btn.html();
        const form = document.getElementById('academicRiskSettingsForm');
        if (!form) return;

        const formData = new FormData(form);
        formData.append('action', 'preview_risk_impact');

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Evaluating...');

        const ajaxUrl = resolveAjaxUrl('performance_ajax.php');
        fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => {
            $btn.prop('disabled', false).html(origHtml);
            if (data.success) {
                const diff = data.difference;
                const diffSign = diff > 0 ? `+${diff}` : `${diff}`;
                const diffBadge = diff > 0
                    ? `<span class="badge bg-danger ms-1">${diffSign} more</span>`
                    : (diff < 0 ? `<span class="badge bg-success ms-1">${diffSign} fewer</span>` : `<span class="badge bg-secondary ms-1">no change</span>`);

                $('#riskImpactPreviewText').html(
                    `Current: <strong>${data.current_risk_count}</strong> &rarr; Proposed: <strong>${data.proposed_risk_count}</strong> ${diffBadge}`
                );
            } else {
                if (typeof window.showToast === 'function') {
                    window.showToast(data.message || 'Failed to evaluate impact.', 'warning');
                }
            }
        })
        .catch(() => {
            $btn.prop('disabled', false).html(origHtml);
            if (typeof window.showToast === 'function') {
                window.showToast('Network error evaluating policy preview.', 'danger');
            }
        });
    });

    // ─────────────────────────────────────────────────────────────
    // Student Quick Preview Drawer
    // ─────────────────────────────────────────────────────────────
    let activePreviewStudentId = 0;
    let activePreviewStudentToken = '';

    function openStudentPreviewDrawer(studentId, studentToken) {
        const drawerEl = document.getElementById('studentPreviewDrawer');
        if (!drawerEl) return;

        if (typeof bootstrap !== 'undefined' && bootstrap.Offcanvas) {
            const bsOffcanvas = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
            bsOffcanvas.show();
        }

        activePreviewStudentId = parseInt(studentId, 10) || 0;
        activePreviewStudentToken = String(studentToken || '');

        setDrawerState('loading');

        const fd = new FormData();
        fd.append('action', 'get_student_performance_snapshot');
        fd.append('csrf_token', getCsrfToken());
        if (activePreviewStudentId > 0) fd.append('student_id', activePreviewStudentId);
        if (activePreviewStudentToken) fd.append('student_token', activePreviewStudentToken);

        const ajaxUrl = resolveAjaxUrl('performance_ajax.php');
        fetch(ajaxUrl, {
            method: 'POST',
            body: fd,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': getCsrfToken()
            }
        })
        .then(r => r.json())
        .then(res => {
            if (res.success && res.data) {
                renderStudentPreviewData(res.data);
                setDrawerState('loaded');
            } else {
                showDrawerError(res.message || 'Unable to load student snapshot.');
            }
        })
        .catch(err => {
            console.error('Snapshot fetch error:', err);
            showDrawerError('A network error occurred while loading student snapshot.');
        });
    }

    function setDrawerState(state) {
        const loading = document.getElementById('drawerStateLoading');
        const error = document.getElementById('drawerStateError');
        const loaded = document.getElementById('drawerStateLoaded');
        if (!loading || !error || !loaded) return;

        loading.classList.toggle('d-none', state !== 'loading');
        loading.classList.toggle('d-flex', state === 'loading');
        if (state === 'loading') loading.setAttribute('aria-busy', 'true');
        else loading.removeAttribute('aria-busy');

        error.classList.toggle('d-none', state !== 'error');
        error.classList.toggle('d-flex', state === 'error');

        loaded.classList.toggle('d-none', state !== 'loaded');
        loaded.classList.toggle('d-flex', state === 'loaded');
    }

    function showDrawerError(message) {
        const msgEl = document.getElementById('drawerErrorMessage');
        if (msgEl) msgEl.textContent = message;
        setDrawerState('error');
    }

    function renderStudentPreviewData(data) {
        const st = data.student || {};
        const sum = data.summary || {};
        const risk = data.risk || {};
        const subjects = data.subject_breakdown || [];
        const missed = data.missed_assessments || [];
        const recent = data.recent_results || [];

        const name = st.name || 'Student';
        const avatarImg = document.getElementById('drawerStudentPhoto');
        const avatarInitial = document.getElementById('drawerStudentInitial');
        if (avatarInitial) avatarInitial.textContent = name.charAt(0).toUpperCase();
        if (avatarImg) {
            const photoUrl = String(st.photo_url || '').trim();
            const showInitial = () => {
                avatarImg.classList.add('d-none');
                avatarImg.removeAttribute('src');
                if (avatarInitial) avatarInitial.classList.remove('d-none');
            };
            const showImage = () => {
                avatarImg.classList.remove('d-none');
                if (avatarInitial) avatarInitial.classList.add('d-none');
            };
            avatarImg.onload = null;
            avatarImg.onerror = null;
            if (photoUrl !== '') {
                avatarImg.onerror = showInitial;
                avatarImg.onload = showImage;
                avatarImg.src = photoUrl;
                if (avatarImg.complete && avatarImg.naturalWidth > 0) {
                    showImage();
                }
            } else {
                showInitial();
            }
        }

        const nameEl = document.getElementById('drawerStudentName');
        if (nameEl) nameEl.textContent = name;

        const rollEl = document.getElementById('drawerStudentRoll');
        if (rollEl) rollEl.textContent = st.roll_no || 'N/A';

        const classEl = document.getElementById('drawerStudentClass');
        if (classEl) classEl.textContent = `${st.class_name || 'N/A'} (${st.section || '-'})`;

        const techEl = document.getElementById('drawerStudentTech');
        if (techEl) {
            techEl.textContent = st.technology_name || 'General';
            techEl.classList.toggle('d-none', !st.technology_name);
        }

        const fullReportBtn = document.getElementById('drawerFullReportBtn');
        if (fullReportBtn) {
            const tokenParam = encodeURIComponent(st.student_token || '');
            const reportUrl = `student_performance_view.php?student_token=${tokenParam}&from=performance.php`;
            fullReportBtn.setAttribute('data-module', reportUrl);
            fullReportBtn.setAttribute('href', reportUrl);
        }

        const avgEl = document.getElementById('drawerAcademicAverage');
        if (avgEl) {
            avgEl.textContent = sum.academic_average !== null ? `${sum.academic_average}%` : '--';
        }

        const covEl = document.getElementById('drawerCoverageMeta');
        if (covEl) {
            covEl.textContent = `Coverage: ${sum.coverage ?? 0}%`;
        }

        const gradeBadge = document.getElementById('drawerGradeBadge');
        if (gradeBadge) {
            gradeBadge.textContent = sum.grade || '-';
            gradeBadge.className = 'badge ' + (
                sum.grade === 'A+' || sum.grade === 'A' ? 'bg-success' :
                (sum.grade === 'B' ? 'bg-primary' :
                (sum.grade === 'C' ? 'bg-warning text-dark' :
                (sum.grade === 'D' ? 'bg-secondary' :
                (sum.grade === 'F' ? 'bg-danger' : 'bg-light text-secondary border'))))
            );
        }

        const attEl = document.getElementById('drawerAttendanceRate');
        if (attEl) {
            attEl.textContent = sum.attendance_percentage !== null ? `${sum.attendance_percentage}%` : '--';
        }

        const attMeta = document.getElementById('drawerAttendanceMeta');
        if (attMeta) {
            attMeta.textContent = `${sum.attendance_present || 0} / ${sum.attendance_total || 0} Days`;
        }

        const riskBadge = document.getElementById('drawerRiskBadge');
        if (riskBadge) {
            const rStatus = risk.status || 'Insufficient Data';
            riskBadge.textContent = rStatus;
            riskBadge.className = 'perf-badge ' + (
                rStatus === 'At Risk' ? 'perf-badge-danger' :
                (rStatus === 'Good Standing' ? 'perf-badge-success' : 'perf-badge-muted')
            );
        }

        const missedCountEl = document.getElementById('drawerMissedCount');
        if (missedCountEl) {
            missedCountEl.textContent = sum.missed_assessments_count || 0;
            missedCountEl.className = 'fs-4 fw-bold lh-1 mt-1 ' + (
                (sum.missed_assessments_count || 0) > 0 ? 'text-warning' : 'text-success'
            );
        }

        const riskNotice = document.getElementById('drawerRiskNotice');
        const reasonsList = document.getElementById('drawerRiskReasonsList');
        if (riskNotice && reasonsList) {
            if (risk.is_at_risk && risk.reasons && risk.reasons.length > 0) {
                riskNotice.classList.remove('d-none');
                reasonsList.innerHTML = risk.reasons.map(r => `<li>${escapeHtml(r)}</li>`).join('');
            } else {
                riskNotice.classList.add('d-none');
                reasonsList.innerHTML = '';
            }
        }

        const subjCountEl = document.getElementById('drawerSubjectCount');
        if (subjCountEl) subjCountEl.textContent = `${subjects.length} Subjects`;

        const subjListEl = document.getElementById('drawerSubjectList');
        if (subjListEl) {
            if (subjects.length === 0) {
                subjListEl.innerHTML = '<div class="text-center py-3 text-muted small">No enrolled subject data.</div>';
            } else {
                let sHtml = '';
                subjects.forEach(s => {
                    const sAvg = s.average !== null ? s.average : null;
                    const sAvgFmt = sAvg !== null ? `${sAvg}%` : '--';
                    const pctBar = sAvg !== null ? Math.min(100, Math.max(0, sAvg)) : 0;
                    const barColor = sAvg === null ? 'bg-secondary' :
                        (sAvg >= 80 ? 'bg-success' : (sAvg >= 50 ? 'bg-primary' : 'bg-danger'));
                    const gradeClass = s.grade === 'F' ? 'bg-danger-subtle text-danger' :
                        (s.grade === 'A+' || s.grade === 'A' ? 'bg-success-subtle text-success' :
                        (s.grade === 'B' ? 'bg-primary-subtle text-primary' :
                        (s.grade === 'C' ? 'bg-warning-subtle text-warning-emphasis' :
                        (s.grade === 'D' ? 'bg-secondary-subtle text-secondary' : 'bg-light text-secondary border'))));

                    sHtml += `
                        <div class="perf-drawer-card perf-drawer-subject-card p-2 rounded-3 border bg-white shadow-xs">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold text-dark small text-truncate pe-2">${escapeHtml(s.subject_name)}</span>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <span class="badge ${gradeClass} rounded-pill">${escapeHtml(s.grade)}</span>
                                    <span class="fw-bold small text-dark">${sAvgFmt}</span>
                                </div>
                            </div>
                            <div class="progress perf-drawer-progress-track">
                                <div class="progress-bar ${barColor}" role="progressbar" data-progress="${pctBar}" aria-valuenow="${pctBar}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                            <div class="d-flex justify-content-between mt-1 text-muted perf-drawer-subtext">
                                <span>Coverage: ${s.coverage || 0}%</span>
                                <span>${escapeHtml(s.evidence_status)}</span>
                            </div>
                        </div>
                    `;
                });
                subjListEl.innerHTML = sHtml;
                subjListEl.querySelectorAll('.progress-bar[data-progress]').forEach(bar => {
                    const val = parseFloat(bar.getAttribute('data-progress')) || 0;
                    bar.style.width = Math.min(100, Math.max(0, val)) + '%';
                });
            }
        }

        const missedListEl = document.getElementById('drawerMissedList');
        if (missedListEl) {
            if (missed.length === 0) {
                missedListEl.innerHTML = `
                    <div class="alert alert-success border-success-subtle rounded-3 py-2 px-3 mb-0 d-flex align-items-center gap-2 small">
                        <i class="fas fa-check-circle text-success flex-shrink-0"></i>
                        <span>No overdue or unattempted assessments. Student is fully up to date!</span>
                    </div>
                `;
            } else {
                let mHtml = '';
                missed.forEach(m => {
                    const badgeClass = m.type === 'Assignment' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger';
                    mHtml += `
                        <div class="perf-drawer-card p-2 px-3 rounded-3 border bg-white shadow-xs d-flex justify-content-between align-items-center gap-2">
                            <div class="min-w-0">
                                <div class="fw-semibold text-dark small text-truncate mb-0">${escapeHtml(m.title)}</div>
                                <span class="text-muted perf-drawer-subtext">${escapeHtml(m.subject)} &bull; Due: ${escapeHtml(m.due_date)}</span>
                            </div>
                            <span class="badge ${badgeClass} rounded-pill flex-shrink-0">${escapeHtml(m.type)}</span>
                        </div>
                    `;
                });
                missedListEl.innerHTML = mHtml;
            }
        }

        const recentListEl = document.getElementById('drawerRecentList');
        if (recentListEl) {
            if (recent.length === 0) {
                recentListEl.innerHTML = '<div class="text-center py-3 text-muted small">No assessment records found.</div>';
            } else {
                let rHtml = '';
                recent.forEach(r => {
                    const pctFmt = r.percentage !== null ? `${r.percentage}%` : '--';
                    const scoreFmt = `${r.marks} / ${r.max_marks}`;
                    rHtml += `
                        <div class="perf-drawer-card p-2 px-3 rounded-3 border bg-white shadow-xs d-flex justify-content-between align-items-center gap-2">
                            <div class="min-w-0">
                                <div class="fw-semibold text-dark small text-truncate mb-0">${escapeHtml(r.subject_name)}</div>
                                <span class="text-muted perf-drawer-subtext">${escapeHtml(r.exam_name)} &bull; ${escapeHtml(r.exam_date || '')}</span>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <div class="fw-bold small text-dark">${pctFmt}</div>
                                <span class="text-muted perf-drawer-subtext">${scoreFmt}</span>
                            </div>
                        </div>
                    `;
                });
                recentListEl.innerHTML = rHtml;
            }
        }
    }

    // Delegated click listeners for preview drawer
    $(document).on('click.performanceModule', '.btn-quick-preview', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const sid = $(this).data('student-id');
        const token = $(this).data('student-token');
        openStudentPreviewDrawer(sid, token);
    });

    $(document).on('click.performanceModule', '.perf-student-clickable', function(e) {
        if ($(e.target).closest('a, button').length) return;
        const sid = $(this).data('student-id');
        const token = $(this).data('student-token');
        openStudentPreviewDrawer(sid, token);
    });

    $(document).on('click.performanceModule', '#drawerRetryBtn', function() {
        if (activePreviewStudentId > 0 || activePreviewStudentToken) {
            openStudentPreviewDrawer(activePreviewStudentId, activePreviewStudentToken);
        }
    });

    $(document).ready(function() {
        initDatePresets();
        updateFilterSummaryUI();
        loadPerformanceHistory();
    });
})();


