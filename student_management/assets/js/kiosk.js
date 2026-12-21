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
    var scanQueue = [];
    var currentLogPage = 1;
    var selectedDate = document.getElementById('selectedDate')?.value || new Date().toISOString().slice(0, 10);
    var foregroundEventIds = new Set();

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    async function parseAttendanceJson(response, fallbackMessage) {
        const raw = await response.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch (error) {
            if (response.status === 401 || response.redirected) {
                throw new Error('Your session has expired. Sign in again.');
            }
            throw new Error(fallbackMessage || 'The attendance server returned an invalid response.');
        }
        if (!response.ok) {
            const error = new Error(data.message || fallbackMessage || 'The attendance request failed.');
            error.status = response.status;
            throw error;
        }
        return data;
    }

    const bulkCheckoutForm = document.getElementById('bulkCheckoutForm');
    if (bulkCheckoutForm && !bulkCheckoutForm.dataset.bound) {
        bulkCheckoutForm.dataset.bound = '1';
        const modal = document.getElementById('bulkCheckoutModal');
        const summary = document.getElementById('bulkCheckoutPreview');
        const errorMessage = document.getElementById('bulkCheckoutError');
        const submit = bulkCheckoutForm.querySelector('[type="submit"]');
        let preview = null;
        let requestVersion = 0;
        let saving = false;

        async function bulkRequest(action, body) {
            body.set('action', action);
            body.set('ajax', '1');
            body.set('csrf_token', getCsrfToken());
            const response = await fetch('global_attendance.php', { method: 'POST', body });
            const result = await parseAttendanceJson(response, 'Bulk checkout is unavailable.');
            if (!result.success) throw new Error(result.message || 'Bulk checkout is unavailable.');
            return result;
        }

        async function loadBulkPreview() {
            const version = ++requestVersion;
            const date = document.getElementById('selectedDate').value;
            preview = null;
            submit.disabled = true;
            summary.textContent = `Checking open check-ins for ${date}…`;
            try {
                const result = await bulkRequest('preview_bulk_checkout', new URLSearchParams({ date }));
                if (version !== requestVersion) return;
                preview = { date, fingerprint: result.fingerprint };
                summary.textContent = result.count > 0
                    ? `${result.count} open check-ins on ${date}. Latest check-in: ${formatTime(result.latest_checkin)}.`
                    : `No open check-ins on ${date}.`;
                submit.disabled = result.count === 0;
            } catch (error) {
                if (version !== requestVersion) return;
                summary.textContent = '';
                errorMessage.textContent = error.message;
            }
        }

        modal.addEventListener('show.bs.modal', () => {
            bulkCheckoutForm.reset();
            errorMessage.textContent = '';
            loadBulkPreview();
        });
        modal.addEventListener('hide.bs.modal', event => {
            if (saving) event.preventDefault();
            else ++requestVersion;
        });
        bulkCheckoutForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (saving || submit.disabled || !preview) return;
            saving = true;
            submit.disabled = true;
            errorMessage.textContent = '';
            const body = new FormData(bulkCheckoutForm);
            body.set('date', preview.date);
            body.set('fingerprint', preview.fingerprint);
            try {
                const result = await bulkRequest('bulk_checkout', body);
                saving = false;
                bootstrap.Modal.getInstance(modal)?.hide();
                window.showToast?.(result.message, 'success');
                window.refreshStats?.();
                window.refreshLogs?.();
            } catch (error) {
                errorMessage.textContent = error.message;
                await loadBulkPreview();
            } finally {
                saving = false;
            }
        });
    }

    async function commitScanLocally(scan) {
        if (!window.SAOfflineAttendance) throw new Error('Offline attendance storage is unavailable in this browser.');
        const queued = await window.SAOfflineAttendance.queueScan(scan.rollNo, scan.capturedAt);
        if (queued.duplicate) {
            showScanResult({
                success: true,
                already: true,
                name: queued.student?.name || scan.rollNo,
                roll: scan.rollNo,
                message: queued.localMessage
            });
            return;
        }
        const eventId = String(queued.event?.event_id || '');
        if (navigator.onLine && eventId) foregroundEventIds.add(eventId);
        showScanResult({
            success: true,
            pending: true,
            name: queued.student?.name || scan.rollNo,
            roll: scan.rollNo,
            message: navigator.onLine
                ? 'Saved on this device. Synchronizing with ScholarAIMS...'
                : (queued.student
                    ? 'Saved safely on this device. It will synchronize automatically when internet returns.'
                    : 'Saved pending server verification. It will synchronize when internet returns.')
        });
        if (navigator.onLine) {
            window.SAOfflineAttendance.syncPending()
                .then(data => { if (data?.offline) foregroundEventIds.delete(eventId); })
                .catch(error => {
                    foregroundEventIds.delete(eventId);
                    console.error(error);
                    showScanResult({
                        success: true,
                        pending: true,
                        name: queued.student?.name || scan.rollNo,
                        roll: scan.rollNo,
                        message: `Saved on this device. Synchronization is delayed: ${error.message || 'the attendance server is unavailable.'}`
                    });
                });
        }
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
            } else if (action === 'offline-status') {
                const reviewLink = document.getElementById('offlineAttendanceApp');
                if (reviewLink && !reviewLink.hidden && reviewLink.hash === '#needs-review') {
                    reviewLink.click();
                    return;
                }
                window.SAOfflineAttendance?.syncPending().catch(error => {
                    showScanResult({ success: false, message: error.message || 'Offline synchronization failed.' });
                });
            } else if (action === 'generate-offline-device-key') {
                generateOfflineDeviceKey(el);
            } else if (action === 'copy-offline-device-key') {
                copyOfflineDeviceKey();
            } else if (action === 'toggle-offline-devices') {
                toggleOfflineDevices(el);
            } else if (action === 'revoke-offline-device') {
                revokeOfflineDevice(parseInt(el.dataset.deviceId || '0', 10));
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
            if (!el || e.key !== 'Enter') return;
            e.preventDefault();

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

    async function generateOfflineDeviceKey(button) {
        const name = document.getElementById('offlineDeviceName')?.value.trim() || '';
        if (!name) return;
        const original = button.innerHTML;
        button.disabled = true;
        button.textContent = 'Generating…';
        try {
            const body = new FormData();
            body.append('action', 'register_offline_device');
            body.append('csrf_token', getCsrfToken());
            body.append('device_name', name);
            body.append('ajax', '1');
            const response = await fetch('global_attendance.php', { method: 'POST', body });
            const data = await parseAttendanceJson(response, 'Device setup key could not be generated.');
            if (!response.ok || !data.success) throw new Error(data.message || 'Device setup key could not be generated.');
            document.getElementById('offlineDeviceKey').value = data.setup_key;
            document.getElementById('offlineDeviceKeyPanel').hidden = false;
            loadOfflineDevices();
            if (typeof window.showToast === 'function') window.showToast('Private device setup key generated.', 'success');
        } catch (error) {
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Device setup key could not be generated.', 'danger');
        } finally {
            button.disabled = false;
            button.innerHTML = original;
        }
    }

    async function offlineDeviceRequest(action, extra = {}) {
        const body = new FormData();
        body.append('action', action);
        body.append('csrf_token', getCsrfToken());
        body.append('ajax', '1');
        Object.entries(extra).forEach(([key, value]) => body.append(key, String(value)));
        const response = await fetch('global_attendance.php', { method: 'POST', body });
        const data = await parseAttendanceJson(response, 'Attendance device request failed.');
        if (!response.ok || !data.success) throw new Error(data.message || 'Attendance device request failed.');
        return data;
    }

    async function loadOfflineDevices() {
        const registry = document.getElementById('offlineDeviceRegistry');
        if (!registry) return;
        registry.textContent = 'Loading registered devices…';
        try {
            const data = await offlineDeviceRequest('list_offline_devices');
            registry.replaceChildren();
            const devices = (Array.isArray(data.devices) ? data.devices : []).filter(device => device.status === 'active');
            if (!devices.length) {
                registry.textContent = 'No active attendance devices.';
                return;
            }
            devices.forEach(device => {
                const row = document.createElement('div');
                row.className = 'border rounded px-2 py-1 mb-1 bg-body';
                const heading = document.createElement('div');
                heading.className = 'd-flex justify-content-between gap-2';
                const name = document.createElement('strong');
                name.className = 'small';
                name.textContent = device.device_name;
                const badge = document.createElement('span');
                const failures = Number(device.consecutive_sync_failures || 0);
                const rejected = Number(device.rejected_event_count || 0);
                const skew = Math.abs(Number(device.last_clock_skew_seconds || 0));
                const stale = !device.last_seen_at || Date.now() - Date.parse(String(device.last_seen_at).replace(' ', 'T')) > 15 * 60 * 1000;
                const pairingExpired = !device.paired_at && device.pairing_expires_at && Date.now() > Date.parse(String(device.pairing_expires_at).replace(' ', 'T'));
                const unhealthy = !device.paired_at || failures > 0 || rejected > 0 || skew > 300 || stale;
                badge.className = `badge ${unhealthy ? 'text-bg-warning' : 'text-bg-success'}`;
                badge.textContent = pairingExpired ? 'Setup key expired' : !device.paired_at ? 'Waiting to pair' : rejected ? `${rejected} rejected` : unhealthy ? 'Needs attention' : 'Healthy';
                heading.append(name, badge);
                const detail = document.createElement('small');
                detail.className = 'd-block text-muted lh-sm';
                detail.textContent = !device.paired_at
                    ? `Setup key expires: ${device.pairing_expires_at || 'Unknown'}`
                    : `Last contact: ${device.last_seen_at || 'Never'} · Last sync: ${device.last_successful_sync_at || 'No scans yet'} · Failures: ${failures} · Rejected (24h): ${rejected}${device.last_rejected_at ? ` at ${device.last_rejected_at}` : ''} · Last error: ${device.last_error_code || 'None'} · Clock drift: ${device.last_clock_skew_seconds ?? 'Unknown'}s · Credential expires: ${device.credential_expires_at || 'Legacy / rotating on next start'}`;
                row.append(heading, detail);
                const revoke = document.createElement('button');
                revoke.type = 'button';
                revoke.className = 'btn btn-sm btn-outline-danger px-2 py-0 mt-1';
                revoke.dataset.globalAttendanceAction = 'revoke-offline-device';
                revoke.dataset.deviceId = device.id;
                revoke.textContent = 'Revoke device';
                row.append(revoke);
                registry.append(row);
            });
        } catch (error) {
            registry.textContent = error.message || 'Attendance device health could not be loaded.';
        }
    }

    function toggleOfflineDevices(button) {
        const registry = document.getElementById('offlineDeviceRegistry');
        if (!registry) return;
        registry.hidden = !registry.hidden;
        button.textContent = registry.hidden ? 'Show devices' : 'Hide devices';
        button.setAttribute('aria-expanded', registry.hidden ? 'false' : 'true');
        if (!registry.hidden) loadOfflineDevices();
    }

    function revokeOfflineDevice(deviceId) {
        if (deviceId <= 0) return;
        const run = async () => {
            try {
                await offlineDeviceRequest('revoke_offline_device', { device_id: deviceId });
                if (typeof window.showToast === 'function') window.showToast('Attendance device revoked.', 'success');
                loadOfflineDevices();
            } catch (error) {
                if (typeof window.showToast === 'function') window.showToast(error.message || 'Attendance device could not be revoked.', 'danger');
            }
        };
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Revoke Attendance Device', 'This computer will stop synchronizing attendance until it is paired again.', run);
        }
    }

    async function copyOfflineDeviceKey() {
        const key = document.getElementById('offlineDeviceKey')?.value || '';
        if (!key) return;
        try {
            await navigator.clipboard.writeText(key);
            if (typeof window.showToast === 'function') window.showToast('Setup key copied.', 'success');
        } catch (error) {
            document.getElementById('offlineDeviceKey')?.select();
            if (typeof window.showToast === 'function') window.showToast('Select and copy the setup key manually.', 'warning');
        }
    }

    // Auto-focus maintainer for RFID hardware barcode readers
    if (!window.globalAttendanceAutofocusBound) {
        window.globalAttendanceAutofocusBound = true;
        document.body.addEventListener('click', function (e) {
            if (!e.target.closest('input') && !e.target.closest('textarea') && !e.target.closest('.modal')) {
                const currentInput = document.getElementById('qrInput');
                if (currentInput && document.getElementById('scannerWrapper')) currentInput.focus();
            }
        });
    }

    if (qrInput) {
        qrInput.addEventListener('focus', () => scannerWrapper?.classList.add('focus-active'));
        qrInput.addEventListener('blur', () => scannerWrapper?.classList.remove('focus-active'));
        setTimeout(() => qrInput.focus(), 500);

        qrInput.addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const scannedVal = this.value.trim();
                this.value = '';
                if (scannedVal) processScan(scannedVal);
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
        scanQueue.push({
            rollNo,
            capturedAt: window.SAOfflineAttendance?.formatCapturedAt(new Date()) || null
        });
        drainScanQueue();
    };

    function drainScanQueue() {
        if (isProcessing || scanQueue.length === 0) return;
        const scan = scanQueue.shift();
        const rollNo = scan.rollNo;
        isProcessing = true;

        var msModal = document.getElementById('manualSearchModal');
        if (msModal && typeof bootstrap !== 'undefined') {
            var inst = bootstrap.Modal.getInstance(msModal);
            if (inst) inst.hide();
        }

        commitScanLocally(scan)
        .catch(error => {
            showScanResult({ success: false, roll: rollNo, message: error.message || 'The scan could not be saved on this device.' });
        })
        .finally(() => {
            isProcessing = false;
            drainScanQueue();
        });
    }

    // Web Audio Tone Synthesizer & Pop-up Result Card
    function showScanResult(data) {
        const overlay = document.getElementById('scanResultOverlay');
        const icon = document.getElementById('scanResultIcon');
        const photoEl = document.getElementById('scanResultPhoto');
        const nameEl = document.getElementById('scanResultName');
        const metaEl = document.getElementById('scanResultMeta');
        const msgEl = document.getElementById('scanResultMsg');
        const cameraFeedback = document.getElementById('cameraScanFeedback');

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
            const log = data.log || {};
            if (photoEl) {
                photoEl.hidden = !log.photo_file;
                photoEl.alt = log.photo_file ? `${data.name || 'Student'} photograph` : '';
                photoEl.onerror = () => { photoEl.hidden = true; };
                if (log.photo_file) {
                    const base = typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '';
                    photoEl.src = `${base}/attachment/${encodeURIComponent(log.photo_file)}`;
                }
            }
            if (icon) icon.className = data.already ? 'fas fa-info-circle text-warning' : 'fas fa-check-circle text-success';
            if (nameEl) {
                nameEl.innerText = data.name || 'Success';
                nameEl.className = 'text-dark';
            }
            if (metaEl) metaEl.textContent = [log.roll_no, log.class_name].filter(Boolean).join(' · ');
        } else {
            if (photoEl) photoEl.hidden = true;
            if (icon) icon.className = 'fas fa-times-circle text-danger';
            if (nameEl) {
                nameEl.innerText = 'Scan Failed';
                nameEl.className = 'text-danger';
            }
            if (metaEl) metaEl.textContent = data.roll || '';
        }

        const feedbackText = `${data.message || ''}${data.elapsed_ms ? ` · ${data.elapsed_ms} ms` : ''}`;
        if (msgEl) msgEl.innerText = feedbackText;
        if (cameraFeedback) {
            cameraFeedback.className = `alert py-2 px-3 mb-0 mt-3 ${data.success ? (data.already ? 'alert-warning' : 'alert-success') : 'alert-danger'}`;
            cameraFeedback.textContent = `${data.name ? `${data.name}: ` : ''}${feedbackText}`;
        }
        if (overlay) overlay.classList.add('show');

        const popupSeconds = Math.max(1, Math.min(30, parseInt(window.kioskSettings?.scan_result_popup_seconds, 10) || 3));
        clearTimeout(scanTimeout);
        scanTimeout = setTimeout(() => {
            if (overlay) overlay.classList.remove('show');
        }, popupSeconds * 1000);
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
        currentLogPage = 1;
        refreshLogs();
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

    function renderLogRow(log) {
        const cTime = log.checkin_time ? formatTime(log.checkin_time) : '--';
        const oTime = log.checkout_time ? formatTime(log.checkout_time) : '--';
        const administrative = Number(log.checkout_is_administrative) === 1 ? ' (Admin)' : '';
        const deleteButton = window.kioskCanDeleteLogs
            ? `<button type='button' class='btn btn-sm text-danger border-0 bg-transparent' data-global-attendance-action='delete-entry' data-id='${encodeURIComponent(log.id || '')}'><i class='fas fa-trash-alt'></i></button>`
            : '';
        let checkinBadge = `<span class='text-muted'>${cTime}</span>`;
        if (cTime !== '--') {
            checkinBadge = log.status === 'late'
                ? `<span class='badge bg-warning bg-opacity-10 text-warning fw-bold p-1 px-2 border border-warning border-opacity-25'><i class='fas fa-clock me-1'></i> ${cTime} (Late)</span>`
                : `<span class='badge bg-success bg-opacity-10 text-success fw-bold p-1 px-2'><i class='fas fa-sign-in-alt me-1'></i> ${cTime}</span>`;
        }
        return `<tr data-log-id="${encodeURIComponent(log.id || '')}" data-student-id="${encodeURIComponent(log.student_id || '')}">
            <td class="log-student-col ps-4 text-nowrap"><span class='fw-bold'>${escapeHtml(log.name)}</span><br><small class='text-muted'>${escapeHtml(log.roll_no)}</small></td>
            <td class="log-class-col text-nowrap">
                ${escapeHtml(log.class_name)}
                ${log.program_name ? `<span class="text-muted"> / ${escapeHtml(log.program_name)}</span>` : ''}
            </td>
            <td class="log-in-col text-nowrap">${checkinBadge}</td>
            <td class="log-out-col text-nowrap">${oTime !== '--' ? `<span class='badge bg-primary bg-opacity-10 text-primary fw-bold p-1 px-2'><i class='fas fa-sign-out-alt me-1'></i> ${oTime}${administrative}</span>` : `<span class='text-muted'>${oTime}</span>`}</td>
            <td class="log-action-col pe-4 text-end">${deleteButton}</td>
        </tr>`;
    }

    function upsertScanLog(log) {
        const tbody = document.getElementById('logsTableBody');
        const query = document.getElementById('logSearchInput')?.value.trim() || '';
        if (!tbody || currentLogPage !== 1 || query) return;
        const existing = tbody.querySelector(`[data-log-id="${CSS.escape(String(log.id || ''))}"]`)
            || tbody.querySelector(`[data-student-id="${CSS.escape(String(log.student_id || ''))}"]`);
        if (existing) {
            existing.outerHTML = renderLogRow(log);
        } else {
            if (tbody.querySelector('td[colspan="5"]')) tbody.innerHTML = '';
            tbody.insertAdjacentHTML('afterbegin', renderLogRow(log));
            while (tbody.children.length > 100) tbody.lastElementChild?.remove();
        }
    }

    function applyStatsDelta(delta) {
        const targets = { present: 'stat-present', in_prem: 'stat-inprem', absent: 'stat-absent' };
        Object.entries(targets).forEach(([key, id]) => {
            const element = document.getElementById(id);
            if (!element) return;
            const current = parseInt(element.textContent || '0', 10) || 0;
            element.textContent = String(Math.max(0, current + (parseInt(delta[key], 10) || 0)));
        });
    }

    window.refreshLogs = function (pageNum = null) {
        if (pageNum !== null) currentLogPage = pageNum;
        const tbody = document.getElementById('logsTableBody');
        const query = document.getElementById('logSearchInput')?.value || '';
        const csrfToken = getCsrfToken();
        const initialLoad = tbody?.dataset.initialLoading === '1';
        if (initialLoad && window.SAOperationalLoaders) window.SAOperationalLoaders.showKioskLiveLogRows(tbody);
        else if (initialLoad && window.SASkeleton) window.SASkeleton.showRows(tbody, 5, 'Loading live attendance scans', 5);

        fetch(`global_attendance.php?ajax=1&action=fetch_logs&page=${currentLogPage}&q=${encodeURIComponent(query)}&date=${selectedDate}`, {
            method: 'GET',
            headers: { 'X-CSRF-Token': csrfToken }
        })
        .then(res => parseAttendanceJson(res, 'Unable to load live attendance scans.'))
        .then(res => {
            if (initialLoad && tbody) {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(tbody);
                else if (window.SASkeleton) window.SASkeleton.hideRows(tbody);
                delete tbody.dataset.initialLoading;
            }
            if (res.success && res.data) {
                if (res.data.length === 0 && currentLogPage === 1) {
                    const emptyMsg = query ? `No matches found for "${escapeHtml(query)}"` : 'No scans recorded today.';
                    if (tbody) tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-muted">${emptyMsg}</td></tr>`;
                    document.getElementById('logsPagination')?.style.setProperty('display', 'none', 'important');
                    return;
                }
                let html = '';
                res.data.forEach(log => { html += renderLogRow(log); });
                if (tbody) tbody.innerHTML = html;

                if (res.pagination) {
                    renderLogsPagination(res.pagination);
                }
            }
        })
        .catch(() => {
            if (initialLoad && tbody) {
                if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(tbody);
                else if (window.SASkeleton) window.SASkeleton.hideRows(tbody);
                delete tbody.dataset.initialLoading;
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Unable to load live attendance scans.</td></tr>';
            }
        });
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
        .then(res => parseAttendanceJson(res, 'Attendance record could not be deleted.'))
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
        .then(res => parseAttendanceJson(res, 'Attendance statistics could not be refreshed.'))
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
        .then(response => parseAttendanceJson(response, 'Absence processing failed.'))
        .then(data => {
            if (data.success && typeof window.showToast === 'function') {
                window.showToast(data.message, 'success');
                window.refreshStats();
                window.refreshLogs();
            } else if (typeof window.showToast === 'function') {
                window.showToast(data.message || 'Error executing action', 'danger');
            }
        })
        .catch(error => {
            if (typeof window.showToast === 'function') {
                window.showToast(error.message || 'Absence processing failed.', 'danger');
            }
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

    // Statistics are already rendered server-side; only the live log needs initial loading.
    window.refreshLogs();

    // Modal Settings AJAX Submission
    var kioskSettingsForm = document.getElementById('kioskSettingsForm');
    if (kioskSettingsForm) {
        const allClasses = kioskSettingsForm.querySelector('#scanner_class_all');
        const classChoices = Array.from(kioskSettingsForm.querySelectorAll('.js-scanner-class'));
        allClasses?.addEventListener('change', () => {
            if (allClasses.checked) classChoices.forEach(choice => { choice.checked = false; });
        });
        classChoices.forEach(choice => choice.addEventListener('change', () => {
            if (choice.checked && allClasses) allClasses.checked = false;
            if (allClasses && !classChoices.some(item => item.checked)) allClasses.checked = true;
        }));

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
            .then(res => parseAttendanceJson(res, 'Attendance settings could not be saved.'))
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

    if (window.globalAttendanceOfflineStatusHandler) {
        window.removeEventListener('attendance-offline-status', window.globalAttendanceOfflineStatusHandler);
    }
    window.globalAttendanceOfflineStatusHandler = function (event) {
        const status = document.getElementById('offlineAttendanceStatus');
        if (!status) return;
        const detail = event.detail || {};
        const label = status.querySelector('span');
        const syncDelayed = Number(detail.pending || 0) > 0 && Number(detail.oldestPendingAgeMs || 0) >= 10 * 60 * 1000;
        const review = Number(detail.review || 0);
        const reviewLink = document.getElementById('offlineAttendanceApp');
        if (reviewLink) reviewLink.hash = review > 0 ? 'needs-review' : '';
        status.classList.remove('btn-outline-secondary', 'btn-outline-success', 'btn-outline-warning', 'btn-outline-danger');
        if (review > 0) {
            status.classList.add('btn-outline-danger');
            status.title = 'Review rejected attendance scans';
            if (label) label.textContent = (detail.online ? '' : 'Offline • ') + review + ' need review';
        } else if (!detail.online) {
            status.classList.add('btn-outline-warning');
            status.title = 'Synchronize attendance saved on this device';
            if (label) label.textContent = `Offline • ${detail.pending || 0} saved`;
        } else if (syncDelayed) {
            status.classList.add('btn-outline-warning');
            status.title = 'Pending attendance has not synchronized for over 10 minutes';
            if (label) label.textContent = `${detail.pending} sync delayed`;
        } else {
            status.classList.add('btn-outline-success');
            status.title = 'Synchronize attendance saved on this device';
            if (label) label.textContent = detail.pending ? `Online • ${detail.pending} pending` : 'Online • synced';
        }
    };
    window.addEventListener('attendance-offline-status', window.globalAttendanceOfflineStatusHandler);

    if (window.globalAttendanceOfflineSyncedHandler) {
        window.removeEventListener('attendance-offline-synced', window.globalAttendanceOfflineSyncedHandler);
    }
    window.globalAttendanceOfflineSyncedHandler = function (event) {
        const results = event.detail?.results || [];
        let accepted = 0;
        let rejected = 0;
        let delayed = 0;
        results.forEach(result => {
            if (result.success) {
                accepted++;
                if (foregroundEventIds.has(String(result.event_id || ''))) showScanResult(result);
                if (result.log) upsertScanLog(result.log);
                if (result.stats_delta) applyStatsDelta(result.stats_delta);
            } else if (result.retryable) {
                delayed++;
                if (foregroundEventIds.has(String(result.event_id || ''))) {
                    showScanResult({
                        success: true,
                        pending: true,
                        roll: result.roll_no || '',
                        message: `Saved on this device. Synchronization is delayed: ${result.message || 'the attendance server is temporarily unavailable.'}`
                    });
                }
            } else {
                rejected++;
            }
            foregroundEventIds.delete(String(result.event_id || ''));
        });
        if (results.length && typeof window.showToast === 'function') {
            const rejectedResult = results.find(result => !result.success && !result.retryable);
            window.showToast(
                rejected
                    ? `${accepted} offline scan(s) synchronized. ${rejectedResult?.message || `${rejected} rejected.`}`
                    : (delayed ? `${delayed} offline scan(s) remain saved locally and will retry.` : `${accepted} offline scan(s) synchronized.`),
                rejected ? 'danger' : (delayed ? 'warning' : 'success')
            );
        }
    };
    window.addEventListener('attendance-offline-synced', window.globalAttendanceOfflineSyncedHandler);
    if (window.SAOfflineAttendance) {
        window.SAOfflineAttendance.provisionDevice()
            .then(device => {
                const appLink = document.getElementById('offlineAttendanceApp');
                if (appLink) appLink.hidden = false;
                return window.SAOfflineAttendance.initialize();
            })
            .catch(error => {
                console.error('Offline attendance provisioning failed:', error);
                window.SAOfflineAttendance.initialize().catch(console.error);
            });
    }

    // Auto-polling interval
    if (window.globalScannerLogInterval) clearInterval(window.globalScannerLogInterval);
    window.globalScannerLogInterval = setInterval(() => {
        if (document.getElementById('logsTableBody') && !document.hidden) {
            window.refreshLogs();
            window.refreshStats();
            window.SAOfflineAttendance?.syncPending().catch(console.error);
        } else if (!document.getElementById('logsTableBody')) {
            clearInterval(window.globalScannerLogInterval);
        }
    }, 15000);

    if (window.globalScannerVisibilityHandler) {
        document.removeEventListener('visibilitychange', window.globalScannerVisibilityHandler);
    }
    window.globalScannerVisibilityHandler = function () {
        if (!document.hidden && document.getElementById('logsTableBody')) {
            window.refreshLogs();
            window.refreshStats();
        }
    };
    document.addEventListener('visibilitychange', window.globalScannerVisibilityHandler);

})();
