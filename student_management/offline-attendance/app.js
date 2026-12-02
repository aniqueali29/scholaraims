(function () {
  'use strict';

  const setup = document.getElementById('setupRequired');
  const scanner = document.getElementById('scanner');
  const input = document.getElementById('cardInput');
  const result = document.getElementById('result');
  const status = document.getElementById('networkStatus');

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
      deviceToken,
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

  window.addEventListener('attendance-offline-status', event => {
    const detail = event.detail || {};
    status.className = 'status';
    if ((detail.failed || 0) > 0) {
      status.classList.add('failed');
      status.textContent = `${detail.failed} scan(s) need review`;
    } else if (!detail.online) {
      status.classList.add('offline');
      status.textContent = `Offline • ${detail.pending || 0} saved`;
    } else {
      status.textContent = detail.pending ? `Online • ${detail.pending} synchronizing` : 'Online • synchronized';
    }
  });

  window.addEventListener('attendance-offline-synced', event => {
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

  document.getElementById('retrySync').addEventListener('click', () => {
    window.SAOfflineAttendance.retryFailed().catch(error => setResult(error.message, 'error'));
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
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(console.error);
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
    input.focus();
  })().catch(error => {
    setup.hidden = false;
    setup.textContent = error.message || 'The offline kiosk could not start.';
  });
})();
