(function() {
    const page = document.querySelector('.student-performance-view-page');
    if (!page) return;

    if (typeof Chart !== 'undefined') {
        Chart.defaults.font.family = "'Inter', sans-serif";
        Chart.defaults.color = '#475569';
    }

    function parseJsonData(el, name, fallback) {
        try {
            return JSON.parse(el?.dataset[name] || JSON.stringify(fallback));
        } catch (e) {
            return fallback;
        }
    }

    function initAttendanceChart() {
        const canvas = document.getElementById('attendanceDoughnutChart') || document.getElementById('attendanceChart_v2');
        if (!canvas || typeof Chart === 'undefined') return;

        let dataValues = [0, 0, 0, 0];
        const rawChart = parseJsonData(canvas, 'chart', null);
        if (rawChart) {
            dataValues = [
                parseInt(rawChart.present || 0, 10),
                parseInt(rawChart.absent || 0, 10),
                parseInt(rawChart.late || 0, 10),
                parseInt(rawChart.excused || 0, 10)
            ];
        } else {
            dataValues = parseJsonData(canvas, 'values', [0, 0, 0, 0]);
        }

        new Chart(canvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Present', 'Absent', 'Late', 'Excused'],
                datasets: [{
                    data: dataValues,
                    backgroundColor: ['#10B981', '#EF4444', '#F59E0B', '#3B82F6'],
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { padding: 15, usePointStyle: true, font: { weight: 'bold', size: 11 } }
                    }
                },
                cutout: '65%'
            }
        });
    }

    function initPerformanceChart() {
        const canvas = document.getElementById('subjectPerformanceChart') || document.getElementById('performanceChart_v2');
        if (!canvas || typeof Chart === 'undefined') return;

        let labels = [];
        let values = [];
        const rawChart = parseJsonData(canvas, 'chart', null);
        if (Array.isArray(rawChart)) {
            rawChart.forEach(item => {
                labels.push(item.subject_name || 'Subject');
                values.push(parseFloat(item.avg_percentage || 0));
            });
        } else {
            labels = parseJsonData(canvas, 'labels', []);
            values = parseJsonData(canvas, 'values', []);
        }

        new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Subject Average (%)',
                    data: values,
                    backgroundColor: 'rgba(59, 130, 246, 0.85)',
                    borderRadius: 8,
                    barThickness: 24
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, max: 100, grid: { borderDash: [2, 2], drawBorder: false } },
                    x: { grid: { display: false } }
                },
                plugins: { legend: { display: false } }
            }
        });
    }

    function initTrendChart() {
        const canvas = document.getElementById('performanceTrendChart') || document.getElementById('trendChart');
        if (!canvas || typeof Chart === 'undefined') return;

        const ctx = canvas.getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 300);
        gradient.addColorStop(0, 'rgba(59, 130, 246, 0.35)');
        gradient.addColorStop(1, 'rgba(59, 130, 246, 0.0)');

        const labels = parseJsonData(canvas, 'labels', []);
        const scores = parseJsonData(canvas, 'scores', parseJsonData(canvas, 'values', []));
        const names = parseJsonData(canvas, 'names', []);

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Exam Score (%)',
                    data: scores,
                    borderColor: '#3b82f6',
                    backgroundColor: gradient,
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#ffffff',
                    pointBorderColor: '#3b82f6',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, max: 100, grid: { borderDash: [2, 2], color: '#f1f5f9' } },
                    x: { grid: { display: false } }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1e293b',
                        padding: 12,
                        titleFont: { size: 13, weight: 'bold' },
                        bodyFont: { size: 13 },
                        callbacks: {
                            title: function(context) {
                                const index = context[0].dataIndex;
                                return names[index] || context[0].label;
                            },
                            label: function(context) {
                                return 'Score: ' + context.parsed.y + '%';
                            }
                        }
                    }
                }
            }
        });
    }

    function exportStudentRecordCSV(studentId) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        form.target = 'scholaraims_student_record_preview';

        const fields = {
            source: 'student_record',
            doc_type: 'csv',
            student_id: studentId,
            csrf_token: page.dataset.csrfToken || ''
        };

        Object.keys(fields).forEach((name) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        if (typeof showToast === 'function') {
            showToast('Student record CSV opened in preview.', 'success');
        }
    }

    function exportAttachmentsZip(submissionId) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '../api/export_attachments.php';
        form.target = '_blank';

        const fields = {
            id: submissionId,
            csrf_token: page.dataset.csrfToken || ''
        };

        Object.keys(fields).forEach((name) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    }

    page.querySelectorAll('.js-progress-width[data-progress]').forEach((bar) => {
        const value = Math.max(0, Math.min(100, Number(bar.dataset.progress || 0)));
        bar.style.width = value + '%';
    });

    initAttendanceChart();
    initPerformanceChart();
    initTrendChart();

    if (!document.querySelector('.modal.show')) {
        document.querySelectorAll('.modal-backdrop').forEach((backdrop) => backdrop.remove());
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
    }

    page.querySelectorAll('.js-spv-dropdown-menu').forEach((button) => {
        if (button.dataset.spvDropdownBound === '1') return;
        button.dataset.spvDropdownBound = '1';
        button.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                bootstrap.Dropdown.getOrCreateInstance(button).toggle();
                return;
            }

            const menu = button.parentElement?.querySelector('.dropdown-menu');
            if (menu) {
                menu.classList.toggle('show');
                button.setAttribute('aria-expanded', menu.classList.contains('show') ? 'true' : 'false');
            }
        });
    });

    if (!window.studentPerformanceViewHandlersBound) {
        window.studentPerformanceViewHandlersBound = true;
        document.addEventListener('click', function(e) {
            const exportBtn = e.target.closest('.js-export-student-record-csv[data-student-id]');
            if (exportBtn) {
                exportStudentRecordCSV(exportBtn.dataset.studentId);
                return;
            }

            const attachmentsBtn = e.target.closest('.js-export-attachments[data-submission-id]');
            if (attachmentsBtn) {
                exportAttachmentsZip(attachmentsBtn.dataset.submissionId);
                return;
            }

            const modBtn = e.target.closest('.js-btn-load-module[data-module]');
            if (modBtn) {
                if (e.defaultPrevented) return;
                e.preventDefault();
                const modUrl = modBtn.dataset.module;
                if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
            }
        });
    }
})();


