/**
 * ScholarAIMS - Institutional Timetable & Scheduling Client Logic
 * Part of ScholarAIMS ERP Architectural Modularization
 */

(function() {
    'use strict';

    if (window.TIMETABLE_EVENT_CONTROLLER) {
        window.TIMETABLE_EVENT_CONTROLLER.abort();
    }
    const timetableEventController = new AbortController();
    window.TIMETABLE_EVENT_CONTROLLER = timetableEventController;

    ['slotModal', 'copyModal'].forEach(function(id) {
        const current = document.querySelector('#module-content #' + id) || document.getElementById(id);
        document.querySelectorAll('#' + id).forEach(function(modal) {
            if (modal !== current) {
                try { bootstrap.Modal.getInstance(modal)?.dispose(); } catch (e) { }
                modal.remove();
            }
        });
    });

    // Global state pointers
    var slotModalInstance = null;
    var copyModalInstance = null;
    var currentActiveClass = '';
    var contextSlotId = null;
    var contextSlotData = null;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    var sortablePromise = null;
    function loadSortable() {
        if (typeof Sortable !== 'undefined') return Promise.resolve();
        if (sortablePromise) return sortablePromise;
        sortablePromise = new Promise(function(resolve, reject) {
            var script = document.createElement('script');
            script.src = 'assets/vendors/sortable/Sortable.min.js';
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
        return sortablePromise;
    }

    // View Switching
    window.switchView = function(mode) {
        const cfg = window.TIMETABLE_CONFIG || {};
        const params = new URLSearchParams({
            view: mode,
            class: cfg.selectedClass || '',
            section: cfg.selectedSection || '',
            technology: cfg.selectedTechnology || 0,
            teacher: cfg.selectedTeacher || 0,
            day: cfg.availabilityDay || ''
        });
        const target = 'timetables.php?' + params.toString();
        if (typeof loadModule === 'function') {
            loadModule(target);
        } else {
            window.location.href = target;
        }
    };

    // Filter Navigation
    window.loadTimetableFilter = function(filter, value) {
        const urlParams = new URLSearchParams(window.location.search);
        let view = urlParams.get('view') || window.TIMETABLE_CONFIG?.viewMode || 'class';
        let cls = urlParams.get('class') || window.TIMETABLE_CONFIG?.selectedClass || '';
        let teacher = urlParams.get('teacher') || window.TIMETABLE_CONFIG?.selectedTeacher || '';
        let day = urlParams.get('day') || window.TIMETABLE_CONFIG?.availabilityDay || '';
        let section = urlParams.get('section') || window.TIMETABLE_CONFIG?.selectedSection || '';
        let technology = urlParams.get('technology') || window.TIMETABLE_CONFIG?.selectedTechnology || '0';

        const params = new URLSearchParams({
            view: view,
            class: cls,
            teacher: teacher,
            day: day,
            section: section,
            technology: technology
        });

        if (filter === 'schedule_shift') {
            params.set('schedule_shift', value);
        } else if (filter === 'class') {
            params.set('view', 'class');
            params.set('class', value);
        } else if (filter === 'section') {
            params.set('view', 'class');
            params.set('section', value);
        } else if (filter === 'teacher') {
            params.set('view', 'teacher');
            params.set('teacher', value);
        } else if (filter === 'day') {
            params.set('view', 'availability');
            params.set('day', value);
        } else if (filter === 'technology') {
            params.set('technology', value);
        }

        const targetUrl = 'timetables.php?' + params.toString();
        if (typeof loadModule === 'function') {
            loadModule(targetUrl);
        } else {
            window.location.href = targetUrl;
        }
    };

    function fitSelectsToContent() {
        const selects = document.querySelectorAll('.school-select');
        if (!selects.length) return;

        let ruler = document.getElementById('tt-select-ruler');
        if (!ruler) {
            ruler = document.createElement('span');
            ruler.id = 'tt-select-ruler';
            ruler.style.visibility = 'hidden';
            ruler.style.position = 'absolute';
            ruler.style.whiteSpace = 'nowrap';
            ruler.style.pointerEvents = 'none';
            ruler.style.top = '-9999px';
            ruler.style.left = '-9999px';
            document.body.appendChild(ruler);
        }

        selects.forEach(select => {
            const text = select.options[select.selectedIndex]?.text || select.value || '';
            const style = window.getComputedStyle(select);
            ruler.style.fontSize = style.fontSize || '13px';
            ruler.style.fontWeight = style.fontWeight || '600';
            ruler.style.fontFamily = style.fontFamily || 'inherit';
            ruler.style.letterSpacing = style.letterSpacing || 'normal';
            ruler.textContent = text;

            const textWidth = ruler.offsetWidth;
            const minW = select.name === 'class' ? 82 : (select.name === 'section' ? 118 : 90);
            const maxW = select.name === 'class' ? 180 : (select.name === 'section' ? 140 : 220);
            const optimalWidth = Math.max(minW, Math.min(maxW, textWidth + 50));
            select.style.width = optimalWidth + 'px';
        });
    }
    window.fitTimetableSelects = fitSelectsToContent;

    // Modals Handling
    function getSlotModal() {
        var el = document.getElementById('slotModal');
        if (el && !slotModalInstance) {
            slotModalInstance = new bootstrap.Modal(el);
        }
        return slotModalInstance;
    }

    function getCopyModal() {
        var el = document.getElementById('copyModal');
        if (el && !copyModalInstance) {
            copyModalInstance = new bootstrap.Modal(el);
        }
        return copyModalInstance;
    }

    window.openSlotModal = function() {
        resetConflictPreview();
        const form = document.getElementById('slotForm');
        if (!form) return;
        
        document.getElementById('slotId').value = 0;
        document.getElementById('modalTitle').innerText = 'Add Slot';
        form.reset();
        document.getElementById('slotShift').value = window.TIMETABLE_CONFIG?.selectedShift || '';
        
        const noColorRadio = document.getElementById('color-none');
        if (noColorRadio) noColorRadio.checked = true;
        
        const secInp = document.getElementById('sectionInp');
        if (secInp) secInp.value = window.TIMETABLE_CONFIG?.selectedSection || '';
        
        const techInp = document.getElementById('techInp');
        if (techInp) techInp.value = window.TIMETABLE_CONFIG?.selectedTechnology || 0;
        
        const delBtn = document.getElementById('delBtn');
        if (delBtn) delBtn.style.display = 'none';
        
        const repCont = document.getElementById('repeatContainer');
        if (repCont) repCont.style.display = 'block';
        
        const conflictDisp = document.getElementById('conflictDisplay');
        if (conflictDisp) conflictDisp.classList.add('d-none');
        
        filterSubjectsByClass(window.TIMETABLE_CONFIG?.selectedClass || '');
        toggleBreakUI(); 
        getSlotModal()?.show();
    };

    function getCurrentFilterValue(name, fallback) {
        return document.querySelector(`.js-tt-filter[name="${name}"]`)?.value || fallback || '';
    }

    function syncTechnologySelectFromToolbar(targetSelect, toolbarSelect, currentTechnology, currentLabel) {
        if (!targetSelect) return;
        if (toolbarSelect && toolbarSelect.options.length > 0) {
            targetSelect.innerHTML = '';
            Array.from(toolbarSelect.options).forEach(option => {
                targetSelect.add(new Option(option.textContent.trim(), option.value));
            });
        } else if (currentTechnology && !Array.from(targetSelect.options).some(option => option.value === String(currentTechnology))) {
            targetSelect.add(new Option(currentLabel || currentTechnology, currentTechnology));
        }
        targetSelect.value = currentTechnology;
    }

    function syncCopyFormWithCurrentFilters() {
        const form = document.getElementById('copyForm');
        if (!form) return;

        const currentClass = getCurrentFilterValue('class', window.TIMETABLE_CONFIG?.selectedClass || '');
        const currentSection = getCurrentFilterValue('section', window.TIMETABLE_CONFIG?.selectedSection || '');
        const techFilter = document.querySelector('.js-tt-filter[name="technology"]');
        const currentTechnology = getCurrentFilterValue('technology', window.TIMETABLE_CONFIG?.selectedTechnology || '0');
        const techLabel = techFilter?.selectedOptions[0]?.textContent.trim() || '';

        const fromClass = form.querySelector('[name="from_class"]');
        const fromSection = form.querySelector('[name="from_section"]');
        const fromTechnology = form.querySelector('[name="from_technology_id"]');
        const toClass = form.querySelector('[name="to_class"]');
        const toTechnology = form.querySelector('[name="to_technology_id"]');
        const sourceText = document.getElementById('copyTimetableSourceText');
        const emptyNotice = document.getElementById('copySourceEmptyNotice');
        const submitBtn = form.querySelector('.js-submit-copy');

        if (fromClass) fromClass.value = currentClass;
        if (fromSection) fromSection.value = currentSection;
        if (fromTechnology) fromTechnology.value = currentTechnology;
        if (toClass && currentClass) toClass.value = currentClass;
        syncTechnologySelectFromToolbar(toTechnology, techFilter, currentTechnology, techLabel);
        form.dataset.sourceTechnology = currentTechnology;
        if (sourceText) {
            const sectionLabel = currentSection ? ` (Section ${escapeHtml(currentSection)})` : '';
            const techSuffix = techLabel ? ` - ${escapeHtml(techLabel)}` : '';
            sourceText.innerHTML = `Copy <b>${escapeHtml(currentClass)}${sectionLabel}${techSuffix}</b> schedule across all shifts:`;
        }

        const hasVisibleSourceSlots = document.querySelectorAll('.tt-card').length > 0;
        emptyNotice?.classList.toggle('d-none', hasVisibleSourceSlots);
        if (submitBtn) {
            submitBtn.disabled = !hasVisibleSourceSlots;
            submitBtn.title = hasVisibleSourceSlots ? '' : 'No source slots available to copy.';
        }

        updateTargetSections();
    }

    window.openCopyModal = function() {
        document.getElementById('copyForm')?.reset();
        syncCopyFormWithCurrentFilters();
        getCopyModal()?.show();
    };

    window.filterSubjectsByClass = function(className) {
        currentActiveClass = className;
        filterSubjects();
    };

    function filterSubjects() {
        const subSelect = document.getElementById('subjectInp');
        const techSelect = document.getElementById('techInp');
        const sectionSelect = document.getElementById('sectionInp');
        if (!subSelect || !techSelect || !sectionSelect) return;
        
        const className = currentActiveClass;
        const selectedTech = techSelect.value;
        const selectedSection = sectionSelect.value.trim();
        const optgroups = subSelect.querySelectorAll('optgroup');
        
        let classFound = false;
        optgroups.forEach(group => {
            const groupClass = group.label.replace(/^Class\s+/i, '').trim().toLowerCase();
            const classMatches = groupClass === className.trim().toLowerCase();
            if (classMatches) {
                group.style.display = 'block';
                classFound = true;
                
                const options = group.querySelectorAll('option');
                let visibleOptionsCount = 0;
                options.forEach(opt => {
                    const optTech = opt.getAttribute('data-tech');
                    const optSection = (opt.getAttribute('data-section') || '').trim();
                    const techMatches = !optTech || optTech === '0' || !selectedTech || selectedTech === '0' || optTech === selectedTech;
                    const sectionMatches = optSection === '' || optSection === selectedSection;
                    if (techMatches && sectionMatches) {
                        opt.style.display = 'block';
                        opt.disabled = false;
                        visibleOptionsCount++;
                    } else {
                        opt.style.display = 'none';
                        opt.disabled = true;
                    }
                });
                
                if (visibleOptionsCount === 0) {
                    group.style.display = 'none';
                }
            } else {
                group.style.display = 'none';
            }
        });
        
        if (!classFound) {
            optgroups.forEach(group => {
                group.style.display = 'block';
                const options = group.querySelectorAll('option');
                let visibleOptionsCount = 0;
                options.forEach(opt => {
                    const optTech = opt.getAttribute('data-tech');
                    const optSection = (opt.getAttribute('data-section') || '').trim();
                    const techMatches = !optTech || optTech === '0' || !selectedTech || selectedTech === '0' || optTech === selectedTech;
                    const sectionMatches = optSection === '' || optSection === selectedSection;
                    if (techMatches && sectionMatches) {
                        opt.style.display = 'block';
                        opt.disabled = false;
                        visibleOptionsCount++;
                    } else {
                        opt.style.display = 'none';
                        opt.disabled = true;
                    }
                });
                if (visibleOptionsCount === 0) {
                    group.style.display = 'none';
                }
            });
        }

        const selectedOption = subSelect.selectedOptions[0];
        if (selectedOption && selectedOption.disabled) {
            subSelect.value = '';
        }
    }

    function updateDuration() {
        const startEl = document.getElementById('startInp');
        const endEl = document.getElementById('endInp');
        const hintEl = document.getElementById('durationHint');
        if (startEl && endEl && hintEl && startEl.value && endEl.value) {
            const diff = (new Date("1970-01-01 " + endEl.value) - new Date("1970-01-01 " + startEl.value)) / 60000;
            hintEl.innerText = "Duration: " + (diff > 0 ? diff : 0) + " min";
        }
    }

    let conflictRequest;
    function resetConflictPreview() {
        conflictRequest?.abort();
        document.getElementById('conflictDisplay')?.classList.add('d-none');
    }

    async function checkConflicts() {
        resetConflictPreview();
        const form = document.getElementById('slotForm');
        const display = document.getElementById('conflictDisplay');
        const msg = document.getElementById('conflictMsg');
        if (!form || !display || !msg) return;
        const fd = new FormData(form);
        if (!['day', 'start_time', 'end_time', 'section', 'class_name'].every(key => fd.get(key))) return;
        const request = conflictRequest = new AbortController();
        fd.set('action', 'check_conflicts');
        const report = lines => {
            if (request.signal.aborted) return;
            msg.textContent = lines.join('\n');
            display.classList.toggle('d-none', !lines.length);
        };
        try {
            const response = await fetch('timetables.php?ajax=1', { method: 'POST', body: fd, signal: request.signal });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (data.status === 'success' && Array.isArray(data.conflicts)) report(data.conflicts);
            else report([data.message || 'Conflict check unavailable.']);
        } catch {
            report(['Could not check for conflicts. Saving will recheck all selected days.']);
        }
    }

    function toggleBreakUI() {
        const breakToggle = document.getElementById('breakToggle');
        if (!breakToggle) return;
        const isBreak = breakToggle.checked;
        document.getElementById('breakFields')?.classList.toggle('d-none', !isBreak);
        document.getElementById('academicFields')?.classList.toggle('d-none', isBreak);
        document.getElementById('roomLabel')?.classList.toggle('d-none', isBreak);
        document.getElementById('roomInp')?.classList.toggle('d-none', isBreak);
    }

    function openSlotEdit(cardEl) {
        resetConflictPreview();
        var slotDataStr = cardEl.getAttribute('data-json');
        if (slotDataStr) {
            try {
                var data = JSON.parse(slotDataStr);
                editSlot(data);
            } catch (e) {
                console.error('Error parsing card JSON dataset:', e);
            }
        }
    }

    function editSlot(data) {
        document.getElementById('slotId').value = data.id;
        document.getElementById('modalTitle').innerText = 'Edit Slot';

        document.getElementById('breakToggle').checked = data.is_break == 1;
        document.getElementById('breakLabelInp').value = data.break_label || '';
        document.getElementById('sectionInp').value = data.section || '';
        document.getElementById('techInp').value = data.technology_id || window.TIMETABLE_CONFIG?.selectedTechnology || 0;
        document.getElementById('subjectInp').value = data.subject_id || '';
        document.getElementById('staffInp').value = data.staff_id || 0;
        document.getElementById('slotShift').value = data.schedule_shift || '';
        document.getElementById('dayInp').value = data.day_of_week;
        document.getElementById('roomInp').value = data.room_number || '';
        document.getElementById('startInp').value = data.start_time;
        document.getElementById('endInp').value = data.end_time;
        
        if (data.color_code) {
            const radio = document.querySelector(`input[name="color_code"][value="${data.color_code}"]`);
            if (radio) radio.checked = true;
        } else {
            const noColorRadio = document.getElementById('color-none');
            if (noColorRadio) noColorRadio.checked = true;
        }

        const repCont = document.getElementById('repeatContainer');
        if (repCont) repCont.style.display = 'none';
        
        const conflictDisp = document.getElementById('conflictDisplay');
        if (conflictDisp) conflictDisp.classList.add('d-none');
        
        filterSubjectsByClass(data.class_name);
        toggleBreakUI();
        
        const delBtn = document.getElementById('delBtn');
        if (delBtn) delBtn.style.display = 'block';
        
        getSlotModal()?.show();
    }

    function updateTargetSections() {
        var secInp = document.getElementById('toSectionInp');
        if (!secInp) return;
        var form = document.getElementById('copyForm');
        var className = form?.querySelector('[name="to_class"]')?.value || '';
        var sessionId = form?.querySelector('[name="to_session_id"]')?.value || '';
        const request = String(Number(form.dataset.sectionRequest || 0) + 1);
        form.dataset.sectionRequest = request;
        form.dataset.sectionsLoading = '1';
        secInp.innerHTML = '<option value="">Loading...</option>';
        
        if (!className) {
            secInp.innerHTML = '<option value="">Select Section</option>';
            return;
        }

        const escapeHTML = (str) => {
            if (!str) return '';
            return str.toString()
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        };

        const technologyId = form?.querySelector('[name="to_technology_id"]')?.value || window.TIMETABLE_CONFIG?.selectedTechnology || 0;
        fetch('timetables.php?ajax=1&action=get_sections&class_name=' + encodeURIComponent(className) + '&technology_id=' + encodeURIComponent(technologyId) + '&session_id=' + encodeURIComponent(sessionId))
        .then(r => r.json())
        .then(d => {
            if (form.dataset.sectionRequest !== request) return;
            form.dataset.sectionsLoading = '0';
            var html = '';
            if (d.status === 'success') {
                if (d.sections && d.sections.length > 0) {
                    d.sections.forEach(function(sec) {
                        var sec_esc = escapeHTML(sec);
                        html += `<option value="${sec_esc}">Section ${sec_esc}</option>`;
                    });
                } else html = '<option value="">No Sections Found</option>';
            } else {
                html = '<option value="">No Sections Found</option>';
            }
            secInp.innerHTML = html;
        })
        .catch(e => {
            if (form.dataset.sectionRequest !== request) return;
            form.dataset.sectionsLoading = '0';
            secInp.innerHTML = '<option value="">Error loading sections</option>';
        });
    }

    function saveSlot() {
        var form = document.getElementById('slotForm');
        if (!form) return;
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }
        
        var fd = new FormData(form);
        var btn = document.querySelector('#slotForm button.btn-modal-primary');
        if (btn) btn.disabled = true;

        fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (btn) btn.disabled = false;
            if (d.status === 'success') { 
                getSlotModal()?.hide(); 
                if (typeof showToast === 'function') showToast('Slot saved successfully', 'success');
                refreshCurrentView();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Error saving slot', 'error');
            }
        })
        .catch(err => {
            if (btn) btn.disabled = false;
            console.error(err);
            if (typeof showToast === 'function') showToast("Network error", 'error');
        });
    }

    function deleteSlot() {
        var runDelete = function() {
            var fd = new FormData();
            fd.append('action', 'delete_slot');
            fd.append('id', document.getElementById('slotId').value);
            fd.append('csrf_token', window.TIMETABLE_CONFIG?.csrfToken || '');
            
            fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    getSlotModal()?.hide(); 
                    if (typeof showToast === 'function') showToast('Slot removed', 'success');
                    refreshCurrentView();
                } else {
                    if (typeof showToast === 'function') showToast(d.message || 'Delete failed', 'error');
                }
            })
            .catch(e => { 
                if (typeof showToast === 'function') showToast('Error: ' + e, 'error'); 
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Timetable Slot', 'Are you sure you want to delete this slot?', runDelete);
        } else if (typeof showToast === 'function') {
            showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function submitCopy(confirmation = '') {
        var form = document.getElementById('copyForm');
        if (!form) return;
        if (form.querySelector('.js-submit-copy')?.disabled) return;
        if (form.dataset.copying === '1') return;
        if (!form.reportValidity() || form.dataset.sectionsLoading === '1') return;
        form.dataset.copying = '1';
        var btn = form.querySelector('button.js-submit-copy');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = 'Copying...';
        }

        const copyData = new FormData(form);
        if (confirmation) copyData.set('confirm_replace', confirmation);
        fetch('timetables.php?ajax=1', { method: 'POST', body: copyData })
        .then(r => r.json())
        .then(d => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = 'Confirm Copy';
            }
            form.dataset.copying = '0';
            if (d.status === 'review') {
                if (!window.smartConfirm) return showToast('Could not open confirmation. No changes made.', 'error');
                window.smartConfirm('Replace timetable?', escapeHtml(d.message), () => submitCopy(d.confirmation));
                return;
            }
            if (d.status === 'success' || d.status === 'warning') {
                if (typeof showToast === 'function') showToast(d.message, d.status); 
                getCopyModal()?.hide(); 
                refreshCurrentView();
            } else {
                if (typeof showToast === 'function') showToast(d.message, 'error');
            }
        })
        .catch(e => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = 'Confirm Copy';
            }
            form.dataset.copying = '0';
            if (typeof showToast === 'function') showToast("Server Error", 'error');
        });
    }

    function refreshCurrentView() {
        const cfg = window.TIMETABLE_CONFIG || {};
        const url = 'timetables.php?view=' + encodeURIComponent(cfg.viewMode || 'class') + 
                    '&class=' + encodeURIComponent(cfg.selectedClass || '') + 
                    '&section=' + encodeURIComponent(cfg.selectedSection || '') + 
                    '&schedule_shift=' + encodeURIComponent(cfg.selectedShift || '') +
                    '&technology=' + encodeURIComponent(cfg.selectedTechnology || 0) +
                    '&teacher=' + encodeURIComponent(cfg.selectedTeacher || '');
        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    }

    function showDay(day, btn) {
        document.querySelectorAll('.timetable-day-col').forEach(c => {
            c.classList.remove('active');
            c.setAttribute('aria-hidden', 'true');
        });
        const targetCol = document.getElementById('col-' + day);
        if (targetCol) {
            targetCol.classList.add('active');
            targetCol.setAttribute('aria-hidden', 'false');
        }
        
        document.querySelectorAll('.mobile-tab-btn').forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });
        if (btn) {
            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
        }
    }

    // Context Menu duplication
    function closeContextMenu() {
        const menu = document.getElementById('tt-context-menu');
        if (menu) menu.style.display = 'none';
        document.removeEventListener('click', closeContextMenu);
    }

    function handleContextCopy() {
        if (!contextSlotId || !contextSlotData) return;
        closeContextMenu();
        editSlot({ ...contextSlotData, id: 0 });
        document.getElementById('slotId').value = 0;
        document.getElementById('modalTitle').innerText = 'Copy Slot';
        const delBtn = document.getElementById('delBtn');
        if (delBtn) delBtn.style.display = 'none';
        const repeatContainer = document.getElementById('repeatContainer');
        if (repeatContainer) repeatContainer.style.display = 'block';
        checkConflicts();
    }

    // Event Delegation
    document.addEventListener('click', function(e) {
        const viewButton = e.target.closest('.js-switch-view');
        if (viewButton) {
            window.switchView(viewButton.dataset.view);
            return;
        }

        if (e.target.closest('.js-print-timetable')) {
            const urlParams = new URLSearchParams(window.location.search);
            let view = urlParams.get('view') || window.TIMETABLE_CONFIG?.viewMode || 'class';
            let cls = urlParams.get('class') || window.TIMETABLE_CONFIG?.selectedClass || '';
            const sectionParam = urlParams.get('section');
            let sec = sectionParam !== null ? sectionParam : (window.TIMETABLE_CONFIG?.selectedSection || '');
            let tech = urlParams.get('technology') || window.TIMETABLE_CONFIG?.selectedTechnology || '0';
            let teacher = urlParams.get('teacher') || window.TIMETABLE_CONFIG?.selectedTeacher || '0';

            const printFields = {
                view: view,
                csrf_token: window.TIMETABLE_CONFIG?.csrfToken || ''
            };
            if (view === 'class') {
                printFields.schedule_shift = window.TIMETABLE_CONFIG?.selectedShift || '';
                if (cls) printFields.class = cls;
                if (sec) printFields.section = sec;
                if (parseInt(tech, 10) > 0) printFields.technology = tech;
            } else if (view === 'teacher') {
                if (parseInt(teacher, 10) > 0) printFields.teacher = teacher;
            }

            let basePath = window.location.pathname;
            if (basePath.includes('/student_management')) {
                basePath = basePath.substring(0, basePath.indexOf('/student_management')) + '/print-timetable';
            } else if (basePath.endsWith('/timetables')) {
                basePath = basePath.replace(/\/timetables$/, '/print-timetable');
            } else if (basePath.includes('/timetables')) {
                basePath = basePath.substring(0, basePath.indexOf('/timetables')) + '/print-timetable';
            } else {
                basePath = 'print-timetable';
            }

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = basePath;
            form.target = '_blank';
            Object.keys(printFields).forEach((name) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = printFields[name];
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
            form.remove();
            return;
        }

        if (e.target.closest('.js-open-copy-modal')) {
            openCopyModal();
            return;
        }

        if (e.target.closest('.js-open-slot-modal')) {
            openSlotModal();
            return;
        }

        const dayButton = e.target.closest('.js-show-day');
        if (dayButton) {
            showDay(dayButton.dataset.day, dayButton);
            return;
        }

        const slotCard = e.target.closest('.js-open-slot-edit');
        if (slotCard) {
            openSlotEdit(slotCard);
            return;
        }

        if (e.target.closest('.js-delete-slot')) {
            deleteSlot();
            return;
        }

        if (e.target.closest('.js-save-slot')) {
            saveSlot();
            return;
        }

        if (e.target.closest('.js-context-copy')) {
            handleContextCopy();
            return;
        }

        if (e.target.closest('.js-submit-copy')) {
            submitCopy();
        }
    }, { signal: timetableEventController.signal });

    document.addEventListener('change', function(e) {
        if (e.target.matches('#subjectInp')) {
            const slotId = Number(document.getElementById('slotId')?.value || 0);
            const staffInput = document.getElementById('staffInp');
            if (slotId === 0 && staffInput) {
                staffInput.value = e.target.selectedOptions[0]?.dataset.teacher || '0';
            }
            checkConflicts();
            return;
        }

        if (e.target.matches('#sectionInp')) {
            filterSubjects();
            checkConflicts();
            return;
        }

        const filter = e.target.closest('.js-tt-filter');
        if (filter) {
            window.loadTimetableFilter(filter.dataset.filter, filter.value);
            return;
        }

        if (e.target.closest('.js-toggle-break-ui')) {
            toggleBreakUI();
            checkConflicts();
            return;
        }

        if (e.target.closest('#techInp.js-filter-subjects')) {
            filterSubjects();
            checkConflicts();
            return;
        }

        if (e.target.closest('.js-time-conflict')) {
            updateDuration();
            checkConflicts();
            return;
        }

        if (e.target.closest('.js-check-conflicts, .repeat-checkbox')) {
            checkConflicts();
            return;
        }

        const sectionTarget = e.target.closest('.js-update-target-sections');
        if (sectionTarget) {
            updateTargetSections();
        }
    }, { signal: timetableEventController.signal });

    // Drag and Drop Initialization
    function initSortable() {
        if (!window.TIMETABLE_CONFIG?.canEdit || window.TIMETABLE_CONFIG?.viewMode !== 'class') {
            return;
        }

        if (typeof Sortable === 'undefined') {
            loadSortable().then(initSortable).catch(function() {
                if (typeof showToast === 'function') showToast('Unable to load timetable drag and drop.', 'danger');
            });
            return;
        }

        function updateEmptyStates() {
            document.querySelectorAll('.slot-container').forEach(function(container) {
                var hasCards = container.querySelectorAll('.tt-card').length > 0;
                var emptyState = container.querySelector('.empty-state');
                
                if (hasCards) {
                    if (emptyState) emptyState.remove();
                } else {
                    if (!emptyState) {
                        var html = `
                            <div class="d-flex flex-column align-items-center justify-content-center py-5 text-muted opacity-50 empty-state">
                                <i class="fas fa-calendar-minus fa-2x mb-2"></i>
                                <small class="fw-semibold">No Classes</small>
                            </div>`;
                        container.insertAdjacentHTML('beforeend', html);
                    }
                }
            });
        }

        function initContextMenu() {
            document.querySelectorAll('.tt-card').forEach(card => {
                card.addEventListener('contextmenu', function(e) {
                    e.preventDefault();
                    contextSlotId = this.getAttribute('data-id');
                    try {
                        contextSlotData = JSON.parse(this.getAttribute('data-json') || 'null');
                    } catch (error) {
                        contextSlotData = null;
                    }
                    const menu = document.getElementById('tt-context-menu');
                    if (!menu) return;
                    menu.style.display = 'block';
                    
                    let left = e.clientX;
                    let top = e.clientY;
                    if (left + 160 > window.innerWidth) left -= 160;
                    if (top + 40 > window.innerHeight) top -= 40;

                    menu.style.left = left + 'px';
                    menu.style.top = top + 'px';
                    
                    setTimeout(() => {
                        document.addEventListener('click', closeContextMenu, { signal: timetableEventController.signal });
                    }, 10);
                });
            });
        }

        const instId = window.TIMETABLE_CONFIG?.institutionId || 0;
        const clsName = window.TIMETABLE_CONFIG?.selectedClass || '';

        document.querySelectorAll('.slot-container').forEach(function(el) {
            Sortable.create(el, {
                    group: 'timetable-' + instId + '-' + clsName,
                    animation: 150,
                    ghostClass: 'bg-light',
                    draggable: '.tt-card',
                    onStart: function(evt) {
                        evt.item._originalNextSibling = evt.item.nextSibling;
                        evt.item._originalParent = evt.from;
                    },
                    onEnd: function(evt) {
                        updateEmptyStates();
                        initContextMenu();
                        
                        if (evt.from === evt.to && evt.oldIndex === evt.newIndex) return;

                        var itemEl = evt.item;
                        var slotId = itemEl.getAttribute('data-id');
                        var newDay = evt.to.getAttribute('data-day');
                        
                        const loader = document.getElementById('timetable-loading');
                        if (loader) loader.style.display = 'flex';

                        var fd = new FormData();
                        fd.append('action', 'update_slot_drop');
                        fd.append('slot_id', slotId);
                        fd.append('new_day', newDay);
                        fd.append('csrf_token', window.TIMETABLE_CONFIG?.csrfToken || '');

                        fetch('timetables.php?ajax=1', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(d => {
                            if (loader) loader.style.display = 'none';
                            if (d.status === 'success') {
                                if (typeof showToast === 'function') showToast(d.message, 'success');
                                var slotJsonStr = itemEl.getAttribute('data-json');
                                if (slotJsonStr) {
                                    try {
                                        var slotData = JSON.parse(slotJsonStr);
                                        slotData.day_of_week = newDay;
                                        itemEl.setAttribute('data-json', JSON.stringify(slotData));
                                    } catch (e) {
                                        console.error('Error updating slot data-json on drop:', e);
                                    }
                                }
                            } else {
                                if (typeof showToast === 'function') showToast(d.message, 'error');
                                if (evt.item._originalParent) {
                                    if (evt.item._originalNextSibling) {
                                        evt.item._originalParent.insertBefore(itemEl, evt.item._originalNextSibling);
                                    } else {
                                        evt.item._originalParent.appendChild(itemEl);
                                    }
                                }
                                updateEmptyStates();
                            }
                        })
                        .catch(e => {
                            if (loader) loader.style.display = 'none';
                            if (typeof showToast === 'function') showToast('Network error', 'error');
                            if (evt.item._originalParent) {
                                if (evt.item._originalNextSibling) {
                                    evt.item._originalParent.insertBefore(itemEl, evt.item._originalNextSibling);
                                } else {
                                    evt.item._originalParent.appendChild(itemEl);
                                }
                            }
                            updateEmptyStates();
                        });
                    }
                });
        });
        initContextMenu();
    }

    function initTimetableModule() {
        initSortable();
        fitSelectsToContent();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTimetableModule, { signal: timetableEventController.signal });
    } else {
        initTimetableModule();
    }

})();
