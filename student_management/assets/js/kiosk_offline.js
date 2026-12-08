/**
 * ScholarAIMS offline gate queue.
 * Stores only a minimal roster and check-in events; the server remains authoritative.
 */
(function () {
    'use strict';

    const context = window.kioskOfflineContext || {};
    const legacyDbPrefix = `scholaraims-attendance-${Number(context.institutionId || 0)}-`;
    const storageIdentity = Number(context.deviceId || 0) > 0
        ? `device-${Number(context.deviceId)}`
        : String(Number(context.sessionId || 0));
    const dbName = `${legacyDbPrefix}${storageIdentity}`;
    let dbPromise = null;
    let syncPromise = null;
    let connectivityProbe = null;
    let serverReachable = navigator.onLine && context.serverReachable !== false;
    let authenticationFailed = false;
    let storagePersistenceWarning = false;
    const recentRollScans = new Map();
    const trustedClockAnchorMs = context.clockAnchorValid ? Date.parse(String(context.serverTime || '')) : NaN;
    const trustedClockAnchorTick = performance.now();

    function isNetworkError(error) {
        return error?.name === 'TypeError' || error?.name === 'AbortError';
    }

    async function parseJsonResponse(response, fallbackMessage) {
        const raw = await response.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch (error) {
            const invalid = new Error(response.redirected
                ? 'Your session has expired. Sign in again.'
                : (fallbackMessage || 'The attendance server returned an invalid response.'));
            invalid.status = response.status;
            throw invalid;
        }
        if (!response.ok || !data.success) {
            const failure = new Error(data.message || fallbackMessage || 'The attendance request failed.');
            failure.status = response.status;
            failure.data = data;
            throw failure;
        }
        return data;
    }

    function assertTrustedClock() {
        if (!Number.isFinite(trustedClockAnchorMs)) return;
        const expected = trustedClockAnchorMs + (performance.now() - trustedClockAnchorTick);
        if (Math.abs(Date.now() - expected) > 5 * 60 * 1000) {
            throw new Error('The computer clock changed by more than five minutes. Correct the Windows date and time before scanning.');
        }
    }

    function openRegistry() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open('scholaraims-attendance-registry', 1);
            request.onupgradeneeded = () => {
                if (!request.result.objectStoreNames.contains('config')) {
                    request.result.createObjectStore('config', { keyPath: 'key' });
                }
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error || new Error('Kiosk registry is unavailable.'));
        });
    }

    async function saveRegistryConfig(config) {
        const db = await openRegistry();
        await new Promise((resolve, reject) => {
            const tx = db.transaction('config', 'readwrite');
            tx.objectStore('config').put({ key: 'current', ...config });
            tx.oncomplete = resolve;
            tx.onerror = () => reject(tx.error || new Error('Kiosk registration could not be saved.'));
        });
        db.close();
    }

    async function loadRegistryConfig() {
        const db = await openRegistry();
        const saved = await requestResult(db.transaction('config', 'readonly').objectStore('config').get('current'));
        db.close();
        return saved || null;
    }

    async function clearRegistryConfig() {
        const db = await openRegistry();
        await new Promise((resolve, reject) => {
            const tx = db.transaction('config', 'readwrite');
            tx.objectStore('config').delete('current');
            tx.oncomplete = resolve;
            tx.onerror = () => reject(tx.error || new Error('Kiosk registration could not be cleared.'));
        });
        db.close();
    }

    async function deviceRequest(action, payload, signal) {
        let response;
        try {
            response = await fetch(context.apiUrl, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${context.deviceToken}`,
                    'X-Kiosk-Token': context.deviceToken,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ action, ...payload }),
                signal
            });
            serverReachable = true;
        } catch (error) {
            if (isNetworkError(error)) serverReachable = false;
            throw error;
        }
        let data;
        try {
            data = await parseJsonResponse(response, 'Kiosk device request failed.');
        } catch (error) {
            if (response.status === 401) authenticationFailed = true;
            throw error;
        }
        authenticationFailed = false;
        return data;
    }

    async function provisionDevice() {
        if (context.deviceToken && context.apiUrl) return context;
        const saved = await loadRegistryConfig();
        if (saved
            && Number(saved.institutionId) === Number(context.institutionId)
            && Number(saved.sessionId) === Number(context.sessionId)
            && saved.deviceToken
            && saved.apiUrl) {
            Object.assign(context, saved);
            if (!navigator.onLine) return context;
            try {
                await deviceRequest('roster', { date: attendanceDate() });
                return context;
            } catch (error) {
                if (error.status !== 401) return context;
                await clearRegistryConfig();
                delete context.deviceToken;
                delete context.deviceId;
                delete context.apiUrl;
                delete context.appUrl;
            }
        }
        if (!context.canConfigure || !context.csrfToken) return null;
        const body = new FormData();
        body.append('action', 'register_offline_device');
        body.append('csrf_token', context.csrfToken);
        body.append('device_name', `Attendance Kiosk - ${navigator.platform || 'Browser'}`);
        body.append('ajax', '1');
        let response;
        try {
            response = await fetch('global_attendance.php', { method: 'POST', body });
            serverReachable = true;
        } catch (error) {
            if (isNetworkError(error)) serverReachable = false;
            throw error;
        }
        const data = await parseJsonResponse(response, 'Offline kiosk registration failed.');
        const pairingResponse = await fetch(data.api_url, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${data.setup_key}`,
                'X-Kiosk-Token': data.setup_key,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'bootstrap' })
        });
        const paired = await parseJsonResponse(pairingResponse, 'Offline kiosk pairing failed.');
        if (!paired.device_token) throw new Error('Offline kiosk pairing failed.');
        Object.assign(context, {
            institutionId: Number(paired.institution_id),
            sessionId: Number(paired.session_id),
            deviceId: Number(paired.device_id),
            deviceName: paired.device_name,
            deviceToken: paired.device_token,
            apiUrl: paired.api_url || data.api_url,
            appUrl: paired.app_url || data.app_url,
            timeZone: paired.time_zone || data.time_zone || context.timeZone
        });
        await saveRegistryConfig(context);
        return context;
    }

    function openDatabase() {
        if (dbPromise) return dbPromise;
        dbPromise = new Promise((resolve, reject) => {
            const request = indexedDB.open(dbName, 1);
            request.onupgradeneeded = () => {
                const db = request.result;
                if (!db.objectStoreNames.contains('roster')) db.createObjectStore('roster', { keyPath: 'roll_no' });
                if (!db.objectStoreNames.contains('scans')) {
                    const scans = db.createObjectStore('scans', { keyPath: 'event_id' });
                    scans.createIndex('status', 'status', { unique: false });
                    scans.createIndex('captured_at', 'captured_at', { unique: false });
                }
                if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta', { keyPath: 'key' });
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error || new Error('Offline storage is unavailable.'));
        });
        return dbPromise;
    }

    async function transaction(storeNames, mode, operation) {
        const db = await openDatabase();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeNames, mode);
            let value;
            try {
                value = operation(tx);
            } catch (error) {
                reject(error);
                return;
            }
            tx.oncomplete = () => resolve(value);
            tx.onerror = () => reject(tx.error || new Error('Offline storage operation failed.'));
            tx.onabort = () => reject(tx.error || new Error('Offline storage operation was cancelled.'));
        });
    }

    function requestResult(request) {
        return new Promise((resolve, reject) => {
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error || new Error('Offline storage request failed.'));
        });
    }

    async function migrateLegacySessionQueues() {
        if (typeof indexedDB.databases !== 'function' || Number(context.deviceId || 0) <= 0) return;
        const databases = await indexedDB.databases();
        const legacyNames = databases
            .map(database => String(database.name || ''))
            .filter(name => name.startsWith(legacyDbPrefix) && name !== dbName && /^scholaraims-attendance-\d+-\d+$/.test(name));
        for (const legacyName of legacyNames) {
            const targetDb = await openDatabase();
            const markerKey = `migrated:${legacyName}`;
            const migrated = await requestResult(targetDb.transaction('meta', 'readonly').objectStore('meta').get(markerKey));
            if (migrated) continue;

            const legacyDb = await new Promise((resolve, reject) => {
                const request = indexedDB.open(legacyName);
                request.onsuccess = () => resolve(request.result);
                request.onerror = () => reject(request.error || new Error('Legacy attendance storage could not be opened.'));
            });
            try {
                const scans = legacyDb.objectStoreNames.contains('scans')
                    ? await requestResult(legacyDb.transaction('scans', 'readonly').objectStore('scans').getAll())
                    : [];
                await transaction(['scans', 'meta'], 'readwrite', tx => {
                    const targetScans = tx.objectStore('scans');
                    scans.forEach(scan => targetScans.put(scan));
                    tx.objectStore('meta').put({ key: markerKey, migrated_at: new Date().toISOString(), scan_count: scans.length });
                });
            } finally {
                legacyDb.close();
            }
        }
    }

    function formatCapturedAt(date) {
        const formatter = new Intl.DateTimeFormat('en-CA', {
            timeZone: context.timeZone || 'Asia/Karachi',
            year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
        });
        const parts = Object.fromEntries(formatter.formatToParts(date).map(part => [part.type, part.value]));
        return `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute}:${parts.second}`;
    }

    function attendanceDate() {
        return context.dynamicDate
            ? formatCapturedAt(new Date()).slice(0, 10)
            : (context.selectedDate || formatCapturedAt(new Date()).slice(0, 10));
    }

    function attendancePolicyWarning(policy, capturedAt) {
        if (!policy) return '';
        if (!policy.enabled) return 'Attendance scanning is disabled in the current server settings.';
        if (!policy.working_day) return 'Attendance scanning is not scheduled for this day.';
        const time = String(capturedAt || '').slice(11, 19);
        const checkinEnd = policy.checkin_end;
        const inCheckin = policy.checkin_start && checkinEnd
            && time >= policy.checkin_start && time <= checkinEnd
            && (!policy.checkout_start || time < policy.checkout_start);
        const inCheckout = policy.checkout_start && policy.checkout_end
            && time >= policy.checkout_start && time <= policy.checkout_end;
        return inCheckin || inCheckout
            ? ''
            : 'Outside the configured attendance window; the server will verify this scan.';
    }

    function displayTime(value) {
        if (!value) return 'the configured time';
        const [hourText, minute = '00'] = String(value).split(':');
        const hour = Number(hourText);
        if (!Number.isFinite(hour)) return String(value);
        return `${hour % 12 || 12}:${minute} ${hour >= 12 ? 'PM' : 'AM'}`;
    }

    function localScanDecision(student, policy, capturedAt) {
        if (!policy) {
            return { action: 'verification', warning: 'Today’s timing scheme is not cached; the server will verify this scan.' };
        }
        if (!policy.enabled) throw new Error('Attendance scanning is disabled in the current settings.');
        if (!policy.working_day) throw new Error('Attendance scanning is not scheduled for today.');

        const time = String(capturedAt || '').slice(11, 19);
        const checkinEnd = policy.checkin_end;
        const inCheckin = Boolean(policy.checkin_start && checkinEnd
            && time >= policy.checkin_start && time <= checkinEnd
            && (!policy.checkout_start || time < policy.checkout_start));
        const inCheckout = Boolean(policy.checkout_start && policy.checkout_end
            && time >= policy.checkout_start && time <= policy.checkout_end);

        if (student?.checkout_time) {
            throw new Error(`Attendance is already complete; checked out at ${displayTime(student.checkout_time)}.`);
        }
        if (student?.checkin_time) {
            if (inCheckout) {
                return { action: 'checkout', message: `Checkout saved locally at ${displayTime(time)}.` };
            }
            if (policy.checkout_start && time < policy.checkout_start) {
                return { action: 'verification', warning: 'Early checkout saved. The server will check for an exit authorization.' };
            }
            return { action: 'verification', warning: 'Late exit saved. The server will check for an exit authorization.' };
        }
        if (inCheckin) {
            const late = Boolean(policy.late_starts_at && time >= policy.late_starts_at);
            return {
                action: 'checkin',
                late,
                message: `${late ? 'Late check-in' : 'Check-in'} saved locally at ${displayTime(time)}.`
            };
        }
        if (inCheckout) {
            return {
                action: 'checkout',
                warning: student
                    ? 'No cached check-in is available; checkout is saved and will reconcile automatically.'
                    : 'Student details are not cached; checkout is saved for server verification.',
                message: `Checkout saved locally at ${displayTime(time)}.`
            };
        }
        return {
            action: 'verification',
            warning: `Outside today’s attendance windows. The server will verify the scan and any exit authorization. Check-in is ${displayTime(policy.checkin_start)}–${displayTime(checkinEnd)} and checkout is ${displayTime(policy.checkout_start)}–${displayTime(policy.checkout_end)}.`
        };
    }

    function createEventId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        return `${Date.now().toString(16)}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;
    }

    async function getStudent(rollNo) {
        const db = await openDatabase();
        return requestResult(db.transaction('roster', 'readonly').objectStore('roster').get(rollNo));
    }

    async function getRosterStudents() {
        const db = await openDatabase();
        const students = await requestResult(db.transaction('roster', 'readonly').objectStore('roster').getAll());
        return students.sort((left, right) => String(left.name || left.roll_no).localeCompare(String(right.name || right.roll_no)));
    }

    async function getScansByStatus(status) {
        const db = await openDatabase();
        return requestResult(db.transaction('scans', 'readonly').objectStore('scans').index('status').getAll(status));
    }

    async function getPendingScans() {
        return (await getScansByStatus('pending')).sort((left, right) =>
            String(left.captured_at).localeCompare(String(right.captured_at))
            || String(left.event_id).localeCompare(String(right.event_id))
        );
    }

    async function getScanRecords(status) {
        const db = await openDatabase();
        const [scans, students] = await Promise.all([
            getScansByStatus(status),
            requestResult(db.transaction('roster', 'readonly').objectStore('roster').getAll())
        ]);
        const roster = new Map(students.map(student => [String(student.roll_no), student]));
        return scans
            .map(scan => ({ ...scan, student: roster.get(String(scan.roll_no)) || null }))
            .sort((left, right) => String(right.captured_at).localeCompare(String(left.captured_at)));
    }

    async function publishStatus() {
        const db = await openDatabase();
        const [pending, processed, review, rosterMeta, rosterCount, storage] = await Promise.all([
            getScansByStatus('pending'),
            getScansByStatus('processed'),
            getScansByStatus('review'),
            requestResult(db.transaction('meta', 'readonly').objectStore('meta').get('roster')),
            requestResult(db.transaction('roster', 'readonly').objectStore('roster').count()),
            navigator.storage?.estimate ? navigator.storage.estimate().catch(() => ({})) : Promise.resolve({})
        ]);
        const oldestPendingAt = pending.reduce((oldest, scan) => !oldest || scan.captured_at < oldest ? scan.captured_at : oldest, '');
        const oldestQueuedAt = pending.reduce((oldest, scan) => {
            const queuedAt = Number(scan.queued_at_ms || 0);
            return queuedAt > 0 && (!oldest || queuedAt < oldest) ? queuedAt : oldest;
        }, 0);
        const rosterGeneratedAt = rosterMeta?.generated_at || '';
        const rosterDate = rosterMeta?.date || '';
        const rosterAge = rosterGeneratedAt ? Date.now() - Date.parse(rosterGeneratedAt) : Number.POSITIVE_INFINITY;
        const storageRatio = storage.quota ? Number(storage.usage || 0) / Number(storage.quota) : 0;
        window.dispatchEvent(new CustomEvent('attendance-offline-status', {
            detail: {
                online: navigator.onLine && serverReachable,
                authenticationFailed,
                pending: pending.length,
                processed: processed.length,
                review: review.length,
                rosterCount,
                oldestPendingAt,
                oldestPendingAgeMs: oldestQueuedAt ? Math.max(0, Date.now() - oldestQueuedAt) : 0,
                rosterGeneratedAt,
                rosterDate,
                attendanceClass: rosterMeta?.attendance_class || context.attendanceClass || '',
                attendanceClasses: rosterMeta?.attendance_classes || context.attendanceClasses || [],
                classCounts: rosterMeta?.class_counts || {},
                rosterStale: rosterDate !== attendanceDate() || rosterAge > 24 * 60 * 60 * 1000,
                attendancePolicy: rosterDate === attendanceDate() ? (rosterMeta?.attendance_policy || null) : null,
                policyWarning: attendancePolicyWarning(rosterDate === attendanceDate() ? rosterMeta?.attendance_policy : null, formatCapturedAt(new Date())),
                storagePersistenceWarning,
                storageWarning: storageRatio >= 0.8 || pending.length >= 5000
            }
        }));
    }

    async function refreshRosterUnlocked() {
        if (!navigator.onLine) return false;
        if (context.deviceToken && context.apiUrl) {
            const data = await deviceRequest('roster', { date: attendanceDate() });
            await storeRoster(data);
            await publishStatus();
            return true;
        }
        const body = new FormData();
        body.append('action', 'offline_roster');
        body.append('csrf_token', context.csrfToken || '');
        body.append('date', attendanceDate());
        body.append('ajax', '1');
        let response;
        try {
            response = await fetch('global_attendance.php', { method: 'POST', body });
            serverReachable = true;
        } catch (error) {
            if (isNetworkError(error)) serverReachable = false;
            throw error;
        }
        const data = await parseJsonResponse(response, 'Offline roster refresh failed.');

        await storeRoster(data);
        await publishStatus();
        return true;
    }

    async function refreshRoster() {
        if (!navigator.locks) return refreshRosterUnlocked();
        return navigator.locks.request('scholaraims-attendance-roster-lock', { mode: 'exclusive' }, refreshRosterUnlocked);
    }

    async function refreshRosterSafely() {
        try {
            return await refreshRoster();
        } catch (error) {
            console.error(error);
            await publishStatus().catch(console.error);
            return false;
        }
    }

    async function storeRoster(data) {
        const pending = (await getScansByStatus('pending')).sort((left, right) =>
            String(left.captured_at).localeCompare(String(right.captured_at))
            || String(left.event_id).localeCompare(String(right.event_id))
        );
        const policy = data.attendance_policy || null;
        const students = new Map((data.students || []).map(student => [String(student.roll_no), { ...student }]));
        pending.forEach(event => {
            const student = students.get(String(event.roll_no));
            if (!student) return;
            const time = String(event.captured_at || '').slice(11, 19);
            if (event.action_hint === 'checkin') {
                student.checkin_time = time;
                student.attendance_status = policy?.late_starts_at && time >= policy.late_starts_at ? 'late' : 'present';
            } else if (event.action_hint === 'checkout') {
                student.checkout_time = time;
            }
        });
        await transaction(['roster', 'meta'], 'readwrite', tx => {
            const roster = tx.objectStore('roster');
            roster.clear();
            students.forEach(student => roster.put(student));
            tx.objectStore('meta').put({
                key: 'roster',
                version: data.roster_version,
                generated_at: data.generated_at,
                date: data.date,
                attendance_class: data.attendance_class || '',
                attendance_classes: data.attendance_classes || [],
                class_counts: data.class_counts || {},
                attendance_policy: data.attendance_policy || null
            });
        });
    }

    async function queueScanUnlocked(rollNo, capturedAt, selectedClasses = null) {
        const timestamp = capturedAt || formatCapturedAt(new Date());
        assertTrustedClock();
        if (attendanceDate() !== timestamp.slice(0, 10)) {
            throw new Error('Offline scanning is available only for the current attendance date.');
        }
        const db = await openDatabase();
        const debounceMs = Math.max(1000, Math.min(10000, Number(context.scanDebounceSeconds || window.kioskSettings?.scan_debounce_seconds || 3) * 1000));
        const capturedAtMs = Date.parse(timestamp.replace(' ', 'T') + 'Z');
        const recentScanAt = Number(recentRollScans.get(rollNo) || 0);
        if (recentScanAt && Number.isFinite(capturedAtMs) && Math.abs(capturedAtMs - recentScanAt) < debounceMs) {
            const student = await getStudent(rollNo);
            return {
                event: null,
                student: student || null,
                duplicate: true,
                policyWarning: '',
                localAction: 'duplicate',
                localMessage: 'Duplicate scan ignored; the previous scan is already saved on this device.'
            };
        }
        const rosterMeta = await requestResult(db.transaction('meta', 'readonly').objectStore('meta').get('roster'));
        const currentRoster = rosterMeta?.date === timestamp.slice(0, 10);
        const student = await getStudent(rollNo);
        const requiredClasses = Array.isArray(selectedClasses)
            ? selectedClasses
            : (rosterMeta?.attendance_classes || context.attendanceClasses || []);
        const requiredClassLabel = requiredClasses.join(', ');
        if (currentRoster && requiredClasses.length && (!student || !requiredClasses.includes(String(student.class_name || '').trim()))) {
            throw new Error(student
                ? `${student.name} belongs to ${student.class_name || 'an unassigned class'}, not ${requiredClassLabel}.`
                : `This card is not in the cached roster for ${requiredClassLabel}.`);
        }
        const decision = localScanDecision(student || null, currentRoster ? rosterMeta.attendance_policy : null, timestamp);
        const event = {
            event_id: createEventId(),
            roll_no: rollNo,
            captured_at: timestamp,
            status: 'pending',
            attempts: 0,
            queued_at_ms: Date.now(),
            action_hint: decision.action,
            error: ''
        };
        await transaction(['scans', 'roster'], 'readwrite', tx => {
            tx.objectStore('scans').put(event);
            if (!student || !['checkin', 'checkout'].includes(decision.action)) return;
            const localStudent = { ...student };
            if (decision.action === 'checkin') {
                localStudent.checkin_time = timestamp.slice(11, 19);
                localStudent.attendance_status = decision.late ? 'late' : 'present';
            } else {
                localStudent.checkout_time = timestamp.slice(11, 19);
            }
            tx.objectStore('roster').put(localStudent);
        });
        if (Number.isFinite(capturedAtMs)) recentRollScans.set(rollNo, capturedAtMs);
        await scheduleBackgroundSync();
        await publishStatus();
        return {
            event,
            student: student || null,
            policyWarning: decision.warning || '',
            localAction: decision.action,
            localMessage: decision.message || decision.warning || 'Saved locally for server verification.'
        };
    }

    async function queueScan(rollNo, capturedAt, selectedClasses = null) {
        if (!navigator.locks) return queueScanUnlocked(rollNo, capturedAt, selectedClasses);
        return navigator.locks.request(
            'scholaraims-attendance-roster-lock',
            { mode: 'exclusive' },
            () => queueScanUnlocked(rollNo, capturedAt, selectedClasses)
        );
    }

    async function scheduleBackgroundSync() {
        if (!('serviceWorker' in navigator) || !context.appUrl) return;
        try {
            const registration = await navigator.serviceWorker.getRegistration(context.appUrl);
            if (registration?.sync) await registration.sync.register('scholaraims-attendance-sync');
        } catch (error) {
            console.error(error);
        }
    }

    async function syncPendingUnlocked() {
        if (syncPromise) return syncPromise;
        syncPromise = (async () => {
            if (!navigator.onLine) return { success: false, offline: true };
            const pending = await getScansByStatus('pending');
            if (pending.length === 0) {
                await publishStatus();
                return { success: true, results: [] };
            }

            pending.sort((left, right) =>
                String(left.captured_at).localeCompare(String(right.captured_at))
                || String(left.event_id).localeCompare(String(right.event_id))
            );
            const events = pending.slice(0, 100).map(event => ({
                event_id: event.event_id,
                roll_no: event.roll_no,
                captured_at: event.captured_at
            }));
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 12000);
            let data;
            try {
                if (context.deviceToken && context.apiUrl) {
                    data = await deviceRequest('sync', { events, device_now: formatCapturedAt(new Date()) }, controller.signal);
                } else {
                    const body = new FormData();
                    body.append('action', 'sync_offline_scans');
                    body.append('csrf_token', context.csrfToken || '');
                    body.append('events', JSON.stringify(events));
                    body.append('ajax', '1');
                    const response = await fetch('global_attendance.php', { method: 'POST', body, signal: controller.signal });
                    data = await parseJsonResponse(response, 'Offline attendance synchronization failed.');
                }
            } catch (error) {
                if (isNetworkError(error)) {
                    serverReachable = false;
                    await publishStatus();
                    return { success: false, offline: true };
                }
                if (error.status === 401) await publishStatus();
                throw error;
            } finally {
                clearTimeout(timeoutId);
            }

            await transaction('scans', 'readwrite', tx => {
                const store = tx.objectStore('scans');
                (data.results || []).forEach(result => {
                    const original = pending.find(event => event.event_id === result.event_id);
                    if (!original) return;
                    if (result.success || !result.retryable) {
                        store.put({
                            ...original,
                            status: result.success ? 'processed' : 'review',
                            resolved_at_ms: Date.now(),
                            attempts: original.attempts + 1,
                            error: result.success ? '' : (result.message || 'The server rejected this scan.'),
                            result_name: result.name || '',
                            result_class: result.class || result.class_name || result.log?.class_name || '',
                            result_section: result.section || result.log?.section || '',
                            result_action: result.checkin ? 'checkin' : (result.checkout ? 'checkout' : (result.already ? 'already recorded' : original.action_hint)),
                            result_status: result.log?.status || '',
                            result_message: result.message || (result.success ? 'Attendance marked.' : 'The server rejected this scan.')
                        });
                    } else {
                        store.put({
                            ...original,
                            status: 'pending',
                            attempts: original.attempts + 1,
                            error: result.message || 'Synchronization will retry automatically.'
                        });
                    }
                });
            });
            await publishStatus();
            window.dispatchEvent(new CustomEvent('attendance-offline-synced', { detail: data }));
            const progressed = (data.results || []).some(result => result.success || !result.retryable);
            if (progressed && navigator.onLine) refreshRosterSafely();
            if (pending.length > 100 && progressed) setTimeout(() => syncPending().catch(console.error), 0);
            return data;
        })().finally(() => { syncPromise = null; });
        return syncPromise;
    }

    async function syncPending() {
        if (!navigator.locks) return syncPendingUnlocked();
        return navigator.locks.request('scholaraims-attendance-sync-lock', { mode: 'exclusive' }, syncPendingUnlocked);
    }

    async function recoverConnection() {
        if (!navigator.onLine || authenticationFailed) {
            await publishStatus();
            return false;
        }
        if (connectivityProbe) return connectivityProbe;
        connectivityProbe = (async () => {
            const refreshed = await refreshRosterSafely();
            if (!refreshed) return false;
            await syncPending();
            return true;
        })().finally(() => { connectivityProbe = null; });
        return connectivityProbe;
    }

    async function purgeLegacyFailedScans() {
        const failed = await getScansByStatus('failed');
        if (failed.length === 0) return;
        await transaction('scans', 'readwrite', tx => {
            const store = tx.objectStore('scans');
            failed.forEach(scan => store.delete(scan.event_id));
        });
    }

    async function purgeOldScanHistory() {
        const db = await openDatabase();
        const scans = await requestResult(db.transaction('scans', 'readonly').objectStore('scans').getAll());
        const today = attendanceDate();
        const expired = scans.filter(scan => ['processed', 'review'].includes(scan.status)
            && String(scan.captured_at || '').slice(0, 10) !== today);
        if (expired.length === 0) return;
        await transaction('scans', 'readwrite', tx => {
            const store = tx.objectStore('scans');
            expired.forEach(scan => store.delete(scan.event_id));
        });
    }

    async function initialize() {
        if (!window.indexedDB) throw new Error('Durable local storage is unavailable. Enable browser storage before using this attendance terminal.');
        if (navigator.storage?.persisted) {
            let persisted = await navigator.storage.persisted().catch(() => false);
            if (!persisted && navigator.storage.persist) persisted = await navigator.storage.persist().catch(() => false);
            storagePersistenceWarning = !persisted;
        }
        await openDatabase();
        await migrateLegacySessionQueues();
        await purgeLegacyFailedScans();
        await purgeOldScanHistory();
        await publishStatus();
        if (navigator.onLine && serverReachable) await recoverConnection().catch(console.error);
    }

    if (window.saOfflineAttendanceOnlineHandler) window.removeEventListener('online', window.saOfflineAttendanceOnlineHandler);
    if (window.saOfflineAttendanceOfflineHandler) window.removeEventListener('offline', window.saOfflineAttendanceOfflineHandler);
    if (window.saOfflineAttendanceVisibilityHandler) document.removeEventListener('visibilitychange', window.saOfflineAttendanceVisibilityHandler);
    if (window.saOfflineAttendanceFocusHandler) window.removeEventListener('focus', window.saOfflineAttendanceFocusHandler);
    window.saOfflineAttendanceOnlineHandler = () => {
        recoverConnection().catch(console.error);
    };
    window.saOfflineAttendanceOfflineHandler = () => publishStatus().catch(console.error);
    window.saOfflineAttendanceVisibilityHandler = () => {
        if (!document.hidden && navigator.onLine) {
            recoverConnection().catch(console.error);
        }
    };
    window.saOfflineAttendanceFocusHandler = () => {
        if (navigator.onLine) recoverConnection().catch(console.error);
    };
    window.addEventListener('online', window.saOfflineAttendanceOnlineHandler);
    window.addEventListener('offline', window.saOfflineAttendanceOfflineHandler);
    document.addEventListener('visibilitychange', window.saOfflineAttendanceVisibilityHandler);
    window.addEventListener('focus', window.saOfflineAttendanceFocusHandler);
    if (window.saOfflineAttendanceRefreshTimer) clearInterval(window.saOfflineAttendanceRefreshTimer);
    window.saOfflineAttendanceRefreshTimer = setInterval(() => {
        if (!navigator.onLine) return;
        recoverConnection().catch(console.error);
    }, 5 * 60 * 1000);
    if (window.saOfflineAttendanceConnectivityTimer) clearInterval(window.saOfflineAttendanceConnectivityTimer);
    window.saOfflineAttendanceConnectivityTimer = setInterval(() => {
        if (navigator.onLine && !serverReachable) recoverConnection().catch(console.error);
    }, 15 * 1000);

    window.SAOfflineAttendance = {
        initialize,
        provisionDevice,
        formatCapturedAt,
        queueScan,
        refreshRoster,
        recoverConnection,
        refreshStatus: publishStatus,
        getPendingScans,
        getScanRecords,
        getRosterStudents,
        syncPending
    };
})();
