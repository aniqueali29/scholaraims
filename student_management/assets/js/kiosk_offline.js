/**
 * ScholarAIMS offline gate queue.
 * Stores only a minimal roster and check-in events; the server remains authoritative.
 */
(function () {
    'use strict';

    const context = window.kioskOfflineContext || {};
    const dbName = `scholaraims-attendance-${Number(context.institutionId || 0)}-${Number(context.sessionId || 0)}`;
    let dbPromise = null;
    let syncPromise = null;
    let serverReachable = navigator.onLine;

    function isNetworkError(error) {
        return error?.name === 'TypeError' || error?.name === 'AbortError';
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
        const data = await response.json();
        if (!response.ok || !data.success) {
            const error = new Error(data.message || 'Kiosk device request failed.');
            error.status = response.status;
            throw error;
        }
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
        const response = await fetch('global_attendance.php', { method: 'POST', body });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Offline kiosk registration failed.');
        Object.assign(context, {
            institutionId: Number(data.institution_id),
            sessionId: Number(data.session_id),
            deviceId: Number(data.device_id),
            deviceName: data.device_name,
            deviceToken: data.device_token,
            apiUrl: data.api_url,
            appUrl: data.app_url,
            timeZone: data.time_zone || context.timeZone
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

    function createEventId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        return `${Date.now().toString(16)}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;
    }

    async function getStudent(rollNo) {
        const db = await openDatabase();
        return requestResult(db.transaction('roster', 'readonly').objectStore('roster').get(rollNo));
    }

    async function getScansByStatus(status) {
        const db = await openDatabase();
        return requestResult(db.transaction('scans', 'readonly').objectStore('scans').index('status').getAll(status));
    }

    async function publishStatus() {
        const [pending, failed] = await Promise.all([getScansByStatus('pending'), getScansByStatus('failed')]);
        window.dispatchEvent(new CustomEvent('attendance-offline-status', {
            detail: { online: navigator.onLine && serverReachable, pending: pending.length, failed: failed.length }
        }));
    }

    async function refreshRoster() {
        if (!navigator.onLine) return false;
        if (context.deviceToken && context.apiUrl) {
            const data = await deviceRequest('roster', { date: attendanceDate() });
            await storeRoster(data);
            return true;
        }
        const body = new FormData();
        body.append('action', 'offline_roster');
        body.append('csrf_token', context.csrfToken || '');
        body.append('date', attendanceDate());
        body.append('ajax', '1');
        const response = await fetch('global_attendance.php', { method: 'POST', body });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Offline roster refresh failed.');

        await storeRoster(data);
        return true;
    }

    async function storeRoster(data) {
        await transaction(['roster', 'meta'], 'readwrite', tx => {
            const roster = tx.objectStore('roster');
            roster.clear();
            (data.students || []).forEach(student => roster.put(student));
            tx.objectStore('meta').put({
                key: 'roster',
                version: data.roster_version,
                generated_at: data.generated_at,
                date: data.date
            });
        });
    }

    async function queueScan(rollNo, capturedAt) {
        const timestamp = capturedAt || formatCapturedAt(new Date());
        if (attendanceDate() !== timestamp.slice(0, 10)) {
            throw new Error('Offline scanning is available only for the current attendance date.');
        }
        const student = await getStudent(rollNo);
        const event = {
            event_id: createEventId(),
            roll_no: rollNo,
            captured_at: timestamp,
            status: 'pending',
            attempts: 0,
            error: ''
        };
        await transaction('scans', 'readwrite', tx => tx.objectStore('scans').put(event));
        await publishStatus();
        return { event, student: student || null };
    }

    async function syncPending() {
        if (syncPromise) return syncPromise;
        syncPromise = (async () => {
            if (!navigator.onLine) return { success: false, offline: true };
            const pending = await getScansByStatus('pending');
            if (pending.length === 0) {
                await publishStatus();
                return { success: true, results: [] };
            }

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
                    data = await deviceRequest('sync', { events }, controller.signal);
                } else {
                    const body = new FormData();
                    body.append('action', 'sync_offline_scans');
                    body.append('csrf_token', context.csrfToken || '');
                    body.append('events', JSON.stringify(events));
                    body.append('ajax', '1');
                    const response = await fetch('global_attendance.php', { method: 'POST', body, signal: controller.signal });
                    data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'Offline attendance synchronization failed.');
                }
            } catch (error) {
                if (isNetworkError(error)) {
                    serverReachable = false;
                    await publishStatus();
                    return { success: false, offline: true };
                }
                throw error;
            } finally {
                clearTimeout(timeoutId);
            }

            await transaction('scans', 'readwrite', tx => {
                const store = tx.objectStore('scans');
                (data.results || []).forEach(result => {
                    if (result.success) {
                        store.delete(result.event_id);
                    } else {
                        const original = pending.find(event => event.event_id === result.event_id);
                        if (original) store.put({ ...original, status: 'failed', attempts: original.attempts + 1, error: result.message || 'Rejected by server.' });
                    }
                });
            });
            await publishStatus();
            window.dispatchEvent(new CustomEvent('attendance-offline-synced', { detail: data }));
            if (pending.length > 100) setTimeout(() => syncPending().catch(console.error), 0);
            return data;
        })().finally(() => { syncPromise = null; });
        return syncPromise;
    }

    async function dismissFailed(eventId) {
        if (!eventId) return;
        await transaction('scans', 'readwrite', tx => tx.objectStore('scans').delete(eventId));
        await publishStatus();
    }

    async function initialize() {
        if (!('indexedDB' in window)) return;
        await openDatabase();
        await publishStatus();
        if (navigator.onLine) {
            refreshRoster().catch(console.error);
            syncPending().catch(console.error);
        }
    }

    if (window.saOfflineAttendanceOnlineHandler) window.removeEventListener('online', window.saOfflineAttendanceOnlineHandler);
    if (window.saOfflineAttendanceOfflineHandler) window.removeEventListener('offline', window.saOfflineAttendanceOfflineHandler);
    if (window.saOfflineAttendanceVisibilityHandler) document.removeEventListener('visibilitychange', window.saOfflineAttendanceVisibilityHandler);
    window.saOfflineAttendanceOnlineHandler = () => {
        serverReachable = true;
        publishStatus().catch(console.error);
        refreshRoster().catch(console.error);
        syncPending().catch(console.error);
    };
    window.saOfflineAttendanceOfflineHandler = () => publishStatus().catch(console.error);
    window.saOfflineAttendanceVisibilityHandler = () => {
        if (!document.hidden && navigator.onLine) {
            refreshRoster().catch(console.error);
            syncPending().catch(console.error);
        }
    };
    window.addEventListener('online', window.saOfflineAttendanceOnlineHandler);
    window.addEventListener('offline', window.saOfflineAttendanceOfflineHandler);
    document.addEventListener('visibilitychange', window.saOfflineAttendanceVisibilityHandler);
    if (window.saOfflineAttendanceRefreshTimer) clearInterval(window.saOfflineAttendanceRefreshTimer);
    window.saOfflineAttendanceRefreshTimer = setInterval(() => {
        if (!navigator.onLine) return;
        refreshRoster().catch(console.error);
        syncPending().catch(console.error);
    }, 5 * 60 * 1000);

    window.SAOfflineAttendance = {
        initialize,
        provisionDevice,
        formatCapturedAt,
        queueScan,
        refreshRoster,
        syncPending,
        getFailedScans: () => getScansByStatus('failed'),
        dismissFailed
    };
})();
