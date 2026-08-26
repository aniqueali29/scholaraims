/**
 * ScholarAIMS - Global Attendance & Kiosk Client Engine
 * Hardware RFID/Barcode Keyboard Buffer, Web Audio Tone Synthesizer & WebCam Scanner
 */

(function () {
    'use strict';

    var qrInput = document.getElementById('qrInput');
    var scannerWrapper = document.getElementById('scannerWrapper');
    var scanTimeout;
    var isProcessing = false;
    var currentLogPage = 1;
    var logSearchTimer;
    var selectedDate = document.getElementById('selectedDate')?.value || new Date().toISOString().slice(0, 10);

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    // Delegated Event Listeners
    if (!window.globalAttendanceDelegatedEventsBound) {
        window.globalAttendanceDelegatedEventsBound = true;

        document.addEventListener('click', function (e) {
            const el = e.target.closest('[data-global-attendance-action]');
            if (!el) return;

            const action = el.dataset.globalAttendanceAction;
            if (action === 'nav-date') {
                e.preventDefault();
                navDate(parseInt(el.dataset.days || '0', 10));
            } else if (action === 'load-module') {
                e.preventDefault();
                if (typeof window.loadModule === 'function') {
                    window.loadModule(el.dataset.module || 'global_attendance.php', el);
                }
            } else if (action === 'send-absence-alerts') {
                sendAbsenceAlerts(e);
            } else if (action === 'process-sms-queue') {
                processSmsQueue(e);
            } else if (action === 'focus-scanner') {
                document.getElementById('qrInput')?.focus();
            } else if (action === 'clear-log-search') {
                clearLogSearch();
            } else if (action === 'refresh-logs') {
                refreshLogs();
            } else if (action === 'delete-entry') {
                deleteEntry(el.dataset.id);
            } else if (action === 'refresh-logs-page') {
                e.preventDefault();
                refreshLogs(parseInt(el.dataset.page || '1', 10));
            } else if (action === 'stop-camera') {
                stopCamera();
            }
        });

        document.addEventListener('change', function (e) {
            const el = e.target.closest('[data-global-attendance-change]');
            if (!el) return;

            if (el.dataset.globalAttendanceChange === 'change-date') {
                changeDate(el.value);
            }
        });

        document.addEventListener('keyup', function (e) {
            const el = e.target.closest('[data-global-attendance-keyup]');
            if (!el) return;

            if (el.dataset.globalAttendanceKeyup === 'log-search') handleLogSearch(e);
            if (el.dataset.globalAttendanceKeyup === 'manual-search') searchStudents(el.value);
        });

        document.addEventListener('input', function (e) {
            const el = e.target.closest('[data-global-attendance-keyup]');
            if (!el) return;

            if (el.dataset.globalAttendanceKeyup === 'log-search') handleLogSearch(e);
            if (el.dataset.globalAttendanceKeyup === 'manual-search') searchStudents(el.value);
        });

        document.addEventListener('click', function (e) {
            const scanBtn = e.target.closest('.js-btn-process-scan[data-roll]');
            if (scanBtn) {
                const rollNo = scanBtn.dataset.roll;
                if (rollNo && typeof processScan === 'function') processScan(rollNo);
            }
        });
    }

    // Auto-focus maintainer for RFID hardware barcode readers
    document.body.addEventListener('click', function (e) {
        if (!e.target.closest('input') && !e.target.closest('textarea') && !e.target.closest('.modal')) {
            if (qrInput && scannerWrapper) qrInput.focus();
        }
    });

    if (qrInput) {
        qrInput.addEventListener('focus', () => scannerWrapper?.classList.add('focus-active'));
        qrInput.addEventListener('blur', () => scannerWrapper?.classList.remove('focus-active'));
        setTimeout(() => qrInput.focus(), 500);

        qrInput.addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const scannedVal = this.value.trim();
                this.value = '';
                if (scannedVal && !isProcessing) {
                    processScan(scannedVal);
                }
            }
        });
    }

    // Hardware & UI Scan Dispatcher
    window.processScan = function (rollNo) {
        if (!rollNo) return;

        rollNo = String(rollNo).trim();
        if (window.kioskSettings && window.kioskSettings.usb_strip_leading_zeros) {
            rollNo = rollNo.replace(/^0+/, '') || '0';
        }

        const debounceMs = ((window.kioskSettings && parseInt(window.kioskSettings.scan_debounce_seconds, 10)) || 3) * 1000;
        if (window.lastProcessedRoll === rollNo && (Date.now() - (window.lastProcessedTime || 0) < debounceMs)) {
            return;
        }
        window.lastProcessedRoll = rollNo;
        window.lastProcessedTime = Date.now();
        isProcessing = true;

        var msModal = document.getElementById('manualSearchModal');
        if (msModal && typeof bootstrap !== 'undefined') {
            var inst = bootstrap.Modal.getInstance(msModal);
            if (inst) inst.hide();
        }

        const fd = new FormData();
        fd.append('action', 'process_scan');
        fd.append('csrf_token', getCsrfToken());
        fd.append('roll_no', rollNo);
        fd.append('date', selectedDate);
        fd.append('ajax', '1');

        fetch('global_attendance.php', {
            method: 'POST',
            body: fd
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch (e) {
                return { success: false, message: "Server Error: Malformed response." };
            }
        })
        .then(data => {
            showScanResult(data);
            if (data.success) {
                refreshLogs();
                refreshStats();
            }
        })
        .catch(err => {
            console.error(err);
            showScanResult({ success: false, message: 'Network or Server Error' });
        })
        .finally(() => {
            isProcessing = false;
        });
    };

    // Web Audio Tone Synthesizer & Pop-up Result Card
    function showScanResult(data) {
        const overlay = document.getElementById('scanResultOverlay');
        const icon = document.getElementById('scanResultIcon');
        const nameEl = document.getElementById('scanResultName');
        const msgEl = document.getElementById('scanResultMsg');

        const toneType = (window.kioskSettings && window.kioskSettings.sound_tone) || 'crystal_beep';

        // Tone synthesis & voice announcements
        if (toneType !== 'muted') {
            try {
                if (toneType === 'voice_alert' && 'speechSynthesis' in window && data.success) {
                    const phrase = data.already ? (data.name ? `${data.name}, already scanned` : 'Already scanned') : (data.name ? `Welcome ${data.name}` : 'Attendance marked');
                    const utterance = new SpeechSynthesisUtterance(phrase);
                    utterance.rate = 1.1;
                    utterance.pitch = 1.0;
                    window.speechSynthesis.speak(utterance);
                } else if (toneType === 'pleasant_chime') {
                    const ctx = new (window.AudioContext || window.webkitAudioContext)();
                    if (data.success) {
                        const notes = [523.25, 659.25, 783.99]; // C5, E5, G5
                        notes.forEach((freq, idx) => {
                            setTimeout(() => {
                                const osc = ctx.createOscillator();
                                const gain = ctx.createGain();
                                osc.type = 'sine';
                                osc.frequency.value = freq;
                                osc.connect(gain);
                                gain.connect(ctx.destination);
                                gain.gain.setValueAtTime(0.3, ctx.currentTime);
                                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
                                osc.start(ctx.currentTime);
                                osc.stop(ctx.currentTime + 0.25);
                            }, idx * 75);
                        });
                    } else {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sawtooth';
                        osc.frequency.value = 220;
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        gain.gain.setValueAtTime(0.4, ctx.currentTime);
                        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
                        osc.start(ctx.currentTime);
                        osc.stop(ctx.currentTime + 0.35);
                    }
                } else {
                    // Default: Crystal Beep
                    const context = new (window.AudioContext || window.webkitAudioContext)();
                    const osc = context.createOscillator();
                    const gainNode = context.createGain();
                    osc.connect(gainNode);
                    gainNode.connect(context.destination);

                    if (data.success) {
                        osc.frequency.value = data.already ? 450 : 880;
                        osc.type = 'sine';
                        gainNode.gain.setValueAtTime(0.4, context.currentTime);
                        gainNode.gain.exponentialRampToValueAtTime(0.01, context.currentTime + 0.1);
                        osc.start(context.currentTime);
                        osc.stop(context.currentTime + 0.1);

                        if (!data.already) {
                            setTimeout(() => {
                                const osc2 = context.createOscillator();
                                const gain2 = context.createGain();
                                osc2.connect(gain2);
                                gain2.connect(context.destination);
                                osc2.frequency.value = 1100;
                                gain2.gain.setValueAtTime(0.4, context.currentTime);
                                gain2.gain.exponentialRampToValueAtTime(0.01, context.currentTime + 0.12);
                                osc2.start(context.currentTime);
                                osc2.stop(context.currentTime + 0.12);
                            }, 100);
                        }
                    } else {
                        osc.frequency.value = 200;
                        osc.type = 'sawtooth';
                        gainNode.gain.setValueAtTime(0.5, context.currentTime);
                        gainNode.gain.exponentialRampToValueAtTime(0.01, context.currentTime + 0.35);
                        osc.start(context.currentTime);
                        osc.stop(context.currentTime + 0.35);
                    }
                }
            } catch (e) {}
        }

        if (data.success) {
            if (icon) icon.className = data.already ? 'fas fa-info-circle text-warning' : 'fas fa-check-circle text-success';
            if (nameEl) {
                nameEl.innerText = data.name || 'Success';
                nameEl.className = 'text-dark';
            }
        } else {
            if (icon) icon.className = 'fas fa-times-circle text-danger';
            if (nameEl) {
                nameEl.innerText = 'Scan Failed';
                nameEl.className = 'text-danger';
            }
        }

        if (msgEl) msgEl.innerText = data.message || '';
        if (overlay) overlay.classList.add('show');

        clearTimeout(scanTimeout);
        scanTimeout = setTimeout(() => {
            if (overlay) overlay.classList.remove('show');
        }, 2000);
    }

    window.changeDate = function (newDate) {
        selectedDate = newDate;
        if (typeof window.loadModule === 'function') {
            window.loadModule(`global_attendance.php?date=${newDate}`);
        } else {
            window.location.href = `global_attendance.php?date=${newDate}`;
        }
    };

    window.navDate = function (days) {
        const getLocalISO = (dateObj) => {
            const y = dateObj.getFullYear();
            const m = String(dateObj.getMonth() + 1).padStart(2, '0');
            const d = String(dateObj.getDate()).padStart(2, '0');
            return `${y}-${m}-${d}`;
        };

        const parts = selectedDate.split('-').map(Number);
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        d.setDate(d.getDate() + days);
        const newDateStr = getLocalISO(d);

        const todayStr = getLocalISO(new Date());
        if (newDateStr > todayStr) return;

        window.changeDate(newDateStr);
    };

    function handleLogSearch(event) {
        clearTimeout(logSearchTimer);
        logSearchTimer = setTimeout(() => {
            currentLogPage = 1;
            refreshLogs();
        }, 400);
    }

    function clearLogSearch() {
        const input = document.getElementById('logSearchInput');
        if (input) {
            input.value = '';
            currentLogPage = 1;
            refreshLogs();
            input.focus();
        }
    }

    window.refreshLogs = function (pageNum = null) {
        if (pageNum !== null) currentLogPage = pageNum;
        const tbody = document.getElementById('logsTableBody');
        const query = document.getElementById('logSearchInput')?.value || '';
        const csrfToken = getCsrfToken();

        fetch(`global_attendance.php?ajax=1&action=fetch_logs&page=${currentLogPage}&q=${encodeURIComponent(query)}&date=${selectedDate}`, {
            method: 'GET',
            headers: { 'X-CSRF-Token': csrfToken }
        })
        .then(res => res.json())
        .then(res => {
            if (res.success && res.data) {
                if (res.data.length === 0 && currentLogPage === 1) {
                    const emptyMsg = query ? `No matches found for "${escapeHtml(query)}"` : 'No scans recorded today.';
                    if (tbody) tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-muted">${emptyMsg}</td></tr>`;
                    document.getElementById('logsPagination')?.style.setProperty('display', 'none', 'important');
                    return;
                }
                let html = '';
                res.data.forEach(log => {
                    const cTime = log.checkin_time ? formatTime(log.checkin_time) : '--';
                    const oTime = log.checkout_time ? formatTime(log.checkout_time) : '--';

                    let checkinBadge = `<span class='text-muted'>${cTime}</span>`;
                    if (cTime !== '--') {
                        if (log.status === 'late') {
                            checkinBadge = `<span class='badge bg-warning bg-opacity-10 text-warning fw-bold p-1 px-2 border border-warning border-opacity-25'><i class='fas fa-clock me-1'></i> ${cTime} (Late)</span>`;
                        } else {
                            checkinBadge = `<span class='badge bg-success bg-opacity-10 text-success fw-bold p-1 px-2'><i class='fas fa-sign-in-alt me-1'></i> ${cTime}</span>`;
                        }
                    }

                    html += `<tr>
                        <td class="log-student-col ps-4 text-nowrap"><span class='fw-bold'>${escapeHtml(log.name)}</span><br><small class='text-muted'>${escapeHtml(log.roll_no)}</small></td>
                        <td class="log-class-col text-nowrap">
                            ${escapeHtml(log.class_name)}
                            ${log.program_name ? `<span class="text-muted"> / ${escapeHtml(log.program_name)}</span>` : ''}
                        </td>
                        <td class="log-in-col text-nowrap">${checkinBadge}</td>
                        <td class="log-out-col text-nowrap">${oTime !== '--' ? `<span class='badge bg-primary bg-opacity-10 text-primary fw-bold p-1 px-2'><i class='fas fa-sign-out-alt me-1'></i> ${oTime}</span>` : `<span class='text-muted'>${oTime}</span>`}</td>
                        <td class="log-action-col pe-4 text-end"><button type='button' class='btn btn-sm text-danger border-0 bg-transparent' data-global-attendance-action='delete-entry' data-id='${encodeURIComponent(log.id || '')}'><i class='fas fa-trash-alt'></i></button></td>
                    </tr>`;
                });
                if (tbody) tbody.innerHTML = html;

                if (res.pagination) {
                    renderLogsPagination(res.pagination);
                }
            }
        })
        .catch(() => {});
    };

    function renderLogsPagination(p) {
        const pagin = document.getElementById('logsPagination');
        if (!pagin) return;

        p = {
            current_page: Number(p.current_page) || 1,
            total_pages: Number(p.total_pages) || 1,
            offset: Number(p.offset) || 0,
            limit: Number(p.limit) || 0,
            total_records: Number(p.total_records) || 0
        };

        if (p.total_pages <= 1) {
            pagin.style.setProperty('display', 'none', 'important');
            return;
        }

        pagin.style.setProperty('display', 'flex', 'important');
        let startRange = p.offset + 1;
        let endRange = Math.min(p.offset + p.limit, p.total_records);

        let html = `
            <div class="text-muted small">
                Showing <b>${startRange}</b> to <b>${endRange}</b> of <b>${p.total_records}</b> entries
            </div>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item ${p.current_page <= 1 ? 'disabled' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-global-attendance-action="refresh-logs-page" data-page="${p.current_page - 1}">
                            <i class="fas fa-chevron-left small"></i>
                        </button>
                    </li>`;

        let start_page = Math.max(1, p.current_page - 2);
        let end_page = Math.min(p.total_pages, p.current_page + 2);

        for (let i = start_page; i <= end_page; i++) {
            html += `
                <li class="page-item ${p.current_page == i ? 'active' : ''}">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none ${p.current_page == i ? 'text-white' : 'bg-white text-dark'}" 
                       style="${p.current_page == i ? 'background-color: #0056b3 !important;' : ''}" 
                       data-global-attendance-action="refresh-logs-page" data-page="${i}">${i}</button>
                </li>`;
        }

        html += `
                    <li class="page-item ${p.current_page >= p.total_pages ? 'disabled' : ''}">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-global-attendance-action="refresh-logs-page" data-page="${p.current_page + 1}">
                            <i class="fas fa-chevron-right small"></i>
                        </button>
                    </li>
                </ul>
            </nav>`;

        pagin.innerHTML = html;
    }

    function formatTime(timeStr) {
        if (!timeStr) return '--';
        const [h, m] = timeStr.split(':');
        const hh = parseInt(h);
        const ampm = hh >= 12 ? 'PM' : 'AM';
        const h12 = hh % 12 || 12;
        return `${h12}:${m} ${ampm}`;
    }

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function deleteEntry(logId) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Record', 'Are you sure you want to delete this attendance log?', function () {
                executeDelete(logId);
            });
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function executeDelete(logId) {
        const fd = new FormData();
        fd.append('action', 'delete_log');
        fd.append('csrf_token', getCsrfToken());
        fd.append('log_id', logId);

        fetch('global_attendance.php?ajax=1', {
            method: 'POST',
            body: fd
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast === 'function') window.showToast('Record deleted successfully.', 'success');
                window.refreshLogs();
                window.refreshStats();
            } else if (typeof window.showToast === 'function') {
                window.showToast(data.message || 'Error deleting record.', 'danger');
            }
        });
    }

    window.refreshStats = function () {
        const csrfToken = getCsrfToken();
        fetch(`global_attendance.php?ajax=1&action=fetch_stats&date=${selectedDate}`, {
            headers: { 'X-CSRF-Token': csrfToken }
        })
        .then(res => res.json())
        .then(data => {
            if (data.total !== undefined) {
                ['total', 'present', 'inprem', 'absent'].forEach(k => {
                    var el = document.getElementById('stat-' + (k === 'inprem' ? 'inprem' : k));
                    if (el) el.innerText = data[k === 'inprem' ? 'in_prem' : k] ?? 0;
                });

                const pendingEl = document.getElementById('stat-pending-sms');
                if (pendingEl) pendingEl.innerText = data.pending_sms || 0;

                const isAutoMode = (parseInt(data.auto_send_sms) === 1);
                const badge = document.getElementById('autoSendBadge');
                if (badge) badge.style.display = isAutoMode ? 'inline-block' : 'none';

                const smsCol = document.getElementById('smsQueueCol');
                if (smsCol) {
                    smsCol.style.setProperty('display', (data.pending_sms > 0) ? 'block' : 'none', 'important');
                }
            }
        })
        .catch(() => {});
    };

    function searchStudents(query) {
        const list = document.getElementById('manualSearchList');
        if (!list) return;
        if (!query.trim()) {
            list.innerHTML = '<li class="list-group-item text-muted small py-3">Wait for typing...</li>';
            return;
        }

        const fd = new FormData();
        fd.append('action', 'search_students');
        fd.append('query', query);

        fetch('global_attendance.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCsrfToken() },
            body: fd
        })
        .then(res => res.text())
        .then(html => {
            list.innerHTML = html;
        });
    }

    function sendAbsenceAlerts(e) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Send Absence Alerts', 'Are you sure you want to mark all remaining students as absent for today?', function () {
                executeAbsenceAlerts();
            });
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function executeAbsenceAlerts() {
        const fd = new FormData();
        fd.append('action', 'send_absence_alerts');
        fd.append('csrf_token', getCsrfToken());
        fd.append('date', selectedDate);

        fetch('global_attendance.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success && typeof window.showToast === 'function') {
                window.showToast(data.message, 'success');
                window.refreshStats();
                window.refreshLogs();
            } else if (typeof window.showToast === 'function') {
                window.showToast(data.message || 'Error executing action', 'danger');
            }
        });
    }

    function processSmsQueue() {
        fetch('sms_worker.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=process_queue&csrf_token=' + encodeURIComponent(getCsrfToken())
        })
        .then(r => r.json())
        .then(res => {
            if (typeof window.showToast === 'function') {
                window.showToast(res.message || 'SMS Queue Processed', res.success ? 'success' : 'info');
            }
            window.refreshStats();
        });
    }

    var html5QrCode = null;
    var html5QrcodeLoadPromise = null;

    function loadHtml5Qrcode() {
        if (typeof Html5Qrcode !== 'undefined') return Promise.resolve();
        if (html5QrcodeLoadPromise) return html5QrcodeLoadPromise;

        html5QrcodeLoadPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'assets/vendors/html5-qrcode/html5-qrcode.min.js';
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
        return html5QrcodeLoadPromise;
    }

    function stopCamera() {
        if (html5QrCode) {
            html5QrCode.stop().then(() => { html5QrCode.clear(); }).catch(() => {});
        }
    }

    // Modal Camera auto-start
    var cameraModal = document.getElementById('cameraModal');
    if (cameraModal) {
        cameraModal.addEventListener('shown.bs.modal', function () {
            loadHtml5Qrcode().then(function () {
                const facingPref = (window.kioskSettings && window.kioskSettings.camera_facing_mode === 'environment') ? 'environment' : 'user';
                html5QrCode = new Html5Qrcode("reader");
                html5QrCode.start(
                    { facingMode: facingPref },
                    { fps: 10, qrbox: { width: 250, height: 250 } },
                    (decodedText) => {
                        window.processScan(decodedText);
                        var inst = bootstrap.Modal.getInstance(cameraModal);
                        if (inst) inst.hide();
                        stopCamera();
                    },
                    () => {}
                ).catch(() => {});
            }).catch(() => {
                if (typeof window.showToast === 'function') {
                    window.showToast('Camera scanner failed to load.', 'danger');
                }
            });
        });

        cameraModal.addEventListener('hidden.bs.modal', function () {
            stopCamera();
        });
    }

    // Initialize logs & stats on load
    window.refreshLogs();
    window.refreshStats();

    // Modal Settings AJAX Submission
    var kioskSettingsForm = document.getElementById('kioskSettingsForm');
    if (kioskSettingsForm) {
        kioskSettingsForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const submitBtn = this.querySelector('.cg-btn-save');
            const originalHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Saving...</span>';
            }

            const fd = new FormData(this);
            fd.append('ajax', '1');

            fetch('global_attendance.php', {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast === 'function') {
                        window.showToast(data.message || 'Settings saved successfully!', 'success');
                    }
                    const modalEl = document.getElementById('settingsModal');
                    if (modalEl && typeof bootstrap !== 'undefined') {
                        var inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst) inst.hide();
                    }
                    if (typeof window.loadModule === 'function') {
                        window.loadModule(`global_attendance.php?date=${selectedDate}`);
                    } else {
                        window.location.reload();
                    }
                } else {
                    if (typeof window.showToast === 'function') {
                        window.showToast(data.message || 'Failed to save settings.', 'danger');
                    }
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof window.showToast === 'function') {
                    window.showToast('Network error while saving settings.', 'danger');
                }
            })
            .finally(() => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalHtml;
                }
            });
        });
    }

    // Auto-polling interval
    if (window.globalScannerLogInterval) clearInterval(window.globalScannerLogInterval);
    window.globalScannerLogInterval = setInterval(() => {
        if (document.getElementById('logsTableBody')) {
            window.refreshLogs();
            window.refreshStats();
        } else {
            clearInterval(window.globalScannerLogInterval);
        }
    }, 10000);

})();
