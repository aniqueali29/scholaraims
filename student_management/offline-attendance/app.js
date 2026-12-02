(function () {
  'use strict';

  const setup = document.getElementById('setupRequired');
  const scanner = document.getElementById('scanner');
  const input = document.getElementById('cardInput');
  const result = document.getElementById('result');
  const status = document.getElementById('networkStatus');
  const retrySync = document.getElementById('retrySync');
  const failedScans = document.getElementById('failedScans');
  const failedScanList = document.getElementById('failedScanList');
  let wakeLock = null;

  async function keepScreenAwake() {
    if (!('wakeLock' in navigator) || document.hidden || wakeLock) return;
    try {
      wakeLock = await navigator.wakeLock.request('screen');
      wakeLock.addEventListener('release', () => { wakeLock = null; });
    } catch (error) {
      console.warn('Screen wake lock is unavailable:', error);
    }
  }

  function restoreScannerFocus() {
    if (scanner.hidden || document.hidden) return;
    const tag = document.activeElement?.tagName || '';
    if (!['INPUT', 'BUTTON', 'TEXTAREA', 'SELECT'].includes(tag)) input.focus();
  }

  function registryConfig() {
    return new Promise((resolve, reject) => {
      const open = indexedDB.open('scholaraims-attendance-registry', 1);
      open.onupgradeneeded = () => {
        if (!open.result.objectStoreNames.contains('config')) open.result.createObjectStore('config', { keyPath: 'key' });
      };
      open.onerror = () => reject(open.error);
      open.onsuccess = () => {
        const request = open.result.transaction('config', 'readonly').objectStore('config').get('current');
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result || null);
      };
    });
  }

  function saveRegistryConfig(config) {
    return new Promise((resolve, reject) => {
      const open = indexedDB.open('scholaraims-attendance-registry', 1);
      open.onupgradeneeded = () => {
        if (!open.result.objectStoreNames.contains('config')) open.result.createObjectStore('config', { keyPath: 'key' });
      };
      open.onerror = () => reject(open.error);
      open.onsuccess = () => {
        const tx = open.result.transaction('config', 'readwrite');
        tx.objectStore('config').put({ key: 'current', ...config });
        tx.oncomplete = resolve;
        tx.onerror = () => reject(tx.error);
      };
    });
  }

  async function bootstrapDevice(deviceToken) {
    const apiUrl = new URL('../attendance_kiosk_api.php', window.location.href).href;
    const response = await fetch(apiUrl, {
      method: 'POST',
      headers: { 'Authorization': `Bearer ${deviceToken}`, 'X-Kiosk-Token': deviceToken, 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'bootstrap' })
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'This setup key is invalid or has been revoked.');
    return {
      institutionId: Number(data.institution_id),
      sessionId: Number(data.session_id),
      deviceId: Number(data.device_id),
      deviceName: data.device_name,
      deviceToken: data.device_token || deviceToken,
      apiUrl: data.api_url || apiUrl,
      appUrl: data.app_url || window.location.href,
      timeZone: data.time_zone || 'Asia/Karachi'
    };
  }

  function loadEngine() {
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = '../assets/js/kiosk_offline.js';
      script.onload = resolve;
      script.onerror = () => reject(new Error('The offline attendance engine could not be loaded.'));
      document.head.appendChild(script);
    });
  }

  function setResult(message, type) {
    result.innerHTML = '<span class="result-dot"></span><span></span>';
    result.lastElementChild.textContent = message;
    result.className = `result ${type || ''}`.trim();
  }

  function focusReviewPanel() {
    if (window.location.hash !== '#needs-review' || failedScans.hidden) return;
    failedScans.focus({ preventScroll: true });
    failedScans.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  async function renderFailedScans() {
    if (!window.SAOfflineAttendance?.getFailedScans) return;
    const scans = await window.SAOfflineAttendance.getFailedScans();
    failedScanList.replaceChildren();
    scans.forEach(scan => {
      const row = document.createElement('div');
      row.className = 'failed-scan';
      const detail = document.createElement('div');
      const identity = document.createElement('strong');
      identity.textContent = `${scan.roll_no} · ${scan.captured_at}`;
      const reason = document.createElement('small');
      reason.textContent = scan.error || 'Rejected by the attendance server.';
      const dismiss = document.createElement('button');
      dismiss.type = 'button';
      dismiss.textContent = 'Dismiss';
      dismiss.dataset.dismissEvent = scan.event_id;
      const retry = document.createElement('button');
      retry.type = 'button';
      retry.textContent = 'Retry after correction';
      retry.dataset.retryEvent = scan.event_id;
      const actions = document.createElement('div');
      actions.className = 'failed-scan-actions';
      actions.append(retry, dismiss);
      detail.append(identity, reason);
      row.append(detail, actions);
      failedScanList.append(row);
    });
    failedScans.hidden = scans.length === 0;
    focusReviewPanel();
  }

  window.addEventListener('hashchange', focusReviewPanel);

  window.addEventListener('attendance-offline-status', event => {
    const detail = event.detail || {};
    status.className = 'status';
    if ((detail.failed || 0) > 0) {
      status.classList.add('failed');
      status.textContent = `${detail.failed} scan(s) need review`;
    } else if (detail.storageWarning) {
      status.classList.add('failed');
      status.textContent = 'Local storage is nearly full — synchronize and review this device';
    } else if (detail.rosterStale) {
      status.classList.add('offline');
      status.textContent = `Roster refresh overdue • ${detail.pending || 0} saved`;
    } else if (!detail.online) {
      status.classList.add('offline');
      status.textContent = `Offline • ${detail.pending || 0} saved`;
    } else {
      status.textContent = detail.pending ? `Online • ${detail.pending} synchronizing` : 'Online • synchronized';
    }
    retrySync.hidden = (detail.pending || 0) === 0;
    renderFailedScans().catch(console.error);
  });

  window.addEventListener('attendance-offline-synced', event => {
    if (event.detail?.device_health?.clock_warning) {
      setResult('This computer clock differs from the server by more than five minutes. Correct the Windows date and time.', 'error');
      return;
    }
    const results = event.detail?.results || [];
    const latest = results[results.length - 1];
    if (!latest) return;
    setResult(latest.message || (latest.success ? 'Attendance synchronized.' : 'Attendance rejected.'), latest.success ? 'success' : 'error');
  });

  input.addEventListener('keyup', async event => {
    if (event.key !== 'Enter') return;
    const rollNo = input.value.trim();
    input.value = '';
    if (!rollNo) return;
    try {
      const queued = await window.SAOfflineAttendance.queueScan(rollNo);
      setResult(`${queued.student?.name || rollNo}: saved on this device.`, 'success');
      if (navigator.onLine) window.SAOfflineAttendance.syncPending().catch(error => setResult(error.message, 'error'));
    } catch (error) {
      setResult(error.message || 'The scan could not be saved.', 'error');
    }
  });

  retrySync.addEventListener('click', () => {
    window.SAOfflineAttendance.syncPending().catch(error => setResult(error.message, 'error'));
  });

  window.addEventListener('focus', restoreScannerFocus);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      keepScreenAwake();
      restoreScannerFocus();
    }
  });
  setInterval(restoreScannerFocus, 2000);

  failedScanList.addEventListener('click', async event => {
    const retry = event.target.closest('[data-retry-event]');
    if (retry) {
      retry.disabled = true;
      await window.SAOfflineAttendance.retryFailed(retry.dataset.retryEvent);
      setResult('Corrected scan queued for server verification.', 'success');
      return;
    }
    const dismiss = event.target.closest('[data-dismiss-event]');
    if (!dismiss) return;
    await window.SAOfflineAttendance.dismissFailed(dismiss.dataset.dismissEvent);
    setResult('Rejected scan dismissed after review.', 'success');
  });

  document.getElementById('setupForm').addEventListener('submit', async event => {
    event.preventDefault();
    const button = event.currentTarget.querySelector('button[type="submit"]');
    const error = document.getElementById('setupError');
    button.disabled = true;
    const originalLabel = button.innerHTML;
    button.textContent = 'Connecting securely…';
    error.hidden = true;
    try {
      const config = await bootstrapDevice(document.getElementById('setupKey').value.trim());
      await saveRegistryConfig(config);
      window.location.reload();
    } catch (failure) {
      error.textContent = failure.message || 'This device could not be connected.';
      error.hidden = false;
      button.disabled = false;
      button.innerHTML = originalLabel;
    }
  });

  (async () => {
    if ('serviceWorker' in navigator) {
      const updatingInstalledApp = Boolean(navigator.serviceWorker.controller);
      let refreshing = false;
      navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (!updatingInstalledApp || refreshing) return;
        refreshing = true;
        window.location.reload();
      });
      navigator.serviceWorker.addEventListener('message', event => {
        if (event.data?.type !== 'attendance-background-synced') return;
        window.SAOfflineAttendance.syncPending().catch(console.error);
        window.dispatchEvent(new CustomEvent('attendance-offline-synced', { detail: event.data.detail || {} }));
      });
      navigator.serviceWorker.register('sw.js').then(registration => registration.update()).catch(console.error);
    }
    let config = await registryConfig();
    if (!config?.deviceToken || !config?.apiUrl) {
      document.getElementById('deviceName').textContent = 'New attendance terminal';
      setup.hidden = false;
      return;
    }
    if (navigator.onLine) {
      try {
        config = await bootstrapDevice(config.deviceToken);
        await saveRegistryConfig(config);
      } catch (error) {
        if (/invalid|revoked/i.test(error.message || '')) {
          setup.hidden = false;
          document.getElementById('setupError').textContent = error.message;
          document.getElementById('setupError').hidden = false;
          return;
        }
      }
    }
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone: config.timeZone || 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    });
    window.kioskOfflineContext = {
      ...config,
      selectedDate: formatter.format(new Date()),
      dynamicDate: true,
      canConfigure: false
    };
    document.getElementById('deviceName').textContent = config.deviceName || 'Registered attendance kiosk';
    document.body.classList.add('is-scanner');
    await loadEngine();
    await window.SAOfflineAttendance.initialize();
    scanner.hidden = false;
    await keepScreenAwake();
    input.focus();
  })().catch(error => {
    setup.hidden = false;
    setup.textContent = error.message || 'The offline kiosk could not start.';
  });
})();
