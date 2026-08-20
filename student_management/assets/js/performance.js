/**
 * ScholarAIMS - Academic Performance & Gradebook Module Script
 * Handles live analytics charting (Radar, Performance Trends),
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
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl(endpoint);
        }
        let pathname = window.location.pathname;
        let base = '/scholaraims';
        let smIdx = pathname.indexOf('/student_management');
        if (smIdx !== -1) {
            base = pathname.substring(0, smIdx);
        } else {
            let pParts = pathname.split('/').filter(Boolean);
            if (pParts.length > 0) base = '/' + pParts[0];
        }
        if (base === '/' || !base) base = '';
        return base + '/student_management/' + (endpoint || '').replace(/^\/+/, '');
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    var radarChart = null;
    var trendChart = null;
    var allStudentsData = [];
    var perfCurrentPage = 1;
    var perfPageSize = 10;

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
        fd.append('csrf_token', getCsrfToken());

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
                // Update Dates
                const startEl = document.getElementById('filter-date-start');
                const endEl = document.getElementById('filter-date-end');
                if (startEl && !startEl.value && res.dates) startEl.value = res.dates.start;
                if (endEl && !endEl.value && res.dates) endEl.value = res.dates.end;

                // Update Class
                if (class_el && res.classes) {
                    let html = '<option value="">All Classes</option>';
                    res.classes.forEach(c => {
                        const safeClass = escapeHtml(c);
                        html += `<option value="${safeClass}" ${class_name === c ? 'selected' : ''}>${safeClass}</option>`;
                    });
                    class_el.innerHTML = html;
                }

                // Update Section
                if (sec_el && res.sections) {
                    let html = '<option value="">All Sections</option>';
                    res.sections.forEach(s => {
                        const safeSection = escapeHtml(s);
                        html += `<option value="${safeSection}" ${section === s ? 'selected' : ''}>${safeSection}</option>`;
                    });
                    sec_el.innerHTML = html;
                }

                // Update Students
                if (stu_el && res.students) {
                    let html = '<option value="0">All Students</option>';
                    res.students.forEach(s => {
                        const safeId = escapeHtml(s.id);
                        html += `<option value="${safeId}" ${student_id == s.id ? 'selected' : ''}>${escapeHtml(s.name)}</option>`;
                    });
                    stu_el.innerHTML = html;
                }
                
                // Trigger Table Refresh
                loadPerformanceHistory();
            } else {
                console.error('Error updating filters:', res.message);
            }
        })
        .catch(err => {
            console.error('Fetch error for session filters:', err);
        });
    };

    window.loadPerformanceHistory = function() {
        const body = document.getElementById('perf-body');
        if (!body) return;
        body.innerHTML = '<tr><td colspan="7" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></td></tr>';

        const token = getCsrfToken();
        const fd = new FormData();
        fd.append('action', 'get_performance_history');
        fd.append('csrf_token', getCsrfToken());
        
        const sessEl = document.getElementById('filter-session');
        const startEl = document.getElementById('filter-date-start');
        const endEl = document.getElementById('filter-date-end');
        const typeEl = document.getElementById('filter-exam-type');
        const classEl = document.getElementById('filter-class');
        const secEl = document.getElementById('filter-section');
        const techEl = document.getElementById('filter-technology');
        const stuEl = document.getElementById('filter-student');

        fd.append('session_id', sessEl ? sessEl.value : -1);
        fd.append('start_date', startEl ? startEl.value : '');
        fd.append('end_date', endEl ? endEl.value : '');
        if (typeEl && typeEl.value) fd.append('exam_type', typeEl.value);
        if (classEl && classEl.value) fd.append('class_name', classEl.value);
        if (secEl && secEl.value) fd.append('section', secEl.value);
        if (techEl && techEl.value > 0) fd.append('technology_id', techEl.value);
        if (stuEl && stuEl.value) fd.append('student_id', stuEl.value);
        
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
                renderStats(res.stats || {});
                allStudentsData = res.students || [];
                perfCurrentPage = 1;
                renderPerformanceView();
                renderCharts(res.students || [], res.stats || {});
            } else {
                allStudentsData = [];
                renderPerformanceView();
                renderTableMessage(body, res.message || 'Error loading data', true);
            }
        })
        .catch(err => {
            console.error('Fetch error:', err);
            renderTableMessage(body, 'Server Error: ' + err.message, true);
        });
    };

    function renderTableMessage(body, message, isError) {
        if (!body) return;
        body.innerHTML = '';
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 7;
        cell.className = 'text-center py-5' + (isError ? ' text-danger' : '');
        cell.textContent = message;
        row.appendChild(cell);
        body.appendChild(row);
    }

    function renderStats(stats) {
        const elAvg = document.getElementById('stat-avg');
        const elExam = document.getElementById('stat-exam-avg');
        const elQuiz = document.getElementById('stat-quiz-avg');
        const elHw = document.getElementById('stat-hw-avg');
        const elTop = document.getElementById('stat-top');

        if (elAvg) elAvg.innerText = (stats.avg || 0) + '%';
        if (elExam) elExam.innerText = (stats.exam_avg || stats.avg || 0) + '%';
        if (elQuiz) elQuiz.innerText = (stats.quiz_avg || 0) + '%';
        if (elHw) elHw.innerText = (stats.hw_avg || 0) + '%';
        if (elTop) elTop.innerText = stats.top_performer || 'N/A';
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

    function renderCharts(students, stats) {
        ensureChartJsLoaded().then(function() {
            if (typeof Chart === 'undefined') return;

            const radarCanvas = document.getElementById('radarChart');
            if (radarCanvas) {
                const radarCtx = radarCanvas.getContext('2d');
                if (radarChart instanceof Chart) {
                    radarChart.destroy();
                }
                radarChart = new Chart(radarCtx, {
                    type: 'radar',
                    data: {
                        labels: ['Exams', 'Quizzes', 'Homework'],
                        datasets: [{
                            label: 'Class Strengths',
                            data: [
                                Number(stats.exam_avg || stats.avg || 0),
                                Number(stats.quiz_avg || 0),
                                Number(stats.hw_avg || 0)
                            ],
                            backgroundColor: 'rgba(75, 73, 172, 0.2)',
                            borderColor: '#4b49ac',
                            pointBackgroundColor: '#4b49ac',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: { r: { beginAtZero: true, max: 100 } },
                        plugins: { legend: { display: false } }
                    }
                });
            }

            const trendCanvas = document.getElementById('trendChart');
            if (trendCanvas) {
                const trendCtx = trendCanvas.getContext('2d');
                if (trendChart instanceof Chart) {
                    trendChart.destroy();
                }
                
                const ranges = { '90-100': 0, '75-89': 0, '50-74': 0, '<50': 0 };
                (students || []).forEach(s => {
                    const sc = Number(s.weighted_score || 0);
                    if (sc >= 90) ranges['90-100']++;
                    else if (sc >= 75) ranges['75-89']++;
                    else if (sc >= 50) ranges['50-74']++;
                    else ranges['<50']++;
                });

                trendChart = new Chart(trendCtx, {
                    type: 'bar',
                    data: {
                        labels: Object.keys(ranges),
                        datasets: [{
                            label: 'Students Count',
                            data: Object.values(ranges),
                            backgroundColor: '#4b49ac',
                            borderRadius: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
                    }
                });
            }
        }).catch(function(e) {
            console.error('Chart.js render error:', e);
        });
    }

    function getFilteredStudents() {
        const query = (document.getElementById('tableSearch')?.value || '').toLowerCase().trim();
        if (!query) return allStudentsData;
        return allStudentsData.filter(s => {
            const name = (s.name || '').toLowerCase();
            const roll = (s.roll_no || '').toLowerCase();
            const cls = (s.class_name || '').toLowerCase();
            return name.includes(query) || roll.includes(query) || cls.includes(query);
        });
    }

    function renderPerformanceView() {
        const filtered = getFilteredStudents();
        const totalRecords = filtered.length;
        const totalPages = Math.ceil(totalRecords / perfPageSize) || 1;
        perfCurrentPage = Math.max(1, Math.min(perfCurrentPage, totalPages));

        const offset = (perfCurrentPage - 1) * perfPageSize;
        const pagedData = filtered.slice(offset, offset + perfPageSize);

        renderPerformanceTable(pagedData, totalRecords);
        renderPerformancePagination(totalRecords, totalPages, perfCurrentPage, offset, pagedData.length);
    }

    window.goToPerfPage = function(page) {
        perfCurrentPage = page;
        renderPerformanceView();
    };

    function renderPerformancePagination(totalRecords, totalPages, page, offset, currentCount) {
        const container = document.getElementById('perf-pagination');
        if (!container) return;

        if (totalRecords === 0) {
            container.innerHTML = '';
            return;
        }

        let html = `
        <div class="px-4 py-3 border-top bg-light d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 rounded-bottom-4">
            <div class="text-muted small">
                Showing <b>${offset + 1}</b> to <b>${offset + currentCount}</b> of <b>${totalRecords}</b> ${totalRecords === 1 ? 'student' : 'students'}
            </div>
        `;

        if (totalPages > 1) {
            html += `
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item ${page <= 1 ? 'disabled' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-perf-page" data-page="${page - 1}"><i class="fas fa-chevron-left small"></i></button>
                    </li>
            `;

            const startPage = Math.max(1, page - 2);
            const endPage = Math.min(totalPages, page + 2);

            if (startPage > 1) {
                html += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-perf-page" data-page="1">1</button></li>`;
                if (startPage > 2) html += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">...</span></li>`;
            }

            for (let i = startPage; i <= endPage; i++) {
                const isActive = page === i;
                html += `
                    <li class="page-item ${isActive ? 'active' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none js-perf-page ${isActive ? 'text-white' : 'bg-white text-dark'}" style="${isActive ? 'background-color: #4B49AC !important;' : ''}" data-page="${i}">${i}</button>
                    </li>
                `;
            }

            if (endPage < totalPages) {
                if (endPage < totalPages - 1) html += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">...</span></li>`;
                html += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-perf-page" data-page="${totalPages}">${totalPages}</button></li>`;
            }

            html += `
                    <li class="page-item ${page >= totalPages ? 'disabled' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-perf-page" data-page="${page + 1}"><i class="fas fa-chevron-right small"></i></button>
                    </li>
                </ul>
            </nav>
            `;
        }

        html += `</div>`;
        container.innerHTML = html;
    }

    function renderPerformanceTable(data, totalCount) {
        const body = document.getElementById('perf-body');
        if (!body) return;
        if (!data || data.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 empty-perf-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">${totalCount === 0 ? 'No Performance Data' : 'No Students Match Search'}</h6>
                            <p class="text-muted small mb-0">${totalCount === 0 ? 'Records will appear here once exams or quizzes are graded.' : 'Try adjusting your search keywords.'}</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        data.forEach(s => {
            const weighted = s.weighted_score || 0;
            const safeName = escapeHtml(s.name || 'Student');
            const safeRoll = escapeHtml(s.roll_no || 'N/A');
            const safeClass = escapeHtml(s.class_name || '');
            const safeSection = s.section ? `(${escapeHtml(s.section)})` : '';
            let bg_class = 'bg-secondary bg-opacity-10 text-secondary';
            
            if (weighted >= 90) bg_class = 'bg-success text-white';
            else if (weighted >= 75) bg_class = 'bg-info text-white';
            else if (weighted >= 40) bg_class = 'bg-primary text-white';
            else if (weighted > 0) bg_class = 'bg-danger text-white';

            html += `
                <tr>
                    <td class="ps-4">
                        <div class="d-flex align-items-center">
                            <div class="avatar-circle me-3 perf-avatar-sm">${escapeHtml((s.name || 'S').charAt(0).toUpperCase())}</div>
                            <div>
                                <div class="fw-bold text-dark search-name">${safeName}</div>
                                <div class="small text-muted">Roll: ${safeRoll}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border">${safeClass} ${safeSection}</span>
                    </td>
                    <td class="text-center">${s.avg_exam_score > 0 ? s.avg_exam_score + '%' : '-'}</td>
                    <td class="text-center">${s.avg_quiz_score > 0 ? s.avg_quiz_score + '%' : '-'}</td>
                    <td class="text-center">${s.avg_hw_score > 0 ? s.avg_hw_score + '%' : '-'}</td>
                    <td class="text-center">
                        <span class="badge rounded-pill ${bg_class} px-3 weighted-badge">${weighted}%</span>
                    </td>
                    <td class="text-end pe-4">
                        <button type="button" data-module="student_performance_view.php?student_token=${encodeURIComponent(s.student_token || '')}&from=performance.php" class="btn btn-sm btn-outline-primary rounded-circle view-report-btn js-btn-load-module" title="View Individual Report">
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
        form.action = resolveAjaxUrl('performance_export.php');
        form.target = '_blank';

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

        addInput('format', format);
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
                ? 'Report generated! Check the new tab to print.' 
                : 'Success! Your CSV export is ready.';
            showToast(msg, 'success');
        }
    };

    window.filterTable = function() {
        perfCurrentPage = 1;
        renderPerformanceView();
    };

    // CSP Event Listener Bindings for performance
    $(document).on('click', '#btnExportPdf', function(e) {
        e.preventDefault();
        exportPerformance('pdf');
    });

    $(document).on('click', '#btnExportCsv', function(e) {
        e.preventDefault();
        exportPerformance('csv');
    });

    $(document).on('change', '#filter-session, #filter-exam-type, #filter-technology, #filter-class, #filter-section', function() {
        updateFiltersDynamic();
    });

    $(document).on('change', '#filter-student', function() {
        loadPerformanceHistory();
    });

    $(document).on('click', '#btnApplyPerfFilters', function() {
        loadPerformanceHistory();
    });

    $(document).on('click', '#btnResetPerfFilters', function(e) {
        e.preventDefault();
        if (typeof loadModule === 'function') {
            loadModule('performance.php');
        } else {
            window.location.reload();
        }
    });

    $(document).on('input', '#tableSearch', function() {
        filterTable();
    });

    $(document).on('click', '.js-perf-page', function(e) {
        e.preventDefault();
        if ($(this).closest('.disabled').length) return;
        goToPerfPage(Number(this.dataset.page) || 1);
    });

    // Auto load
    $(document).ready(function() {
        loadPerformanceHistory();
    });
})();
