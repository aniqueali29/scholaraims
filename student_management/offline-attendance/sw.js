const CACHE_NAME = 'scholaraims-offline-attendance-v59';
const SYNC_TAG = 'scholaraims-attendance-sync';
const APP_SHELL = [
  './',
  './index.html',
  './app.css?v=59',
  '../assets/vendors/font-awesome-6/css/all.min.css?v=6',
  '../assets/vendors/font-awesome-6/webfonts/fa-solid-900.woff2',
  './app.js?v=59',
  './manifest.webmanifest?v=59',
  '../assets/js/kiosk_offline.js?v=59',
  '../assets/img/scholaraims_logo.png',
  '../assets/img/scholaraims_favicon.png'
];

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.addAll(APP_SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;
  event.respondWith(caches.match(event.request).then(cached => cached || fetch(event.request).then(response => {
    if (response.ok && new URL(event.request.url).origin === self.location.origin) {
      const copy = response.clone();
      caches.open(CACHE_NAME).then(cache => cache.put(event.request, copy));
    }
    return response;
  })));
});

function requestResult(request) {
  return new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

function openDatabase(name) {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(name, 1);
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

async function loadDeviceConfig() {
  const db = await openDatabase('scholaraims-attendance-registry');
  if (!db.objectStoreNames.contains('config')) {
    db.close();
    return null;
  }
  const config = await requestResult(db.transaction('config', 'readonly').objectStore('config').get('current'));
  db.close();
  return config || null;
}

function transactionComplete(transaction) {
  return new Promise((resolve, reject) => {
    transaction.oncomplete = resolve;
    transaction.onerror = () => reject(transaction.error);
    transaction.onabort = () => reject(transaction.error);
  });
}

function deviceTimestamp(timeZone) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
    timeZone: timeZone || 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
  }).formatToParts(new Date()).map(part => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute}:${parts.second}`;
}

async function synchronizePendingScans() {
  const config = await loadDeviceConfig();
  if (!config?.deviceToken || !config?.apiUrl || !config.institutionId || !config.sessionId) return;

  const storageIdentity = Number(config.deviceId || 0) > 0
    ? `device-${Number(config.deviceId)}`
    : String(Number(config.sessionId));
  const db = await openDatabase(`scholaraims-attendance-${Number(config.institutionId)}-${storageIdentity}`);
  if (!db.objectStoreNames.contains('scans')) {
    db.close();
    return;
  }

  try {
    while (true) {
      const pending = (await requestResult(db.transaction('scans', 'readonly').objectStore('scans').index('status').getAll('pending')))
        .sort((left, right) => String(left.captured_at).localeCompare(String(right.captured_at))
          || String(left.event_id).localeCompare(String(right.event_id)));
      if (pending.length === 0) return;

      const events = pending.slice(0, 100).map(event => ({
        event_id: event.event_id,
        roll_no: event.roll_no,
        captured_at: event.captured_at
      }));
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 12000);
      let response;
      try {
        response = await fetch(config.apiUrl, {
          method: 'POST',
          headers: {
            'Authorization': `Bearer ${config.deviceToken}`,
            'X-Kiosk-Token': config.deviceToken,
            'Content-Type': 'application/json'
          },
          body: JSON.stringify({ action: 'sync', events, device_now: deviceTimestamp(config.timeZone) }),
          signal: controller.signal
        });
      } finally {
        clearTimeout(timeoutId);
      }
      const raw = await response.text();
      let data;
      try {
        data = JSON.parse(raw);
      } catch (error) {
        throw new Error('The attendance server returned an invalid response.');
      }
      if (!response.ok || !data.success) throw new Error(data.message || 'Background attendance synchronization failed.');

      const transaction = db.transaction('scans', 'readwrite');
      const store = transaction.objectStore('scans');
      for (const result of data.results || []) {
        const original = pending.find(event => event.event_id === result.event_id);
        if (!original) continue;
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
          continue;
        }
        store.put({
          ...original,
          status: 'pending',
          attempts: original.attempts + 1,
          error: result.message || 'Synchronization will retry automatically.'
        });
      }
      await transactionComplete(transaction);
      const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
      clients.forEach(client => client.postMessage({ type: 'attendance-background-synced', detail: data }));

      const progressed = (data.results || []).some(result => result.success || !result.retryable);
      const retryable = (data.results || []).some(result => result.retryable);
      if (retryable || !progressed) throw new Error('Attendance synchronization will retry automatically.');
      if (pending.length <= 100) return;
    }
  } finally {
    db.close();
  }
}

self.addEventListener('sync', event => {
  if (event.tag !== SYNC_TAG) return;
  event.waitUntil(self.navigator.locks
    ? self.navigator.locks.request('scholaraims-attendance-sync-lock', { mode: 'exclusive' }, synchronizePendingScans)
    : synchronizePendingScans());
});
