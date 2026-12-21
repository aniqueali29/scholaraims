/**
 * ScholarAIMS - Live & Online Classes Client Controller
 * Dynamic Cascades, Filtering & Scheduling Logic
 */

(function () {
    'use strict';

    let config = {};

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
    }

    window.initOnlineClasses = function (options) {
        config = options || {};
        window.__onlineClassesAbortController?.abort();
        window.__onlineClassesAbortController = new AbortController();
        setupListeners();
    };

    function loadOnlineClasses(pageNum = 1) {
        const classVal = document.getElementById('filterClass')?.value || '';
        const sectionVal = document.getElementById('filterSection')?.value || '';
        const dtVal = document.getElementById('filterDeptTech')?.value || '';
        const searchVal = document.getElementById('searchInput')?.value || '';

        if (typeof loadModule === 'function') {
            loadModule(`online_classes.php?page=${pageNum}&class_name=${encodeURIComponent(classVal)}&section=${encodeURIComponent(sectionVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`);
        } else {
            window.location.href = `online_classes.php?page=${pageNum}&class_name=${encodeURIComponent(classVal)}&section=${encodeURIComponent(sectionVal)}&filter_dt=${encodeURIComponent(dtVal)}&search=${encodeURIComponent(searchVal)}`;
        }
    }
    window.loadOnlineClasses = loadOnlineClasses;

    function loadSections(className, selectedSection = null) {
        const sectionSelect = document.getElementById('sectionSelect');
        if (!sectionSelect) return;

        const allSections = config.classSections || [];
        const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
        const deptTechValue = document.getElementById('deptTechSelectOnline')?.value
            || document.querySelector('#addClassModal input[name="dept_tech"]')?.value
            || '';
        const [departmentId, technologyId] = deptTechValue.split('_');

        const matchingSections = allSections.filter(s => {
            const classMatches = !className || className === 'All' || normalize(s.class_name) === normalize(className);
            const departmentMatches = !departmentId || Number(s.department_id) === Number(departmentId);
            const technologyMatches = !technologyId || Number(s.technology_id) === Number(technologyId);
            return classMatches && departmentMatches && technologyMatches;
        });
        const filtered = [...new Set(matchingSections.map(s => s.section).filter(Boolean))];

        let html = '<option value="">All Sections</option>';
        filtered.forEach(section => {
            html += `<option value="${escapeHtml(section)}" ${selectedSection == section ? 'selected' : ''}>Section ${escapeHtml(section)}</option>`;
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

        if (!selectedTechId || !className || className === 'All') {
            subjectSelect.innerHTML = '<option value="">Select a program and class first</option>';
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
            html += `<option value="${Number(s.id) || 0}" ${selectedId == s.id ? 'selected' : ''}>${escapeHtml(s.subject_name)}</option>`;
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
        if (typeof $ === 'undefined') return;

        $(document).off('.onlineClassesModule');
        loadSections('All');

        const classSelectOnline = document.getElementById('classSelectOnline');
        const subjectSelectOnline = document.getElementById('subjectSelectOnline');

        if (classSelectOnline && subjectSelectOnline) {
            loadSubjectsOnline(classSelectOnline.value);
        }

        $(document).on('change.onlineClassesModule', '#classSelectOnline', function () {
            loadSections(this.value);
            loadSubjectsOnline(this.value);
            queueAudiencePreview();
        });

        $(document).on('change.onlineClassesModule', '#addClassModal #sectionSelect', function () {
            const classVal = $('#classSelectOnline').val() || 'All';
            loadSubjectsOnline(classVal);
            queueAudiencePreview();
        });

        $(document).on('change.onlineClassesModule', '#deptTechSelectOnline', function () {
            const classVal = $('#classSelectOnline').val() || 'All';
            loadSections(classVal);
            loadSubjectsOnline(classVal);
            queueAudiencePreview();
        });

        $(document).on('submit.onlineClassesModule', '#addOnlineClassForm', submitOnlineClass);
        queueAudiencePreview();

        const filterOnlineClasses = function (e) {
            const ocSearchInput = document.getElementById('searchInput');
            if (e && e.key === 'Enter') {
                loadOnlineClasses(1);
                return;
            }

            const filter = (ocSearchInput?.value || '').toLowerCase().trim();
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
        window.filterOnlineClassesList = filterOnlineClasses;

        $(document).on('keydown.onlineClassesModule', '.online-classes-page-wrap #searchInput', function(e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            filterOnlineClasses(e);
        });

        $(document).on('change.onlineClassesModule', '.online-classes-page-wrap #filterClass, .online-classes-page-wrap #filterSection, .online-classes-page-wrap #filterDeptTech', function() {
            loadOnlineClasses(1);
        });

        $(document).on('click.onlineClassesModule', '#btnFloatingAddOnlineClass', function (e) {
            e.stopPropagation();
            const modalEl = document.getElementById('addClassModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                e.preventDefault();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        });

        $(document).on('click.onlineClassesModule', '.js-btn-delete-class', function () {
            const form = this.closest('form');
            if (form) confirmDeleteClass(form);
        });

        $(document).on('click.onlineClassesModule', '.js-btn-online-page', function () {
            const pageNum = parseInt(this.dataset.page, 10);
            if (!isNaN(pageNum) && pageNum > 0) {
                loadOnlineClasses(pageNum);
            }
        });
    }

    let audienceTimer = null;
    function queueAudiencePreview() {
        clearTimeout(audienceTimer);
        audienceTimer = setTimeout(updateAudiencePreview, 180);
    }

    async function updateAudiencePreview() {
        const form = document.getElementById('addOnlineClassForm');
        const preview = document.getElementById('onlineClassAudiencePreview');
        const submitButton = document.getElementById('scheduleOnlineClassButton');
        if (!form || !preview || !submitButton) return;

        const data = new FormData(form);
        data.set('action', 'preview_online_class_audience');
        preview.classList.remove('is-valid', 'is-invalid');
        preview.querySelector('span').textContent = 'Checking selected audience...';

        try {
            const response = await fetch(form.getAttribute('action') || 'online_classes.php?ajax=1', {
                method: 'POST',
                body: data,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json();
            const valid = result.success && Number(result.count) > 0;
            preview.classList.add(valid ? 'is-valid' : 'is-invalid');
            preview.querySelector('span').textContent = valid
                ? `${result.count} active student${Number(result.count) === 1 ? '' : 's'} will receive this class.`
                : (result.message || 'No active students match this audience.');
            submitButton.disabled = !valid;
        } catch (error) {
            preview.classList.add('is-invalid');
            preview.querySelector('span').textContent = 'Could not verify the audience. Please try again.';
            submitButton.disabled = true;
        }
    }

    async function submitOnlineClass(event) {
        event.preventDefault();
        event.stopPropagation();
        const form = event.currentTarget;
        const button = document.getElementById('scheduleOnlineClassButton');
        if (!form.reportValidity() || !button || button.dataset.submitting === '1') return;

        button.dataset.submitting = '1';
        button.disabled = true;
        const originalText = button.textContent;
        button.textContent = 'Scheduling...';

        try {
            const response = await fetch(form.getAttribute('action') || 'online_classes.php?ajax=1', {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json();
            if (!result.success) throw new Error(result.message || 'Could not schedule the class.');

            bootstrap.Modal.getOrCreateInstance(document.getElementById('addClassModal')).hide();
            if (typeof showToast === 'function') showToast(result.message, 'success');
            if (typeof loadModule === 'function') loadModule('online_classes.php');
            else window.location.href = 'online_classes.php';
        } catch (error) {
            if (typeof showToast === 'function') showToast(error.message || 'Could not schedule the class.', 'danger');
            button.disabled = false;
        } finally {
            button.dataset.submitting = '0';
            button.textContent = originalText;
        }
    }

})();
