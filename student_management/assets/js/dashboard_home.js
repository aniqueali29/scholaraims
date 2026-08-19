/**
 * ScholarAIMS - Executive Analytics Dashboard Script
 * Handles real-time telemetry charting (Weekly Attendance Line Chart, Doughnut Gauge),
 * background live updates polling, navigation delegations, and session setup wizard modal.
 */

(function() {
    // 1. Initialize Attendance Trend Chart
    function initAttendanceCharts() {
        if (typeof Chart === 'undefined') return;

        const canvas = document.getElementById('attendanceChart');
        if (canvas) {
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
            const presentCount = window.dashboardAttPresent || 0;
            const absentCount  = window.dashboardAttAbsent || 0;
            const lateCount    = window.dashboardAttLate || 0;

            new Chart(pulseCanvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: ['Present', 'Absent', 'Late'],
                    datasets: [{
                        data: [presentCount, absentCount, lateCount],
                        backgroundColor: ['#28a745', '#dc3545', '#ffc107'],
                        borderWidth: 0,
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: { display: false }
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

    function updateDashboardLiveStats() {
        if (typeof currentModule !== 'undefined' && !currentModule.includes('dashboard_home.php')) {
            return;
        }
        
        $.get('../api/dashboard_live_updates.php', function(res) {
            if (!res || !res.success) return;
            
            // Messaging Health
            if ($('#count_pending_sms').length && res.messaging) {
                $('#count_sent_sms').text(res.messaging.sent.toLocaleString());
                $('#count_pending_sms').text(res.messaging.pending.toLocaleString());
                $('#count_failed_sms').text(res.messaging.failed.toLocaleString());
                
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
            if ($('#count_total_students').length && res.students && res.attendance) {
                $('#count_total_students').text(res.students.total.toLocaleString());
                $('#count_attendance_present').text(res.attendance.present.toLocaleString());
                $('#count_total_students_attendance').text(res.students.total.toLocaleString());
                $('#count_absent').text(res.attendance.absent.toLocaleString());
                $('#count_late').text(res.attendance.late.toLocaleString());
                
                if (res.attendance.present > 0) {
                    $('.pulse-dot.attendance').addClass('pulse');
                }
            }

            // Financial Metrics
            if ($('#count_monthly_revenue').length && res.revenue) {
                const sym = res.revenue.currency_symbol || '';
                if (sym) {
                    $('#db_currency_sym, #db_currency_sym2').text(sym);
                }
                $('#count_monthly_revenue').text(res.revenue.monthly_formatted || res.revenue.monthly.toLocaleString());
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
    if (!window.dashboardHomeDelegatedEventsBound) {
        window.dashboardHomeDelegatedEventsBound = true;

        const openDashboardModule = function(target) {
            if (!target) return;
            if (typeof loadModule === 'function') loadModule(target);
            else window.location.href = 'index.php?module=' + encodeURIComponent(target);
        };

        $(document).on('click', '[data-dashboard-module]', function(e) {
            e.preventDefault();
            openDashboardModule($(this).data('dashboard-module'));
        });

        $(document).on('keydown', '[data-dashboard-module]', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                openDashboardModule($(this).data('dashboard-module'));
            }
        });
    }

    // 4. Setup Wizard Form
    const wizardForm = document.getElementById('setupWizardForm');
    if (wizardForm) {
        document.querySelectorAll('[data-session-focus]').forEach(function(input) {
            const container = document.getElementById(input.dataset.sessionFocus);
            if (!container) return;
            input.addEventListener('focus', function() {
                container.classList.add('border-primary', 'shadow-sm');
            });
            input.addEventListener('blur', function() {
                container.classList.remove('border-primary', 'shadow-sm');
            });
        });

        wizardForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = this.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Setting up...';
            btn.disabled = true;
            
            const formData = $(this).serialize();
            
            $.ajax({
                url: 'setup_wizard_ajax.php',
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        btn.innerHTML = '<i class="fas fa-check"></i> Success!';
                        $(btn).removeClass('btn-primary').addClass('btn-success');
                        if (typeof showToast === 'function') showToast('Session setup complete!', 'success');
                        setTimeout(() => {
                            window.location.reload();
                        }, 1000);
                    } else {
                        if (typeof showToast === 'function') {
                            showToast(data.message || 'Setup failed. Please try again.', 'error');
                        }
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }
                },
                error: function(xhr) {
                    let msg = 'An error occurred. Please try again.';
                    if (xhr.status === 401) msg = 'Session expired. Please login again.';
                    else if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    
                    if (typeof showToast === 'function') {
                        showToast(msg, 'error');
                    }
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            });
        });
    }

    // Auto-run on document ready
    $(document).ready(function() {
        initAttendanceCharts();
        
        if (window.dashboardPoller) clearInterval(window.dashboardPoller);
        setTimeout(updateDashboardLiveStats, 600);
        window.dashboardPoller = setInterval(updateDashboardLiveStats, 10000);
    });
})();
