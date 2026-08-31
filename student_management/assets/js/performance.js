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

    var trendChart = null;
    var allStudentsData = [];
    var perfCurrentPage = 1;
    var perfPageSize = 10;
    var debounceTimeout = null;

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
                
                loadPerformanceHistory();
            }
        })
        .catch(err => console.error('Fetch error for session filters:', err));
    };

    window.loadPerformanceHistory = function() {
        const body = document.getElementById('performanceTableBody');
        if (body) {
            body.innerHTML = `<tr><td colspan="6" class="text-center py-5">
                <div class="spinner-border text-primary mb-3" role="status"></div>
                <p class="text-muted fw-bold mb-0">Analyzing Performance Data...</p>
            </td></tr>`;
        }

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
                renderCategoryBreakdown(res.stats.category_breakdown || []);
                allStudentsData = res.students || [];
                perfCurrentPage = 1;
                renderPerformanceView();
                renderCharts(res.stats || {});
            } else {
                allStudentsData = [];
                renderPerformanceView();
                if (body) body.innerHTML = `<tr><td colspan="6" class="text-center py-5 text-danger">${escapeHtml(res.message || 'Error loading data')}</td></tr>`;
            }
        })
        .catch(err => {
            console.error('Fetch error:', err);
            if (body) body.innerHTML = `<tr><td colspan="6" class="text-center py-5 text-danger">Server Error: ${escapeHtml(err.message)}</td></tr>`;
        });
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
                        <div class="perf-progress-fill" style="width: ${avg}%;"></div>
                    </div>
                </div>
            `;
        });
        
        container.insertAdjacentHTML('beforeend', html);
        
        // Trigger animations
        setTimeout(() => {
            container.querySelectorAll('.perf-progress-fill').forEach(el => {
                const w = el.style.width;
                el.style.width = '0%';
                setTimeout(() => { el.style.width = w; }, 50);
            });
        }, 10);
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
                            <p class="text-muted small mb-0">${totalCount === 0 ? 'Adjust filters to see results.' : 'Try a different search term.'}</p>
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
            let avgColor = 'var(--perf-text-muted)';
            if (avg !== null) {
                if (avg >= 80) avgColor = 'var(--perf-success)';
                else if (avg >= 50) avgColor = 'var(--perf-primary)';
                else avgColor = 'var(--perf-danger)';
            }

            const riskStatus = s.risk_status || 'Insufficient Data';
            let riskBadgeClass = 'perf-badge-muted';
            if (riskStatus === 'At Risk') riskBadgeClass = 'perf-badge-danger';
            else if (riskStatus === 'Good Standing') riskBadgeClass = 'perf-badge-success';
            
            const covDisplay = fmtPct(s.assessment_coverage);

            html += `
                <tr>
                    <td class="perf-student-cell" data-label="Student">
                        <div class="d-flex align-items-center gap-3">
                            <div class="perf-avatar">${safeName.charAt(0)}</div>
                            <div>
                                <div class="fw-bold text-dark">${safeName}</div>
                                <div class="small text-muted">Roll: ${safeRoll}</div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Class">
                        <span class="badge bg-light text-dark border">${safeClass} (${safeSection})</span>
                    </td>
                    <td data-label="Average" class="fw-bold" style="color: ${avgColor};">
                        ${avgDisplay}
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

    $(document).on('click', '#btnExportPdf', function(e) { e.preventDefault(); exportPerformance('pdf'); });
    $(document).on('click', '#btnExportCsv', function(e) { e.preventDefault(); exportPerformance('csv'); });

    $(document).on('change', '#filter-session, #filter-technology, #filter-class, #filter-section', function() {
        updateFiltersDynamic();
    });
    
    $(document).on('change', '#filter-exam-type', function() {
        loadPerformanceHistory(); // Exam type doesn't need to cascade other filters
    });

    $(document).on('click', '#btnApplyPerfFilters', function() {
        loadPerformanceHistory();
        const offcanvas = document.getElementById('filterSidebar') || document.getElementById('performanceFiltersOffcanvas');
        if (offcanvas && typeof bootstrap !== 'undefined' && bootstrap.Offcanvas) {
            const bsOffcanvas = bootstrap.Offcanvas.getInstance(offcanvas);
            if (bsOffcanvas) bsOffcanvas.hide();
        }
    });

    $(document).on('submit', '#performanceFilterForm', function(e) {
        e.preventDefault();
        loadPerformanceHistory();
    });

    $(document).on('click', '#btnResetPerfFilters', function(e) {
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
        updateFiltersDynamic();
    });

    $(document).on('input', '#rosterSearch', function() {
        clearTimeout(debounceTimeout);
        debounceTimeout = setTimeout(() => {
            perfCurrentPage = 1;
            renderPerformanceView();
        }, 300);
    });

    $(document).on('click', '#kpiCardRisk, #btnOpenRiskPolicyModal', function(e) {
        e.preventDefault();
        const modal = document.getElementById('academicRiskModal');
        if (modal && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }
    });

    // Toggle rule sub-options state
    $(document).on('change', '.risk-toggle', function() {
        const card = $(this).closest('.risk-rule-card');
        const subOptions = card.find('.risk-sub-options');
        if (this.checked) {
            subOptions.removeClass('risk-disabled');
        } else {
            subOptions.addClass('risk-disabled');
        }
    });

    // Auto-focus input when custom radio is checked
    $(document).on('change', 'input[name="min_average_source"]', function() {
        if (this.value === 'custom') {
            $('#custom_min_average').focus();
        }
    });

    $(document).on('change', 'input[name="min_attendance_source"]', function() {
        if (this.value === 'custom') {
            $('#custom_min_attendance').focus();
        }
    });

    // Save Academic Risk Policy
    $(document).on('submit', '#academicRiskSettingsForm', function(e) {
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
    $(document).on('click', '#btnResetRiskDefaults', function() {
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
    $(document).on('click', '#btnPreviewRiskImpact', function() {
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

    $(document).ready(function() {
        loadPerformanceHistory();
    });
})();


