/**
 * ScholarAIMS - Attendance Client Engine
 * Live Stats Counter, QR Session Handler, Instant Student Search & Multi-Roll Marking
 */

(function () {
    'use strict';

    // Global references
    window.globalSubjectId = window.globalSubjectId || 0;

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    function escapeHtml(val) {
        return String(val ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function loadScript(src) {
        return new Promise((resolve) => {
            const existing = document.querySelector(`script[src="${src}"]`);
            if (existing) {
                if (typeof window.QRCode !== 'undefined') resolve();
                else existing.addEventListener('load', resolve, { once: true });
                return;
            }
            const script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = resolve;
            document.head.appendChild(script);
        });
    }

    async function renderQRCode(target, text, size, levelKey) {
        if (!target || !text) return;
        if (typeof window.QRCode === 'undefined') {
            await loadScript('assets/vendors/qrcode/qrcode.min.js');
        }
        if (typeof window.QRCode === 'undefined') {
            if (typeof window.showToast === 'function') window.showToast('QR code library could not be loaded.', 'danger');
            return;
        }
        const correctLevel = window.QRCode.CorrectLevel[levelKey || 'H'] || window.QRCode.CorrectLevel.H;
        target.innerHTML = '';
        new window.QRCode(target, {
            text,
            width: size,
            height: size,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel
        });
    }

    const byId = id => document.getElementById(id);
    const dateInput = byId('attendanceDateInput');
    const modePrefix = mode => mode === 'individual' ? 'indv' : mode;
    const currentMode = () => byId('individual-mode')?.classList.contains('active') ? 'individual'
        : byId('qr-mode')?.classList.contains('active') ? 'qr' : 'manual';
    let statsVersion = 0, searchVersion = 0;
    const initialFilters = new Map(Array.from(document.querySelectorAll('#manual-mode select, #manualLecture, #attendanceDateInput'), el => [el, el.value]));
    function addScope(fd, mode) {
        const prefix = modePrefix(mode);
        for (const [suffix, key] of Object.entries({Shift:'schedule_shift', Lecture:'lecture_start', Tech:'technology_id', Section:'section', Class:'class_name'})) {
            fd.set(key, byId(prefix + suffix)?.value || '');
        }
    }
    function changedMarks(form) {
        return Array.from(form.querySelectorAll('input[type=radio]:checked')).filter(radio => {
            const remarks = form.elements.namedItem(radio.name.replace('attendance', 'remarks'));
            return !radio.defaultChecked || (remarks && remarks.value !== remarks.defaultValue);
        });
    }
    function changeDate(value) {
        if (!value || value > dateInput.max || currentMode() === 'qr') {
            dateInput.value = initialFilters.get(dateInput);
            return window.showToast('Choose a valid date in Manual or Individual Mode. QR uses today.', 'warning');
        }
        dateInput.value = value;
        if (currentMode() === 'manual') return filterAttendance();
        triggerSearch();
        updateDailyStats();
    }
    if (typeof $ !== 'undefined') {
        $(document).off('.attendanceModule')
            .on('change.attendanceModule', '#attendanceDateInput', () => changeDate(dateInput.value))
            .on('change.attendanceModule', '#attendanceForm input[type=radio]', () => refreshManualStats())
            .on('shown.bs.tab.attendanceModule', '#manual-tab, #individual-tab, #qr-tab', () => {
                statsVersion++;
                if (currentMode() === 'manual' && dateInput.value !== initialFilters.get(dateInput)) return filterAttendance();
                if (currentMode() === 'manual' && byId('attendanceForm')) return refreshManualStats();
                if (currentMode() === 'qr' && activeToken) return fetchLiveStats();
                updateDailyStats();
            });

        $(document).on('click.attendanceModule', '[data-attendance-action]', function (e) {
            const el = this;
            const action = el.dataset.attendanceAction;
            if (action === 'load-module') {
                e.preventDefault();
                if (el.classList.contains('date-nav-btn')) {
                    const day = dateInput.valueAsDate;
                    if (!day) return;
                    day.setUTCDate(day.getUTCDate() + (el.title === 'Next Day' ? 1 : -1));
                    return changeDate(day.toISOString().slice(0, 10));
                }
                if (typeof window.loadModule === 'function') {
                    const go = () => window.loadModule(el.dataset.module || 'attendance.php');
                    if (byId('attendanceForm') && changedMarks(byId('attendanceForm')).length) {
                        window.smartConfirm('Discard unsaved attendance?', 'Opening records will discard unsaved edits.', go);
                    } else go();
                }
            } else if (action === 'save-manual') {
                saveManualAttendance();
            } else if (action === 'mark-all') {
                markAll(el.dataset.status || 'present');
            } else if (action === 'mark-remaining') {
                markRemainingBackend(el.dataset.mode || 'individual');
            } else if (action === 'review-lecture') {
                const params = new URLSearchParams({class: byId('qrClass').value, section: byId('qrSection').value,
                    subject: activeQRSubjectId, technology: byId('qrTech').value, date: dateInput.dataset.today,
                    schedule_shift: byId('qrShift').value, lecture_start: byId('qrLecture').value});
                const review = () => window.loadModule('attendance.php?' + params, null, true);
                if (byId('attendanceForm') && changedMarks(byId('attendanceForm')).length) {
                    window.smartConfirm('Discard unsaved attendance?', 'Opening this lecture will discard unsaved edits.', review);
                } else review();
            } else if (action === 'start-qr') {
                startQRSession();
            } else if (action === 'toggle-fullscreen-qr') {
                toggleFullScreenQR();
            } else if (action === 'stop-session') {
                stopCurrentSession();
            } else if (action === 'toggle-auto-suggest') {
                toggleAutoSuggest();
            } else if (action === 'stop-propagation') {
                e.stopPropagation();
            } else if (action === 'select-student') {
                e.preventDefault();
                try {
                    selectStudent(JSON.parse(el.dataset.student || '{}'));
                } catch (err) {
                    if (typeof window.showToast === 'function') window.showToast('Unable to select student.', 'danger');
                }
            } else if (action === 'mark-multi-roll') {
                markMultiRoll('', el, el.dataset.studentIds || '');
            }
        });

        $(document).on('change.attendanceModule', '[data-attendance-change]', function () {
            const el = this;
            const action = el.dataset.attendanceChange;
            if (action === 'filter-attendance') {
                filterAttendance(true);
            } else if (action === 'manual-subject') {
                window.globalSubjectId = el.value;
                filterAttendance(false);
            } else if (action === 'individual-filter') {
                loadSubjects(
                    document.getElementById('indvClass')?.value || '',
                    document.getElementById('indvSection')?.value || '',
                    'indvSubject'
                );
                triggerSearch();
                window.updateDailyStats();
            } else if (action === 'trigger-search') {
                triggerSearch();
                window.updateDailyStats();
            } else if (action === 'qr-filter') {
                loadSubjects(
                    document.getElementById('qrClass')?.value || '',
                    document.getElementById('qrSection')?.value || '',
                    'qrSubject'
                );
            } else if (action === 'qr-override') {
                const reason = document.getElementById('qrOverrideReason');
                if (reason) {
                    reason.disabled = !el.checked;
                    if (!el.checked) reason.value = '';
                }
            } else if (action === 'suggest-toggle') {
                handleSuggestToggle(el.checked);
            }
        });

        $(document).on('input.attendanceModule', '#manualRosterSearch', function () {
            const query = this.value.trim().toLowerCase().replace(/\s+/g, ' ');
            const roll = query.replace(/[\s-]/g, '');
            let heading, shown = 0, eligible = 0;
            const items = byId('attendanceForm').querySelectorAll('[data-register-heading], .student-row');
            for (const item of items) {
                if (item.hasAttribute('data-register-heading')) {
                    heading = item;
                    heading.hidden = true;
                    continue;
                }
                const name = item.dataset.name.toLowerCase().replace(/\s+/g, ' ');
                const number = item.dataset.roll.toLowerCase().replace(/[\s-]/g, '');
                item.hidden = !name.includes(query) && !(roll && number.includes(roll));
                if (!item.hidden) {
                    shown++;
                    if (!item.querySelector('[data-pending="1"]')) eligible++;
                    if (heading) heading.hidden = false;
                }
            }
            const total = byId('attendanceForm').querySelectorAll('.student-row').length;
            byId('manualRosterCount').textContent = shown ? shown + ' of ' + total + ' shown' : 'No matching students';
            document.querySelectorAll('#manual-mode [data-attendance-action="mark-all"]').forEach(button => {
                button.disabled = !eligible;
                const status = button.dataset.status === 'present' ? 'Present' : 'Absent';
                button.querySelector('span').textContent = (query ? 'Mark ' + eligible + ' ' : 'All ') + status;
                button.title = 'Mark ' + (query ? 'visible' : 'all') + ' students ' + status.toLowerCase() + ' except pending reviews';
            });
        });

        $(document).on('input.attendanceModule', '#studentSearch', function() {
            if (typeof window.triggerSearch === 'function') window.triggerSearch();
        });
    }

    // Number counter animation
    window.animateValue = function (id, end) {
        var obj = document.getElementById(id);
        if (!obj) return;
        var current = parseInt(obj.innerText) || 0;
        if (current === end) return;
        var range = end - current;
        var minTimer = 50;
        var stepTime = Math.abs(Math.floor(1000 / range));
        stepTime = Math.max(stepTime, minTimer);
        var startTime = new Date().getTime();
        var endTime = startTime + 1000;
        var timer;

        function run() {
            var now = new Date().getTime();
            var remaining = Math.max((endTime - now) / 1000, 0);
            var value = Math.round(end - (remaining * range));
            obj.innerText = value;
            if (value == end) {
                clearInterval(timer);
            }
        }

        obj.innerText = end;
        if (obj.parentElement) {
            obj.parentElement.style.transform = "scale(1.08)";
            setTimeout(function () { obj.parentElement.style.transform = "scale(1)"; }, 200);
        }
    };

    // Load subjects dynamically
    window.loadSubjects = function (classVal, sectionVal, targetSelectId, forcedTechId) {
        var target = document.getElementById(targetSelectId);
        if (!target) return;

        const version = target.dataset.version = String(Number(target.dataset.version || 0) + 1);
        target.innerHTML = '<option value="0">Select subject</option>';
        if (!classVal) return;

        var fd = new FormData();
        fd.append('action', 'get_subjects');
        fd.append('class_name', classVal);
        if (sectionVal) fd.append('section', sectionVal);

        var mode = targetSelectId.includes('manual') ? 'manual' : (targetSelectId.includes('indv') ? 'individual' : 'qr');
        var techVal = forcedTechId || 0;
        if (!techVal) {
            if (mode === 'manual') techVal = document.getElementById('manualTech')?.value;
            else if (mode === 'individual') techVal = document.getElementById('indvTech')?.value;
            else if (mode === 'qr') techVal = document.getElementById('qrTech')?.value;
        }
        if (techVal > 0) fd.append('technology_id', techVal);

        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (version !== target.dataset.version) return;
                if (data.success && data.subjects) {
                    data.subjects.forEach(sub => {
                        var opt = document.createElement('option');
                        opt.value = sub.id;
                        opt.innerText = sub.subject_name;
                        target.appendChild(opt);
                    });

                    if (targetSelectId === 'qrSubject' && activeToken) {
                        target.value = activeQRSubjectId;
                        return;
                    }
                    var mode = targetSelectId.includes('manual') ? 'manual' : (targetSelectId.includes('indv') ? 'individual' : 'qr');
                    autoSuggestForMode(mode, classVal, sectionVal, techVal);
                }
            })
            .catch(e => {
                console.error('Subject Load Error:', e);
            });
    };

    // Auto-Subject Suggest Engine
    window.autoSuggestEnabled = localStorage.getItem('smartSuggestEnabled') === 'false' ? false : true;
    function _isDateToday() {
        var dtInput = document.getElementById('attendanceDateInput');
        return dtInput && dtInput.value === dtInput.dataset.today;
    }

    window.autoSuggestForMode = function (mode, classVal, sectionVal, techVal) {
        if (!window.autoSuggestEnabled || !classVal) return;

        var fd = new FormData();
        fd.append('action', 'get_timetable_suggestion');
        fd.append('class_name', classVal);
        if (sectionVal) fd.append('section', sectionVal);
        const prefix = modePrefix(mode);
        const dropdown = byId(prefix + 'Subject');
        const version = dropdown?.dataset.version;
        fd.append('schedule_shift', byId(prefix + 'Shift')?.value || '');
        fd.append('technology_id', techVal || 0);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (!dropdown?.isConnected || dropdown.dataset.version !== version || Number(dropdown.value)
                    || !window.autoSuggestEnabled || !_isDateToday() || !data.found || data.state !== 'now'
                    || !Array.from(dropdown.options).some(opt => opt.value === String(data.subject_id))) return;
                const time = byId(prefix + 'Lecture');
                const start = data.start_time.slice(0, 5);
                if (time.value && time.value !== start) return;
                time.value = start;
                dropdown.value = data.subject_id;
                if (mode === 'individual') { triggerSearch(); updateDailyStats(); }
            })
            .catch(() => {});
    };

    window.handleSuggestToggle = function (checked) {
        window.autoSuggestEnabled = checked;
        localStorage.setItem('smartSuggestEnabled', checked);
        var wrap = document.getElementById('autoSuggestToggleWrap');
        if (wrap) wrap.style.opacity = checked ? '1' : '0.6';
    };

    window.toggleAutoSuggest = function () {
        var chk = document.getElementById('autoSuggestToggle');
        if (chk) {
            chk.checked = !chk.checked;
            window.handleSuggestToggle(chk.checked);
        }
    };

    window.filterAttendance = function (resetSubject = false) {
        const class_name = document.getElementById('manualClass')?.value || '';
        const section = document.getElementById('manualSection')?.value || '';
        const subject = resetSubject ? '0' : (document.getElementById('manualSubjectDropdown')?.value || '0');
        const technology = document.getElementById('manualTech')?.value || '0';
        const date = document.getElementById('attendanceDateInput')?.value || '';

        const params = new URLSearchParams({class: class_name, section, subject, technology, date,
            schedule_shift: byId('manualShift')?.value || '', lecture_start: byId('manualLecture')?.value || ''});
        const go = () => window.loadModule('attendance.php?' + params, null, true);
        const form = byId('attendanceForm');
        if (form && (form.dataset.saving || changedMarks(form).length)) {
            initialFilters.forEach((value, el) => { el.value = value; });
            if (!form.dataset.saving) window.smartConfirm('Discard unsaved attendance?', 'Changing the register will discard your edits.', go);
            return;
        }
        go();
    };

    window.saveManualAttendance = async function () {
        const form = byId('attendanceForm');
        if (!form || form.dataset.saving) return;
        const subject = byId('manualSubjectDropdown')?.value;
        if (!Number(subject) || !byId('manualLecture').value) return window.showToast('Select a subject and lecture start first.', 'warning');
        if (Array.from(initialFilters).some(([el,value]) => el.value !== value)) return window.showToast('Reload this register before saving.', 'warning');
        const changed = changedMarks(form);
        if (!changed.length) return window.showToast('No attendance changes to save.', 'info');
        const fd = new FormData();
        form.querySelectorAll('input[type=hidden][name]').forEach(el => fd.set(el.name, el.value));
        fd.set('action', 'mark_attendance');
        fd.set('subject_id', subject);
        addScope(fd, 'manual');
        changed.forEach(radio => {
            fd.set(radio.name, radio.value);
            const name = radio.name.replace('attendance', 'remarks');
            fd.set(name, form.elements.namedItem(name)?.value || '');
        });
        form.dataset.saving = '1';
        form.inert = true;
        try {
            const response = await fetch('attendance.php?ajax=1', {method:'POST', body:fd});
            const data = await response.json();
            window.showToast(data.message, data.success ? 'success' : 'danger');
            if (data.success && form.isConnected) {
                form.querySelectorAll('input').forEach(el => {
                    if (el.type === 'radio') el.defaultChecked = el.checked;
                    if (el.type === 'text') el.defaultValue = el.value;
                });
                delete form.dataset.saving;
                filterAttendance();
            }
        } catch {
            window.showToast('Could not confirm attendance. Check the register before retrying.', 'danger');
        } finally {
            form.inert = false;
            delete form.dataset.saving;
        }
    };

    window.refreshManualStats = function () {
        const form = document.querySelector('#attendanceForm');
        if (!form) return;
        const present = form.querySelectorAll('input[type="radio"][value="present"]:checked').length;
        const absent = form.querySelectorAll('input[type="radio"][value="absent"]:checked').length;
        const late = form.querySelectorAll('input[type="radio"][value="late"]:checked').length;
        const excused = form.querySelectorAll('input[type="radio"][value="excused"]:checked').length;
        statsVersion++;
        const total = form.querySelectorAll('input[type=radio][value=present]').length;
        window.animateValue('remainingCount', total - present - absent - late - excused);

        window.animateValue('totalCount', total);
        window.animateValue('presentCount', present);
        window.animateValue('absentCount', absent);
        window.animateValue('lateCount', late);
        window.animateValue('excusedCount', excused);

        const mp = document.getElementById('mobPresent');
        const ma = document.getElementById('mobAbsent');
        if (mp) mp.innerText = present;
        if (ma) ma.innerText = absent;
    };

    window.markAll = function (status) {
        var radios = document.querySelectorAll(`input[value="${status}"]`);
        if (byId('attendanceForm')?.dataset.saving) return;
        radios.forEach(r => { if (r.form?.id === 'attendanceForm' && !r.closest('.student-row[hidden]') && !r.closest('[data-pending="1"]')) r.checked = true; });
        window.refreshManualStats();
    };

    // QR Session
    var activeToken = '';
    var activeQRSubjectId = 0;

    window.checkActiveQRSession = function () {
        var fd = new FormData();
        fd.append('action', 'get_active_qr_session');
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success && dateInput.isConnected) {
                    document.getElementById('qrSetup')?.classList.add('d-none');
                    document.getElementById('qrActive')?.classList.remove('d-none');

                    if (document.getElementById('qrClass')) document.getElementById('qrClass').value = data.class_name;
                    if (document.getElementById('qrSection')) document.getElementById('qrSection').value = data.section || '';
                    if (data.technology_id && document.getElementById('qrTech')) {
                        document.getElementById('qrTech').value = data.technology_id;
                    }
                    activeQRSubjectId = data.subject_id || 0;

                    const subDrop = document.getElementById('qrSubject');
                    if (subDrop && data.class_name) {
                        window.loadSubjects(data.class_name, data.section || '', 'qrSubject', data.technology_id || 0);

                    }

                    activeToken = data.token;
                    byId('qrLecture').value = data.lecture_start || '';
                    byId('qrShift').value = data.schedule_shift || '';
                    statsVersion++;
                    renderQRCode(document.getElementById('qrcode'), data.qr_url, 200, 'H');

                    var qrTab = document.querySelector('#qr-tab');
                    if (currentMode() !== 'manual' && qrTab && typeof bootstrap !== 'undefined') bootstrap.Tab.getOrCreateInstance(qrTab).show();

                    startTimer(data.expires_epoch);
                    startPolling();
                }
            });
    };

    function startTimer(epoch) {
        if (window.attendanceTimer) clearInterval(window.attendanceTimer);
        const expiry = Number(epoch) * 1000;
        if (isNaN(expiry)) return;

        function updateTimer() {
            if (!dateInput?.isConnected) { clearInterval(window.attendanceTimer); return; }
            const now = new Date().getTime();
            const diff = expiry - now;
            if (diff <= 0) {
                clearInterval(window.attendanceTimer);
                const timerEl = document.getElementById('timer');
                if (timerEl) timerEl.innerText = "00:00";
                window.stopCurrentSession(false);
                return;
            }
            const mins = Math.floor((diff / (1000 * 60)));
            const secs = Math.floor((diff % (1000 * 60)) / 1000);
            const timerEl = document.getElementById('timer');
            if (timerEl) timerEl.innerText = (mins < 10 ? '0' : '') + mins + ":" + (secs < 10 ? '0' : '') + secs;
        }

        updateTimer();
        window.attendanceTimer = setInterval(updateTimer, 1000);
    }

    window.stopCurrentSession = function (manual = true) {
        if (!activeToken) {
            if (manual) {
                if (typeof window.loadModule === 'function') window.loadModule('attendance.php');
            }
            return;
        }

        if (manual && typeof window.smartConfirm === 'function') {
            window.smartConfirm('Stop QR Session', 'Are you sure you want to stop this QR session?', function () {
                executeStopSession(manual);
            });
        } else {
            executeStopSession(false);
        }
    };

    function executeStopSession(manual) {
        var fd = new FormData();
        fd.append('action', 'stop_qr_session');
        fd.append('token', activeToken);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success || !manual) {
                    if (window.attendancePoller) clearTimeout(window.attendancePoller);
                    if (window.attendanceTimer) clearInterval(window.attendanceTimer);
                    activeToken = '';
                    document.getElementById('qrActive')?.classList.add('d-none');
                    document.getElementById('qrSetup')?.classList.remove('d-none');
                    if (manual && typeof window.showToast === 'function') window.showToast('Session stopped successfully.', 'success');
                }
            });
    }

    window.startQRSession = function () {
        var cls = document.getElementById('qrClass')?.value || '';
        var sec = document.getElementById('qrSection')?.value || '';
        var sub = document.getElementById('qrSubject')?.value || 0;
        var tech = document.getElementById('qrTech')?.value || 0;
        var override = document.getElementById('qrTimetableOverride')?.checked === true;
        var overrideReason = document.getElementById('qrOverrideReason')?.value.trim() || '';

        if (!cls) {
            if (typeof window.showToast === 'function') window.showToast('Please select a class to generate the QR code.', 'warning');
            return;
        }
        if (override && overrideReason.length < 5) {
            if (typeof window.showToast === 'function') window.showToast('Enter a clear reason for the timetable override.', 'warning');
            return;
        }

        var fd = new FormData();
        if (!_isDateToday() || !Number(sub) || (override && !byId('qrLecture').value)) {
            return window.showToast('Select today and a subject. Overrides also require a lecture start.', 'warning');
        }
        fd.append('lecture_start', byId('qrLecture').value);
        fd.append('action', 'create_session');
        fd.append('class_name', cls);
        fd.append('section', sec);
        fd.append('subject_id', sub);
        fd.append('technology_id', tech);
        fd.append('schedule_shift', document.getElementById('qrShift')?.value || '');
        fd.append('timetable_override', override ? '1' : '0');
        fd.append('override_reason', overrideReason);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success && dateInput.isConnected) {
                    document.getElementById('qrSetup')?.classList.add('d-none');
                    document.getElementById('qrActive')?.classList.remove('d-none');

                    activeToken = data.token;
                    byId('qrLecture').value = data.lecture_start || '';
                    byId('qrShift').value = data.schedule_shift || '';
                    statsVersion++;
                    activeQRSubjectId = sub;

                    renderQRCode(document.getElementById('qrcode'), data.qr_url, 200, 'H');

                    startTimer(data.expires_epoch);
                    startPolling();
                } else if (typeof window.showToast === 'function') {
                    window.showToast('Error: ' + data.message, 'danger');
                }
            });
    };

    function startPolling() {
        if (window.attendancePoller) clearTimeout(window.attendancePoller);
        const poll = () => {
            if (!activeToken || !dateInput?.isConnected) return;
            window.fetchLiveStats().finally(() => {
                if (activeToken && dateInput.isConnected) window.attendancePoller = setTimeout(poll, 6000);
            });
        };
        poll();
    }

    var fullQRModal = null;
    window.toggleFullScreenQR = async function () {
        if (!activeToken) return;
        const modalEl = document.getElementById('fullscreenQRModal');
        if (!fullQRModal && typeof bootstrap !== 'undefined') {
            fullQRModal = new bootstrap.Modal(modalEl);
        }
        modalEl?.removeAttribute('aria-hidden');

        const protocol = window.location.protocol;
        const host = window.location.host;
        const path = window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/'));
        const fullUrl = `${protocol}//${host}${path}/mark_attendance_qr.php?token=${activeToken}`;
        await renderQRCode(document.getElementById('modalQRCanvas'), fullUrl, 2000, 'L');
        fullQRModal?.show();
    };

    window.fetchLiveStats = function () {
        var fd = new FormData();
        fd.append('action', 'get_session_stats');
        fd.append('token', activeToken);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        return fetch('attendance_ajax.php?t=' + new Date().getTime(), { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (!dateInput.isConnected || fd.get('token') !== activeToken) return;
                    byId('qrReview').textContent = 'Lecture ' + (byId('qrLecture').value || 'Daily') +
                        ' · ' + (res.stats?.pending || 0) + ' late requests awaiting approval in Manual Mode';
                    const badge = document.getElementById('liveUserCountBadge');
                    if (badge) badge.innerText = res.count + ' Checked In';

                    var qrTabActive = document.getElementById('qr-mode')?.classList.contains('active');
                    if (res.stats && qrTabActive) {
                        ['total', 'present', 'absent', 'late', 'excused', 'remaining'].forEach(k => {
                            var el = document.getElementById(k + 'Count');
                            if (el) el.innerText = res.stats[k] || 0;
                        });
                    }

                    let html = '';
                    if (res.students && res.students.length > 0) {
                        res.students.forEach(s => {
                            html += `<div class="list-group-item d-flex justify-content-between align-items-center border-0 border-bottom">
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-small me-2" style="width:32px;height:32px;font-size:0.8rem;">
                                                ${escapeHtml(String(s.name || '').charAt(0))}
                                            </div>
                                            <div>
                                                <span class="fw-bold text-dark d-block" style="font-size:0.9rem;">${escapeHtml(s.name)}</span>
                                                <small class="text-muted" style="font-size:0.75rem;">Roll: ${escapeHtml(s.roll_no)}</small>
                                            </div>
                                        </div>
                                                <small class="badge bg-light ${s.status === 'late' ? 'text-warning border border-warning' : 'text-success border border-success'}"><i class="fas ${s.status === 'late' ? 'fa-clock' : 'fa-check'} me-1"></i>${s.status === 'late' ? 'Late · ' : ''}${escapeHtml(s.check_in_time)}</small>
                                     </div>`;
                        });
                    } else {
                        html = `<div class="text-center py-5 text-muted small"><i class="fas fa-ghost me-2"></i>Waiting for students to scan...</div>`;
                    }
                    const liveList = document.getElementById('liveUserList');
                    if (liveList) liveList.innerHTML = html;
                }
            })
            .catch(() => {});
    };

    // Individual Search & Multi-Roll
    var attendanceSearchTimeout = null;

    window.triggerSearch = function () {
        var searchInput = document.getElementById('studentSearch');
        if (!searchInput) return;
        const version = ++searchVersion;
        byId('attendanceSearchResults').replaceChildren();
        if (attendanceSearchTimeout) clearTimeout(attendanceSearchTimeout);

        var query = searchInput.value;
        var cls = document.getElementById('indvClass')?.value || '';
        var sec = document.getElementById('indvSection')?.value || '';
        var resultsDiv = document.getElementById('attendanceSearchResults');

        var mBtn = document.getElementById('indvMarkRemainingBtn');
        if (mBtn) mBtn.style.display = (cls && Number(byId('indvSubject').value) && byId('indvLecture').value) ? 'inline-block' : 'none';

        if (!Number(byId('indvSubject')?.value) || !byId('indvLecture')?.value) {
            resultsDiv.textContent = 'Select a subject and lecture start to search this register.';
            resultsDiv.style.display = query ? 'block' : 'none';
            return;
        }
        if (query.length < 1) {
            if (resultsDiv) resultsDiv.style.display = 'none';
            return;
        }

        if (query.includes(',')) {
            window.validateAndShowMultiRolls(query);
            return;
        }

        attendanceSearchTimeout = setTimeout(() => {
            var subSelect = document.getElementById('indvSubject');
            var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0;
            var dateVal = document.getElementById('attendanceDateInput')?.value || '';

            var fd = new FormData();
            fd.append('action', 'search_student');
            fd.append('query', query);
            fd.append('class', cls);
            fd.append('section', sec);
            fd.append('subject_id', subId);
            addScope(fd, 'individual');
            if (dateVal) fd.append('date', dateVal);
            var token = getCsrfToken();
            if (token) fd.append('csrf_token', token);

            fetch('attendance_ajax.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (!resultsDiv || version !== searchVersion) return;
                    if (data.success && data.students.length > 0) {
                        let html = '<div class="list-group list-group-flush">';
                        data.students.forEach(s => {
                            let badge = '<span class="badge bg-light text-muted">Not Marked</span>';
                            if (s.current_status === 'present') badge = '<span class="badge bg-success-subtle text-success">Present</span>';
                            else if (s.current_status === 'absent') badge = '<span class="badge bg-danger-subtle text-danger">Absent</span>';
                            else if (s.current_status === 'late') badge = '<span class="badge bg-warning-subtle text-warning">Late</span>';
                            else if (s.current_status === 'excused') badge = '<span class="badge bg-info-subtle text-info">Excused</span>';

                            html += `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3 border-0 text-start w-100" data-attendance-action="select-student" data-student='${escapeHtml(JSON.stringify(s))}'>
                                        <div>
                                            <div class="fw-bold">${escapeHtml(s.name)}</div>
                                            <small class="text-muted">Roll: ${escapeHtml(s.roll_no)} &bull; Class ${escapeHtml(s.class_name)} ${escapeHtml(s.section)}</small>
                                        </div>
                                        ${badge}
                                     </button>`;
                        });
                        html += '</div>';
                        resultsDiv.innerHTML = html;
                        resultsDiv.style.display = 'block';
                    } else {
                        resultsDiv.innerHTML = '<div class="p-4 text-muted text-center small"><i class="fas fa-search me-2"></i>No matching students found</div>';
                        resultsDiv.style.display = 'block';
                    }
                });
        }, 300);
    };

    window.selectStudent = function (student) {
        if (student.current_status) return window.showToast('Already marked ' + student.current_status + '. Review corrections in Manual Mode.', 'info');
        var date = document.getElementById('attendanceDateInput')?.value || '';
        var subSelect = document.getElementById('indvSubject');
        var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0;

        var fd = new FormData();
        if (!Number(subId) || !byId('indvLecture').value) return window.showToast('Select a subject and lecture start first.', 'warning');
        fd.append('action', 'mark_individual');
        fd.append('student_id', student.id);
        fd.append('status', 'present');
        fd.append('remarks', 'Individual Mode');
        fd.append('subject_id', subId);
        addScope(fd, 'individual');
        if (date) fd.append('date', date);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast === 'function') window.showToast(`${student.name} marked as PRESENT`, 'success');
                    window.updateDailyStats();
                    var search = document.getElementById('studentSearch');
                    if (search) {
                        search.value = '';
                        search.focus();
                    }
                    window.triggerSearch();
                } else if (typeof window.showToast === 'function') {
                    window.showToast('Failed: ' + (data.message || 'Error'), 'danger');
                }
            });
    };

    window.validateAndShowMultiRolls = function (query) {
        var resultsDiv = document.getElementById('attendanceSearchResults');
        if (!resultsDiv) return;

        var cls = document.getElementById('indvClass')?.value || '';
        var sec = document.getElementById('indvSection')?.value || '';
        var tech = document.getElementById('indvTech')?.value || 0;

        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showAttendanceMultiRollValidation(resultsDiv);
        else if (window.SASkeleton) window.SASkeleton.replace(resultsDiv, 'lookup', 'Validating attendance roll numbers');
        resultsDiv.style.display = 'block';

        var fd = new FormData();
        const version = searchVersion;
        fd.append('action', 'validate_multi_rolls');
        fd.set('subject_id', byId('indvSubject').value);
        addScope(fd, 'individual');
        fd.append('rolls', query);
        fd.append('class_name', cls);
        fd.append('section', sec);
        fd.append('technology_id', tech);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (version !== searchVersion) return;
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultsDiv);
                else if (window.SASkeleton) window.SASkeleton.hide(resultsDiv);
                if (data.success) {
                    let html = '<div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center">';
                    html += '<h6 class="mb-0 fw-bold"><i class="fas fa-users-viewfinder me-2 text-primary"></i>Multi-Roll Selection</h6>';
                    const validStudents = data.results.filter(r => r.found);
                    const validIds = validStudents.map(r => r.id).join(',');

                    if (validStudents.length > 0) {
                        html += `<button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-attendance-action="mark-multi-roll" data-student-ids="${validIds}">Mark ${validStudents.length} as Present</button>`;
                    }
                    html += '</div><div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">';
                    data.results.forEach(res => {
                        if (res.found) {
                            html += `<div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                        <div><div class="fw-bold small">${escapeHtml(res.name)}</div><div class="text-muted" style="font-size: 0.7rem;">Roll: ${escapeHtml(res.roll_no)} &bull; Class: ${escapeHtml(res.class_name)}</div></div>
                                        <span class="badge bg-success-subtle text-success rounded-pill"><i class="fas fa-check"></i></span>
                                     </div>`;
                        } else {
                            html += `<div class="list-group-item d-flex justify-content-between align-items-center py-2 opacity-75 bg-light">
                                        <div><div class="fw-bold small text-danger">Roll: ${escapeHtml(res.roll_no)}</div><div class="text-muted" style="font-size: 0.7rem;">No Match Found</div></div>
                                        <span class="badge bg-danger-subtle text-danger rounded-pill"><i class="fas fa-times"></i></span>
                                     </div>`;
                        }
                    });
                    html += '</div>';
                    resultsDiv.innerHTML = html;
                } else {
                    resultsDiv.innerHTML = '<div class="p-3 text-danger">Unable to validate roll numbers.</div>';
                }
            })
            .catch(() => {
                if (version !== searchVersion) return;
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultsDiv);
                else if (window.SASkeleton) window.SASkeleton.hide(resultsDiv);
                resultsDiv.innerHTML = '<div class="p-3 text-danger">Unable to validate roll numbers. Please try again.</div>';
            });
    };

    window.markMultiRoll = function (rolls, btnElement, studentIds) {
        var date = document.getElementById('attendanceDateInput')?.value || '';
        var subSelect = document.getElementById('indvSubject');
        var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0;
        var cls = document.getElementById('indvClass')?.value || '';
        var sec = document.getElementById('indvSection')?.value || '';
        var tech = document.getElementById('indvTech')?.value || 0;

        var fd = new FormData();
        if (!Number(subId) || !byId('indvLecture').value) return window.showToast('Select a subject and lecture start first.', 'warning');
        fd.append('action', 'mark_multi_roll');
        fd.append('rolls', rolls || '');
        fd.append('student_ids', studentIds || '');
        fd.append('class_name', cls);
        fd.append('section', sec);
        fd.append('status', 'present');
        fd.append('subject_id', subId);
        addScope(fd, 'individual');
        if (date) fd.append('date', date);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                    if (document.getElementById('studentSearch')) document.getElementById('studentSearch').value = '';
                    if (document.getElementById('attendanceSearchResults')) document.getElementById('attendanceSearchResults').style.display = 'none';
                    window.updateDailyStats();
                } else if (typeof window.showToast === 'function') {
                    window.showToast(data.message || 'Failed to mark attendance', 'danger');
                }
            });
    };

    window.updateDailyStats = function (date, subjectId, mode) {
        if (!mode) {
            if (document.getElementById('individual-mode')?.classList.contains('active')) mode = 'individual';
            else if (document.getElementById('qr-mode')?.classList.contains('active')) mode = 'qr';
            else mode = 'manual';
        }

        var cls = '', sec = '', tech = 0, sub = 0;
        if (mode === 'individual') {
            cls = document.getElementById('indvClass')?.value || '';
            sec = document.getElementById('indvSection')?.value || '';
            tech = document.getElementById('indvTech')?.value || 0;
            sub = (typeof subjectId !== 'undefined') ? subjectId : (document.getElementById('indvSubject')?.value || 0);
        } else if (mode === 'qr') {
            cls = document.getElementById('qrClass')?.value || '';
            sec = document.getElementById('qrSection')?.value || '';
            tech = document.getElementById('qrTech')?.value || 0;
            sub = (typeof subjectId !== 'undefined') ? subjectId : (document.getElementById('qrSubject')?.value || 0);
        } else {
            cls = document.getElementById('manualClass')?.value || '';
            sec = document.getElementById('manualSection')?.value || '';
            tech = document.getElementById('manualTech')?.value || 0;
            sub = (typeof subjectId !== 'undefined') ? subjectId : (document.getElementById('manualSubjectDropdown')?.value || window.globalSubjectId || 0);
        }

        var fd = new FormData();
        if (mode !== currentMode()) return;
        const version = ++statsVersion;
        fd.append('action', 'get_daily_stats');
        fd.append('subject_id', sub || 0);
        if (cls) fd.append('class_name', cls);
        if (sec && sec !== 'All Sections') fd.append('section', sec);
        if (tech > 0) fd.append('technology_id', tech);
        addScope(fd, mode);
        if (mode) fd.append('mode', mode);

        var dateVal = date || document.getElementById('attendanceDateInput')?.value || '';
        if (dateVal) fd.append('date', dateVal);

        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php?t=' + new Date().getTime(), { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (version === statsVersion && mode === currentMode() && data.success && data.stats) {
                    window.animateValue('totalCount', parseInt(data.stats.total, 10) || 0);
                    window.animateValue('presentCount', parseInt(data.stats.present, 10) || 0);
                    window.animateValue('absentCount', parseInt(data.stats.absent, 10) || 0);
                    window.animateValue('lateCount', parseInt(data.stats.late, 10) || 0);
                    window.animateValue('excusedCount', parseInt(data.stats.excused, 10) || 0);
                    window.animateValue('remainingCount', parseInt(data.stats.remaining, 10) || 0);

                    var mp = document.getElementById('mobPresent');
                    var ma = document.getElementById('mobAbsent');
                    if (mp) mp.innerText = data.stats.present || 0;
                    if (ma) ma.innerText = data.stats.absent || 0;
                }
            })
            .catch(err => {
                console.error('Update daily stats failed:', err);
            });
    };

    window.markRemainingBackend = function (mode) {
        let cls = '', sec = '', sub = 0, remarks = 'Manual Mode';
        let date = document.getElementById('attendanceDateInput')?.value || '';
        let tech = 0;

        if (mode === 'individual') {
            cls = document.getElementById('indvClass')?.value || '';
            sec = document.getElementById('indvSection')?.value || '';
            tech = document.getElementById('indvTech')?.value || 0;
            sub = document.getElementById('indvSubject')?.value || 0;
            remarks = 'Individual Mode';
        } else if (mode === 'qr') {
            cls = document.getElementById('qrClass')?.value || '';
            sec = document.getElementById('qrSection')?.value || '';
            tech = document.getElementById('qrTech')?.value || 0;
            sub = activeToken ? activeQRSubjectId : (document.getElementById('qrSubject')?.value || 0);
            remarks = 'Smart QR Mode';
        }

        if (!cls) {
            if (typeof window.showToast === 'function') window.showToast("Please select a class first.", 'danger');
            return;
        }

        const fdCount = new FormData();
        addScope(fdCount, mode);
        if (!Number(sub) || !fdCount.get('lecture_start') || (mode === 'qr' && !activeToken)) {
            return window.showToast('Select a subject and lecture first.', 'warning');
        }
        if (mode === 'qr') fdCount.set('qr_token', activeToken);
        const scopeLabel = ['Class ' + cls, sec || 'All sections', byId(modePrefix(mode) + 'Subject')?.selectedOptions[0]?.textContent,
            fdCount.get('schedule_shift') || 'All shifts', mode === 'qr' ? dateInput.dataset.today : date, fdCount.get('lecture_start')].join(' · ');
        fdCount.append('action', 'get_unmarked_count');
        fdCount.append('date', date);
        fdCount.append('subject_id', sub);
        fdCount.set('class_name', cls);
        fdCount.set('section', sec);
        fdCount.set('technology_id', tech);
        var token = getCsrfToken();
        if (token) fdCount.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fdCount })
            .then(r => r.json())
            .then(res => {
                if (!res.success || res.count === 0) {
                    if (typeof window.showToast === 'function') window.showToast(res.count === 0 ? "No unmarked students found." : "Error calculating count.", 'info');
                    return;
                }

                const unmarkedCount = res.count;
                const confirmTitle = 'Mark Remaining as Absent';
                const confirmMsg = 'Mark ' + unmarkedCount + ' unmarked students absent? ' + escapeHtml(scopeLabel);
                const runMark = () => {
                    const fd = new FormData();
                    fdCount.forEach((value, key) => fd.set(key, value));
                    fd.set('action', 'mark_remaining_absent');
                    fd.append('mode', remarks);
                    if (token) fd.append('csrf_token', token);

                    fetch('attendance_ajax.php', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success) {
                                if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                                if (mode !== 'qr') window.updateDailyStats();
                                if (mode === 'qr') window.fetchLiveStats();
                            } else if (typeof window.showToast === 'function') {
                                window.showToast(data.message || "Error marking students", 'danger');
                            }
                        });
                };

                if (typeof window.smartConfirm === 'function') {
                    window.smartConfirm(confirmTitle, confirmMsg, runMark);
                } else if (typeof window.showToast === 'function') {
                    window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
                }
            });
    };

    if (byId('autoSuggestToggle')) byId('autoSuggestToggle').checked = window.autoSuggestEnabled;
    if (document.getElementById('qr-mode')) {
        window.checkActiveQRSession();
    }
})();
