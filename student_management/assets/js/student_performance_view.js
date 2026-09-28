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

    const editForm = document.getElementById('editStudentForm');
    const studentsPostUrl = typeof window.getAjaxTargetUrl === 'function'
        ? window.getAjaxTargetUrl('students.php')
        : window.SAStudentsPostUrl;
    if (editForm && studentsPostUrl) {
        editForm.setAttribute('action', studentsPostUrl);
        if (editForm.dataset.spvAjaxBound !== '1') {
            editForm.dataset.spvAjaxBound = '1';
            editForm.addEventListener('submit', function(e) {
                if (e.defaultPrevented) return;
                e.preventDefault();

                const submitBtn = editForm.querySelector('button[type="submit"]');
                const originalText = submitBtn ? submitBtn.innerHTML : '';
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';
                }

                fetch(editForm.getAttribute('action') || studentsPostUrl, {
                    method: 'POST',
                    body: new FormData(editForm),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                })
                    .then((res) => res.text())
                    .then((text) => {
                        try {
                            return JSON.parse(text);
                        } catch (err) {
                            throw new Error(text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim() || 'Update failed. Please try again.');
                        }
                    })
                    .then((data) => {
                        const ok = data && data.status === 'success';
                        if (typeof showToast === 'function') {
                            showToast(data?.message || (ok ? 'Student updated.' : 'Update failed.'), ok ? 'success' : 'error');
                        }
                        if (!ok) return;

                        const modalEl = document.getElementById('editStudentModal');
                        if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                        }

                        const trigger = document.getElementById('spvEditStudentTrigger');
                        const studentId = trigger?.dataset?.id || '';
                        let refreshModule = 'student_performance_view.php';
                        try {
                            const url = new URL(window.location.href);
                            const token = url.searchParams.get('student_token') || '';
                            const from = url.searchParams.get('from') || '';
                            const params = new URLSearchParams();
                            if (token) params.set('student_token', token);
                            else if (studentId) params.set('student_id', studentId);
                            if (from) params.set('from', from);
                            const qs = params.toString();
                            refreshModule += qs ? '?' + qs : '';
                        } catch (err) {
                            if (studentId) refreshModule += '?student_id=' + encodeURIComponent(studentId);
                        }

                        if (typeof loadModule === 'function') {
                            loadModule(refreshModule, null);
                        } else {
                            window.location.reload();
                        }

                    })
                    .catch((err) => {
                        if (typeof showToast === 'function') {
                            showToast(err?.message || 'Update failed. Please try again.', 'error');
                        }
                    })
                    .finally(() => {
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalText;
                        }
                    });
            });
        }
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

    page.querySelectorAll('.js-spv-edit-student').forEach((button) => {
        if (button.dataset.spvEditBound === '1') return;
        button.dataset.spvEditBound = '1';
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const trigger = document.getElementById('spvEditStudentTrigger');
            if (trigger && typeof window.editStudent === 'function') {
                window.editStudent(trigger);
            } else if (typeof showToast === 'function') {
                showToast('Student edit form is unavailable. Please reload the page.', 'error');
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


