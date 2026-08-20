/**
 * ScholarAIMS - Homework & Academic LMS Client Engine
 */

(function (window, document) {
    'use strict';

    function escapeHtml(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    // 1. Homework Modal Management (Add/Edit)
    window.resetHomeworkModal = function () {
        const modalEl = document.getElementById('addHomeworkModal');
        if (!modalEl) return;

        const modal = modalEl.querySelector('.modal-title');
        if (modal) modal.innerHTML = '<i class="fas fa-plus-circle text-primary"></i> Assign Homework';
        
        const actionInput = modalEl.querySelector('input[name="action"]');
        if (actionInput) actionInput.value = 'add_homework';
        
        modalEl.querySelector('input[name="homework_id"]')?.remove();
        modalEl.querySelector('form')?.reset();
        
        const currentAtt = document.getElementById('currentAttachmentInfo');
        if (currentAtt) currentAtt.style.display = 'none';

        const subjectSelect = document.getElementById('subjectSelect');
        if (subjectSelect) subjectSelect.innerHTML = '<option value="">Select Class First</option>';

        const classVal = document.getElementById('classInput')?.value || '';
        if (classVal) {
            window.loadSubjects(classVal);
            window.loadSectionsHW(classVal);
        } else {
            window.loadSectionsHW('');
        }

        if (typeof bootstrap !== 'undefined') {
            const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modalInstance.show();
        }
    };

    window.editHomework = function (hw) {
        const modalEl = document.getElementById('addHomeworkModal');
        if (!modalEl) return;

        const titleEl = modalEl.querySelector('.modal-title');
        if (titleEl) titleEl.innerHTML = '<i class="fas fa-edit text-info"></i> Edit Homework';
        
        const actionInput = modalEl.querySelector('input[name="action"]');
        if (actionInput) actionInput.value = 'edit_homework';

        let idField = modalEl.querySelector('input[name="homework_id"]');
        if (!idField) {
            idField = document.createElement('input');
            idField.type = 'hidden';
            idField.name = 'homework_id';
            modalEl.querySelector('form')?.appendChild(idField);
        }
        idField.value = hw.id;

        if (modalEl.querySelector('[name="class_name"]')) modalEl.querySelector('[name="class_name"]').value = hw.class_name;
        if (modalEl.querySelector('[name="dept_tech"]')) modalEl.querySelector('[name="dept_tech"]').value = (hw.department_id || '') + '_' + (hw.technology_id || '');
        if (modalEl.querySelector('[name="section"]')) modalEl.querySelector('[name="section"]').value = hw.section || '';
        if (modalEl.querySelector('[name="title"]')) modalEl.querySelector('[name="title"]').value = hw.title;
        if (modalEl.querySelector('[name="description"]')) modalEl.querySelector('[name="description"]').value = hw.description;
        if (modalEl.querySelector('[name="due_date"]')) modalEl.querySelector('[name="due_date"]').value = hw.due_date;

        const attachmentInfo = document.getElementById('currentAttachmentInfo');
        const attachmentLink = document.getElementById('currentAttachmentLink');
        if (hw.file_path && attachmentInfo && attachmentLink) {
            attachmentInfo.style.display = 'block';
            attachmentLink.href = '../api/view_homework_file.php?kind=assignment&id=' + encodeURIComponent(hw.id);
            attachmentLink.textContent = 'View Current File';
        } else if (attachmentInfo) {
            attachmentInfo.style.display = 'none';
        }

        window.loadSubjects(hw.class_name, hw.subject_id);
        window.loadSectionsHW(hw.class_name, hw.section);

        if (typeof bootstrap !== 'undefined') {
            const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modalInstance.show();
        }
    };

    window.loadSectionsHW = function (className, selectedSection = null) {
        const sectionSelect = document.getElementById('sectionSelectHW');
        if (!sectionSelect) return;

        sectionSelect.innerHTML = '<option value="">Loading...</option>';
        const allSections = window.scholarHomeworkSections || [];
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();

        let filtered = [];
        if (!className) {
            const uniqueSections = [...new Set(allSections.map(s => s.section))];
            uniqueSections.forEach(sec => filtered.push({ section: sec }));
        } else {
            filtered = allSections.filter(s => normalize(s.class_name) === normalize(className));
        }

        let html = '<option value="">All Sections</option>';
        filtered.forEach(s => {
            html += `<option value="${escapeHtml(s.section)}" ${selectedSection == s.section ? 'selected' : ''}>Section ${escapeHtml(s.section)}</option>`;
        });
        sectionSelect.innerHTML = html;

        if (selectedSection && sectionSelect.value != selectedSection) {
            const manualOpt = document.createElement('option');
            manualOpt.value = selectedSection;
            manualOpt.textContent = `Section ${selectedSection}`;
            manualOpt.selected = true;
            sectionSelect.appendChild(manualOpt);
        }
    };

    window.loadSubjects = function (className, selectedId = null) {
        const subjectSelect = document.getElementById('subjectSelect');
        if (!subjectSelect) return;

        subjectSelect.innerHTML = '<option value="">Loading...</option>';
        const subjects = window.scholarHomeworkSubjects || [];

        const deptTechVal = document.getElementById('deptTechInput')?.value || '';
        let selectedTechId = '';
        if (deptTechVal && deptTechVal.includes('_')) {
            selectedTechId = deptTechVal.split('_')[1];
        }

        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
        const filtered = subjects.filter(s => {
            const classMatches = normalize(s.class_name) === normalize(className);
            if (!classMatches) return false;

            if (selectedTechId) {
                return !s.technology_id || s.technology_id == 0 || s.technology_id == selectedTechId;
            }
            return true;
        });

        let html = '<option value="">Select Subject</option>';
        filtered.forEach(s => {
            html += `<option value="${s.id}" ${selectedId == s.id ? 'selected' : ''}>${escapeHtml(s.subject_name)}</option>`;
        });
        subjectSelect.innerHTML = html;
    };

    window.loadHomework = function (pageNum = 1) {
        const classVal = document.querySelector('.pro-filter-select')?.value || '';
        const dtVal = document.getElementById('filterDeptTech')?.value || '';
        if (typeof window.loadModule === 'function') {
            window.loadModule(`homework.php?page=${pageNum}&class=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}`);
        } else {
            window.location.href = `homework.php?page=${pageNum}&class=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}`;
        }
    };

    window.viewAssignedStudents = function (className, section, title, filterDt = '') {
        const modalEl = document.getElementById('viewStudentsModal');
        const listContainer = document.getElementById('assignedStudentsList');
        const modalTitle = document.getElementById('viewStudentsTitle');
        const sectionBadge = document.getElementById('viewStudentsSection');
        const countBadge = document.getElementById('viewStudentsCount');

        if (modalTitle) modalTitle.textContent = title;
        if (sectionBadge) sectionBadge.textContent = section ? `Section ${section}` : 'All Sections';
        if (countBadge) countBadge.textContent = '...';
        if (listContainer) listContainer.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>';

        if (typeof bootstrap !== 'undefined' && modalEl) {
            new bootstrap.Modal(modalEl).show();
        }

        const formData = new FormData();
        formData.append('action', 'get_assigned_students');
        formData.append('class_name', className);
        formData.append('section', section);
        formData.append('filter_dt', filterDt);
        formData.append('csrf_token', getCsrfToken());

        fetch('homework.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.error) {
                    if (listContainer) listContainer.innerHTML = `<div class="alert alert-danger m-3">${escapeHtml(data.error)}</div>`;
                    return;
                }
                if (data.length === 0) {
                    if (countBadge) countBadge.textContent = '0';
                    if (listContainer) listContainer.innerHTML = `
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-user-slash fs-2 mb-2 d-block opacity-50"></i>
                            No students found for this assignment target.
                        </div>`;
                    return;
                }

                if (countBadge) countBadge.textContent = data.length;
                const colors = ['#eff6ff', '#f0fdf4', '#fef2f2', '#fff7ed', '#f0f9ff'];
                const textColors = ['#1d4ed8', '#16a34a', '#dc2626', '#d97706', '#0891b2'];

                let html = `
                    <div class="px-4 py-3 bg-white border-bottom sticky-top shadow-xs">
                        <div class="position-relative">
                            <i class="fas fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted" style="font-size: 0.85rem;"></i>
                            <input type="text" class="form-control form-control-sm rounded-pill ps-5 bg-light border-0 js-filter-students" placeholder="Search by student name or roll number...">
                        </div>
                    </div>
                    <div class="p-3" id="studentListItems" style="max-height: 380px; overflow-y: auto;">`;

                data.forEach((student, idx) => {
                    const initial = escapeHtml((student.name || '?').charAt(0).toUpperCase());
                    const colorIdx = (crc32Str(student.name || 'Student') % colors.length);
                    const bg = colors[Math.abs(colorIdx)];
                    const color = textColors[Math.abs(colorIdx)];

                    html += `
                        <div class="student-item d-flex align-items-center justify-content-between p-2.5 px-3 rounded-3 mb-2 shadow-xs">
                            <div class="d-flex align-items-center min-width-0 pe-2">
                                <div class="avatar-circle me-3" style="background: ${bg}; color: ${color};">
                                    ${initial}
                                </div>
                                <div class="min-width-0">
                                    <div class="fw-bold text-dark text-truncate mb-0" style="font-size: 0.9rem;">${escapeHtml(student.name)}</div>
                                    <div class="text-muted" style="font-size: 0.76rem;">
                                        Roll: <span class="fw-semibold text-dark">${escapeHtml(student.roll_no)}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex-shrink-0">
                                <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">
                                    Sec ${escapeHtml(student.section || 'A')}
                                </span>
                            </div>
                        </div>`;
                });
                html += `
                    <div id="noStudentMatch" class="text-center py-4 text-muted" style="display: none;">
                        <i class="fas fa-search mb-1 d-block opacity-50"></i>
                        No matching students found.
                    </div>
                </div>`;
                if (listContainer) listContainer.innerHTML = html;
            });
    };

    function crc32Str(str) {
        let hash = 0;
        for (let i = 0; i < str.length; i++) {
            hash = ((hash << 5) - hash) + str.charCodeAt(i);
            hash |= 0;
        }
        return hash;
    }

    window.filterStudentList = function (input) {
        const filter = input.value.toLowerCase().trim();
        const items = document.querySelectorAll('.student-item');
        let matches = 0;
        items.forEach(item => {
            const matchesSearch = item.innerText.toLowerCase().includes(filter);
            item.style.display = matchesSearch ? 'flex' : 'none';
            if (matchesSearch) matches++;
        });
        const noMatchEl = document.getElementById('noStudentMatch');
        if (noMatchEl) {
            noMatchEl.style.display = (matches === 0 && items.length > 0) ? 'block' : 'none';
        }
    };

    window.confirmDeleteHW = function (form) {
        const doDelete = function () {
            if (typeof window.loadModule === 'function') {
                if (typeof $ !== 'undefined') $('#loader').show();
                const fd = new FormData(form);
                fetch('homework.php?ajax=1', { method: 'POST', body: fd })
                    .then(r => r.text())
                    .then(html => {
                        if (typeof $ !== 'undefined') $('#loader').hide();
                        const moduleContent = document.getElementById('module-content');
                        if (moduleContent) moduleContent.innerHTML = html;
                        else window.loadModule('homework.php');
                    })
                    .catch(() => {
                        if (typeof $ !== 'undefined') $('#loader').hide();
                        if (typeof window.showToast === 'function') window.showToast('Error deleting assignment', 'danger');
                    });
            } else {
                form.submit();
            }
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Assignment', 'Are you sure you want to delete this homework assignment? All students submissions will be permanently lost.', doDelete);
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    };

    // Event Listeners Binding
    function _hwSetupListeners() {
        const classInput = document.getElementById('classInput');
        if (classInput) {
            classInput.addEventListener('change', function () {
                window.loadSubjects(this.value);
                window.loadSectionsHW(this.value);
            });
        }

        const deptTechInput = document.getElementById('deptTechInput');
        if (deptTechInput) {
            deptTechInput.addEventListener('change', function () {
                const classVal = document.getElementById('classInput')?.value || '';
                if (classVal) window.loadSubjects(classVal);
                else {
                    const sel = document.getElementById('subjectSelect');
                    if (sel) sel.innerHTML = '<option value="">Select Class First</option>';
                }
            });
        }

        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            const filterHomework = function () {
                let filter = (searchInput.value || '').toLowerCase().trim();
                let items = document.querySelectorAll('.homework-item');
                let visibleCount = 0;
                items.forEach(item => {
                    const match = (filter === '' || item.innerText.toLowerCase().includes(filter));
                    item.style.display = match ? "" : "none";
                    if (match) visibleCount++;
                });

                // Show/hide empty state placeholder if no match
                let noMatchRow = document.getElementById('noHomeworkSearchMatch');
                if (visibleCount === 0 && items.length > 0 && filter !== '') {
                    if (!noMatchRow) {
                        const tbody = document.querySelector('.homework-list-tbody') || document.querySelector('tbody');
                        if (tbody) {
                            noMatchRow = document.createElement('tr');
                            noMatchRow.id = 'noHomeworkSearchMatch';
                            noMatchRow.innerHTML = '<td colspan="6" class="text-center py-5 text-muted"><i class="fas fa-search mb-2 fa-2x d-block opacity-50"></i>No matching homework assignments found.</td>';
                            tbody.appendChild(noMatchRow);
                        }
                    } else {
                        noMatchRow.style.display = '';
                    }
                } else if (noMatchRow) {
                    noMatchRow.style.display = 'none';
                }
            };

            searchInput.addEventListener('input', filterHomework);
            searchInput.addEventListener('keyup', filterHomework);
            searchInput.addEventListener('change', filterHomework);
            window.filterHomeworkList = filterHomework;
        }

        if (!window.homeworkHandlersBound) {
            window.homeworkHandlersBound = true;

            document.addEventListener('change', function (e) {
                if (e.target.closest('.js-homework-filter')) window.loadHomework();
            });

            document.addEventListener('input', function (e) {
                if (e.target.closest('.js-filter-students')) window.filterStudentList(e.target);
            });

            document.addEventListener('click', function (e) {
                const viewBtn = e.target.closest('.js-view-assigned-students');
                if (viewBtn) {
                    window.viewAssignedStudents(viewBtn.dataset.className, viewBtn.dataset.section, viewBtn.dataset.title, viewBtn.dataset.filterDt);
                    return;
                }

                const editBtn = e.target.closest('.js-edit-homework');
                if (editBtn) {
                    window.editHomework(JSON.parse(editBtn.dataset.homework));
                    return;
                }

                const loadBtn = e.target.closest('.js-load-module');
                if (loadBtn) {
                    if (typeof window.loadModule === 'function') {
                        window.loadModule(loadBtn.dataset.module);
                    }
                    return;
                }

                const deleteBtn = e.target.closest('.js-delete-homework');
                if (deleteBtn) {
                    window.confirmDeleteHW(deleteBtn.closest('form'));
                    return;
                }

                const pageLink = e.target.closest('.js-load-homework-page');
                if (pageLink) {
                    e.preventDefault();
                    window.loadHomework(parseInt(pageLink.dataset.page, 10));
                    return;
                }

                if (e.target.closest('.js-reset-homework-modal')) {
                    window.resetHomeworkModal();
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', _hwSetupListeners);
    } else {
        _hwSetupListeners();
    }

})(window, document);
