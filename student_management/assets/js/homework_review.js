/**
 * ScholarAIMS - Homework Submissions Review Client Controller
 * High-Performance Client Slice Pagination, Live Filtering, Bulk Grading, Document Viewer & Export Logic
 */

(function () {
    'use strict';

    let config = {};

    window.initHomeworkReview = function (options) {
        config = options || {};
        setupListeners();
    };

    function getCsrfToken() {
        return config.csrfToken ||
               document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    function escapeHtml(text) {
        if (!text) return "";
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function setupListeners() {
        const statusFilterTabs = document.getElementById('statusFilterTabs');
        const subSearchInput = document.getElementById('subSearchInput');
        const pageSizeSelect = document.getElementById('pageSizeSelect');
        const paginationNav = document.getElementById('paginationNav');
        const pageShowingStart = document.getElementById('pageShowingStart');
        const pageShowingEnd = document.getElementById('pageShowingEnd');
        const pageTotalRecords = document.getElementById('pageTotalRecords');
        const noMatchEl = document.getElementById('noSubmissionMatch');

        const allRows = Array.from(document.querySelectorAll('.submission-row'));
        let filteredRows = [...allRows];
        let currentFilter = 'all';
        let currentPage = 1;
        let pageSize = 50;

        function applyFilters(resetPage = true) {
            const searchTerm = (subSearchInput?.value || '').toLowerCase().trim();

            filteredRows = allRows.filter(row => {
                const status = row.getAttribute('data-status') || '';
                const content = row.innerText.toLowerCase();
                const matchesSearch = content.includes(searchTerm);
                let matchesFilter = true;

                if (currentFilter === 'submitted') matchesFilter = status.includes('submitted');
                else if (currentFilter === 'late') matchesFilter = status.includes('late');
                else if (currentFilter === 'pending') matchesFilter = status.includes('pending');

                return matchesSearch && matchesFilter;
            });

            if (resetPage) currentPage = 1;
            renderPagination();
        }

        function renderPagination() {
            const total = filteredRows.length;
            const size = (pageSize === 'all') ? total : parseInt(pageSize, 10);
            const totalPages = Math.max(1, Math.ceil(total / (size || 1)));

            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;

            const startIndex = (size === 'all') ? 0 : (currentPage - 1) * size;
            const endIndex = (size === 'all') ? total : Math.min(startIndex + size, total);

            // Hide all rows first
            allRows.forEach(row => { row.style.display = 'none'; });

            // Display only current slice
            for (let i = startIndex; i < endIndex; i++) {
                if (filteredRows[i]) {
                    filteredRows[i].style.display = '';
                }
            }

            // Update info counters
            if (pageShowingStart) pageShowingStart.innerText = total === 0 ? 0 : startIndex + 1;
            if (pageShowingEnd) pageShowingEnd.innerText = endIndex;
            if (pageTotalRecords) pageTotalRecords.innerText = total;

            if (noMatchEl) {
                noMatchEl.style.display = (total === 0 && allRows.length > 0) ? 'block' : 'none';
            }

            // Render Pagination Buttons
            if (paginationNav) {
                if (totalPages <= 1 || size === 'all') {
                    paginationNav.innerHTML = '';
                    return;
                }

                let html = '';
                const prevDisabled = currentPage <= 1 ? 'disabled' : '';
                html += `
                    <li class="page-item ${prevDisabled}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-page-btn" data-page="${currentPage - 1}">
                            <i class="fas fa-chevron-left small"></i>
                        </button>
                    </li>`;

                const startP = Math.max(1, currentPage - 2);
                const endP = Math.min(totalPages, currentPage + 2);

                if (startP > 1) {
                    html += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-page-btn" data-page="1">1</button></li>`;
                    if (startP > 2) html += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
                }

                for (let p = startP; p <= endP; p++) {
                    const isActive = p === currentPage;
                    const activeClass = isActive ? 'text-white page-link-active-blue' : 'bg-white text-dark';
                    html += `
                        <li class="page-item ${isActive ? 'active' : ''}">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none js-page-btn ${activeClass}" data-page="${p}">${p}</button>
                        </li>`;
                }

                if (endP < totalPages) {
                    if (endP < totalPages - 1) html += `<li class="page-item disabled"><span class="page-link border-0 bg-transparent">...</span></li>`;
                    html += `<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-page-btn" data-page="${totalPages}">${totalPages}</button></li>`;
                }

                const nextDisabled = currentPage >= totalPages ? 'disabled' : '';
                html += `
                    <li class="page-item ${nextDisabled}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-page-btn" data-page="${currentPage + 1}">
                            <i class="fas fa-chevron-right small"></i>
                        </button>
                    </li>`;

                paginationNav.innerHTML = html;
            }
        }

        // Initialize Pagination
        applyFilters(true);

        if (statusFilterTabs) {
            statusFilterTabs.querySelectorAll('.filter-tab-pill, .filter-pill').forEach(pill => {
                pill.addEventListener('click', () => {
                    statusFilterTabs.querySelectorAll('.filter-tab-pill, .filter-pill').forEach(p => p.classList.remove('active'));
                    pill.classList.add('active');
                    currentFilter = pill.getAttribute('data-filter') || 'all';
                    applyFilters(true);
                });
            });
        }

        ['input', 'keyup', 'change'].forEach(evt => {
            subSearchInput?.addEventListener(evt, () => applyFilters(true));
        });
        window.filterSubmissions = () => applyFilters(true);

        pageSizeSelect?.addEventListener('change', function () {
            pageSize = this.value;
            applyFilters(true);
        });

        document.addEventListener('click', function (e) {
            const pageBtn = e.target.closest('.js-page-btn');
            if (pageBtn && !pageBtn.closest('.disabled')) {
                const targetPage = parseInt(pageBtn.getAttribute('data-page'), 10);
                if (!isNaN(targetPage) && targetPage !== currentPage) {
                    currentPage = targetPage;
                    renderPagination();
                    const tableCard = document.querySelector('.custom-table-card');
                    if (tableCard) {
                        tableCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                }
            }
        });

        // Bulk Selection Logic
        const selectAllBtn = document.getElementById('selectAllSubmissions');
        const bulkMenuBar = document.getElementById('bulkMenuBar');
        const selectedCountSpan = document.getElementById('selectedCount');
        const subCheckboxes = document.querySelectorAll('.sub-checkbox');

        function updateBulkStats() {
            const checked = document.querySelectorAll('.sub-checkbox:checked').length;
            if (selectedCountSpan) selectedCountSpan.innerText = checked;
            if (bulkMenuBar) {
                if (checked > 0) bulkMenuBar.classList.add('active');
                else bulkMenuBar.classList.remove('active');
            }
        }

        if (selectAllBtn) {
            selectAllBtn.addEventListener('change', function () {
                subCheckboxes.forEach(cb => {
                    if (cb.closest('tr')?.style.display !== 'none') {
                        cb.checked = this.checked;
                    }
                });
                updateBulkStats();
            });
        }

        subCheckboxes.forEach(cb => {
            cb.addEventListener('change', updateBulkStats);
        });

        window.clearSelection = function () {
            subCheckboxes.forEach(cb => { cb.checked = false; });
            if (selectAllBtn) selectAllBtn.checked = false;
            updateBulkStats();
        };

        window.openBulkGradeModal = function () {
            const checked = document.querySelectorAll('.sub-checkbox:checked').length;
            const countEl = document.getElementById('bulkModalCount');
            if (countEl) countEl.innerText = checked;
            const modalEl = document.getElementById('bulkGradeModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        };

        window.handleBulkAction = function (status) {
            const selectedIds = Array.from(document.querySelectorAll('.sub-checkbox:checked')).map(cb => cb.getAttribute('data-id'));
            if (!selectedIds.length) return;

            const actionLabel = status.toUpperCase();
            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm('Bulk Status Update', `Are you sure you want to mark ${selectedIds.length} students as ${actionLabel}?`, () => executeBulkUpdate(selectedIds, status));
            } else if (typeof window.showToast === 'function') {
                window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
            }
        };

        window.handleBulkZero = function () {
            const selectedIds = Array.from(document.querySelectorAll('.sub-checkbox:checked')).map(cb => cb.getAttribute('data-id'));
            if (!selectedIds.length) return;

            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm('Bulk Penalty', `Marking ${selectedIds.length} students with a grade of ZERO. Proceed?`, () => executeBulkUpdate(selectedIds, 'rejected', 0, 'Assignment missed / marked zero by teacher.'));
            } else if (typeof window.showToast === 'function') {
                window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
            }
        };

        window.saveBulkGrading = function () {
            const selectedIds = Array.from(document.querySelectorAll('.sub-checkbox:checked')).map(cb => cb.getAttribute('data-id'));
            const grade = document.getElementById('bulk_grade')?.value || '';
            const feedback = document.getElementById('bulk_feedback')?.value || '';
            const gradeNum = parseInt(grade, 10);
            const status = (!isNaN(gradeNum) && gradeNum >= 40) ? 'approved' : 'submitted';

            executeBulkUpdate(selectedIds, status, grade, feedback);
            const modalEl = document.getElementById('bulkGradeModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getInstance(modalEl)?.hide();
            }
        };

        function executeBulkUpdate(ids, status, grade = null, feedback = '') {
            const fd = new FormData();
            fd.append('action', 'bulk_update_submissions');
            ids.forEach(id => fd.append('student_ids[]', id));
            fd.append('status', status);
            if (grade !== null) fd.append('grade', grade);
            fd.append('feedback', feedback);
            fd.append('homework_id', config.hwId || '');
            fd.append('csrf_token', getCsrfToken());

            if (typeof $ !== 'undefined') $('#loader').show();

            fetch(`homework_review.php?ajax=1&id=${encodeURIComponent(config.hwId || '')}`, {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(res => {
                if (typeof $ !== 'undefined') $('#loader').hide();
                if (res.success) {
                    if (typeof showToast === 'function') showToast(res.message, 'success');
                    if (typeof loadModule === 'function') {
                        loadModule(`homework_review.php?id=${encodeURIComponent(config.hwId || '')}`);
                    } else {
                        window.location.reload();
                    }
                } else {
                    if (typeof showToast === 'function') showToast(res.error || 'Bulk update failed', 'danger');
                }
            })
            .catch(e => {
                if (typeof $ !== 'undefined') $('#loader').hide();
                console.error(e);
            });
        }

        window.openReviewModal = function (data) {
            if (!data) return;
            const revSubId = document.getElementById('rev_sub_id');
            const revGrade = document.getElementById('rev_grade');
            const revFeedback = document.getElementById('rev_feedback');
            const revStatus = document.getElementById('rev_status');

            if (revSubId) revSubId.value = data.submission_id || '';
            if (revGrade) revGrade.value = data.grade || '';
            if (revFeedback) revFeedback.value = data.feedback || '';
            if (revStatus) revStatus.value = data.status || 'submitted';

            const infoEl = document.getElementById('reviewStudentInfo');
            if (infoEl) {
                infoEl.innerHTML = `
                    <h5 class="fw-bold mb-1 text-dark">${escapeHtml(data.name)}</h5>
                    <div class="text-muted small fw-medium">Roll: ${escapeHtml(data.roll_no)} • Class ${escapeHtml(data.class_name)}</div>
                `;
            }

            let content = '';
            if (data.submission_text) {
                content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">Student Response:</label><div class="small bg-white p-3 border rounded-3 shadow-sm" style="max-height: 150px; overflow-y: auto;">${escapeHtml(data.submission_text)}</div></div>`;
            }

            if (data.file_path) {
                const ext = data.file_path.split('.').pop().toLowerCase();
                const isImg = ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext);
                const isPdf = ext === 'pdf';
                const fileUrl = `../api/view_homework_file.php?kind=submission&id=${encodeURIComponent(data.submission_id)}`;

                content += `
                <div class="mb-3">
                    <label class="text-muted small fw-bold mb-2 d-block">Submitted Attachment</label>
                    <a href="${fileUrl}" download target="_blank" class="d-flex align-items-center p-3 rounded-4 text-decoration-none bg-white border shadow-sm hover-elevate transition-all">
                        <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center me-3" style="width: 45px; height: 45px; flex-shrink: 0;">
                            <i class="fas fa-file-download fa-lg"></i>
                        </div>
                        <div class="flex-grow-1 min-width-0">
                            <div class="text-dark fw-bold small text-truncate mb-0">Download Submission</div>
                            <div class="text-muted" style="font-size: 0.75rem;">.${ext.toUpperCase()} File (Click to download)</div>
                        </div>
                        <i class="fas fa-download text-muted small ms-2"></i>
                    </a>
                </div>`;

                if (isImg) {
                    content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">Image Preview:</label><img src="${fileUrl}" class="img-fluid rounded-3 border shadow-sm"></div>`;
                } else if (isPdf) {
                    content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">PDF Preview:</label><iframe src="${fileUrl}" class="preview-frame" style="width: 100%; height: 350px; border: 1px solid #e5e7eb; border-radius: 8px;"></iframe></div>`;
                }
            }

            if (data.submission_link) {
                const safeLink = encodeURI(data.submission_link).startsWith('http') ? encodeURI(data.submission_link) : '#';
                content += `<div class="mb-3"><label class="text-muted small fw-bold mb-1">External Link:</label><div><a href="${safeLink}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border rounded-3 w-100 text-truncate p-2 text-primary fw-bold"><i class="fas fa-link me-2"></i>Open Project / Link</a></div></div>`;
            }

            const contentArea = document.getElementById('submissionContentArea');
            if (contentArea) {
                contentArea.innerHTML = content || '<p class="text-muted small mb-0 d-flex align-items-center justify-content-center py-5 bg-light rounded-4 border-dashed"><i class="fas fa-info-circle me-2"></i>No submission content found.</p>';
            }

            const modalEl = document.getElementById('reviewSubmissionModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        };

        window.saveGrading = function (btn) {
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
            btn.disabled = true;

            const fd = new FormData();
            fd.append('action', 'update_homework_submission');
            fd.append('submission_id', document.getElementById('rev_sub_id')?.value || '');
            fd.append('grade', document.getElementById('rev_grade')?.value || '');
            fd.append('feedback', document.getElementById('rev_feedback')?.value || '');
            fd.append('status', document.getElementById('rev_status')?.value || 'submitted');
            fd.append('csrf_token', getCsrfToken());

            fetch(`homework_review.php?id=${encodeURIComponent(config.hwId || '')}&ajax=1`, {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (typeof showToast === 'function') showToast(res.message || 'Submission updated', 'success');
                    if (typeof loadModule === 'function') {
                        loadModule(`homework_review.php?id=${encodeURIComponent(config.hwId || '')}`);
                    } else {
                        window.location.reload();
                    }
                } else {
                    if (typeof showToast === 'function') showToast(res.error || 'Update failed', 'danger');
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            })
            .catch(e => {
                if (typeof showToast === 'function') showToast(e.message, 'danger');
                btn.innerHTML = originalText;
                btn.disabled = false;
            });
        };

        window.exportToCSV = function () {
            const fd = new FormData();
            fd.append('export', 'csv');
            fd.append('csrf_token', getCsrfToken());
            const exportUrl = typeof getAjaxTargetUrl === 'function'
                ? getAjaxTargetUrl(`homework_review.php?id=${encodeURIComponent(config.hwId || '')}`)
                : `homework_review.php?id=${encodeURIComponent(config.hwId || '')}`;

            fetch(exportUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(async response => {
                if (!response.ok) throw new Error((await response.text()).trim() || 'Export failed');
                return response.blob();
            })
            .then(blob => {
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `homework_submissions_${config.hwId || 'export'}.csv`;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
                if (typeof showToast === 'function') showToast('Submission data exported to CSV.', 'success');
            })
            .catch(() => {
                if (typeof showToast === 'function') showToast('Submission export failed.', 'danger');
            });
        };

        window.exportToPDF = function () {
            try {
                if (!window.jspdf) {
                    if (typeof showToast === 'function') showToast('PDF export library loading...', 'warning');
                    return;
                }
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF();
                const body = config.submissionsPdfData || [];

                doc.setFontSize(18);
                doc.setTextColor(40, 40, 40);
                doc.text("Homework Results: " + (config.hwTitle || 'Homework'), 14, 20);

                doc.setFontSize(11);
                doc.setTextColor(100, 100, 100);
                doc.text("Class: " + (config.hwClass || ''), 14, 28);
                doc.text("Subject: " + (config.hwSubject || 'General'), 14, 34);
                doc.text("Date Exported: " + new Date().toLocaleDateString(), 14, 40);

                if (typeof doc.autoTable === 'function') {
                    doc.autoTable({
                        startY: 50,
                        head: [['Student Name', 'Status', 'Submitted At', 'Grade']],
                        body: body.map(row => [row.name, row.status, row.at, row.grade]),
                        styles: { fontSize: 9, cellPadding: 4 },
                        headStyles: { fillColor: [78, 115, 223], textColor: 255, fontStyle: 'bold' },
                        alternateRowStyles: { fillColor: [248, 249, 252] },
                        margin: { top: 50 }
                    });
                }

                const filename = `Homework_Results_${(config.hwTitle || 'homework').replace(/[^a-zA-Z0-9]/g, '_')}.pdf`;
                doc.save(filename);

                if (typeof showToast === 'function') showToast('Report generated! Your PDF is ready.', 'success');
            } catch (error) {
                console.error("PDF Export Error:", error);
                if (typeof showToast === 'function') showToast("Failed to generate PDF: " + error.message, 'danger');
            }
        };

        // Event delegation
        document.addEventListener('click', function (e) {
            if (e.target.closest('.js-load-homework')) {
                if (typeof loadModule === 'function') loadModule('homework.php');
                else window.location.href = 'index.php?module=homework.php';
                return;
            }

            if (e.target.closest('.js-open-session-modal')) {
                if (typeof openSessionModal === 'function') openSessionModal();
                return;
            }

            if (e.target.closest('.js-export-csv')) {
                exportToCSV();
                return;
            }

            const reviewBtn = e.target.closest('.js-open-review-modal');
            if (reviewBtn) {
                try {
                    openReviewModal(JSON.parse(reviewBtn.dataset.submission));
                } catch (err) {
                    console.error('Invalid submission JSON data:', err);
                }
                return;
            }

            if (e.target.closest('.js-open-bulk-grade')) {
                openBulkGradeModal();
                return;
            }

            const bulkActionBtn = e.target.closest('.js-bulk-action');
            if (bulkActionBtn) {
                handleBulkAction(bulkActionBtn.dataset.status);
                return;
            }

            if (e.target.closest('.js-bulk-zero')) {
                handleBulkZero();
                return;
            }

            if (e.target.closest('.js-clear-selection')) {
                clearSelection();
                return;
            }

            if (e.target.closest('.js-save-bulk-grading')) {
                saveBulkGrading();
                return;
            }

            const saveBtn = e.target.closest('.js-save-grading');
            if (saveBtn) {
                saveGrading(saveBtn);
            }
        });
    }

})();
