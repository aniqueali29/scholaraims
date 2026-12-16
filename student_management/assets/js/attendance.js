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

    // Bind Delegated Events with Proper SPA Lifecycle
    if (typeof $ !== 'undefined') {
        $(document).off('.attendanceModule');

        $(document).on('click.attendanceModule', '[data-attendance-action]', function (e) {
            const el = this;
            const action = el.dataset.attendanceAction;
            if (action === 'load-module') {
                e.preventDefault();
                if (typeof window.loadModule === 'function') {
                    window.loadModule(el.dataset.module || 'attendance.php');
                }
            } else if (action === 'save-manual') {
                saveManualAttendance();
            } else if (action === 'mark-all') {
                markAll(el.dataset.status || 'present');
            } else if (action === 'mark-remaining') {
                markRemainingBackend(el.dataset.mode || 'individual');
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

        var currentVal = target.value;
        target.innerHTML = '<option value="0">General Attendance</option>';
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

        if (window.autoSuggestEnabled) {
            var dayInfo = _getCurrentDayAndTime();
            fd.append('day_of_week', dayInfo.day);
        }

        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.subjects) {
                    data.subjects.forEach(sub => {
                        var opt = document.createElement('option');
                        opt.value = sub.id;
                        opt.innerText = sub.subject_name;
                        target.appendChild(opt);
                    });

                    if (currentVal && currentVal !== "0") {
                        target.value = currentVal;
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
    var _dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    function _getCurrentDayAndTime() {
        var now = new Date();
        var dtInput = document.getElementById('attendanceDateInput');
        var day = _dayNames[now.getDay()];

        if (dtInput && dtInput.value) {
            var selectedParts = dtInput.value.split('-');
            if (selectedParts.length === 3) {
                var d = new Date(selectedParts[0], selectedParts[1] - 1, selectedParts[2]);
                day = _dayNames[d.getDay()];
            }
        }

        var hh = String(now.getHours()).padStart(2, '0');
        var mm = String(now.getMinutes()).padStart(2, '0');
        return { day: day, time: hh + ':' + mm };
    }

    function _isDateToday() {
        var dtInput = document.getElementById('attendanceDateInput');
        if (!dtInput || !dtInput.value) return true;
        var today = new Date();
        var y = today.getFullYear();
        var m = String(today.getMonth() + 1).padStart(2, '0');
        var d = String(today.getDate()).padStart(2, '0');
        return dtInput.value === (y + '-' + m + '-' + d);
    }

    window.autoSuggestForMode = function (mode, classVal, sectionVal, techVal) {
        if (!window.autoSuggestEnabled || !classVal) return;

        var dt = _getCurrentDayAndTime();
        var fd = new FormData();
        fd.append('action', 'get_timetable_suggestion');
        fd.append('class_name', classVal);
        if (sectionVal) fd.append('section', sectionVal);
        fd.append('day_of_week', dt.day);
        fd.append('current_time', dt.time);
        fd.append('technology_id', techVal || 0);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data && data.found && (data.state === 'now' || data.state === 'prev') && data.subject_id && _isDateToday()) {
                    _applyToDropdown(mode, data.subject_id);
                }
            })
            .catch(() => {});
    };

    function _applyToDropdown(mode, subjectId) {
        subjectId = parseInt(subjectId, 10);
        if (!subjectId) return;
        if (mode === 'manual') {
            var dd = document.getElementById('manualSubjectDropdown');
            if (dd && dd.querySelector('option[value="' + subjectId + '"]')) {
                dd.value = String(subjectId);
                window.globalSubjectId = subjectId;
            }
        } else if (mode === 'individual') {
            var dd = document.getElementById('indvSubject');
            if (dd && dd.querySelector('option[value="' + subjectId + '"]')) dd.value = String(subjectId);
        } else if (mode === 'qr') {
            var dd = document.getElementById('qrSubject');
            if (dd && dd.querySelector('option[value="' + subjectId + '"]')) dd.value = String(subjectId);
        }
    }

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

        if (typeof window.loadModule === 'function') {
            window.loadModule(`attendance.php?class=${encodeURIComponent(class_name)}&section=${encodeURIComponent(section)}&subject=${subject}&technology=${technology}&date=${date}`, null, true);
        }
    };

    // Manual Save
    window.saveManualAttendance = function () {
        const form = document.getElementById('attendanceForm');
        if (!form) return;
        const fd = new FormData(form);
        fd.append('action', 'mark_attendance');

        let finalSubId = window.globalSubjectId || 0;
        const subDrop = document.getElementById('manualSubjectDropdown');
        if (subDrop) finalSubId = subDrop.value;
        fd.set('subject_id', finalSubId);

        const btn = document.querySelector('.fab-save') || document.querySelector('#mobileSaveBtn');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            btn.disabled = true;
        }

        fetch(`attendance.php?ajax=1&subject_id=${finalSubId}`, {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(data => {
            if (data.message && typeof window.showToast === 'function') {
                window.showToast(data.message, data.type === 'success' ? 'success' : 'danger');
            }
            setTimeout(() => {
                const urlParams = new URLSearchParams(window.location.search);
                let mod = urlParams.get('module') || 'attendance.php';
                let params = [];
                for (const [key, value] of urlParams) {
                    if (key !== 'module') params.push(key + '=' + encodeURIComponent(value));
                }
                const refreshUrl = mod + (params.length > 0 ? '?' + params.join('&') : '');
                if (typeof window.loadModule === 'function') window.loadModule(refreshUrl);
            }, 500);
        })
        .catch(e => {
            console.error(e);
            if (typeof window.showToast === 'function') window.showToast("Error saving attendance", 'danger');
            if (btn) {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        });
    };

    window.refreshManualStats = function () {
        const form = document.querySelector('#attendanceForm');
        if (!form) return;
        const present = form.querySelectorAll('input[type="radio"][value="present"]:checked').length;
        const absent = form.querySelectorAll('input[type="radio"][value="absent"]:checked').length;
        const late = form.querySelectorAll('input[type="radio"][value="late"]:checked').length;
        const excused = form.querySelectorAll('input[type="radio"][value="excused"]:checked').length;
        const total = present + absent + late + excused;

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
        radios.forEach(r => { r.checked = true; });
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
                if (data.success) {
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
                        setTimeout(() => { subDrop.value = activeQRSubjectId; }, 800);
                    }

                    activeToken = data.token;
                    renderQRCode(document.getElementById('qrcode'), data.qr_url, 200, 'H');

                    var qrTab = document.querySelector('#qr-mode-tab');
                    if (qrTab && typeof bootstrap !== 'undefined') bootstrap.Tab.getOrCreateInstance(qrTab).show();

                    startTimer(data.expires_at);
                    startPolling();
                }
            });
    };

    function startTimer(expiryStr) {
        if (window.attendanceTimer) clearInterval(window.attendanceTimer);
        const formattedDate = expiryStr.replace(' ', 'T');
        const expiry = new Date(formattedDate).getTime();
        if (isNaN(expiry)) return;

        function updateTimer() {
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
                if (data.success) {
                    document.getElementById('qrSetup')?.classList.add('d-none');
                    document.getElementById('qrActive')?.classList.remove('d-none');

                    activeToken = data.token;
                    activeQRSubjectId = sub;

                    renderQRCode(document.getElementById('qrcode'), data.qr_url, 200, 'H');

                    startTimer(data.expires_at);
                    startPolling();
                } else if (typeof window.showToast === 'function') {
                    window.showToast('Error: ' + data.message, 'danger');
                }
            });
    };

    function startPolling() {
        if (window.attendancePoller) clearTimeout(window.attendancePoller);
        const poll = () => {
            if (!activeToken) return;
            window.fetchLiveStats().finally(() => {
                window.attendancePoller = setTimeout(poll, 6000);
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
        if (attendanceSearchTimeout) clearTimeout(attendanceSearchTimeout);

        var query = searchInput.value;
        var cls = document.getElementById('indvClass')?.value || '';
        var sec = document.getElementById('indvSection')?.value || '';
        var resultsDiv = document.getElementById('searchResults');

        var mBtn = document.getElementById('indvMarkRemainingBtn');
        if (mBtn) mBtn.style.display = (cls !== '') ? 'inline-block' : 'none';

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
            var techVal = document.getElementById('indvTech')?.value || 0;

            var fd = new FormData();
            fd.append('action', 'search_student');
            fd.append('query', query);
            fd.append('class', cls);
            fd.append('section', sec);
            fd.append('subject_id', subId);
            fd.append('technology_id', techVal);
            if (dateVal) fd.append('date', dateVal);
            var token = getCsrfToken();
            if (token) fd.append('csrf_token', token);

            fetch('attendance_ajax.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (!resultsDiv) return;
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
        var date = document.getElementById('attendanceDateInput')?.value || '';
        var subSelect = document.getElementById('indvSubject');
        var subId = (subSelect && subSelect.value !== '') ? subSelect.value : 0;

        var fd = new FormData();
        fd.append('action', 'mark_individual');
        fd.append('student_id', student.id);
        fd.append('status', 'present');
        fd.append('remarks', 'Individual Mode');
        fd.append('subject_id', subId);
        if (date) fd.append('date', date);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast === 'function') window.showToast(`${student.name} marked as PRESENT`, 'success');
                    window.updateDailyStats(date, subId, 'individual');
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
        var resultsDiv = document.getElementById('searchResults');
        if (!resultsDiv) return;

        var cls = document.getElementById('indvClass')?.value || '';
        var sec = document.getElementById('indvSection')?.value || '';
        var tech = document.getElementById('indvTech')?.value || 0;

        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showAttendanceMultiRollValidation(resultsDiv);
        else if (window.SASkeleton) window.SASkeleton.replace(resultsDiv, 'lookup', 'Validating attendance roll numbers');
        resultsDiv.style.display = 'block';

        var fd = new FormData();
        fd.append('action', 'validate_multi_rolls');
        fd.append('rolls', query);
        fd.append('class_name', cls);
        fd.append('section', sec);
        fd.append('technology_id', tech);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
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
        fd.append('action', 'mark_multi_roll');
        fd.append('rolls', rolls || '');
        fd.append('student_ids', studentIds || '');
        fd.append('class_name', cls);
        fd.append('section', sec);
        fd.append('status', 'present');
        fd.append('subject_id', subId);
        fd.append('technology_id', tech);
        if (date) fd.append('date', date);
        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                    if (document.getElementById('studentSearch')) document.getElementById('studentSearch').value = '';
                    if (document.getElementById('searchResults')) document.getElementById('searchResults').style.display = 'none';
                    window.updateDailyStats(date, subId, 'individual');
                } else if (typeof window.showToast === 'function') {
                    window.showToast(data.message || 'Failed to mark attendance', 'danger');
                }
            });
    };

    window.updateDailyStats = function (date, subjectId, mode) {
        if (!mode) {
            if (document.getElementById('indv-mode')?.classList.contains('active')) mode = 'individual';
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
        fd.append('action', 'get_daily_stats');
        fd.append('subject_id', sub || 0);
        if (cls) fd.append('class_name', cls);
        if (sec && sec !== 'All Sections') fd.append('section', sec);
        if (tech > 0) fd.append('technology_id', tech);
        if (mode) fd.append('mode', mode);

        var dateVal = date || document.getElementById('attendanceDateInput')?.value || '';
        if (dateVal) fd.append('date', dateVal);

        var token = getCsrfToken();
        if (token) fd.append('csrf_token', token);

        fetch('attendance_ajax.php?t=' + new Date().getTime(), { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.stats) {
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
        fdCount.append('action', 'get_unmarked_count');
        fdCount.append('date', date);
        fdCount.append('subject_id', sub);
        fdCount.append('class_name', cls);
        fdCount.append('section', sec);
        fdCount.append('technology_id', tech);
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
                const confirmMsg = `Found <strong style="color: #dc3545;"> ${unmarkedCount} student(s)</strong> currently unmarked. Are you sure you want to mark them all as absent in Class ${cls}?`;

                const runMark = () => {
                    var fd = new FormData();
                    fd.append('action', 'mark_remaining_absent');
                    fd.append('date', date);
                    fd.append('subject_id', sub);
                    fd.append('class_name', cls);
                    fd.append('section', sec);
                    fd.append('technology_id', tech);
                    fd.append('mode', remarks);
                    if (token) fd.append('csrf_token', token);

                    fetch('attendance_ajax.php', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success) {
                                if (typeof window.showToast === 'function') window.showToast(data.message, 'success');
                                window.updateDailyStats(date, sub, mode);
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

    if (document.getElementById('qr-mode')) {
        window.checkActiveQRSession();
    }
})();
