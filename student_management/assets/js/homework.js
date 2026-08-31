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
        const submitButton = document.getElementById('homeworkSubmitButton');
        if (submitButton) submitButton.textContent = 'Assign Homework';
        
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
        queueHomeworkAudiencePreview();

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
        const submitButton = document.getElementById('homeworkSubmitButton');
        if (submitButton) submitButton.textContent = 'Save Changes';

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
        queueHomeworkAudiencePreview();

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
        const deptTechValue = document.querySelector('#addHomeworkModal [name="dept_tech"]')?.value || '';
        const [departmentId, technologyId] = deptTechValue.split('_');
        const filtered = [...new Set(allSections.filter(s => {
            return (!className || normalize(s.class_name) === normalize(className))
                && (!departmentId || Number(s.department_id) === Number(departmentId))
                && (!technologyId || Number(s.technology_id) === Number(technologyId));
        }).map(s => s.section).filter(Boolean))];

        let html = '<option value="">All Sections</option>';
        filtered.forEach(section => {
            html += `<option value="${escapeHtml(section)}" ${selectedSection == section ? 'selected' : ''}>Section ${escapeHtml(section)}</option>`;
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
                queueHomeworkAudiencePreview();
            });
        }

        const deptTechInput = document.getElementById('deptTechInput');
        if (deptTechInput) {
            deptTechInput.addEventListener('change', function () {
                const classVal = document.getElementById('classInput')?.value || '';
                window.loadSectionsHW(classVal);
                if (classVal) window.loadSubjects(classVal);
                else {
                    const sel = document.getElementById('subjectSelect');
                    if (sel) sel.innerHTML = '<option value="">Select Class First</option>';
                }
                queueHomeworkAudiencePreview();
            });
        }

        document.getElementById('sectionSelectHW')?.addEventListener('change', queueHomeworkAudiencePreview);
        const assignmentForm = document.getElementById('homeworkAssignmentForm');
        assignmentForm?.addEventListener('submit', function () {
            const button = document.getElementById('homeworkSubmitButton');
            if (button && this.checkValidity()) {
                button.disabled = true;
                button.textContent = this.querySelector('[name="action"]')?.value === 'edit_homework' ? 'Saving...' : 'Assigning...';
            }
        });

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

            document.addEventListener('click', function (e) {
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

    let homeworkAudienceTimer = null;
    function queueHomeworkAudiencePreview() {
        clearTimeout(homeworkAudienceTimer);
        homeworkAudienceTimer = setTimeout(updateHomeworkAudiencePreview, 180);
    }

    async function updateHomeworkAudiencePreview() {
        const form = document.getElementById('homeworkAssignmentForm');
        const preview = document.getElementById('homeworkAudiencePreview');
        if (!form || !preview) return;
        const data = new FormData(form);
        data.set('action', 'preview_homework_audience');
        data.delete('homework_file');
        preview.classList.remove('is-valid', 'is-invalid');
        preview.querySelector('span').textContent = 'Checking selected audience...';
        try {
            const response = await fetch('homework.php?ajax=1', { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const result = await response.json();
            preview.classList.add(result.success ? 'is-valid' : 'is-invalid');
            preview.querySelector('span').textContent = result.success
                ? `${result.count} active student${Number(result.count) === 1 ? '' : 's'} will receive this homework.`
                : (result.message || 'No active students match this audience.');
        } catch (error) {
            preview.classList.add('is-invalid');
            preview.querySelector('span').textContent = 'Could not verify the audience. Please try again.';
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', _hwSetupListeners);
    } else {
        _hwSetupListeners();
    }

})(window, document);
