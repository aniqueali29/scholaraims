/**
 * ScholarAIMS - Live & Online Classes Client Controller
 * Dynamic Cascades, Filtering & Scheduling Logic
 */

(function () {
    'use strict';

    let config = {};

    window.initOnlineClasses = function (options) {
        config = options || {};
        setupListeners();
    };

    function loadOnlineClasses(pageNum = 1) {
        const classVal = document.getElementById('filterClass')?.value || '';
        const dtVal = document.getElementById('filterDeptTech')?.value || '';
        const searchVal = document.getElementById('searchInput')?.value || '';

        if (typeof loadModule === 'function') {
            loadModule(`online_classes.php?page=${pageNum}&class_name=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`);
        } else {
            window.location.href = `online_classes.php?page=${pageNum}&class_name=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`;
        }
    }
    window.loadOnlineClasses = loadOnlineClasses;

    function loadSections(className, selectedSection = null) {
        const sectionSelect = document.getElementById('sectionSelect');
        if (!sectionSelect) return;

        const allSections = config.classSections || [];
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();

        let filtered = [];
        if (!className || className === 'All') {
            const uniqueSections = [...new Set(allSections.map(s => s.section))];
            uniqueSections.forEach(sec => filtered.push({ section: sec }));
        } else {
            filtered = allSections.filter(s => normalize(s.class_name) == normalize(className));
        }

        let html = '<option value="">All Sections</option>';
        filtered.forEach(s => {
            if (s.section) {
                html += `<option value="${s.section}" ${selectedSection == s.section ? 'selected' : ''}>Section ${s.section}</option>`;
            }
        });
        sectionSelect.innerHTML = html;
    }

    function loadSubjectsOnline(className, selectedId = null) {
        const subjectSelect = document.getElementById('subjectSelectOnline');
        if (!subjectSelect) return;

        const deptTechVal = document.getElementById('deptTechSelectOnline')?.value || document.querySelector('#addClassModal input[name="dept_tech"]')?.value || '';
        let selectedTechId = '';
        if (deptTechVal && deptTechVal.includes('_')) {
            selectedTechId = deptTechVal.split('_')[1];
        }

        const selectedSection = document.getElementById('sectionSelect')?.value || '';

        if (!selectedTechId || !selectedSection) {
            subjectSelect.innerHTML = '<option value="">Select Technology & Section First</option>';
            return;
        }

        subjectSelect.innerHTML = '<option value="">Loading...</option>';

        const subjects = config.subjects || [];
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();

        const filtered = subjects.filter(s => {
            const classMatches = className === 'All' || normalize(s.class_name) == normalize(className);
            if (!classMatches) return false;

            const techMatches = s.technology_id == selectedTechId || !s.technology_id || s.technology_id == 0;
            if (!techMatches) return false;

            const sectionMatches = normalize(s.section) == normalize(selectedSection) || !s.section;
            if (!sectionMatches) return false;

            return true;
        });

        let html = '<option value="">Select Subject</option>';
        filtered.forEach(s => {
            html += `<option value="${s.id}" ${selectedId == s.id ? 'selected' : ''}>${s.subject_name}</option>`;
        });
        subjectSelect.innerHTML = html;
    }
    window.loadSubjectsOnline = loadSubjectsOnline;

    function confirmDeleteClass(form) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Online Class', 'Are you sure you want to delete this class? Students will no longer be able to join this session.', function () {
                executeDelete(form);
            });
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function executeDelete(form) {
        if (typeof loadModule === 'function') {
            const fd = new FormData(form);
            fetch('online_classes.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (typeof showToast === 'function') showToast(res.message || 'Class deleted', 'success');
                    loadModule('online_classes.php');
                } else {
                    if (typeof showToast === 'function') showToast(res.message || 'Error deleting class', 'danger');
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof showToast === 'function') showToast('Error deleting class', 'danger');
            });
        } else {
            form.submit();
        }
    }

    function setupListeners() {
        loadSections('All');

        const classSelectOnline = document.getElementById('classSelectOnline');
        const subjectSelectOnline = document.getElementById('subjectSelectOnline');

        if (classSelectOnline && subjectSelectOnline) {
            loadSubjectsOnline(classSelectOnline.value);
        }

        classSelectOnline?.addEventListener('change', function () {
            loadSections(this.value);
            loadSubjectsOnline(this.value);
        });

        document.getElementById('sectionSelect')?.addEventListener('change', function () {
            const classVal = document.getElementById('classSelectOnline')?.value || 'All';
            loadSubjectsOnline(classVal);
        });

        document.getElementById('deptTechSelectOnline')?.addEventListener('change', function () {
            const classVal = document.getElementById('classSelectOnline')?.value || 'All';
            loadSubjectsOnline(classVal);
        });

        const ocSearchInput = document.getElementById('searchInput');
        if (ocSearchInput) {
            const filterOnlineClasses = function (e) {
                if (e && e.key === 'Enter') {
                    loadOnlineClasses(1);
                    return;
                }

                const filter = (ocSearchInput.value || '').toLowerCase().trim();
                const items = document.querySelectorAll('.online-class-item');
                let visibleCount = 0;

                items.forEach(item => {
                    const text = item.innerText.toLowerCase();
                    const matches = (filter === '' || text.includes(filter));
                    if (matches) {
                        item.classList.remove('is-search-hidden');
                        item.style.display = '';
                        visibleCount++;
                    } else {
                        item.classList.add('is-search-hidden');
                        item.style.display = 'none';
                    }
                });

                let noMatchRow = document.getElementById('noOnlineClassesSearchMatch');
                if (visibleCount === 0 && items.length > 0 && filter !== '') {
                    if (!noMatchRow) {
                        const tbody = document.querySelector('#onlineClassesTable tbody') || document.querySelector('tbody');
                        if (tbody) {
                            noMatchRow = document.createElement('tr');
                            noMatchRow.id = 'noOnlineClassesSearchMatch';
                            noMatchRow.innerHTML = '<td colspan="6" class="text-center py-5 text-muted"><i class="fas fa-search mb-2 fa-2x d-block opacity-50"></i>No matching online classes found.</td>';
                            tbody.appendChild(noMatchRow);
                        }
                    } else {
                        noMatchRow.style.display = '';
                    }
                } else if (noMatchRow) {
                    noMatchRow.style.display = 'none';
                }
            };

            ocSearchInput.addEventListener('input', filterOnlineClasses);
            ocSearchInput.addEventListener('keyup', filterOnlineClasses);
            ocSearchInput.addEventListener('change', filterOnlineClasses);
            window.filterOnlineClassesList = filterOnlineClasses;
        }

        document.getElementById('filterClass')?.addEventListener('change', () => loadOnlineClasses(1));
        document.getElementById('filterDeptTech')?.addEventListener('change', () => loadOnlineClasses(1));

        document.getElementById('btnFloatingAddOnlineClass')?.addEventListener('click', function (e) {
            e.stopPropagation();
            const modalEl = document.getElementById('addClassModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                e.preventDefault();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        });

        document.addEventListener('click', function (e) {
            const delBtn = e.target.closest('.js-btn-delete-class');
            if (delBtn) {
                const form = delBtn.closest('form');
                if (form) confirmDeleteClass(form);
                return;
            }

            const pageBtn = e.target.closest('.js-btn-online-page');
            if (pageBtn) {
                const pageNum = parseInt(pageBtn.dataset.page, 10);
                if (!isNaN(pageNum) && pageNum > 0) {
                    loadOnlineClasses(pageNum);
                }
                return;
            }
        });
    }

})();
