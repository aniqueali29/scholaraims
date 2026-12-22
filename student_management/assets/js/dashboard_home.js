/**
 * ScholarAIMS - Executive Analytics Dashboard Script
 * Handles real-time telemetry charting (Weekly Attendance Line Chart, Doughnut Gauge),
 * background live updates polling, navigation delegations, and session setup wizard modal.
 */

(function() {
    // Teardown previous listeners & interval pollers for Dashboard Home
    $(document).off('.dashboardHome');
    $(window).off('.dashboardHome');
    if (window.dashboardPoller) {
        clearInterval(window.dashboardPoller);
        window.dashboardPoller = null;
    }

    function initExecutiveOverview(root) {
        if (!root) return;
        const data = JSON.parse(root.dataset.executive);
        const find = selector => root.querySelector(selector);
        document.querySelector('[data-quick-scroll]').onclick = () => {
            const actions = document.getElementById('admin-quick-actions');
            actions?.scrollIntoView({block: 'center'});
            actions?.querySelector('button')?.focus({preventScroll: true});
        };
        root.querySelectorAll('[data-show-details]').forEach(button => {
            button.onclick = () => {
                const details = document.querySelector('.executive-details');
                details.open = true;
                details.scrollIntoView({block: 'center'});
            };
        });
        if (!window.Chart) return;
        function draw(selector, type, labels, datasets) {
            const canvas = find(selector);
            Chart.getChart(canvas)?.destroy();
            const donut = type === 'doughnut';
            const scales = donut ? {} : {
                x: {grid: {display: false}, ticks: {
                    callback(value) {
                        const label = this.getLabelForValue(value);
                        return label.length > 14 ? label.slice(0, 13) + '…' : label;
                    }
                }},
                y: {beginAtZero: true, grid: {color: '#edf1f8'}, ticks: {
                    precision: 0, maxTicksLimit: 6, format: {notation: 'compact'}
                }}
            };
            new Chart(canvas, {
                type, data: {labels, datasets},
                options: {
                    responsive: true, maintainAspectRatio: false, scales,
                    animation: false, cutout: donut ? '76%' : undefined,
                    plugins: {legend: {display: false}}
                }
            });
        }
        const marks = [...root.querySelectorAll('.totals .key')];
        draw('[data-attendance]', 'doughnut', marks.map(el => el.textContent), [{
            data: Object.values(data.marks), borderWidth: 2,
            backgroundColor: marks.map(el => getComputedStyle(el).getPropertyValue('--key').trim())
        }]);
        const period = find('[data-period]');
        if (period) {
            period.onchange = () => {
                const months = Object.entries(data.months).slice(-Number(period.value));
                const labels = months.map(([month]) => new Date(month + '-01T12:00').toLocaleDateString('en', {month:'short', year:'2-digit'}));
                draw('[data-money]', 'line', labels, ['Net collections', 'Refunds'].map((name, i) => ({
                    label: name + ' (' + data.currency + ')',
                    data: months.map(([, [paid, refunded]]) => i ? refunded : paid - refunded),
                    borderColor: i ? '#efa128' : '#3456d9', borderWidth: 2.5,
                    backgroundColor: i ? '#efa128' : '#3456d911', fill: !i,
                    cubicInterpolationMode: 'monotone', pointRadius: 3
                })));
            };
            period.onchange();
        }
        const group = find('[data-group]');
        if (find('[data-enrollment]')) {
            group.onchange = () => {
                const byYear = group.value === 'years';
                const labels = byYear ? ['Year 1', 'Year 2', 'Year 3', 'Other'].slice(0, data.years.length) : Object.keys(data.programs);
                draw('[data-enrollment]', 'bar', labels, [{
                    label: 'Students', data: byYear ? data.years : Object.values(data.programs),
                    backgroundColor: '#5875ed', borderRadius: 6, maxBarThickness: 52
                }]);
            };
            group.onchange();
        }
        root.addEventListener('executive-refresh', ({detail}) => {
            const {marks, programs} = detail.executive;
            const total = Object.values(marks).reduce((sum, n) => sum + n, 0);
            const attended = marks.present + marks.late;
            const rate = total > marks.unmarked ? Number((100 * attended / total).toFixed(1)) + '%' : 'Pending';
            find('[data-enrolled]').textContent = total.toLocaleString();
            find('#count_students_new_month').textContent = Number(detail.students.new_this_month).toLocaleString();
            find('[data-turnout]').textContent = attended.toLocaleString() + ' of ' + total.toLocaleString() + ' checked in';
            root.querySelectorAll('[data-rate]').forEach(el => el.textContent = rate);
            root.querySelectorAll('[data-mark]').forEach(el => el.textContent = marks[el.dataset.mark].toLocaleString());
            const chart = Chart.getChart(find('[data-attendance]'));
            chart.data.datasets[0].data = Object.values(marks);
            chart.update('none');
            const years = ['first_year', 'second_year', 'third_year'].map(k => Number(detail.students[k]));
            const other = total - years.reduce((sum, n) => sum + n, 0);
            if (other > 0) years.push(other);
            if (JSON.stringify([programs, years]) !== JSON.stringify([data.programs, data.years])) {
                Object.assign(data, {programs, years});
                group.onchange?.();
            }
        });
    }

    // 1. Initialize Attendance Trend Chart
    function initAttendanceCharts() {
        if (typeof Chart === 'undefined') return;

        const canvas = document.getElementById('attendanceChart');
        if (canvas) {
            const existingChart = Chart.getChart(canvas);
            if (existingChart) existingChart.destroy();

            const ctx = canvas.getContext('2d');
            const gradient = ctx.createLinearGradient(0, 0, 0, 400);
            gradient.addColorStop(0, 'rgba(13, 110, 253, 0.2)');   
            gradient.addColorStop(1, 'rgba(13, 110, 253, 0)');

            const labels = window.dashboardChartLabels || [];
            const data = window.dashboardChartValues || [];

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Present Students',
                        data: data,
                        backgroundColor: gradient,
                        borderColor: '#0d6efd',
                        borderWidth: 2,
                        pointBackgroundColor: '#fff',
                        pointBorderColor: '#0d6efd',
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
                            backgroundColor: 'rgba(0,0,0,0.8)',
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: false,
                            callbacks: {
                                label: function(context) {
                                    return context.parsed.y + ' Students Present';
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                borderDash: [5, 5],
                                color: 'rgba(0,0,0,0.05)'
                            },
                            ticks: {
                                stepSize: 1,
                                precision: 0
                            }
                        },
                        x: {
                            grid: { display: false }
                        }
                    }
                }
            });
        }

        const pulseCanvas = document.getElementById('attendancePulseChart');
        if (pulseCanvas) {
            const existingPulse = Chart.getChart(pulseCanvas);
            if (existingPulse) existingPulse.destroy();

            const presentCount = window.dashboardAttPresent || 0;
            const absentCount  = window.dashboardAttAbsent || 0;
            const lateCount    = window.dashboardAttLate || 0;
            const totalRecorded = presentCount + absentCount + lateCount;

            const pulseData = totalRecorded > 0 
                ? [presentCount, absentCount, lateCount] 
                : [1];
            const pulseColors = totalRecorded > 0 
                ? ['#22c55e', '#ef4444', '#f59e0b'] 
                : ['rgba(226, 232, 240, 0.8)'];

            new Chart(pulseCanvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: totalRecorded > 0 ? ['Present', 'Absent', 'Late'] : ['No Attendance Marked Today'],
                    datasets: [{
                        data: pulseData,
                        backgroundColor: pulseColors,
                        borderWidth: 0,
                        hoverOffset: totalRecorded > 0 ? 4 : 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '72%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            enabled: totalRecorded > 0,
                            callbacks: {
                                label: function(ctx) {
                                    return ' ' + ctx.label + ': ' + ctx.parsed;
                                }
                            }
                        }
                    }
                }
            });
        }
    }

    // 2. Real-Time Telemetry Polling
    function escapeHTML(str) {
        if (!str) return "";
        return str.replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
        });
    }

    function updateDashboardLiveStats(includeStorage = false) {
        if (typeof currentModule !== 'undefined' && !currentModule.includes('dashboard_home.php')) {
            if (window.dashboardPoller) {
                clearInterval(window.dashboardPoller);
                window.dashboardPoller = null;
            }
            return;
        }
        
        const root = document.querySelector('[data-executive]');
        const params = includeStorage ? { include_storage: 1 } : {};
        if (root) params.executive = 1;
        $.get('../api/dashboard_live_updates.php', params, function(res) {
            if (root && !root.isConnected) return;
            if (root && res?.success && res.executive) {
                root.dispatchEvent(new CustomEvent('executive-refresh', {detail: res}));
            }
            if (!res || !res.success) return;

            if (res.storage && $('#count_storage_used').length) {
                $('#count_storage_used').text(res.storage.formatted || '0 B');
            }
            
            // Messaging Health
            if ($('#count_pending_sms').length && res.messaging) {
                $('#count_sent_sms').text(Number(res.messaging.sent || 0).toLocaleString());
                $('#count_pending_sms').text(Number(res.messaging.pending || 0).toLocaleString());
                $('#count_failed_sms, [data-failed]').text(Number(res.messaging.failed || 0).toLocaleString());
                
                const badge = $('#worker_status_badge');
                if (res.messaging.worker_active) {
                    badge.removeClass('idle').addClass('active').html('Online');
                    $('.pulse-dot.messaging').addClass('pulse');
                } else {
                    badge.removeClass('active').addClass('idle').html('Idle');
                    $('.pulse-dot.messaging').removeClass('pulse');
                }
            }

            // Attendance & Students
            if ($('#count_total_students').length && (res.students || res.total_students !== undefined) && res.attendance) {
                const totalStudentsCount = Number(res.students?.total ?? res.total_students ?? 0);
                const pres = Number(res.attendance.present || 0);
                const abs = Number(res.attendance.absent || 0);
                const late = Number(res.attendance.late || 0);
                const rate = res.attendance.presence_rate || 0;

                $('#count_total_students').text(totalStudentsCount.toLocaleString());
                $('#count_students_new_month').text(Number(res.students?.new_this_month ?? 0).toLocaleString());
                $('#count_students_first_year').text(Number(res.students?.first_year ?? 0).toLocaleString());
                $('#count_students_second_year').text(Number(res.students?.second_year ?? 0).toLocaleString());
                $('#count_students_third_year').text(Number(res.students?.third_year ?? 0).toLocaleString());
                $('#count_attendance_present').text(pres.toLocaleString());
                $('#count_total_students_attendance').text(totalStudentsCount.toLocaleString());
                $('#count_absent').text(abs.toLocaleString());
                $('#count_late').text(late.toLocaleString());

                $('#pulse_percentage').text(rate + '%');
                $('#pulse_pres_count').text(pres.toLocaleString());
                $('#pulse_abs_count').text(abs.toLocaleString());
                $('#pulse_late_count').text(late.toLocaleString());
                
                if (pres > 0) {
                    $('.pulse-dot.attendance').addClass('pulse');
                }
            }

            // Financial Metrics
            if ($('#count_monthly_revenue').length && res.revenue !== undefined && res.revenue !== null) {
                let monthlyVal = 0;
                let formattedVal = null;
                let sym = '';
                let pendingDuesVal = null;

                if (typeof res.revenue === 'object') {
                    sym = res.revenue.currency_symbol || '';
                    monthlyVal = Number(res.revenue.monthly ?? 0);
                    formattedVal = res.revenue.monthly_formatted || monthlyVal.toLocaleString();
                    if (res.revenue.pending_dues !== undefined) {
                        pendingDuesVal = Number(res.revenue.pending_dues);
                        if ($('#count_pending_dues').length) {
                            $('#count_pending_dues').text(res.revenue.pending_dues_formatted || pendingDuesVal.toLocaleString());
                        }
                    }
                } else if (typeof res.revenue === 'number' || typeof res.revenue === 'string') {
                    monthlyVal = Number(res.revenue || 0);
                    formattedVal = monthlyVal.toLocaleString();
                }

                if (sym) {
                    $('#db_currency_sym, #db_currency_sym2').text(sym);
                }
                if (formattedVal !== null) {
                    $('#count_monthly_revenue').text(formattedVal);
                }
                if (pendingDuesVal !== null) {
                    const totalFin = monthlyVal + pendingDuesVal;
                    const revPer = (totalFin > 0) ? ((monthlyVal / totalFin) * 100).toFixed(1) : 0;
                    $('.db-prog-bar').css('width', revPer + '%');
                }
            }
            
            // Activity Pulse Stream
            if ($('#pulseContainer').length) {
                if (res.pulse && res.pulse.length > 0) {
                    let html = '';
                    res.pulse.forEach(p => {
                        const safeTitle = escapeHTML(p.title);
                        const safeAction = escapeHTML(p.action);
                        const safeTime = escapeHTML(p.time_ago);
                        const safeType = ['success', 'warning', 'danger', 'info', 'primary'].includes(p.type) ? p.type : 'info';
                        
                        html += `
                        <div class="pulse-item">
                            <div class="pulse-dot ${safeType}"></div>
                            <div class="pulse-content">
                                <div class="pulse-row">
                                    <span class="pulse-name">${safeTitle}</span>
                                    <span class="pulse-time">${safeTime}</span>
                                </div>
                                <p class="pulse-action">${safeAction}</p>
                            </div>
                        </div>`;
                    });
                    $('#pulseContainer').html(html);
                } else {
                    $('#pulseContainer').html('<div class="empty-state">No recent activity detected.</div>');
                }
            }
        }).fail(function() {
            // Quiet fail
        });
    }

    // 3. Module Navigation Event Delegation
    const openDashboardModule = function(target) {
        if (!target) return;
        if (typeof loadModule === 'function') loadModule(target);
        else window.location.href = 'index.php?module=' + encodeURIComponent(target);
    };

    $(document).on('click.dashboardHome', '[data-dashboard-module]', function(e) {
        e.preventDefault();
        openDashboardModule($(this).data('dashboard-module'));
    });

    $(document).on('click.dashboardHome', '[data-dashboard-view-switch]', function(e) {
        e.preventDefault();
        var targetView = $(this).data('dashboard-view-switch');
        if (!targetView) return;
        openDashboardModule('dashboard_home.php?view=' + encodeURIComponent(targetView));
    });

    $(document).on('keydown.dashboardHome', '[data-dashboard-module]', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            openDashboardModule($(this).data('dashboard-module'));
        }
    });

    // 4. Setup Wizard Form
    $(document).on('focus.dashboardHome', '[data-session-focus]', function() {
        const container = document.getElementById(this.dataset.sessionFocus);
        if (container) container.classList.add('border-primary', 'shadow-sm');
    });

    $(document).on('blur.dashboardHome', '[data-session-focus]', function() {
        const container = document.getElementById(this.dataset.sessionFocus);
        if (container) container.classList.remove('border-primary', 'shadow-sm');
    });

    $(document).on('submit.dashboardHome', '#setupWizardForm', function(e) {
        e.preventDefault();
        const btn = this.querySelector('button[type="submit"]');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Setting up...';
            btn.disabled = true;
        }

        const formData = $(this).serialize();

        $.ajax({
            url: 'setup_wizard_ajax.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(data) {
                if (data.success) {
                    if (btn) {
                        btn.innerHTML = '<i class="fas fa-check"></i> Success!';
                        $(btn).removeClass('btn-primary').addClass('btn-success');
                    }
                    if (typeof showToast === 'function') showToast('Session setup complete!', 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Setup failed. Please try again.', 'error');
                    }
                    if (btn) {
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }
                }
            },
            error: function(xhr) {
                let msg = 'An error occurred. Please try again.';
                if (xhr.status === 401) msg = 'Session expired. Please login again.';
                else if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;

                if (typeof showToast === 'function') {
                    showToast(msg, 'error');
                }
                if (btn) {
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            }
        });
    });

    // 5. Smart Mobile Quick Actions Collapse Delegation
    $(document).on('click.dashboardHome', '.qa-toggle-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const wrap = this.closest('.quick-actions-wrap');
        if (!wrap) return;
        const isExpanded = wrap.classList.toggle('qa-expanded');
        const textSpan = this.querySelector('.qa-toggle-text');
        const icon = this.querySelector('.qa-toggle-icon');
        const items = wrap.querySelectorAll('.action-btn, .quick-action-btn');
        if (isExpanded) {
            if (textSpan) textSpan.textContent = 'Show Less';
            if (icon) icon.className = 'fas fa-chevron-up ms-1 qa-toggle-icon';
        } else {
            if (textSpan) textSpan.textContent = `View All Actions (${items.length})`;
            if (icon) icon.className = 'fas fa-chevron-down ms-1 qa-toggle-icon';
        }
    });

    function initQuickActionToggles() {
        document.querySelectorAll('.quick-actions-wrap').forEach(wrap => {
            const grid = wrap.querySelector('.actions-grid');
            if (!grid) return;
            const items = grid.querySelectorAll('.action-btn, .quick-action-btn');
            if (items.length <= 6) return;

            const existingToggle = wrap.querySelector('.qa-toggle-wrap');
            if (existingToggle) existingToggle.remove();

            items.forEach((item, index) => {
                if (index >= 6) {
                    item.classList.add('qa-collapsible-item');
                }
            });

            const toggleWrap = document.createElement('div');
            toggleWrap.className = 'qa-toggle-wrap text-center mt-2';
            toggleWrap.innerHTML = `
                <button type="button" class="btn btn-sm btn-light qa-toggle-btn" style="border: 1px solid var(--border-soft, #e2e8f0); border-radius: 999px; padding: 0.32rem 0.85rem; font-size: 0.74rem; font-weight: 600; color: var(--text-secondary, #475569); box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                    <span class="qa-toggle-text">View All Actions (${items.length})</span>
                    <i class="fas fa-chevron-down ms-1 qa-toggle-icon" style="font-size: 0.68rem;"></i>
                </button>
            `;
            wrap.appendChild(toggleWrap);
        });
    }

    $(document).ready(function() {
        initQuickActionToggles();
        // Detect dashboard view from a server-rendered data attribute
        const dbWrap = document.querySelector('[data-dashboard-view]');
        const dashView = dbWrap ? dbWrap.getAttribute('data-dashboard-view') : 'super_admin';

        if (dbWrap && dbWrap.dataset.needsInitialSetup === '1') {
            const setupModal = document.getElementById('setupWizardModal');
            if (setupModal && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(setupModal).show();
            }
        }

        // Attendance chart and admin telemetry only on the executive/admin view
        if (dashView !== 'faculty' && dashView !== 'finance' && dashView !== 'admissions' && dashView !== 'library') {
            initAttendanceCharts();
            initExecutiveOverview(document.querySelector('[data-executive]'));

            // Live telemetry polling — admin view only
            if (window.dashboardPoller) clearInterval(window.dashboardPoller);
            // Keep storage/activity telemetry off the navigation critical path.
            setTimeout(() => updateDashboardLiveStats(true), 1000);
            window.dashboardPoller = setInterval(updateDashboardLiveStats, 10000);
        } else {
            // Operational workspaces use their server-rendered, bounded datasets.
            window.dashboardPoller = null;
        }

        // Finance-specific chart initializations
        if (dashView === 'finance') {
            initFinanceCharts();
        }
    });

    // Finance Chart Initializers
    function initFinanceCharts() {
        if (typeof Chart === 'undefined') return;

        // 1. Collection Summary Bar Chart (Billed vs Collected vs Outstanding)
        const collCanvas = document.getElementById('financeCollectionChart');
        if (collCanvas && window.financeCollectionData) {
            const existingChart = Chart.getChart(collCanvas);
            if (existingChart) existingChart.destroy();

            const d = window.financeCollectionData;
            new Chart(collCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: ['Billed', 'Collected', 'Outstanding'],
                    datasets: [{
                        data: [d.billed, d.collected, d.outstanding],
                        backgroundColor: ['rgba(33,150,243,0.7)', 'rgba(76,175,80,0.8)', 'rgba(255,152,0,0.8)'],
                        borderRadius: 6,
                        borderSkipped: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(ctx) {
                                    return d.currency + ' ' + Number(ctx.parsed.y).toLocaleString();
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: v => d.currency + ' ' + Number(v).toLocaleString() }
                        }
                    }
                }
            });
        }

        // 2. Payment Method Doughnut Chart
        const methCanvas = document.getElementById('financeMethodChart');
        if (methCanvas && window.financeMethodData && window.financeMethodData.length > 0) {
            const existingChart = Chart.getChart(methCanvas);
            if (existingChart) existingChart.destroy();

            const colors = ['#4CAF50','#2196F3','#9C27B0','#FF9800','#00BCD4','#607D8B'];
            const labels = window.financeMethodData.map(m => m.label);
            const values = window.financeMethodData.map(m => m.value);

            new Chart(methCanvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{ data: values, backgroundColor: colors.slice(0, labels.length), borderWidth: 2 }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '65%',
                    plugins: { legend: { display: false } }
                }
            });
        }
    }

    window.initFinanceCharts = initFinanceCharts;
})();
